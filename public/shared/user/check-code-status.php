<?php

/**
 * Quick sign-in, step 3: the waiting browser asks whether its code was approved (generate-quick-code.php).
 * Only that browser knows the code's ID. The sign-in token is handed out after approval, at most 60 seconds later,
 * and never after it was used or denied.
 */
require_once __DIR__ . '/../../../app/Support/system/audit-request.php'; // audit trail
require_once __DIR__ . '/../../../app/Support/system/login-security.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');
require_once __DIR__ . '/../../../app/Support/system/db.php';
$conn = hr_db(); // the shared connection (the sign-in helpers take a mysqli)

$id = (string) ($_GET['id'] ?? '');
if (!preg_match('/^[a-f0-9]{32}$/', $id)) {
    echo json_encode(['success' => false, 'message' => 'Missing code ID']);
    exit;
}

$code = app_auth_one($conn, 'SELECT user_id, used, denied_at, consumed_at, quick_login_token,
                                    expires_at > NOW() AS fresh, approved_at > NOW() - INTERVAL 60 SECOND AS recently_approved
                               FROM quick_login_codes WHERE id = ? LIMIT 1', [$id]);

if (!$code || $code['consumed_at'] !== null) {
    echo json_encode(['success' => false, 'approved' => false, 'expired' => true, 'message' => 'Code expired']);
} elseif ($code['denied_at'] !== null) {
    echo json_encode(['success' => true, 'approved' => false, 'denied' => true]);
} elseif ($code['used'] && $code['user_id'] && ($code['fresh'] || $code['recently_approved'])) {
    echo json_encode(['success' => true, 'approved' => true, 'token' => $code['quick_login_token']]);
} elseif (!$code['fresh']) {
    echo json_encode(['success' => false, 'approved' => false, 'expired' => true, 'message' => 'Code expired']);
} else {
    echo json_encode(['success' => true, 'approved' => false]);
}
