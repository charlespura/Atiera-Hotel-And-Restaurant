<?php

/**
 * Self-Service home: an employee's leave balances, next shifts, latest payslip, onboarding tasks, courses,
 * training, probation review, recognitions, benefits, separation and announcements to read, with shortcuts.
 * (/hr2/ess/home.php through public/router.php, which signs the user in first.)
 * The queries are in app/Hr2/Ess/HomeService.php; the page is resources/views/hr2/ess/home.php.
 */

use Atiera\Hr2\Ess\HomeService;

require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Support/hr3/roster-sql.php'; // only published weeks
hr_require('ess.profile.update');

$me = hr_me();
$employee = hr_employee($me['employee_id']);
$empId = $me['employee_id'] ?? '';

[
    'balances' => $balances, 'shifts' => $shifts, 'payslip' => $payslip, 'tasks' => $tasks, 'courses' => $courses, 'sessions' => $sessions,
    'probation' => $probation, 'kudos' => $kudos, 'benefits' => $benefits, 'separation' => $separation, 'toAcknowledge' => $toAcknowledge,
] = (new HomeService())->summary($empId, (string) ($me['department_id'] ?? ''));
$quick = [
    ['/hr3/leave/assign-leave.php', 'File leave', 'calendar'], ['/hr3/claims/view-assign-claim.php', 'Submit a claim', 'wallet'],
    ['/hr3/timesheet/timesheet.php', 'My timesheet', 'file-text'], ['/hr3/shift/req-shift.php', 'Request a shift change', 'refresh-cw'],
    ['/hr2/ess/payslips.php', 'My payslips', 'wallet'], ['/hr2/ess/profile-requests.php', 'Update my details', 'user'],
];
if (hr_can('overtime.request')) {
    array_splice($quick, 2, 0, [['/hr3/overtime/requests.php', 'File overtime', 'timer']]);
}
if (hr_can('ob.request')) {
    array_splice($quick, 3, 0, [['/hr3/overtime/official-business.php', 'Official business', 'map-pin']]);
}
if (hr_can('document.request')) {
    $quick[] = ['/hr2/ess/documents.php', 'Request a COE / document', 'file-text'];
}

require APP_ROOT . '/resources/views/hr2/ess/home.php';
