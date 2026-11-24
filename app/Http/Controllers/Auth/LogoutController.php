<?php
require_once dirname(__DIR__, 4) . '/bootstrap/paths.php';

error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
include HR3_ROOT . '/config/database/main.php';
require_once HR3_ROOT . '/app/Support/audit.php';

// Audit trail: written while the session still says who is signing out.
if (!empty($_SESSION['user_id'])) {
    hr3_audit('auth.logout', [
        'module' => 'auth',
        'description' => 'Signed out' . (isset($_GET['timeout']) ? ' (session timed out)' : ''),
        'target_user_id' => $_SESSION['user_id'],
    ]);
}

// 🔹 Log logout by updating the latest successful login for this user
if (isset($_SESSION['user_id'])) {
    $user_id = $_SESSION['user_id'];

    // Update the most recent login record where logout_time is NULL
    $stmt = $conn->prepare("
        UPDATE user_logins 
        SET logout_time = NOW() 
        WHERE user_id = ? AND login_status = 'SUCCESS' AND logout_time IS NULL
        ORDER BY login_time DESC
        LIMIT 1
    ");
    $stmt->bind_param("s", $user_id);
    $stmt->execute();
}

// 🔹 Remove Remember Me token from DB and cookie if it exists
if (isset($_COOKIE['remember_me'])) {
    $token = $_COOKIE['remember_me'];

    // Remove token from database
    $stmt = $conn->prepare("UPDATE users SET remember_token = NULL WHERE remember_token = ?");
    $stmt->bind_param("s", $token);
    $stmt->execute();

    // Delete the cookie
    setcookie('remember_me', '', time() - 3600, "/", "", true, true);
}

// Unset all session variables
$_SESSION = [];

// Destroy the session
session_destroy();

// Optional: clear the session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// Redirect to login page after logout
header("Location: index.php");
exit;
?>
