<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
error_reporting(E_ALL);
ini_set('display_errors', 1);


session_start();
header("Content-Type: application/json");
// Include mobile heartbeat file
require_once __DIR__ . '/../../config/mobile_heartbeat.php';

// Update heartbeat for this mobile API endpoint with PHP filename
updateMobileApiHeartbeat('Mobile Login API', 'success', null, 'mobile_loginApi.php');


require __DIR__ . '/../../lib/google-authenticator/PHPGangsta/GoogleAuthenticator.php';
include __DIR__ . '/../../config/database/main.php';
$mainConn = $conn;

include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;

function loadEnv($path) {
    if (!file_exists($path)) return;
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if (!$line || strpos($line, '#') === 0) continue;
        if (strpos($line, '=') !== false) {
            list($name, $value) = explode('=', $line, 2);
            $value = preg_replace('/^["\'](.*)["\']$/', '$1', trim($value));
            putenv(trim($name) . "=" . $value);
        }
    }
}
loadEnv(__DIR__ . '/../../.env');

$ga = new PHPGangsta_GoogleAuthenticator();
$apiKey = getenv('FIREBASE_API_KEY');

function jsonResponse($status, $message, $data = []) {
    echo json_encode([
        "status" => $status,
        "message" => $message,
        "data" => $data
    ]);
    exit;
}

/**
 * 🔹 Log user login attempts
 */
