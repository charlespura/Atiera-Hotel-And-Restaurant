<?php

/**
 * HR3 Claims to review / My claims (/hr3/claims/view-assign-claim.php through public/router.php, which signs the user in first): claims grouped by employee, in the viewer's claims.approve scope (everyone,
 * their department, or only their own). Each row opens the employee's claims (employee-claims-detail.php), and each
 * claim opens in claims.php, where the decisions are made (app/Support/hr3/claims.php). Opens after a password
 * check; amounts stay hidden until the password is entered again (app/Support/hr3/claims-lock.php).
 * Data: app/Hr3/Claims/ClaimService.php; page: resources/views/hr3/claims/view-assign-claim.php.
 */

use Atiera\Hr3\Claims\ClaimService;

require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Support/fin/fin.php'; // erp_stat()
require_once APP_ROOT . '/app/Support/hr3/claims-lock.php';

if (isset($_GET['reset']) && $_GET['reset'] == 1) {
    unset($_SESSION['created_claim_id']);
    hr_redirect(app_url('/hr3/claims/claims.php'));
}

$lock = hr3c_lock();
if ($lock['open'] && hr3c_amounts_post()) {
    hr_redirect(hr_self(array_intersect_key($_GET, array_flip(['employee_name', 'reference_id', 'department_id', 'event_type', 'status', 'from_date', 'to_date', 'amount_range', 'claim_age', 'currency', 'current_only']))));
}
if (hr_is_post() && !$lock['open'] && !isset($_POST['verify_password'])) {
    hr_redirect(hr_self());
}

$claims = new ClaimService();
$employeeId = (string) ($_SESSION['employee_id'] ?? '');
$accessScope = hr_view_scope('claims.approve'); // 'all', 'department' or 'own'
$userDeptId = $accessScope === 'department' && $employeeId !== '' ? $claims->departmentOf($employeeId) : null;
// The viewer's scope, as SQL on employees e.
[$scopeSql, $scopeArgs] = ClaimService::scopeSql($accessScope, $userDeptId ? (string) $userDeptId : null, $employeeId);

$filters = [
    'employee_name' => trim((string) hr_get('employee_name')),
    'reference_id' => trim((string) hr_get('reference_id')),
    'department_id' => (string) hr_get('department_id'),
    'event_type' => (string) hr_get('event_type'),
    'status' => (string) hr_get('status'),
    'from_date' => hr_date_in('from_date') ?? '',
    'to_date' => hr_date_in('to_date') ?? '',
    'amount_range' => (string) hr_get('amount_range'),
    'claim_age' => (string) hr_get('claim_age'),
    'currency' => (string) hr_get('currency'),
    'current_only' => isset($_GET['current_only']),
];
$amountRanges = ClaimService::AMOUNT_RANGES;
$claimAges = ClaimService::CLAIM_AGES;
$statuses = ClaimService::STATUSES;

if ($lock['open']) {
    // Dashboard numbers (approvers only), for everything in scope.
    $metrics = $accessScope !== 'own' ? $claims->metrics($scopeSql, $scopeArgs) : null;
    // Claims grouped by employee, with the filters.
    $employees = $claims->byEmployee($scopeSql, $scopeArgs, $filters);
    $departments = $accessScope === 'all' ? $claims->departments() : [];
    $eventTypes = $claims->activeEventNames();
    $currencies = $claims->activeCurrencyCodes();
}
$quick = [
    'Today' => ['from_date' => date('Y-m-d'), 'to_date' => date('Y-m-d')],
    'Waiting for approval' => ['status' => 'Submitted'],
    'Approved' => ['status' => 'Approved'],
    'High value (10,000 - 50,000)' => ['amount_range' => '10000-50000'],
    'This month' => ['from_date' => date('Y-m-01'), 'to_date' => date('Y-m-d')],
];

require APP_ROOT . '/resources/views/hr3/claims/view-assign-claim.php';
