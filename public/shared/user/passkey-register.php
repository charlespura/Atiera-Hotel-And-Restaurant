<?php

/**
 * "Add a passkey" on Sign-in & security (shared/user/security.php, assets/js/passkeys.js). JSON in, JSON out.
 *   {"action":"options","password":…} → checks the current password, then the challenge for navigator.credentials.create()
 *   {"action":"finish","name":…,…}    → checks and saves the new passkey
 * The password is asked again because a passkey is a permanent way in: someone who found this browser
 * signed in must not be able to add their own.
 */
require_once __DIR__ . '/../../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/system/form-token.php';
require_once APP_ROOT . '/app/Support/system/passkeys.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');

function passkey_register_fail(string $message, int $status = 400): void
{
    http_response_code($status);
    echo json_encode(['success' => false, 'message' => $message]);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    passkey_register_fail('Use Sign-in & security.', 405);
}
$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!is_string($token) || $token === '' || !hash_equals(app_form_token(), $token)) {
    passkey_register_fail('This page was open for too long. Refresh it and try again.', 419);
}
$input = json_decode((string) file_get_contents('php://input'), true);
$input = is_array($input) ? $input : [];

require_once APP_ROOT . '/app/Support/system/db.php';
$db = hr_db(); // the shared connection (the sign-in helpers take a mysqli)
$userId = (string) $_SESSION['user_id'];
if (!app_auth_ready($db)) {
    passkey_register_fail('Passkeys are not set up on this server yet.', 503);
}

$action = (string) ($input['action'] ?? '');
if ($action === 'options') {
    $user = app_auth_one($db, 'SELECT user_id, username, password_hash FROM users WHERE user_id = ?', [$userId]);
    if ($seconds = app_auth_account_locked($db, $userId, '')) {
        passkey_register_fail('Too many wrong passwords. Try again in ' . app_auth_minutes($seconds) . '.', 429);
    }
    if (!$user || !password_verify((string) ($input['password'] ?? ''), $user['password_hash'])) {
        app_auth_record_attempt($db, $userId, (string) ($user['username'] ?? ''), 'FAILED');
        passkey_register_fail('That password is not right.', 403);
    }
    $user['display_name'] = (string) ($_SESSION['user_name'] ?? $user['username']);
    echo '{"success":true,"options":' . app_passkey_register_options($db, $user) . '}';
    exit;
}
if ($action !== 'finish') {
    passkey_register_fail('Unknown request.');
}

try {
    $name = mb_substr(trim((string) ($input['name'] ?? '')), 0, 80);
    app_passkey_register_finish($db, $userId, $input, $name);
} catch (RuntimeException $error) {
    passkey_register_fail($error->getMessage());
} catch (Throwable $error) {
    error_log('Passkey registration rejected: ' . $error->getMessage());
    passkey_register_fail('The passkey could not be saved. Please try again.');
}

$label = $name !== '' ? $name : app_auth_device_label();
app_audit('auth.passkey.added', [
    'module' => 'auth', 'target_user_id' => $userId,
    'description' => 'Added a passkey: ' . $label,
]);
app_auth_notify(
    $db,
    $userId,
    'passkey-' . bin2hex(random_bytes(4)),
    'A passkey was added to your account',
    "\"$label\" can now sign in to your account. If you did not add it, remove it in Sign-in & security and change your password."
);
echo json_encode(['success' => true]);
