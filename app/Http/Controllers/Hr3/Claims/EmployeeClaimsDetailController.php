<?php

/**
 * HR3 One employee's claims (/hr3/claims/employee-claims-detail.php?employee_id=, which signs the user in
 * first), opened from Claims to review / My claims. Only for someone whose claims.view scope covers the employee.
 * Each claim opens in claims.php. Opens after a password check; amounts stay hidden until the password is entered
 * again (app/Support/hr3/claims-lock.php).
 * Data: app/Hr3/Claims/ClaimService.php; page: resources/views/hr3/claims/employee-claims-detail.php.
 */

use Atiera\Hr3\Claims\ClaimService;

require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Support/fin/fin.php'; // erp_stat()
require_once APP_ROOT . '/app/Support/hr3/claims-lock.php';

$employee_id = hr_get('employee_id');
if ($employee_id === '') {
    hr_redirect(app_url('/hr3/claims/claims.php'));
}
$claimData = new ClaimService();
$employee = $claimData->employee($employee_id);
if (!$employee) {
    hr_redirect(app_url('/hr3/claims/claims.php'));
}

// The employee_id comes from the address: check this person is in the viewer's claims.view scope.
$employeeId = $_SESSION['employee_id'] ?? null;
$canViewTheseClaims = !empty($_SESSION['permissions'])
    ? hr_can('claims.view', ['employee_id' => $employee['employee_id'], 'department_id' => $employee['department_id']])
    : (hr_view_scope('claims.approve') === 'all' || $employee['employee_id'] === $employeeId);
if (!$canViewTheseClaims) {
    hr_forbidden('You can only view claims you are allowed to see.');
}

$lock = hr3c_lock();
if ($lock['open'] && hr3c_amounts_post()) {
    hr_redirect(hr_self(['employee_id' => $employee_id]));
}
if (hr_is_post() && !$lock['open'] && !isset($_POST['verify_password'])) {
    hr_redirect(hr_self(['employee_id' => $employee_id]));
}

$claims = $claimData->allClaimsOf($employee_id);
$counts = array_count_values(array_column($claims, 'status'));
$employeeName = trim($employee['first_name'] . ' ' . $employee['last_name']);

require APP_ROOT . '/resources/views/hr3/claims/employee-claims-detail.php';
