<?php
// markAsRead.php
session_start();

// Include your main DB connection
include __DIR__ . '/../../config/database/main.php';

// Ensure $conn exists
if (!isset($conn)) {
    error_log("Database connection not initialized in markAsRead.php");
    echo json_encode(['status' => 'error', 'message' => 'Database connection failed']);
    exit;
}

$Main = $conn;

// Get the notification ID from POST
$notif_id = $_POST['id'] ?? null;

// Debug logging
error_log("markAsRead.php called with ID: " . ($notif_id ?? 'null'));

if ($notif_id) {
    // First, check if the notification exists and belongs to the user
    $checkSql = "SELECT notification_id FROM notifications WHERE notification_id = ?";
    $checkStmt = $Main->prepare($checkSql);
    $checkStmt->bind_param('i', $notif_id);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    
    if ($checkResult->num_rows > 0) {
        // Update the notification
        $sql = "UPDATE notifications SET is_read = 1 WHERE notification_id = ?";
        $stmt = $Main->prepare($sql);
        $stmt->bind_param('i', $notif_id);
        
        if ($stmt->execute()) {
            error_log("Successfully marked notification $notif_id as read");
            echo json_encode(['status' => 'success']);
        } else {
            error_log("Failed to update notification $notif_id: " . $stmt->error);
            echo json_encode(['status' => 'error', 'message' => 'Update failed']);
        }
        $stmt->close();
    } else {
        error_log("Notification $notif_id not found");
        echo json_encode(['status' => 'error', 'message' => 'Notification not found']);
    }
    $checkStmt->close();
} else {
    error_log("No notification ID provided");
    echo json_encode(['status' => 'error', 'message' => 'No ID provided']);
}
?>