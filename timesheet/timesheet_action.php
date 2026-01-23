<?php
session_start();
header('Content-Type: application/json');

include __DIR__ . '/../dbconnection/mainDb.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request']);
    exit;
}

// SINGLE
if (isset($_POST['timesheet_id'], $_POST['action'])) {
    $stmt = $conn->prepare(
        "UPDATE timesheet SET status = ?, sync_status = '0' WHERE timesheet_id = ?"
    );
    $stmt->bind_param("ss", $_POST['action'], $_POST['timesheet_id']);
    $stmt->execute();

    echo json_encode([
        'status' => 'success',
        'new_status' => $_POST['action']
    ]);
    exit;
}

// BULK
if (isset($_POST['timesheet_ids'], $_POST['action'])) {
    $ids = $_POST['timesheet_ids'];
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $types = str_repeat('s', count($ids) + 1);

    $stmt = $conn->prepare(
        "UPDATE timesheet SET status = ?, sync_status = '0'
         WHERE timesheet_id IN ($placeholders)"
    );

    $params = array_merge([$_POST['action']], $ids);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();

    echo json_encode([
        'status' => 'success',
        'count' => count($ids)
    ]);
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Invalid payload']);
exit;
