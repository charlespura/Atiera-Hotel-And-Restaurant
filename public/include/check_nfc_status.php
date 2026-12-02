<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
session_start();
header('Content-Type: application/json');

require_once __DIR__ . '/../../app/Support/db.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['valid' => false, 'error' => 'Not logged in']);
    exit;
}

$valid = false;

// Check if we have session data
if (isset($_SESSION['nfc_token'], $_SESSION['nfc_verified_at'])) {
    $token = $_SESSION['nfc_token'];
    
    // Check if token is not expired
    if (time() - $_SESSION['nfc_verified_at'] <= 300) {
        
        // Check if token exists and is unused in database
        $row = hr_one("SELECT used FROM nfc_tokens WHERE token = ? AND user_id = ?", [(string) $token, (string) $_SESSION['user_id']]);
        
        // Token is valid if it exists and is unused (used = 0)
        if ($row && $row['used'] == 0) {
            $valid = true;
        }
    } else {
        // Token expired - clear session
        unset($_SESSION['nfc_token'], $_SESSION['nfc_verified_at']);
    }
}

echo json_encode(['valid' => $valid]);
?>