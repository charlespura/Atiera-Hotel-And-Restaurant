<?php

require_once __DIR__ . '/../../app/Support/system/audit-request.php'; // audit trail
// Persist fullscreen preference for current user
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json');

// Signed out from another browser, by "Wasn't me" or a password change: empties the session, so the check below refuses it.
require_once __DIR__ . '/../../app/Support/system/login-security.php';
app_auth_session_still_valid();
if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$rawInput = file_get_contents('php://input');
$payload = json_decode($rawInput, true);
$fullscreen = isset($payload['fullscreen']) && (int)$payload['fullscreen'] === 1 ? 1 : 0;

require_once __DIR__ . '/../../app/Support/system/db.php';

try {
    hr_exec("UPDATE users SET fullscreen_mode = ? WHERE user_id = ? LIMIT 1", [$fullscreen, (string) $_SESSION['user_id']]);
    echo json_encode(['success' => true, 'fullscreen' => $fullscreen]);
} catch (mysqli_sql_exception $e) {
    error_log('updateFullscreenPref failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Failed to update preference']);
}
