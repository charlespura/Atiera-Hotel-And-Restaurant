<?php

/**
 * Quick sign-in, last step: the approved browser opens this once. The link works one time only, within
 * 2 minutes of the code being made (or 60 seconds after approval), and never after a denial.
 */
require_once __DIR__ . '/../../../app/Support/system/audit-request.php'; // audit trail
require_once __DIR__ . '/../../../app/Support/system/login-security.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../../../app/Support/system/db.php';
$conn = hr_db(); // the shared connection (the sign-in helpers take a mysqli)

$token = (string) ($_GET['token'] ?? '');
$used = preg_match('/^[a-f0-9]{32,64}$/', $token) === 1 && app_auth_exec(
    $conn,
    'UPDATE quick_login_codes SET consumed_at = NOW()
      WHERE quick_login_token = ? AND used = 1 AND user_id IS NOT NULL AND consumed_at IS NULL AND denied_at IS NULL
        AND (expires_at > NOW() OR approved_at > NOW() - INTERVAL 60 SECOND)',
    [$token]
) === 1;
if (!$used) {
    header('Location: ' . app_url('/index.php?link=expired'), true, 303);
    exit;
}

$code = app_auth_one($conn, 'SELECT user_id FROM quick_login_codes WHERE quick_login_token = ?', [$token]);
try {
    app_auth_complete_login($conn, (string) $code['user_id'], 'Quick sign-in');
} catch (Throwable $error) {
    error_log('Quick sign-in failed: ' . $error->getMessage());
    header('Location: ' . app_url('/index.php?link=expired'), true, 303);
    exit;
}
