<?php

/**
 * QR sign-in, step 3: the waiting browser asks whether its QR was approved (generate-qr-login.php).
 * Only that browser knows the ID. The sign-in token is handed out after approval, at most 60 seconds later,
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
    echo json_encode(['success' => false, 'message' => 'Missing id']);
    exit;
}

$row = app_auth_one($conn, 'SELECT user_id, used, denied_at, consumed_at, login_token,
                                   expires_at > NOW() AS fresh, approved_at > NOW() - INTERVAL 60 SECOND AS recently_approved
                              FROM qr_login_tokens WHERE id = ? LIMIT 1', [$id]);

if (!$row || $row['consumed_at'] !== null) {
    echo json_encode(['success' => true, 'approved' => false, 'expired' => true]);
} elseif ($row['denied_at'] !== null) {
    echo json_encode(['success' => true, 'approved' => false, 'denied' => true]);
} elseif ((int) $row['used'] === 1 && !empty($row['user_id']) && ($row['fresh'] || $row['recently_approved'])) {
    echo json_encode(['success' => true, 'approved' => true, 'token' => $row['login_token']]);
} elseif (!$row['fresh']) {
    echo json_encode(['success' => true, 'approved' => false, 'expired' => true]);
} else {
    echo json_encode(['success' => true, 'approved' => false]);
}
