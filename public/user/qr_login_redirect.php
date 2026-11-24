<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
session_start();
date_default_timezone_set('Asia/Manila');

require __DIR__ . '/../../app/Support/main_db_json.php';
try {
    $mainConn = hr3_main_db_connect();
} catch (Throwable $e) {
    die("❌ Main database connection failed: " . $e->getMessage());
}

include __DIR__ . '/../../config/database/employee.php';
if (!$conn) {
    die("❌ Employee database connection failed.");
}
$empConn = $conn;

require __DIR__ . '/../../app/Support/auth_helpers.php';

$token = $_GET['token'] ?? null;
if (!$token) {
    die("❌ Invalid token.");
}

// Fetch token info
$stmt = $mainConn->prepare("
    SELECT user_id, used, expires_at
    FROM qr_login_tokens
    WHERE login_token = ?
    LIMIT 1
");
$stmt->bind_param("s", $token);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row || empty($row['user_id']) || (int)$row['used'] !== 1) {
    die("❌ Token not approved.");
}

if (strtotime($row['expires_at']) < time()) {
    die("❌ Token expired.");
}

// Fetch user info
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
$stmtUser->bind_param("s", $row['user_id']);
$stmtUser->execute();
$user = $stmtUser->get_result()->fetch_assoc();
$stmtUser->close();

if (!$user) {
    die("❌ User not found.");
}

// Finalize login (no extra consent/remember handling here)
finalizeLogin($user, $mainConn, false, false);
