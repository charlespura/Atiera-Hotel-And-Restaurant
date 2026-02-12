<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['valid' => false, 'error' => 'Not logged in']);
    exit;
}

$valid = false;

// Check if we have both session token and it's not expired
if (isset($_SESSION['nfc_token'], $_SESSION['nfc_verified_at'])) {
    // Check if token is still valid (not expired)
    if (time() - $_SESSION['nfc_verified_at'] <= 300) {
        $valid = true;
    }
}

echo json_encode(['valid' => $valid]);
?>