<?php
/** Shared guards for native application pages, before handlers or document output. */
require_once __DIR__ . '/paths.php';
require_once HR3_ROOT . '/app/Support/navigation.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$appLoginUrl = hr3_navigation_base_path($_SERVER, HR3_ROOT) . '/index.php';
if (empty($_SESSION['user_id']) || empty($_SESSION['employee_id'])) {
    header('Location: ' . $appLoginUrl, true, 302);
    exit;
}

$roles = $_SESSION['roles'] ?? 'Employee';

require_once HR3_ROOT . '/app/Middleware/ensure-active-user.php';

// Sign out after the Super Admin's idle timeout (Settings → Session Timeout, app/Support/session_timeout.php).
// Here, after the database is open, so the setting can be read.
require_once HR3_ROOT . '/app/Support/session_timeout.php';
$hr3IdleMinutes = hr3_idle_minutes(isset($conn) && $conn instanceof mysqli ? $conn : null);
if (isset($_SESSION['last_activity']) && time() - (int) $_SESSION['last_activity'] > $hr3IdleMinutes * 60) {
    require_once HR3_ROOT . '/app/Support/audit.php';
    hr3_audit('auth.session_timeout', [
        'module' => 'auth',
        'description' => 'Signed out automatically after ' . $hr3IdleMinutes . ' minutes without activity',
        'target_user_id' => $_SESSION['user_id'],
    ]);
    session_unset();
    session_destroy();
    header('Location: ' . $appLoginUrl . '?timeout=' . $hr3IdleMinutes, true, 302);
    exit;
}
$_SESSION['last_activity'] = time();
unset($appLoginUrl);

// Sign-in security (app/Support/login_security.php): a session that was signed out from another browser, by
// "Wasn't me" or by a password change ends here; people whose role requires 2FA can only open its setup page
// until it is on. Private pages may not be framed by other websites.
require_once HR3_ROOT . '/app/Support/login_security.php';
hr3_auth_security_headers();
if (isset($conn) && $conn instanceof mysqli) {
    try {
        $hr3SessionState = hr3_auth_check_session($conn, (string) $_SESSION['user_id']);
    } catch (Throwable $sessionError) {
        error_log('Session check failed: ' . $sessionError->getMessage());
        $hr3SessionState = 'ok';
    }
    if (!defined('HR3_SESSION_CHECKED')) {
        define('HR3_SESSION_CHECKED', true); // hr_enforce_page_access() below need not look again
    }
    if ($hr3SessionState === 'ended') {
        $_SESSION = [];
        session_destroy();
        header('Location: ' . hr3_navigation_base_path($_SERVER, HR3_ROOT) . '/index.php?signedout=1', true, 302);
        exit;
    }
    $hr3Script = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: '';
    $hr3Page = str_replace('\\', '/', substr($hr3Script, strlen((string) realpath(HR3_PUBLIC_ROOT)) + 1));
    if ($hr3SessionState === '2fa' && !in_array($hr3Page, ['user/security.php', 'user/keepalive.php'], true)) {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            header('Location: ' . hr3_url('/user/security.php?setup=2fa'), true, 302);
        } else {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Set up two-factor authentication first (Sign-in & security).']);
        }
        exit;
    }
    unset($hr3SessionState, $sessionError, $hr3Script, $hr3Page);
}

// Form token (CSRF): every POST from a signed-in session must carry this session's token
// (app/Support/csrf_guard.php; public/assets/js/csrf.js adds it in the browser).
require_once HR3_ROOT . '/app/Support/csrf_guard.php';
hr3_csrf_guard();

// Roles and permissions (all roles, widest scope per permission). The active-user
// check above leaves the main database connection in $conn.
require_once HR3_ROOT . '/app/Support/rbac.php';
if (isset($conn) && $conn instanceof mysqli) {
    try {
        hr_refresh_session_access($conn);
    } catch (Throwable $rbacError) {
        error_log('RBAC load failed: ' . $rbacError->getMessage());
    }
    unset($rbacError);
}
$roles = $_SESSION['roles'] ?? 'Employee';

// Audit trail: every change made on this request is recorded (app/Support/audit.php).
require_once HR3_ROOT . '/app/Support/audit.php';
hr3_audit_watch_request();

// Page-level access for the existing HR3 pages (app/Support/page_access.php).
require_once HR3_ROOT . '/app/Support/page_access.php';
hr_enforce_page_access();

// The old HR3 pages compare $roles / $_SESSION['roles'] with 'Admin', 'Manager' or 'Employee'.
// Give them the role that this module's permissions mean (hr3_module_role() in rbac.php),
// so Super Admin, HR3 Admin and other roles get the view their permissions allow.
if (!empty($_SESSION['rbac_loaded']) && ($hr3PublicRoot = realpath(HR3_PUBLIC_ROOT))
    && ($hr3Script = realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) && strpos($hr3Script, $hr3PublicRoot . DIRECTORY_SEPARATOR) === 0) {
    $hr3PageModule = hr3_page_module(substr($hr3Script, strlen($hr3PublicRoot) + 1));
    if ($hr3PageModule !== null) {
        $_SESSION['roles'] = hr3_role($hr3PageModule);
    }
}
unset($hr3PublicRoot, $hr3Script, $hr3PageModule);
$roles = $_SESSION['roles'] ?? 'Employee';

require_once HR3_ROOT . '/app/Support/page_response.php';
hr3_start_page_response();
