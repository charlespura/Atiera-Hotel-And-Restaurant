<?php

/**
 * Employee → Government IDs and bank account (/shared/employee/government-ids.php?employee=, which signs the user in
 * first; employee.sensitive.view): SSS, PhilHealth, Pag-IBIG and TIN numbers and the payroll bank account. HR admins
 * (employee.edit) and payroll staff (payroll.run) change them, after confirming their identity for bank details; a
 * change to an existing account waits for another HR person. Rules: app/Shared/Employee/GovernmentIdService.php; page:
 * resources/views/shared/employee/government-ids.php.
 */

use Atiera\Shared\Employee\GovernmentIdService;

require_once APP_ROOT . '/app/Support/system/hr.php';
hr_require('employee.sensitive.view');

$governmentIds = new GovernmentIdService();
$me = hr_me();
$employeeId = hr_in('employee') ?: (string) $me['employee_id'];
$employee = hr_employee($employeeId);
if (!$employee) {
    hr_forbidden('Employee not found.');
}
hr_require('employee.sensitive.view', hr_target($employee));
// HR admins and payroll staff maintain these; employees see their own.
$canEdit = hr_can('employee.edit', hr_target($employee)) || hr_can('payroll.run');
$isOwnView = $employeeId === $me['employee_id'] && hr_scope('employee.sensitive.view') === 'own';

if (hr_is_post()) {
    hr_csrf_check();
    if (!$canEdit) {
        hr_forbidden();
    }
    try {
        $action = hr_in('action') ?: 'save';
        if ($action === 'confirm_bank_change') {
            hr_step_up_require('confirm an employee bank account change');
            $governmentIds->confirmBankChange($employee, $employeeId, hr_in('change_id'), $me);
            hr_flash('success', 'The bank account change was confirmed. Payroll will use the new account.');
        } else {
            $input = [];
            foreach (['sss_no', 'philhealth_no', 'pagibig_no', 'tin', 'bank_name', 'account_no', 'account_name'] as $field) {
                $input[$field] = hr_in($field);
            }
            if (GovernmentIdService::hasBankInput($input)) {
                hr_step_up_require('change payroll bank details');
            }
            hr_flash('success', $governmentIds->save($employee, $employeeId, $input, $me));
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self(['employee' => $employeeId]));
}

$ids = $governmentIds->ids($employeeId);
$bank = $governmentIds->bank($employeeId);
$pendingBankChange = $governmentIds->pendingBankChange($employeeId);
$mask = static fn (?string $value) => hr_mask($value);

require APP_ROOT . '/resources/views/shared/employee/government-ids.php';
