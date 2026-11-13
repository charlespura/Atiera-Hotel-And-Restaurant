<?php
// markAllAsRead.php
session_start();

// Set JSON header first
header('Content-Type: application/json');

// Enable error reporting for logging but don't display
ini_set('display_errors', 0);
error_reporting(E_ALL);

// Include your main DB connection
include __DIR__ . '/../../config/database/main.php';

// Ensure $conn exists
if (!isset($conn)) {
    error_log("Database connection not initialized in markAllAsRead.php");
    echo json_encode(['status' => 'error', 'message' => 'Database connection failed']);
    exit;
}

$Main = $conn;

// Debug logging
error_log("markAllAsRead.php called");

// For now, mark all admin notifications as read (since all your notifications are for admin)
$sql = "UPDATE notifications SET is_read = 1 WHERE recipient_role = 'admin' AND is_read = 0";
$stmt = $Main->prepare($sql);

if (!$stmt) {
    error_log("Error preparing statement: " . $Main->error);
    echo json_encode(['status' => 'error', 'message' => 'Database prepare error']);
    exit;
}

if ($stmt->execute()) {
    $affected_rows = $stmt->affected_rows;
    error_log("Successfully marked $affected_rows admin notifications as read");
    echo json_encode(['status' => 'success', 'count' => $affected_rows]);
} else {
    error_log("Failed to mark admin notifications as read: " . $stmt->error);
    echo json_encode(['status' => 'error', 'message' => 'Update failed: ' . $stmt->error]);
}

$stmt->close();
$Main->close();
?>