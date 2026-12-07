<?php

/**
 * HR3 No shift (/hr3/shift/no-shift.php through public/router.php, which signs the user in first). schedule.manage, department scope: employees
 * with no schedule row (neither a shift nor a rest day) on a day of the chosen dates. Managers see their department,
 * HR all departments. Read only: schedules are given in Roster (assign-shift.php) or Auto-balance.
 * The list is made in app/Hr3/Shift/NoShiftService.php; the page is resources/views/hr3/shift/no-shift.php.
 */

use Atiera\Hr3\Shift\NoShiftService;

require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Support/fin/fin.php'; // erp_stat()
require_once APP_ROOT . '/config/heartbeat.php';
if (!hr_scope_at_least('schedule.manage', 'department')) {
    hr_forbidden();
}
updateModuleHeartbeat('Employee Management');

$noShift = new NoShiftService();
$allDepartments = hr_scope('schedule.manage') === 'all';
$start = hr_date_in('start_date') ?? date('Y-m-d', strtotime('monday this week'));
$end = hr_date_in('end_date') ?? date('Y-m-d', strtotime('sunday this week'));
$error = NoShiftService::rangeError($start, $end);
$department = $allDepartments ? hr_get('department_id') : '';
$employee = hr_get('employee_id');

$people = [];
$byDate = [];
$dates = [];
if ($error === '') {
    ['dates' => $dates, 'people' => $people, 'byDate' => $byDate] = $noShift->missing($start, $end, $department, $employee);
}
$departments = $allDepartments ? $noShift->departments() : [];
$departmentCount = count(array_unique(array_map(static fn ($p) => $p['department_name'] ?? 'Unassigned', $people)));
$missingDays = array_sum(array_map(static fn ($p) => count($p['missing']), $people));
$name = static fn (array $p): string => trim($p['first_name'] . ' ' . $p['last_name']);

require APP_ROOT . '/resources/views/hr3/shift/no-shift.php';
