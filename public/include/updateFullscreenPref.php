<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
// Persist fullscreen preference for current user
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$rawInput = file_get_contents('php://input');
$payload = json_decode($rawInput, true);
$fullscreen = isset($payload['fullscreen']) && (int)$payload['fullscreen'] === 1 ? 1 : 0;

require_once __DIR__ . '/../../config/database/connection.php';

$stmt = $conn->prepare("UPDATE users SET fullscreen_mode = ? WHERE user_id = ? LIMIT 1");
$stmt->bind_param("is", $fullscreen, $_SESSION['user_id']);

if ($stmt->execute()) {
    echo json_encode(['success' => true, 'fullscreen' => $fullscreen]);
} else {
    http_response_code(500);
    echo json_encode(['error' => 'Failed to update preference']);
}

$stmt->close();
$conn->close();
