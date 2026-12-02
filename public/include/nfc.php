<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
require_once __DIR__ . '/../../app/Support/navigation.php';

session_start();
include __DIR__ . '/../../config/database/connection.php';

// Must be logged in first
if (!isset($_SESSION['user_id'])) {
    header("Location: /index.php");
    exit;
}

// Clear any existing NFC session
unset($_SESSION['nfc_token'], $_SESSION['nfc_verified_at']);

// Generate one-time token per tap
$token = bin2hex(random_bytes(16));

$stmt = $conn->prepare("INSERT INTO nfc_tokens (token, user_id, used) VALUES (?, ?, 0)");
$stmt->bind_param("ss", $token, $_SESSION['user_id']);
$stmt->execute();

// Store session flags
$_SESSION['nfc_token'] = $token;
$_SESSION['nfc_verified_at'] = time();

// Store the intended destination if it exists
$redirect_url = hr3_url('/claims/viewAssignClaim.php?token=') . $token;

// If there's a specific claim to view, you can pass it like this:
// $redirect_url = "/AtieraHotelAndRestaurant/claims/viewAssignClaim.php?token=" . $token . "&claim_id=" . $_GET['claim_id'] ?? '';

// Redirect
header("Location: " . $redirect_url);
exit;
?>