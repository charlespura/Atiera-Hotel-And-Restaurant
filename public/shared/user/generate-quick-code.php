<?php

/**
 * Quick sign-in, step 1, on the browser that wants to sign in (the sign-in page's "Quick sign in").
 * Makes a 6-character code that works for 2 minutes. Someone already signed in enters it on Approve a sign-in
 * (shared/user/quick-signin.php), sees this browser's details and approves or denies. This browser asks
 * check-code-status.php every few seconds, then opens quick-login-redirect.php once.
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
    // A few open codes per address is plenty; this keeps anyone from filling the table.
    $open = app_auth_one($conn, 'SELECT COUNT(*) AS n FROM quick_login_codes WHERE requester_ip = ? AND expires_at > NOW() AND consumed_at IS NULL', [$ip]);
    if ((int) ($open['n'] ?? 0) >= 5) {
        echo json_encode(['success' => false, 'message' => 'Too many open codes from this network. Wait two minutes and try again.']);
        exit;
    }
    // Expired codes go; approved ones stay until their browser has used them (deleting them broke a waiting sign-in).
    $conn->query('DELETE FROM quick_login_codes WHERE expires_at < NOW() - INTERVAL 10 MINUTE');

    $characters = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // no 0/O or 1/I: easy to read aloud and type
    $code = '';
    for ($i = 0; $i < 6; $i++) {
        $code .= $characters[random_int(0, strlen($characters) - 1)];
    }
    $id = bin2hex(random_bytes(16));
    app_auth_run(
        $conn,
        'INSERT INTO quick_login_codes (id, user_id, code_hash, expires_at, created_at, used, quick_login_token, requester_ip, requester_user_agent)
                         VALUES (?, NULL, ?, NOW() + INTERVAL 120 SECOND, NOW(), 0, ?, ?, ?)',
        [$id, hash('sha256', $code), bin2hex(random_bytes(32)), $ip, app_auth_user_agent()]
    );

    echo json_encode(['success' => true, 'code' => $code, 'id' => $id, 'expires_at' => date('c', time() + 120)]);
} catch (Throwable $error) {
    error_log('Quick sign-in code failed: ' . $error->getMessage());
    echo json_encode(['success' => false, 'message' => 'Quick sign-in is not available right now.']);
}
