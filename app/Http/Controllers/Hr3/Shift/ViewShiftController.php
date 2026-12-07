<?php

/**
 * HR3 Department schedule (/hr3/shift/view-shift.php through public/router.php, which signs the user in first). schedule.manage, department
 * scope: every employee's shifts, one page at a time (server-side DataTables). Managers see their own department, HR
 * all departments. The list is made in app/Hr3/Shift/ScheduleListService.php; the page is
 * resources/views/hr3/shift/view-shift.php.
 */

use Atiera\Hr3\Shift\ScheduleListService;

require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Support/system/datatables.php';

$scheduleScope = hr_scope('schedule.manage');
$canView = in_array($scheduleScope, ['department', 'all'], true);

// Managers see their own department only.
$deptId = $canView && $scheduleScope === 'department' ? ScheduleListService::managerDepartment() : '';
$schedules = new ScheduleListService($deptId);
$today = date('Y-m-d');
$weekEnd = date('Y-m-d', strtotime('+6 days'));

/* Rows for the schedule table: server-side DataTables (app/Support/system/datatables.php), one page at a time.
   The filter fields above the table come along with every request (data-dt-form). */
if (hr_dt_requested()) {
    if (!$canView) {
        http_response_code(403);
        hr_dt_send(['error' => "You don't have access to the department schedule."]);
    }
    hr_dt_send($schedules->rows([
        'date' => hr_get('date'), 'employee' => hr_get('employee'), 'shift' => hr_get('shift'), 'status' => hr_get('status'), 'notes' => hr_get('notes'),
    ], $today));
}

// The tiles: counted by MySQL instead of loading every schedule into the page.
$stats = $canView ? $schedules->stats($today, $weekEnd) : [];

require APP_ROOT . '/resources/views/hr3/shift/view-shift.php';
