<?php

/**
 * Employee → 201 file and job history (/shared/employee/job-history.php?employee=, which signs the user in first;
 * employee.view): an employee's transfers, promotions and demotions and their documents. employee.status.change
 * records a new change. Rules: app/Shared/Employee/JobHistoryService.php; page: resources/views/shared/employee/job-history.php.
 */

use Atiera\Shared\Employee\JobHistoryService;
use Atiera\Exceptions\ValidationException;

require_once APP_ROOT . '/app/Support/system/hr.php';
hr_require('employee.view');

$jobHistory = new JobHistoryService();
$me = hr_me();
$employeeId = hr_in('employee') ?: (hr_scope('employee.view') === 'own' ? (string) $me['employee_id'] : '');
$employee = $employeeId !== '' ? hr_employee($employeeId) : null;
if ($employee) {
    hr_require('employee.view', hr_target($employee));
}

if (hr_is_post() && $employee) {
    hr_csrf_check();
    hr_require('employee.status.change', hr_target($employee));
    try {
        hr_flash('success', $jobHistory->record(
            $employee,
            hr_in('change_type'),
            hr_in('department_id') ?: $employee['department_id'],
            hr_in('position_id') ?: $employee['position_id'],
            hr_in('salary') !== '' ? hr_num('salary') : (float) $employee['salary_amount'],
            hr_date_in('effective_date') ?? date('Y-m-d'),
            hr_in('remarks') ?: null,
            $me
        ));
    } catch (ValidationException $refused) {
        hr_flash(JobHistoryService::refusalType($refused), $refused->getMessage());
    }
    hr_redirect(hr_self(['employee' => $employeeId]));
}

$history = $employee ? $jobHistory->history($employeeId) : [];
$documents = $employee ? $jobHistory->documents($employeeId) : [];
$canSensitive = $employee && hr_can('employee.sensitive.view', hr_target($employee));

require APP_ROOT . '/resources/views/shared/employee/job-history.php';
