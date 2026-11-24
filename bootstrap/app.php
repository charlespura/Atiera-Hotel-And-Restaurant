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

if (isset($_SESSION['last_activity']) && time() - (int) $_SESSION['last_activity'] > 900) {
    require_once HR3_ROOT . '/app/Support/audit.php';
    hr3_audit('auth.session_timeout', [
        'module' => 'auth',
        'description' => 'Signed out automatically after 15 minutes without activity',
        'target_user_id' => $_SESSION['user_id'],
    ]);
    session_unset();
    session_destroy();
    header('Location: ' . $appLoginUrl . '?timeout=1', true, 302);
    exit;
}
$_SESSION['last_activity'] = time();
unset($appLoginUrl);
$roles = $_SESSION['roles'] ?? 'Employee';

require_once HR3_ROOT . '/app/Middleware/ensure-active-user.php';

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
