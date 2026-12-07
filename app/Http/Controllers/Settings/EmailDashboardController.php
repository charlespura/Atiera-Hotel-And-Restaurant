<?php

/**
 * Settings > Email dashboard: how email notifications are being delivered (administrators).
 * (public/settings/email_dashboard.php, which signs the user in first.)
 * The queries are in app/Settings/EmailLogService.php; the page is resources/views/settings/email-dashboard.php.
 */

use Atiera\Settings\EmailLogService;

require_once APP_ROOT . '/app/Support/hr.php'; // page shell (hr_head, hr_shell_open)

error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Auth check
require_once APP_ROOT . '/app/Support/rbac.php';
if (!isset($_SESSION['user_id']) || !hr_scope_at_least('user.manage', 'all')) {
    die('Access denied');
}

$emailLog = new EmailLogService();
$stats = $emailLog->stats();
$pendingCount = $emailLog->pendingCount();

require APP_ROOT . '/resources/views/settings/email-dashboard.php';
