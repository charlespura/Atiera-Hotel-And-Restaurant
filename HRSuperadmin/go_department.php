<?php
require "config.php";
session_start();

if (!isset($_SESSION['super_admin'])) {
    die("Unauthorized");
}

$department = $_GET['dep'] ?? die("Department missing");

// fetch secret for selected department
$stmt = $conn->prepare("
    SELECT secret_key 
    FROM department_secrets 
    WHERE department=? AND is_active=1 
    ORDER BY id DESC LIMIT 1
");
$stmt->bind_param("s", $department);
$stmt->execute();
$res = $stmt->get_result()->fetch_assoc();

if (!$res) die("Secret not found");

$secret = $res['secret_key'];

// payload
$payload = [
    "email" => $_SESSION['super_admin'],
    "role"  => "super_admin",
    "dept"  => $department,
    "exp"   => time() + 300
];

// IMPORTANT: encode once
$payloadJson = json_encode($payload, JSON_UNESCAPED_SLASHES);

// sign exact string
$signature = hash_hmac("sha256", $payloadJson, $secret);

// build token
$token = base64_encode(json_encode([
    "payload"   => $payloadJson,
    "signature" => $signature
]));

// redirect based on department
$urls = [
    "HR1" => "https://hr1.atierahotelandrestaurant.com/hr1/sso-login.php",
    "HR2" => "https://hr2.atierahotelandrestaurant.com/hr2_competency/sso-login.php",
    "HR3" => "https://hr3.atierahotelandrestaurant.com/hr3/sso-login.php",
    "HR4" => "https://hr4.atierahotelandrestaurant.com/hr4/sso-login.php",
    "FIN1" => "https://financial.atierahotelandrestaurant.com/superadmin/sso-login.php?token=eyJwYXlsb2FkIjp7ImVtYWlsIjoiY2F0YWxhbi5qZXJlY2tvcGF1bEBnbWFpbC5jb20iLCJkZXB0IjoiRklOMSIsInJvbGUiOiJzdXBlcl9hZG1pbiIsImV4cCI6MTc2ODk5MjQwM30sInNpZ25hdHVyZSI6IjYxMzA0ZGJiZTM3YmU4ZGI0Zjg2ZWMwNWJjYjMwOTY3YzExMThhZTZkZDM5YjA3NWY0OGZiZGNmMzlhNDliMDMifQ"
];

if (!isset($urls[$department])) die("Invalid department");

header("Location: {$urls[$department]}?token=" . urlencode($token));
exit;
