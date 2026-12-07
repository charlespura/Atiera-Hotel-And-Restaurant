<?php

/**
 * Self-Service home: an employee's leave balances, next shifts, latest payslip, onboarding tasks, courses,
 * training, probation review, recognitions, benefits, separation and announcements to read, with shortcuts.
 * (public/ess/home.php, which signs the user in first.)
 * The queries are in app/SelfService/HomeService.php; the page is resources/views/ess/home.php.
 */

use Atiera\SelfService\HomeService;

require_once APP_ROOT . '/app/Support/hr.php';
require_once APP_ROOT . '/app/Support/hr3/roster_sql.php'; // only published weeks
hr_require('ess.profile.update');

$me = hr_me();
$employee = hr_employee($me['employee_id']);
$empId = $me['employee_id'] ?? '';

[
    'balances' => $balances, 'shifts' => $shifts, 'payslip' => $payslip, 'tasks' => $tasks, 'courses' => $courses, 'sessions' => $sessions,
    'probation' => $probation, 'kudos' => $kudos, 'benefits' => $benefits, 'separation' => $separation, 'toAcknowledge' => $toAcknowledge,
] = (new HomeService())->summary($empId, (string) ($me['department_id'] ?? ''));
$quick = [
    ['/leave/assignLeave.php', 'File leave', 'calendar'], ['/claims/viewAssignClaim.php', 'Submit a claim', 'wallet'],
    ['/timesheet/timesheet.php', 'My timesheet', 'file-text'], ['/shift/reqShift.php', 'Request a shift change', 'refresh-cw'],
    ['/ess/payslips.php', 'My payslips', 'wallet'], ['/ess/profileRequests.php', 'Update my details', 'user'],
];
if (hr_can('overtime.request')) {
    array_splice($quick, 2, 0, [['/overtime/requests.php', 'File overtime', 'timer']]);
}
if (hr_can('ob.request')) {
    array_splice($quick, 3, 0, [['/overtime/officialBusiness.php', 'Official business', 'map-pin']]);
}
if (hr_can('document.request')) {
    $quick[] = ['/ess/documents.php', 'Request a COE / document', 'file-text'];
}

require APP_ROOT . '/resources/views/ess/home.php';
