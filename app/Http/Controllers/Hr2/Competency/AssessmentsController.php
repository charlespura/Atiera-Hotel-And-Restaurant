<?php

/**
 * HR2 Competency assessments (/hr2/competency/assessments.php through public/router.php, which signs the user in first): rate an
 * employee (or yourself) on each competency; managers and HR see the gap report. The rules are in
 * app/Hr2/Competency/AssessmentService.php; the page is resources/views/hr2/competency/assessments.php.
 */

use Atiera\Hr2\Competency\AssessmentService;

require_once APP_ROOT . '/app/Support/system/hr.php';
hr_require('competency.assess');

$me = hr_me();
$employeeId = hr_in('employee') ?: (string) $me['employee_id'];
$employee = hr_employee($employeeId);
if (!$employee) {
    hr_forbidden('Employee not found.');
}
hr_require('competency.assess', hr_target($employee));
$isSelf = $employeeId === $me['employee_id'];
$assessorType = $isSelf ? 'Self' : (hr_scope('competency.assess') === 'all' ? 'HR' : 'Manager');
$assessments = new AssessmentService();

if (hr_is_post()) {
    hr_csrf_check();
    $saved = $assessments->rate($employeeId, $employee, $me, $assessorType, (array) ($_POST['level'] ?? []), hr_in('notes'));
    hr_flash($saved ? 'success' : 'warning', $saved ? "$saved rating(s) saved as a $assessorType assessment." : 'Choose at least one rating.');
    hr_redirect(hr_self(['employee' => $employeeId]));
}

$latest = $assessments->latest($employeeId);
$rows = $assessments->competenciesFor($employee['position_id']);

// Gap report for managers/HR: employees whose latest official (or self) rating is below the position requirement.
$gapReport = hr_scope_at_least('competency.assess', 'department') ? $assessments->gapReport() : [];

require APP_ROOT . '/resources/views/hr2/competency/assessments.php';
