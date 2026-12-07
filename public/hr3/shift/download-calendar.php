<?php

/**
 * HR3 "My schedule" as a calendar file (.ics), the Download ICS file button of hr3/shift/assign-shift.php.
 * Your own month, or the month of an employee whose schedules you may see (schedule.view for their department or all).
 * Staff get published weeks only, as on the page; people who manage the employee's schedule also get draft weeks.
 * The calendar itself is built by hr3_calendar_ics() (app/Support/hr3/calendar.php), as for the private calendar link.
 */
require_once __DIR__ . '/../../../bootstrap/app.php'; // sign-in, permissions, audit trail and page access
require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Support/hr3/calendar.php';

$employeeId = (string) ($_GET['employee_id'] ?? $_SESSION['employee_id']);
$owner = hr_one('SELECT employee_id, department_id FROM employees WHERE employee_id = ?', [$employeeId]);
$isMine = $employeeId === (string) $_SESSION['employee_id'];
if (!$owner || (!$isMine && !(hr_scope_at_least('schedule.view', 'department') && hr_can('schedule.view', hr_target($owner))))) {
    hr_forbidden();
}
$withDrafts = hr_scope_at_least('schedule.manage', 'department') && hr_can('schedule.manage', hr_target($owner));

$month = max(1, min(12, (int) ($_GET['month'] ?? date('m'))));
$year = max(2000, min(2100, (int) ($_GET['year'] ?? date('Y'))));
$monthStart = sprintf('%04d-%02d-01', $year, $month);
$ics = hr3_calendar_ics($employeeId, $monthStart, date('Y-m-t', strtotime($monthStart)), $withDrafts);

header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: attachment; filename="schedule_' . $year . '_' . sprintf('%02d', $month) . '.ics"');
header('Content-Length: ' . strlen($ics));
echo $ics;
