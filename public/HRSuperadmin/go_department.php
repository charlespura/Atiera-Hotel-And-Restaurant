<?php
require __DIR__ . "/../../config/database/superadmin.php";
session_start();

/* ===== SESSION TIMEOUT (5 MINUTES) ===== */
$timeout = 300; // 5 minutes

if (isset($_SESSION['LAST_ACTIVITY']) && (time() - $_SESSION['LAST_ACTIVITY']) > $timeout) {
    session_unset();
    session_destroy();
    header("Location: login.php?timeout=1");
    exit;
}
$_SESSION['LAST_ACTIVITY'] = time();

/* ===== AUTH CHECK ===== */
if (!isset($_SESSION['super_admin'])) {
    die("Unauthorized");
}

/* ===== VALIDATE DEPARTMENT ===== */
$department = $_GET['dep'] ?? die("Department missing");

/* ===== FETCH SECRET (ONLY ACTIVE DEPARTMENTS) ===== */
$stmt = $conn->prepare("
    SELECT secret_key 
    FROM department_secrets 
    WHERE department = ? AND is_active = 1 
    ORDER BY id DESC LIMIT 1
");
$stmt->bind_param("s", $department);
$stmt->execute();
$res = $stmt->get_result()->fetch_assoc();

if (!$res) {
    die("Department inactive or secret not found");
}

$secret = $res['secret_key'];

/* ===== AUDIT LOG ===== */
$ip = $_SERVER['REMOTE_ADDR'];

$log = $conn->prepare("
    INSERT INTO audit_logs (admin_email, department, ip_address)
    VALUES (?, ?, ?)
");
$log->bind_param("sss", $_SESSION['super_admin'], $department, $ip);
$log->execute();

/* ===== BUILD SSO PAYLOAD ===== */
$payload = [
    "email" => $_SESSION['super_admin'],
    "role"  => "super_admin",
    "dept"  => $department,
    "exp"   => time() + 300 // token valid for 5 minutes
];

$payloadJson = json_encode($payload, JSON_UNESCAPED_SLASHES);

/* ===== SIGN PAYLOAD ===== */
$signature = hash_hmac("sha256", $payloadJson, $secret);

/* ===== BUILD TOKEN ===== */
$token = base64_encode(json_encode([
    "payload"   => $payloadJson,
    "signature" => $signature
]));

/* ===== REDIRECT URLS ===== */
$urls = [
    "HR1"  => "https://hr1.atierahotelandrestaurant.com/hr1/sso-login.php",
    "HR2"  => "https://hr2.atierahotelandrestaurant.com/hr2_competency/sso-login.php",
    "HR3"  => "https://hr3.atierahotelandrestaurant.com/hr3/sso-login.php",
    "HR4"  => "https://hr4.atierahotelandrestaurant.com/hr4/sso-login.php",
    "FIN1" => "https://financial.atierahotelandrestaurant.com/superadmin/sso-login.php"
];

if (!isset($urls[$department])) {
    die("Invalid department");
}

/* ===== REDIRECT WITH TOKEN ===== */
header("Location: {$urls[$department]}?token=" . urlencode($token));
exit;
