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
    session_unset();
    session_destroy();
    header('Location: ' . $appLoginUrl . '?timeout=1', true, 302);
    exit;
}
$_SESSION['last_activity'] = time();
unset($appLoginUrl);
$roles = $_SESSION['roles'] ?? 'Employee';

require_once HR3_ROOT . '/app/Middleware/ensure-active-user.php';

require_once HR3_ROOT . '/app/Support/page_response.php';
hr3_start_page_response();
