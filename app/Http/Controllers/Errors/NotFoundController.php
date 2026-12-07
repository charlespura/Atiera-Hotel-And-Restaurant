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
require_once APP_ROOT . '/app/Support/system/session-timeout.php';
if (app_idle_expired()) { // Settings → Session Timeout; the audit entry is written as on every page
    header('Location: ../index.php?timeout=' . app_idle_end_session());
    exit;
}
$_SESSION['last_activity'] = time(); // update activity

// --- Optional: user details ---
require_once APP_ROOT . '/app/Support/system/rbac.php';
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
require APP_ROOT . '/resources/views/errors/404.php';
