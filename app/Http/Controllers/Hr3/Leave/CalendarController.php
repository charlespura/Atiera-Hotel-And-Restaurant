<?php

/**
 * HR3 Leave calendar (/hr3/leave/calendar.php through public/router.php, which signs the user in first): who is off each day, for managers
 * (their department) and HR (any department). Approved leave is solid, pending leave is dashed; blackout dates and
 * holidays are marked, and each day shows how many of the department are off, so an approver sees coverage before
 * deciding. Data: app/Hr3/Leave/LeaveCalendarService.php; page: resources/views/hr3/leave/calendar.php.
 */

use Atiera\Hr3\Leave\LeaveCalendarService;

require_once APP_ROOT . '/app/Support/hr3/leave.php';
if (!hr_scope_at_least('leave.view', 'department') && !hr_scope_at_least('leave.approve', 'department')) {
    hr_forbidden();
}

$calendar = new LeaveCalendarService();
$all = hr_scope('leave.view') === 'all' || hr_scope('leave.approve') === 'all';
$departments = $calendar->departments($all, (string) ($_SESSION['department_id'] ?? ''));
$departmentId = $all ? hr_get('department') : (string) ($_SESSION['department_id'] ?? '');
$month = preg_match('/^\d{4}-\d{2}$/', hr_get('month')) ? hr_get('month') : date('Y-m');
$first = $month . '-01';
$last = date('Y-m-t', strtotime($first));

$byDate = $calendar->leaveByDate($first, $last, $departmentId);
$headcount = $calendar->headcount($departmentId);
$blackouts = $calendar->blackouts($departmentId, $first, $last);
$limit = $calendar->maxOffPercent();
$holidays = $calendar->holidays($first, $last);
$previous = date('Y-m', strtotime("$first -1 month"));
$next = date('Y-m', strtotime("$first +1 month"));
$query = static fn (string $m): string => hr_self(array_filter(['month' => $m, 'department' => $all ? $departmentId : '']));

require APP_ROOT . '/resources/views/hr3/leave/calendar.php';
