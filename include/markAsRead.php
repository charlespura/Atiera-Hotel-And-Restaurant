
<?php
session_start();

// Include your main DB connection
include __DIR__ . '/../dbconnection/mainDb.php';

// Ensure $conn exists
if (!isset($conn)) {
    die('Database connection not initialized.');
}

$Main = $conn;  // <--- Assign connection to $Main


$notif_id = $_POST['id'] ?? null;

// DEBUG

if ($notif_id) {
    $sql = "UPDATE notifications SET is_read = 1 WHERE notification_id = ?";
    $stmt = $Main->prepare($sql);
    $stmt->bind_param('i', $notif_id);
    $stmt->execute();
    echo json_encode(['status' => 'success']);
} else {
    echo json_encode(['status' => 'error']);
}
