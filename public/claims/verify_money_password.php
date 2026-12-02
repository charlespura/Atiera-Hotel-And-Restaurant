<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
session_start();
header('Content-Type: application/json');

require_once __DIR__ . '/../../app/Support/db.php';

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
$user = hr_one("SELECT password_hash FROM users WHERE user_id = ?", [(string) $_SESSION['user_id']]);

if ($user && password_verify($password, $user['password_hash'])) {
    echo json_encode(['valid' => true]);
} else {
    echo json_encode(['valid' => false, 'error' => 'Incorrect password']);
}
?>