function logUserLogin($mainConn, $user_id, $login_status) {
    $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
    $stmt = $mainConn->prepare("
        INSERT INTO user_logins (user_id, login_time, ip_address, user_agent, login_status)
        VALUES (?, NOW(), ?, ?, ?)
    ");
    $stmt->bind_param("ssss", $user_id, $ip_address, $user_agent, $login_status);
    $stmt->execute();

    // Audit trail (app/Support/audit.php)
    if ($login_status !== '2FA_REQUIRED') {
        global $username;
        $ok = $login_status === 'SUCCESS';
        $who = $user_id ? hr3_audit_user_lookup((string) $user_id) : null;
        hr3_audit($ok ? 'auth.mobile_login' : ($login_status === 'LOCKED' ? 'auth.mobile_login.locked' : 'auth.mobile_login.failed'), [
            'module' => 'auth',
            'status' => $ok ? 'success' : 'failed',
            'description' => $ok ? 'Signed in on the mobile app'
                : ($login_status === 'LOCKED' ? 'Mobile sign-in blocked (account locked)' : 'Failed mobile sign-in') . ' for "' . mb_substr((string) $username, 0, 64) . '"',
            'target_user_id' => $user_id,
            'details' => ['username' => mb_substr((string) $username, 0, 64), 'result' => $login_status],
            'actor' => ['user_id' => $ok ? $user_id : null, 'type' => 'mobile', 'name' => $who['name'] ?? ((string) $username ?: 'Unknown'), 'role' => null],
        ]);
    }
}

$input = json_decode(file_get_contents("php://input"), true);
$action   = $input['action'] ?? 'login';
$username = trim($input['username'] ?? '');
$password = $input['password'] ?? '';
$code2fa  = trim($input['code_2fa'] ?? '');
$userId   = $input['user_id'] ?? null;

/**
 * ======================
 * STEP 2: VERIFY 2FA
 * ======================
 */
if ($action === "verify_2fa") {
    if (!$userId || !$code2fa) {
        jsonResponse("error", "Missing 2FA code or user ID");
    }

    $stmt = $mainConn->prepare("SELECT two_factor_secret FROM users WHERE user_id = ?");
    $stmt->bind_param("s", $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    if (!$row) {
        logUserLogin($mainConn, $userId, 'FAILED');
        jsonResponse("error", "User not found");
    }

    if ($ga->verifyCode($row['two_factor_secret'], $code2fa, 2)) {

        $stmt = $mainConn->prepare("
            SELECT u.user_id, u.username, r.name AS role_name,
                   e.employee_id, e.first_name, e.last_name
            FROM users u
            LEFT JOIN user_roles ur ON u.user_id = ur.user_id
            LEFT JOIN roles r ON ur.role_id = r.role_id
            LEFT JOIN hr3_employeedbhr3.employees e ON e.user_id = u.user_id
            WHERE u.user_id = ? LIMIT 1
        ");
        $stmt->bind_param("s", $userId);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();

        // ✅ Log success
        logUserLogin($mainConn, $user['user_id'], 'SUCCESS');

        // ✅ Reset failed attempts
        $stmtReset = $mainConn->prepare("UPDATE users SET failed_login_attempts = 0 WHERE user_id=?");
        $stmtReset->bind_param("s", $user['user_id']);
        $stmtReset->execute();

        jsonResponse("success", "Login successful", [
            "user_id" => $user['user_id'],
            "name" => $user['first_name'] . ' ' . $user['last_name'],
            "role" => $user['role_name']
        ]);
    }

    logUserLogin($mainConn, $userId, 'FAILED');
    jsonResponse("error", "Invalid 2FA code");
}

/**
 * ======================
 * STEP 1: LOGIN
 * ======================
 */
if (!$username || !$password) {
    jsonResponse("error", "Username and password required");
}

$stmt = $mainConn->prepare("
    SELECT u.user_id, u.username, u.email, u.password_hash, u.is_active,
           u.failed_login_attempts, u.is_verified,
           r.name AS role_name,
           e.employee_id, e.first_name, e.last_name
    FROM users u
    LEFT JOIN user_roles ur ON u.user_id = ur.user_id
    LEFT JOIN roles r ON ur.role_id = r.role_id
    LEFT JOIN hr3_employeedbhr3.employees e ON e.user_id = u.user_id
    WHERE (u.username = ? OR u.email = ?) AND r.name IS NOT NULL
    LIMIT 1
");
$stmt->bind_param("ss", $username, $username);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user) {
    logUserLogin($mainConn, null, 'FAILED');
    jsonResponse("error", "Invalid credentials");
}

if ($user['failed_login_attempts'] >= 5) {
    logUserLogin($mainConn, $user['user_id'], 'LOCKED');
    jsonResponse("locked", "Account locked. Try again later.");
}

if (!$user['is_active']) {
    logUserLogin($mainConn, $user['user_id'], 'FAILED');
    jsonResponse("error", "Account inactive");
}

$passwordVerified = password_verify($password, $user['password_hash']);

if (!$passwordVerified && $apiKey) {
    $payload = json_encode([
        "email" => $user['email'],
        "password" => $password,
        "returnSecureToken" => true
    ]);

    $ch = curl_init("https://identitytoolkit.googleapis.com/v1/accounts:signInWithPassword?key=$apiKey");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ["Content-Type: application/json"],
        CURLOPT_POSTFIELDS => $payload
    ]);
    $firebaseLogin = json_decode(curl_exec($ch), true);
    curl_close($ch);

    if (isset($firebaseLogin['idToken'])) {
        $newHash = password_hash($password, PASSWORD_BCRYPT);
        $upd = $mainConn->prepare("UPDATE users SET password_hash=? WHERE email=?");
        $upd->bind_param("ss", $newHash, $user['email']);
        $upd->execute();
        $passwordVerified = true;
    }
}

if (!$passwordVerified) {
    $stmtInc = $mainConn->prepare("UPDATE users SET failed_login_attempts = failed_login_attempts + 1 WHERE user_id=?");
    $stmtInc->bind_param("s", $user['user_id']);
    $stmtInc->execute();

    logUserLogin($mainConn, $user['user_id'], 'FAILED');
    jsonResponse("error", "Invalid credentials");
}

/**
 * 🔐 2FA CHECK
 */
$stmt2FA = $mainConn->prepare("SELECT two_factor_enabled FROM users WHERE user_id=?");
$stmt2FA->bind_param("s", $user['user_id']);
$stmt2FA->execute();
$twoFA = $stmt2FA->get_result()->fetch_assoc();

if ($twoFA['two_factor_enabled']) {
    // Temporarily log 2FA required as pending
    logUserLogin($mainConn, $user['user_id'], '2FA_REQUIRED');
    jsonResponse("2fa_required", "Enter 2FA code", [
        "user_id" => $user['user_id']
    ]);
}

// ✅ Successful login
logUserLogin($mainConn, $user['user_id'], 'SUCCESS');

// ✅ Reset failed attempts
$stmtReset = $mainConn->prepare("UPDATE users SET failed_login_attempts = 0 WHERE user_id=?");
$stmtReset->bind_param("s", $user['user_id']);
$stmtReset->execute();

jsonResponse("success", "Login successful", [
    "user_id" => $user['user_id'],
    "name" => $user['first_name'] . ' ' . $user['last_name'],
    "role" => $user['role_name']
]);
?>
