<?php

/**
 * QR sign-in, step 1, on the browser that wants to sign in (the sign-in page's "QR sign in").
 * The QR holds a random token that works for 2 minutes. A signed-in phone scans it on Approve a sign-in
 * (shared/user/quick-signin.php), sees this browser's details and approves or denies. This browser asks
 * check-qr-login-status.php every few seconds, then opens qr-login-redirect.php once.
 * Only the SHA-256 of the QR token is stored.
 */
require_once __DIR__ . '/../../../app/Support/system/audit-request.php'; // audit trail
require_once __DIR__ . '/../../../app/Support/system/login-security.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Use the sign-in page.']);
    exit;
}

require_once __DIR__ . '/../../../app/Support/system/db.php';
$conn = hr_db(); // the shared connection (the sign-in helpers take a mysqli)

try {
    $ip = app_auth_ip();
    if ($seconds = app_auth_ip_locked($conn, $ip)) {
        echo json_encode(['success' => false, 'message' => 'Too many failed sign-ins from this network. Try again in ' . app_auth_minutes($seconds) . '.']);
        exit;
    }
    $open = app_auth_one($conn, 'SELECT COUNT(*) AS n FROM qr_login_tokens WHERE requester_ip = ? AND expires_at > NOW() AND consumed_at IS NULL', [$ip]);
    if ((int) ($open['n'] ?? 0) >= 5) {
        echo json_encode(['success' => false, 'message' => 'Too many open QR codes from this network. Wait two minutes and try again.']);
        exit;
    }
    // Expired tokens go; approved ones stay until their browser has used them.
    $conn->query('DELETE FROM qr_login_tokens WHERE expires_at < NOW() - INTERVAL 10 MINUTE');

    $qrToken = bin2hex(random_bytes(16));
    $id = bin2hex(random_bytes(16));
    app_auth_run(
        $conn,
        'INSERT INTO qr_login_tokens (id, qr_token_hash, login_token, user_id, used, expires_at, created_at, requester_ip, requester_user_agent)
                         VALUES (?, ?, ?, NULL, 0, NOW() + INTERVAL 120 SECOND, NOW(), ?, ?)',
        [$id, hash('sha256', $qrToken), bin2hex(random_bytes(32)), $ip, app_auth_user_agent()]
    );

    echo json_encode(['success' => true, 'id' => $id, 'expires_at' => date('c', time() + 120), 'payload' => 'HR3QRLOGIN:' . $qrToken]);
} catch (Throwable $error) {
    error_log('QR sign-in token failed: ' . $error->getMessage());
    echo json_encode(['success' => false, 'message' => 'QR sign-in is not available right now.']);
}
