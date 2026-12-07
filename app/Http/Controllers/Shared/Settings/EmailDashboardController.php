<?php

/**
 * Settings > Email dashboard: how email notifications are being delivered (administrators).
 * (/shared/settings/email-dashboard.php through public/router.php, which signs the user in first.)
 * The queries are in app/Shared/Settings/EmailLogService.php; the page is resources/views/shared/settings/email-dashboard.php.
 */

use Atiera\Shared\Settings\EmailLogService;

require_once APP_ROOT . '/app/Support/system/hr.php'; // page shell (hr_head, hr_shell_open)

error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Auth check
require_once APP_ROOT . '/app/Support/system/rbac.php';
if (!isset($_SESSION['user_id']) || !hr_scope_at_least('user.manage', 'all')) {
    die('Access denied');
}

$emailLog = new EmailLogService();
$stats = $emailLog->stats();
$pendingCount = $emailLog->pendingCount();

require APP_ROOT . '/resources/views/shared/settings/email-dashboard.php';
