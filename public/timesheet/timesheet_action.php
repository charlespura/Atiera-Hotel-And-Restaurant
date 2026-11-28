<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
session_start();
require_once __DIR__ . '/../../app/Support/page_access.php'; // RBAC page gate (endpoint without the bootstrap)
hr_enforce_page_access();
header('Content-Type: application/json');
error_reporting(E_ALL);

include __DIR__ . '/../../config/database/main.php';
require_once __DIR__ . '/../../app/Support/hr3_notifications.php'; // HR3 notifications (no database triggers)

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
            $types = str_repeat('s', count($ids) + 1); // +1 for status
            $stmt = $conn->prepare(
                "UPDATE timesheet SET status = ?, sync_status = '0' WHERE timesheet_id IN ($placeholders)"
            );
            $changing = hr3_timesheets_changing($ids, $action);
            $params = array_merge([$action], $ids);
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            hr3_timesheets_decided($changing); // one message per employee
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
        $changing = hr3_timesheets_changing([$timesheet_id], $action);
        $stmt->bind_param("ss", $action, $timesheet_id);
        $stmt->execute();
        hr3_timesheets_decided($changing); // tell the employee
        hr3_audit('timesheet.timesheet.' . ['Approved' => 'approve', 'Rejected' => 'reject'][$action], ['description' => $action . ' timesheet ' . $timesheet_id, 'details' => ['timesheet_id' => $timesheet_id, 'status' => $action, 'rows_changed' => $stmt->affected_rows]]);

        echo json_encode(['status' => 'success', 'new_status' => $action]);
        exit;
    }
}

echo json_encode(['status' => 'error', 'message' => 'Invalid request']);
