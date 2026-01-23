<?php
session_start();
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);

include __DIR__ . '/../dbconnection/mainDb.php';

// ✅ Check user session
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
            // Create placeholders for prepared statement
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $conn->prepare(
                "UPDATE `timesheet` SET `status` = ?, `sync_status` = '0' WHERE `timesheet_id` IN ($placeholders)"
            );

            if ($stmt === false) {
                echo json_encode(['status' => 'error', 'message' => 'Prepare failed: ' . $conn->error]);
                exit;
            }

            // Bind parameters: one for status + one for each ID
            $types = str_repeat('s', count($ids) + 1);
            $params = array_merge([$action], $ids);
            $stmt->bind_param($types, ...$params);

            if ($stmt->execute()) {
                echo json_encode(['status' => 'success', 'count' => count($ids), 'new_status' => $action]);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Execution failed: ' . $stmt->error]);
            }
            exit;
        } else {
            echo json_encode(['status' => 'error', 'message' => 'No timesheet IDs provided']);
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

        $stmt = $conn->prepare(
            "UPDATE `timesheet` SET `status` = ?, `sync_status` = '0' WHERE `timesheet_id` = ?"
        );
        if ($stmt === false) {
            echo json_encode(['status' => 'error', 'message' => 'Prepare failed: ' . $conn->error]);
            exit;
        }

        $stmt->bind_param("ss", $action, $timesheet_id);

        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'new_status' => $action]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Execution failed: ' . $stmt->error]);
        }
        exit;
    }
}

// ❌ If request doesn't match bulk or single update
echo json_encode(['status' => 'error', 'message' => 'Invalid request']);
exit;
?>
