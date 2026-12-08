<?php

/**
 * Nightly HR3 attendance check (docs/hr3-processes.md, "Attendance exceptions"):
 *   1. absences: scheduled shifts that ended with no clock-in (hr3_detect_absences())
 *   2. timesheets from attendance that are not made yet (hr3_timesheet_sync())
 *   3. attendance exceptions compared with the schedule, and the cut-off patterns (hr3_exceptions_scan());
 *      exceptions whose cause is gone close themselves. Fresh ones notify the employee and the approvers.
 * Dates in a closed cut-off or approved payroll are skipped.
 *
 * Run once a night, after midnight (database settings from .env, as for every page):
 *   php tools/cron/attendance-exceptions.php                 the last 3 days and the current cut-off's patterns
 *   php tools/cron/attendance-exceptions.php 2026-12-01 2026-12-15
 */
if (PHP_SAPI !== 'cli' && !defined('APP_CRON_WEB_RUN')) {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__, 2) . '/app/Support/system/cron-status.php';
cron_status_begin('attendance_exceptions'); // last run and result for Settings → Monitoring & maintenance
require_once dirname(__DIR__, 2) . '/app/Hr3/TimeAttendance/exceptions.php';

$valid = static fn ($d): bool => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
$from = $valid($argv[1] ?? null) ? $argv[1] : date('Y-m-d', strtotime('-3 days'));
$to = $valid($argv[2] ?? null) ? $argv[2] : date('Y-m-d');
if ($to < $from) {
    [$from, $to] = [$to, $from];
}

$absences = hr3_detect_absences($from, $to);
$timesheets = hr3_timesheet_sync(['from' => $from, 'to' => $to]);
$result = hr3_exceptions_scan($from, $to);
hr_exec("INSERT INTO erp_settings (setting_key, value, description) VALUES ('attendance_exceptions_checked_at', ?, 'HR3: last full attendance exception check')
         ON DUPLICATE KEY UPDATE value = VALUES(value)", [date('Y-m-d H:i:s')]);
printf(
    "Attendance %s to %s: %d new absence(s), %d timesheet(s) made, %d new exception(s), %d updated, %d closed as fixed.\n",
    $from,
    $to,
    $absences,
    (int) ($timesheets['attendance'] ?? 0),
    $result['new'],
    $result['updated'],
    $result['fixed']
);
