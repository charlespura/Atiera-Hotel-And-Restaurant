<?php
require "config.php";
session_start();

if (!isset($_GET['token'])) die("Token missing");

// decode token
$decoded = base64_decode($_GET['token']);
if (!$decoded) die("Invalid token");

$data = json_decode($decoded, true);
if (!$data || !isset($data['payload'], $data['signature'])) {
    die("Invalid token structure");
}

$payloadJson = $data['payload'];
$signature   = $data['signature'];

$payload = json_decode($payloadJson, true);
if (!$payload) die("Invalid payload");

// fetch HR1 secret
$stmt = $conn->prepare("
    SELECT secret_key 
    FROM department_secrets 
    WHERE department='HR1' AND is_active=1 
    ORDER BY id DESC LIMIT 1
");
$stmt->execute();
$res = $stmt->get_result()->fetch_assoc();

if (!$res) die("Secret not found");

$secret = $res['secret_key'];

// verify signature (CRITICAL)
$check = hash_hmac("sha256", $payloadJson, $secret);
if (!hash_equals($check, $signature)) {
    die("Invalid or tampered token");
}

// expiry check
if ($payload['exp'] < time()) {
    die("Token expired");
}

// optional department validation
if ($payload['dept'] !== 'HR1') {
    die("Invalid department access");
}

// auto login
$_SESSION['hr_user'] = [
    "email" => $payload['email'],
    "role"  => $payload['role']
];

header("Location: ../timesheet/dashboard.php");
exit;
