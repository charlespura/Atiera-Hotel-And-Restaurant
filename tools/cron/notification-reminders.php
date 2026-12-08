<?php

/**
 * Daily notification job (docs/hr3-notifications.md, "Onboarding" and "Cleanup").
 *   - Reminders: onboarding tasks that are due tomorrow, due today or overdue, sent to the people who do each
 *     area's work. Safe to run more than once a day: each person gets at most one reminder per area and department a day.
 *   - Cleanup: read notifications older than 180 days and unread ones older than 1 year are deleted, with their logs.
 *     ATIERAbot answers shared for review are deleted 90 days after they were shared (app/Services/Chatbot/ChatbotReview.php).
 *
 * Run every morning from cron, e.g. 7:00 AM:
 *   php tools/cron/notification-reminders.php            (live server database settings)
 *   php tools/cron/notification-reminders.php --local    (XAMPP localhost settings)
 *   add --date=2026-12-01 to run it as if it were that day (for testing)
 */
if (PHP_SAPI !== 'cli' && !defined('APP_CRON_WEB_RUN')) {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__, 2) . '/app/Support/system/cron-status.php';
cron_status_begin('notification_reminders'); // last run and result for Settings → Monitoring & maintenance
$args = array_slice($argv, 1);
if (in_array('--local', $args, true)) {
    // The database config chooses local settings from the host name.
    $_SERVER['HTTP_HOST'] = $_SERVER['SERVER_NAME'] = 'localhost';
}
$today = null;
foreach ($args as $arg) {
    if (preg_match('/^--date=(\d{4}-\d{2}-\d{2})$/', $arg, $match)) {
        $today = $match[1];
    }
}

require_once dirname(__DIR__, 2) . '/app/Hr1/Onboarding/onboarding-notifications.php';
require_once dirname(__DIR__, 2) . '/app/Shared/Notifications/notification-cleanup.php';

$reminded = hr_send_onboarding_reminders($today);
echo '[' . date('Y-m-d H:i:s') . "] Onboarding reminders sent to $reminded people.\n";

if ($today !== null) {
    // A test run "as if it were" another day must never delete real notifications.
    echo '[' . date('Y-m-d H:i:s') . "] Cleanup skipped (--date is for testing reminders).\n";
} else {
    require_once dirname(__DIR__, 2) . '/app/Support/system/db.php';
    $cleaned = app_notification_cleanup(hr_db());
    echo '[' . date('Y-m-d H:i:s') . "] Cleanup: {$cleaned['read']} read and {$cleaned['unread']} unread old notifications deleted, {$cleaned['logs']} log rows.\n";
    require_once dirname(__DIR__, 2) . '/app/Services/Chatbot/ChatbotReview.php';
    $reviews = new ChatbotReviewStore();
    if ($reviews->ready()) {
        echo '[' . date('Y-m-d H:i:s') . '] Cleanup: ' . $reviews->purge() . " ATIERAbot answers shared for review were past 90 days and deleted.\n";
    }
}
