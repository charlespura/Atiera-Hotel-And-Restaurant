<?php

/**
 * HR3 Shift report (/hr3/shift/pdfreport.php through public/router.php, which signs the user in first; the page is
 * resources/views/hr3/shift/pdfreport.php): one position's week, ready to print or download as a PDF (hr3/shift/exportpdf.php). Opened from the
 * Roster's "PDF" link. schedule.manage only: department scope sees its own department, company-wide scope any
 * department (app/Support/hr3/roster.php, hr3_shift_report()).
 */
require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Support/hr3/roster.php';
if (!hr_scope_at_least('schedule.manage', 'department')) {
    hr_forbidden();
}

$department = hr3_shift_report_department((string) ($_GET['department'] ?? ''));
$position = (string) ($_GET['role'] ?? '');
$weekStart = (string) ($_GET['week_start'] ?? '');
$monday = hr3_week_start(preg_match('/^\d{4}-\d{2}-\d{2}$/', $weekStart) ? $weekStart : 'today');
$report = hr3_shift_report($department, $position, $monday);
$keep = ['department' => $department, 'role' => $position];

require APP_ROOT . '/resources/views/hr3/shift/pdfreport.php';
