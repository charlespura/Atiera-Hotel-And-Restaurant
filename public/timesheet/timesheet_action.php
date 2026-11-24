<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
session_start();
require_once __DIR__ . '/../../app/Support/page_access.php'; // RBAC page gate (endpoint without the bootstrap)
hr_enforce_page_access();
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);

include __DIR__ . '/../../config/database/main.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // ✅ Handle bulk update
    if (isset($_POST['timesheet_ids'], $_POST['action'])) {
        $ids = $_POST['timesheet_ids'];
        $action = $_POST['action'];

        if (!in_array($action, ['Approved', 'Rejected'])) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
            exit;
        }

        if (is_array($ids) && count($ids) > 0) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $types = str_repeat('s', count($ids) + 2); // +2 for status and sync_status
            $stmt = $conn->prepare(
                "UPDATE timesheet SET status = ?, s = '0' WHERE timesheet_id IN ($placeholders)"
            );
            $params = array_merge([$action], $ids);
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            hr3_audit('timesheet.bulk.' . ['Approved' => 'approve', 'Rejected' => 'reject'][$action], ['description' => $action . ' ' . count($ids) . ' timesheet(s)', 'details' => ['timesheet_ids' => $ids, 'status' => $action, 'rows_changed' => $stmt->affected_rows]]);

            echo json_encode(['status' => 'success', 'count' => count($ids), 'new_status' => $action]);
            exit;
        }
    }

    // ✅ Handle single update
    if (isset($_POST['timesheet_id'], $_POST['action'])) {
        $timesheet_id = $_POST['timesheet_id'];
        $action = $_POST['action'];

        if (!in_array($action, ['Approved', 'Rejected'])) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
            exit;
        }

        $stmt = $conn->prepare("UPDATE timesheet SET status = ?, sync_status = '0' WHERE timesheet_id = ?");
        $stmt->bind_param("ss", $action, $timesheet_id);
        $stmt->execute();
        hr3_audit('timesheet.timesheet.' . ['Approved' => 'approve', 'Rejected' => 'reject'][$action], ['description' => $action . ' timesheet ' . $timesheet_id, 'details' => ['timesheet_id' => $timesheet_id, 'status' => $action, 'rows_changed' => $stmt->affected_rows]]);

        echo json_encode(['status' => 'success', 'new_status' => $action]);
        exit;
    }
}

echo json_encode(['status' => 'error', 'message' => 'Invalid request']);
