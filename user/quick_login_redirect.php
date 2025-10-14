<?php
session_start();
include __DIR__ . '/../dbconnection/mainDb.php';
require __DIR__ . '/../helpers/auth_helpers.php';  // ✅ load shared finalizeLogin

date_default_timezone_set('Asia/Manila');

$token = $_GET['token'] ?? null;
if (!$token) {
    die("❌ Invalid token.");
}

$stmt = $conn->prepare("
    SELECT user_id 
    FROM quick_login_codes 
    WHERE quick_login_token = ? AND used = 1 
    LIMIT 1
");
$stmt->bind_param("s", $token);
$stmt->execute();
$code = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$code) {
    die("❌ Token invalid or not yet approved.");
}

$stmtUser = $conn->prepare("
    SELECT u.user_id, u.username, r.name AS role_name,
           e.employee_id, e.first_name, e.last_name
    FROM users u
    LEFT JOIN user_roles ur ON u.user_id = ur.user_id
    LEFT JOIN roles r ON ur.role_id = r.role_id
    LEFT JOIN hr3_employeedbhr3.employees e ON e.user_id = u.user_id
    WHERE u.user_id = ? 
    LIMIT 1
");
$stmtUser->bind_param("s", $code['user_id']);
$stmtUser->execute();
$user = $stmtUser->get_result()->fetch_assoc();
$stmtUser->close();

if (!$user) {
    die("❌ User not found.");
}

// ✅ Use the same finalizeLogin as normal login
finalizeLogin($user, $conn, false, false);
