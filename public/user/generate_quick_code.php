<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
session_start();
include __DIR__ . '/../../config/database/main.php';

// Manila timezone
date_default_timezone_set('Asia/Manila');
$conn->query("SET time_zone = '+08:00'");

// Force JSON response
header('Content-Type: application/json');

// Device B may not be logged in; user_id NULL initially
$user_id = null;

try {
    /**
     * 🧹 Cleanup expired or used quick login codes
     */
    $cleanup = $conn->prepare("
        DELETE FROM quick_login_codes 
        WHERE expires_at < NOW() OR used = 1
    ");
    $cleanup->execute();
    $cleanup->close();

    /**
     * 🔑 Generate 6-character alphanumeric code (A-Z, 0-9)
     */
    $characters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $code = '';
    for ($i = 0; $i < 6; $i++) {
        $code .= $characters[random_int(0, strlen($characters) - 1)];
    }
    $code_hash = hash('sha256', $code);

    // Expires in 2 minutes
    $expires_at = date('Y-m-d H:i:s', time() + 120);

    // Generate a UUID for the code ID
    $id = bin2hex(random_bytes(16)); // 32-character unique string

    // Generate a unique quick_login_token
    $token = bin2hex(random_bytes(16));

    // Insert into database
    $stmt = $conn->prepare("
        INSERT INTO quick_login_codes (id, user_id, code_hash, expires_at, created_at, used, quick_login_token)
        VALUES (?, ?, ?, ?, NOW(), 0, ?)
    ");
    $stmt->bind_param("sssss", $id, $user_id, $code_hash, $expires_at, $token);

    if ($stmt->execute()) {
        echo json_encode([
            'success' => true,
            'code' => $code,       // Show raw code to Device A (for sharing)
            'id' => $id,
            'token' => $token,
            'expires_at' => $expires_at
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database insert failed.']);
    }

    $stmt->close();
    $conn->close();
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
