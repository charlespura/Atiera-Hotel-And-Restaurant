<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
session_start();
require __DIR__ . '/../../app/Support/main_db_json.php';

date_default_timezone_set('Asia/Manila');

header('Content-Type: application/json');

try {
    $conn = hr3_main_db_connect();
    $conn->query("SET time_zone = '+08:00'");

    // Cleanup expired/used tokens
    $cleanup = $conn->prepare("
        DELETE FROM qr_login_tokens
        WHERE expires_at < NOW() OR used = 1
    ");
    $cleanup->execute();
    $cleanup->close();

    // Random QR token (what gets encoded into the QR)
    $qr_token = bin2hex(random_bytes(16)); // 32 hex chars
    $qr_token_hash = hash('sha256', $qr_token);

    // Token redeemed by the new device (Device B) after approval
    $login_token = bin2hex(random_bytes(16));

    // Record id
    $id = bin2hex(random_bytes(16));

    // Expires in 2 minutes
    $expires_at = date('Y-m-d H:i:s', time() + 120);

    $requester_ip = $_SERVER['REMOTE_ADDR'] ?? null;
    $requester_ua = $_SERVER['HTTP_USER_AGENT'] ?? null;

    $stmt = $conn->prepare("
        INSERT INTO qr_login_tokens
            (id, qr_token_hash, login_token, user_id, used, expires_at, created_at, requester_ip, requester_user_agent)
        VALUES
            (?, ?, ?, NULL, 0, ?, NOW(), ?, ?)
    ");
    $stmt->bind_param("ssssss", $id, $qr_token_hash, $login_token, $expires_at, $requester_ip, $requester_ua);
    $ok = $stmt->execute();
    $stmt->close();

    if (!$ok) {
        echo json_encode(['success' => false, 'message' => 'Database insert failed.']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'id' => $id,
        'expires_at' => $expires_at,
        // Prefix helps the scanner quickly validate the content
        'payload' => 'HR3QRLOGIN:' . $qr_token
    ]);
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
