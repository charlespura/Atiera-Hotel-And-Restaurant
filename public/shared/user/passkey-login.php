<?php

/**
 * "Sign in with a passkey" on the sign-in page (assets/js/passkeys.js). JSON in, JSON out.
 *   {"action":"options"}  → the challenge for navigator.credentials.get()
 *   {"action":"finish",…} → checks the signature (app/Support/system/passkeys.php) and signs in: {"redirect": …}
 * A passkey is a device plus the person's face, fingerprint or PIN, so no password or code is asked.
 * The request must carry the sign-in page's form token (X-CSRF-Token) and obeys the IP address lock.
 */
require_once __DIR__ . '/../../../app/Support/system/audit-request.php'; // audit trail
require_once __DIR__ . '/../../../app/Support/system/form-token.php';
require_once __DIR__ . '/../../../app/Support/system/passkeys.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');
header('Cache-Control: no-store');

function passkey_login_fail(string $message, int $status = 400): void
{
    http_response_code($status);
    echo json_encode(['success' => false, 'message' => $message]);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    passkey_login_fail('Use the sign-in page.', 405);
}
$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!is_string($token) || $token === '' || !hash_equals(app_form_token(), $token)) {
    passkey_login_fail('This sign-in page was open for too long. Refresh it and try again.', 419);
}
$input = json_decode((string) file_get_contents('php://input'), true);
$input = is_array($input) ? $input : [];

require_once APP_ROOT . '/app/Support/system/db.php';
$db = hr_db(); // the shared connection (the sign-in helpers take a mysqli)
if (!app_auth_ready($db)) {
    passkey_login_fail('Passkeys are not set up on this server yet.', 503);
}
if ($seconds = app_auth_ip_locked($db, app_auth_ip())) {
    passkey_login_fail('Too many failed sign-ins from this network. Try again in ' . app_auth_minutes($seconds) . '.', 429);
}

$action = (string) ($input['action'] ?? '');
if ($action === 'options') {
    echo '{"success":true,"options":' . app_passkey_login_options() . '}';
    exit;
}
if ($action !== 'finish') {
    passkey_login_fail('Unknown request.');
}

try {
    $userId = app_passkey_login_finish($db, $input);
} catch (RuntimeException $error) {
    app_auth_record_attempt($db, null, 'passkey', 'FAILED');
    passkey_login_fail($error->getMessage(), 401);
} catch (Throwable $error) {
    // WebAuthnException and bad input: the details go to the log, not to the visitor.
    error_log('Passkey sign-in rejected: ' . $error->getMessage());
    app_auth_record_attempt($db, null, 'passkey', 'FAILED');
    passkey_login_fail('This passkey could not be verified. Please try again or use your password.', 401);
}

$account = app_auth_one($db, 'SELECT is_active, is_verified FROM users WHERE user_id = ?', [$userId]);
if (!$account || !$account['is_active']) {
    passkey_login_fail('This account is turned off. Please contact HR.', 403);
}
if (!$account['is_verified'] && !app_is_local_env()) {
    passkey_login_fail('Your email is not verified yet. Sign in with your password to get a new verification link.', 403);
}
app_auth_clear_pending();
app_auth_complete_login($db, $userId, 'passkey', ['trust_device' => true, 'json' => true]);
