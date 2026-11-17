<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * =====================================================
 * HR3 CONFIG DB (SSO SECRET ONLY)
 * =====================================================
 */
require __DIR__ . '/config.php'; // ✅ FIXED PATH
$hr3Conn = $conn;                // ✅ PRESERVE HR3 DB CONNECTION

/**
 * =====================================================
 * MAIN AUTH DB (users, roles, logins)
 * =====================================================
 */
include __DIR__ . '/../../database/main.php';
$mainConn = $conn;

/**
 * =====================================================
 * EMPLOYEE DB
 * =====================================================
 */
include __DIR__ . '/../../database/employee.php';
$empConn = $conn;

/**
 * =====================================================
 * TOKEN VALIDATION
 * =====================================================
 */
if (!isset($_GET['token'])) {
    die("Token missing");
}

$decoded = base64_decode($_GET['token'], true);
if (!$decoded) {
    die("Invalid token");
}

$data = json_decode($decoded, true);
if (!$data || !isset($data['payload'], $data['signature'])) {
    die("Invalid token structure");
}

$signature = $data['signature'];

/**
 * Normalize payload
 */
if (is_array($data['payload'])) {
    $payload     = $data['payload'];
    $payloadJson = json_encode($payload, JSON_UNESCAPED_SLASHES);
} elseif (is_string($data['payload'])) {
    $payloadJson = $data['payload'];
    $payload     = json_decode($payloadJson, true);
} else {
    die("Invalid payload format");
}

if (!$payload) {
    die("Invalid payload");
}

/**
 * =====================================================
 * FETCH HR3 SECRET (CORRECT DB)
 * =====================================================
 */
$sql = "
    SELECT secret_key
    FROM department_secrets
    WHERE department = ?
      AND is_active = 1
    ORDER BY id DESC
    LIMIT 1
";

$stmt = $hr3Conn->prepare($sql);
if (!$stmt) {
    die("HR3 prepare failed: " . $hr3Conn->error);
}

$dept = 'HR3';
$stmt->bind_param("s", $dept);
$stmt->execute();

$res = $stmt->get_result()->fetch_assoc();
if (!$res) {
    die("Secret not found");
}

$secret = $res['secret_key'];

/**
 * =====================================================
 * VERIFY TOKEN
 * =====================================================
 */
$check = hash_hmac("sha256", $payloadJson, $secret);
if (!hash_equals($check, $signature)) {
    die("Invalid or tampered token");
}

if ($payload['exp'] < time()) {
    die("Token expired");
}

if ($payload['dept'] !== 'HR3') {
    die("Invalid department access");
}

/**
 * =====================================================
 * IDENTITY FROM THE SIGNED TOKEN ONLY
 * =====================================================
 * The email comes from the verified, signed payload. It must never be replaced
 * with a fixed account, or every SSO token would log in as that account.
 */
if (empty($payload['email']) || !is_string($payload['email']) || !filter_var($payload['email'], FILTER_VALIDATE_EMAIL)) {
    die("Invalid token payload");
}

/**
 * =====================================================
 * CREATE NORMAL HR3 SESSION (MATCHES index.php)
 * =====================================================
 */
session_regenerate_id(true);

/**
 * Fetch user from MAIN AUTH DB
 */
$stmt = $mainConn->prepare("
    SELECT u.user_id, u.username, r.name AS role_name,
           e.employee_id, e.first_name, e.last_name
    FROM users u
    LEFT JOIN user_roles ur ON u.user_id = ur.user_id
    LEFT JOIN roles r ON ur.role_id = r.role_id
    LEFT JOIN hr3_employeedbhr3.employees e ON e.user_id = u.user_id
    WHERE u.email = ? AND u.is_active = 1
    LIMIT 1
");

if (!$stmt) {
    error_log("HR3 SSO user lookup prepare failed: " . $mainConn->error);
    die("SSO login is temporarily unavailable.");
}

$stmt->bind_param("s", $payload['email']);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

// Do not reveal which emails exist or how the lookup works.
if (!$user) {
    die("No active HR3 account is linked to this SSO login.");
}

/**
 * SAME SESSION VARIABLES AS NORMAL LOGIN
 */
$_SESSION['user_id']     = $user['user_id'];
$_SESSION['username']    = $user['username'];
$_SESSION['roles']       = $user['role_name'] ?? 'Employee';
$_SESSION['employee_id'] = $user['employee_id'];
$_SESSION['user_name']   = trim($user['first_name'] . ' ' . $user['last_name']);

/**
 * REDIRECT
 */
header("Location: ../timesheet/dashboard.php");
exit;
