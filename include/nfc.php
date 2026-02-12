<?php
session_start();
include __DIR__ . '/../dbconnection/mainDb.php';

// Must be logged in first
if (!isset($_SESSION['user_id'])) {
    header("Location: /index.php");
    exit;
}

// Generate one-time token per tap
$token = bin2hex(random_bytes(16));

$stmt = $conn->prepare("INSERT INTO nfc_tokens (token, user_id, used) VALUES (?, ?, 0)");
$stmt->bind_param("ss", $token, $_SESSION['user_id']);
$stmt->execute();

// Store session flags
$_SESSION['nfc_token'] = $token;
$_SESSION['nfc_verified_at'] = time();

// Redirect
header("Location: /public_html/claims/viewAssignClaim.php?token=$token");
exit;
