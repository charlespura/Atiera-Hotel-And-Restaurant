<?php
/**
 * Daily notification reminders (docs/hr3-notifications.md, "Onboarding").
 * Now: onboarding tasks that are due tomorrow, due today or overdue, sent to the people who do each area's work.
 * Safe to run more than once a day: each person gets at most one reminder per area and department a day.
 *
 * Run every morning from cron, e.g. 7:00 AM:
 *   php tools/cron/notification_reminders.php            (live server database settings)
 *   php tools/cron/notification_reminders.php --local    (XAMPP localhost settings)
 *   add --date=2026-12-01 to run it as if it were that day (for testing)
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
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

require_once dirname(__DIR__, 2) . '/app/Support/onboarding_notifications.php';

$reminded = hr_send_onboarding_reminders($today);
echo '[' . date('Y-m-d H:i:s') . "] Onboarding reminders sent to $reminded people.\n";
