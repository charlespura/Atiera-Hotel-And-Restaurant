<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
session_start();
header('Content-Type: application/json');

include __DIR__ . '/../../config/database/connection.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['valid' => false, 'error' => 'Not authenticated']);
    exit;
}

// Get POST data
$input = json_decode(file_get_contents('php://input'), true);
$password = $input['password'] ?? '';

if (empty($password)) {
    echo json_encode(['valid' => false, 'error' => 'Password required']);
    exit;
}

// Verify password
$user_id = $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT password_hash FROM users WHERE user_id = ?");
$stmt->bind_param("s", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

if ($user && password_verify($password, $user['password_hash'])) {
    echo json_encode(['valid' => true]);
} else {
    echo json_encode(['valid' => false, 'error' => 'Incorrect password']);
}
?>