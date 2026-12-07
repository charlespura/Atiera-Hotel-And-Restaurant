<?php

/**
 * Absence detection (the rule is hr3_detect_absences() in app/Support/hr3/time.php):
 *   - a scheduled shift that has ENDED with no clock-in is an absence (a night shift is not absent at noon);
 *   - approved whole-day leave or official business covers it; a holiday is recorded but excused (no deduction);
 *     half-day leave leaves half a day; leave approved later (sick leave filed on return) excuses it then.
 * Unexcused absences are deducted by payroll (app/Support/hr4/hr4.php).
 *
 * Run from the command line (cron, every hour is fine):
 *   php public/hr3/time-attendance/cronjob-absence.php            yesterday and today
 *   php public/hr3/time-attendance/cronjob-absence.php all        from the first schedule
 *   php public/hr3/time-attendance/cronjob-absence.php 2026-11-01 2026-11-15
 * From the browser only for a signed-in attendance approver (Absence Management → Detect absences).
 */
require_once __DIR__ . '/../../../app/Support/system/audit-request.php'; // audit trail
error_reporting(E_ALL);
ini_set('log_errors', 1);

$cli = PHP_SAPI === 'cli';
if (!$cli) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    require_once __DIR__ . '/../../../app/Support/system/page-access.php';
    hr_enforce_page_access();
}
require_once __DIR__ . '/../../../app/Support/hr3/time.php';

function absence_reply(array $data, int $status = 200): void
{
    if (PHP_SAPI === 'cli') {
        echo json_encode($data, JSON_PRETTY_PRINT) . "\n";
        exit($status === 200 ? 0 : 1);
    }
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

if (!$cli) {
    if (empty($_SESSION['user_id']) || !in_array(hr_scope('attendance.correction.approve'), ['department', 'all'], true)) {
        absence_reply(['success' => false, 'error' => 'Only attendance approvers can run absence detection.'], 403);
    }
    if (!isset($_GET['run_cron'])) {
        absence_reply(['success' => false, 'error' => 'Nothing to do.'], 400);
    }
}

$valid = static fn ($d): bool => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
$action = $cli ? ($argv[1] ?? 'range') : (string) ($_GET['action'] ?? 'range');
$start = date('Y-m-d', strtotime('-1 day'));
$end = date('Y-m-d');
if ($action === 'all') {
    $start = (string) (hr_val("SELECT MIN(work_date) FROM employee_schedules WHERE status = 'scheduled'") ?? $start);
} elseif ($cli && $valid($argv[1] ?? null)) {
    $start = $argv[1];
    $end = $valid($argv[2] ?? null) ? $argv[2] : $argv[1];
} elseif (!$cli && $valid($_GET['start_date'] ?? null)) {
    $start = $_GET['start_date'];
    $end = $valid($_GET['end_date'] ?? null) ? $_GET['end_date'] : $start;
}
if ($end < $start) {
    [$start, $end] = [$end, $start];
}
// A browser run covers at most 92 days (a quarter), so a typo cannot scan years.
if (!$cli && (strtotime($end) - strtotime($start)) / 86400 > 92) {
    $start = date('Y-m-d', strtotime("$end -92 days"));
}

try {
    if ($action === 'stats') {
        $stats = hr_one("SELECT COUNT(*) AS total, SUM(status = 'Recorded') AS unexcused, SUM(status = 'Excused') AS excused,
                                COALESCE(SUM(deducted_amount), 0) AS total_deductions FROM absences WHERE absence_date BETWEEN ? AND ?", [$start, $end]);
        absence_reply(['success' => true, 'stats' => $stats, 'start_date' => $start, 'end_date' => $end]);
    }
    $detected = hr3_detect_absences($start, $end);
    if (!$cli) {
        app_audit('attendance.absence.detect', ['description' => "Detected absences from $start to $end ($detected found)", 'details' => ['start' => $start, 'end' => $end, 'detected' => $detected]]);
    }
    absence_reply(['success' => true, 'detected' => $detected, 'start_date' => $start, 'end_date' => $end,
        'message' => "Absence detection completed for $start to $end"]);
} catch (Throwable $error) {
    error_log('Absence detection failed: ' . $error->getMessage());
    absence_reply(['success' => false, 'error' => 'Absence detection failed. See the server log.'], 500);
}
