<?php

require_once __DIR__ . '/../../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Support/system/step-up.php';
require_once APP_ROOT . '/app/Support/system/passkeys.php';

header('Content-Type: application/json; charset=utf-8');
if (!hr_is_post()) {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Use POST to confirm your identity.']);
    exit;
}
$body = json_decode((string) file_get_contents('php://input'), true);
$body = is_array($body) ? $body : $_POST;
$action = (string) ($body['action'] ?? '');
$purpose = mb_substr(trim((string) ($body['purpose'] ?? 'a sensitive action')), 0, 120);
try {
    if ($action === 'password') {
        $result = hr_step_up_verify_password((string) ($body['password'] ?? ''), $purpose);
    } elseif ($action === 'passkey_options') {
        if (empty($_SESSION['user_id'])) {
            http_response_code(401);
            echo json_encode(['ok' => false, 'message' => 'Sign in again before confirming your identity.']);
            exit;
        }
        if (hr_step_up_user_blocked((string) $_SESSION['user_id'])) {
            http_response_code(429);
            echo json_encode(['ok' => false, 'blocked' => true, 'message' => 'Too many failed confirmations. Step-up is blocked for 15 minutes.']);
            exit;
        }
        echo app_passkey_login_options();
        exit;
    } elseif ($action === 'passkey_verify') {
        global $conn;
        if (!($conn instanceof mysqli)) {
            throw new RuntimeException('The database is unavailable.');
        }
        $result = hr_step_up_confirm_passkey($conn, is_array($body['credential'] ?? null) ? $body['credential'] : [], $purpose);
    } else {
        http_response_code(400);
        $result = ['ok' => false, 'message' => 'Unknown confirmation method.'];
    }
} catch (Throwable $error) {
    http_response_code(503);
    $result = ['ok' => false, 'message' => 'Identity confirmation is temporarily unavailable.'];
    error_log('Step-up endpoint failed: ' . $error->getMessage());
}
echo json_encode($result, JSON_UNESCAPED_SLASHES);
