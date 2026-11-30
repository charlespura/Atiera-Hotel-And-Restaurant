<?php
require_once dirname(__DIR__, 4) . '/bootstrap/paths.php';

/***************************************************
 * Secure 404 Page
 * - Shows only if triggered by Apache (REDIRECT_STATUS=404)
 * - Requires active session/login
 * - Includes inactivity timeout
 ***************************************************/

// --- START SESSION ---
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- SECURITY 1: Only show if Apache sent a real 404 ---
if (!isset($_SERVER['REDIRECT_STATUS']) || $_SERVER['REDIRECT_STATUS'] != 404) {
    // Direct access? Redirect to homepage
    header("Location: /");
    exit;
}

// --- SECURITY 2: Must be logged in ---
if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php"); // login page
    exit;
}

// --- SECURITY 3: Inactivity timeout ---
require_once HR3_ROOT . '/app/Support/session_timeout.php';
$timeout = hr3_idle_minutes() * 60; // Settings → Session Timeout
if (isset($_SESSION['last_activity']) &&
    (time() - $_SESSION['last_activity']) > $timeout) {
    session_unset();
    session_destroy();
    header("Location: ../index.php?timeout=1");
    exit;
}
$_SESSION['last_activity'] = time(); // update activity

// --- Optional: user details ---
require_once HR3_ROOT . '/app/Support/rbac.php';
$roles          = hr3_role('hr3'); // role from permissions (rbac.php)
$loggedInUserId = $_SESSION['employee_id'] ?? null;
$loggedInUserName = $_SESSION['user_name'] ?? 'Guest';

// Optional: redirect if employee_id is missing
if (!$loggedInUserId) {
    header("Location: ../index.php");
    exit;
}

// --- Send correct 404 header ---
http_response_code(404);
?>
<?php
require HR3_ROOT . '/resources/views/errors/404.php';
