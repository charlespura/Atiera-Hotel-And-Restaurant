<?php

/** Shared guards for native application pages, before handlers or document output. */
require_once __DIR__ . '/paths.php';
require_once APP_ROOT . '/app/Support/system/navigation.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$appLoginUrl = app_navigation_base_path($_SERVER, APP_ROOT) . '/index.php';
if (empty($_SESSION['user_id']) || empty($_SESSION['employee_id'])) {
    header('Location: ' . $appLoginUrl, true, 302);
    exit;
}

// Sign out after the Super Admin's idle timeout (Settings → Session Timeout, app/Support/system/session-timeout.php).
// First, so a timed-out session gets the "signed out after X minutes" notice. The setting is only read from the
// database after more than 5 minutes without activity (app_idle_expired()).
require_once APP_ROOT . '/app/Support/system/session-timeout.php';
if (app_idle_expired()) {
    header('Location: ' . $appLoginUrl . '?timeout=' . app_idle_end_session(), true, 302);
    exit;
}
$_SESSION['last_activity'] = time();
unset($appLoginUrl);

require_once APP_ROOT . '/app/Http/Middleware/ensure-active-user.php';

// Sign-in security (app/Support/system/login-security.php): a session that was signed out from another browser, by
// "Wasn't me" or by a password change ends here; people whose role requires 2FA can only open its setup page
// until it is on. Private pages may not be framed by other websites.
require_once APP_ROOT . '/app/Support/system/login-security.php';
app_auth_security_headers();
if (isset($conn) && $conn instanceof mysqli) {
    try {
        $hr3SessionState = app_auth_check_session($conn, (string) $_SESSION['user_id']);
    } catch (Throwable $sessionError) {
        error_log('Session check failed: ' . $sessionError->getMessage());
        $hr3SessionState = 'ok';
    }
    if (!defined('APP_SESSION_CHECKED')) {
        define('APP_SESSION_CHECKED', true); // hr_enforce_page_access() below need not look again
    }
    if ($hr3SessionState === 'ended') {
        $_SESSION = [];
        session_destroy();
        header('Location: ' . app_navigation_base_path($_SERVER, APP_ROOT) . '/index.php?signedout=1', true, 302);
        exit;
    }
    $hr3Page = app_current_page();
    if ($hr3SessionState === 'password' && !in_array($hr3Page, ['shared/user/change-password.php', 'shared/user/keepalive.php'], true)) {
        // Signed in with a one-time password: only "Change password" works until they set their own.
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            header('Location: ' . app_url('/shared/user/change-password.php?first=1'), true, 302);
        } else {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Set your own password first (Change password).']);
        }
        exit;
    }
    if ($hr3SessionState === '2fa' && !in_array($hr3Page, ['shared/user/security.php', 'shared/user/keepalive.php'], true)) {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            header('Location: ' . app_url('/shared/user/security.php?setup=2fa'), true, 302);
        } else {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Set up two-factor authentication first (Sign-in & security).']);
        }
        exit;
    }
    unset($hr3SessionState, $sessionError, $hr3Page);
}

// Form token (CSRF): every POST from a signed-in session must carry this session's token
// (app/Support/system/csrf-guard.php; public/assets/js/csrf.js adds it in the browser).
require_once APP_ROOT . '/app/Support/system/csrf-guard.php';
app_csrf_guard();

// Roles and permissions (all roles, widest scope per permission). The active-user
// check above leaves the main database connection in $conn.
require_once APP_ROOT . '/app/Support/system/rbac.php';
if (isset($conn) && $conn instanceof mysqli) {
    try {
        hr_refresh_session_access($conn);
    } catch (Throwable $rbacError) {
        // Fail closed: without fresh permissions this request may do nothing (no stale access from an earlier request).
        error_log('RBAC load failed: ' . $rbacError->getMessage());
        $_SESSION['permissions'] = [];
    }
    unset($rbacError);
}

// Audit trail: every change made on this request is recorded (app/Support/system/audit.php).
require_once APP_ROOT . '/app/Support/system/audit.php';
app_audit_watch_request();

// Page-level access for the existing HR3 pages (app/Support/system/page-access.php).
require_once APP_ROOT . '/app/Support/system/page-access.php';
hr_enforce_page_access();

require_once APP_ROOT . '/app/Support/system/page-response.php';
app_start_page_response();
