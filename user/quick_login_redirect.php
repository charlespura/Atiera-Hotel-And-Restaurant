<?php
session_start();
date_default_timezone_set('Asia/Manila');

// ✅ Include main DB connection
include __DIR__ . '/../dbconnection/mainDb.php';
if (!$conn) {
    die("❌ Main database connection failed.");
}
$mainConn = $conn;

// ✅ Include employee DB connection
include __DIR__ . '/../dbconnection/dbEmployee.php';
if (!$conn) {
    die("❌ Employee database connection failed.");
}
$empConn = $conn;

// ✅ Include auth helper (finalizeLogin)
require __DIR__ . '/../helpers/auth_helpers.php';

// Get token from query string
$token = $_GET['token'] ?? null;
if (!$token) {
    die("❌ Invalid token.");
}

// Check if the token exists
$stmt = $mainConn->prepare("
    SELECT user_id, used
    FROM quick_login_codes 
    WHERE quick_login_token = ? 
    LIMIT 1
");
$stmt->bind_param("s", $token);
$stmt->execute();
$code = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Validate token
if (!$code) {
    die("❌ Token not found.");
}

if ($code['used']) {
    die("❌ Token already used.");
}

if (empty($code['user_id'])) {
    die("❌ Token not associated with any user.");
}

// Fetch user info (including role and employee info)
$stmtUser = $mainConn->prepare("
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

// ✅ Mark the quick login token as used
$stmtUpdate = $mainConn->prepare("
    UPDATE quick_login_codes 
    SET used = 1
    WHERE quick_login_token = ?
");
$stmtUpdate->bind_param("s", $token);
$stmtUpdate->execute();
$stmtUpdate->close();

// ✅ Finalize login
finalizeLogin($user, $mainConn, false, false);
