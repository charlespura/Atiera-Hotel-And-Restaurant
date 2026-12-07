<?php

/**
 * HR3 Staff leave balances (/hr3/leave/employee-leave-balance.php through public/router.php, which signs the user in first; leave.view,
 * department or all scope): every employee's balances for a year, one row per employee; ?employee= opens their
 * balance per leave type.
 *   leave.balance.manage: change a total (never below the days already used, never in a closed year) and delete a
 *                         balance nobody used yet. A used balance is history: lower its total instead.
 * New balances, the leave year and the yearly credits are on leave-balance.php. Rules:
 * app/Hr3/Leave/LeaveBalanceService.php; page: resources/views/hr3/leave/employee-leave-balance.php.
 */

use Atiera\Exceptions\ValidationException;
use Atiera\Hr3\Leave\LeaveBalanceService;

require_once APP_ROOT . '/app/Support/hr3/leave.php';
require_once APP_ROOT . '/app/Support/fin/fin.php'; // erp_stat()
if (!hr_scope_at_least('leave.view', 'department')) {
    hr_forbidden();
}

$leaveBalances = new LeaveBalanceService();
$canManageBalance = in_array(hr_scope('leave.balance.manage'), ['department', 'all'], true);
$thisYear = (int) date('Y');

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $row = $leaveBalances->findInScope((int) hr_in('balance_id'));
    try {
        if (!$canManageBalance) {
            hr_flash('danger', 'Only HR can change leave balances.');
        } elseif (!$row) {
            hr_flash('danger', 'Leave balance not found.');
        } elseif ($action === 'update') {
            $leaveBalances->updateTotal($row, round(max(0, hr_num('total_days')), 2));
            hr_flash('success', 'Leave balance updated.');
        } elseif ($action === 'delete') {
            $leaveBalances->delete($row);
            hr_flash('success', 'Leave balance deleted.');
        }
    } catch (ValidationException $refused) {
        hr_flash('danger', $refused->getMessage());
    }
    hr_redirect(hr_self(['year' => hr_in('year'), 'employee' => hr_in('employee')]));
}

$year = (int) hr_get('year', (string) $thisYear);
$year = $year >= $thisYear - 3 && $year <= $thisYear + 1 ? $year : $thisYear;
$balances = $leaveBalances->forYear($year);

$people = [];
foreach ($balances as $b) {
    $id = (string) $b['employee_id'];
    $people[$id] ??= ['name' => $b['name'], 'department' => $b['department_name'], 'rows' => [], 'total' => 0.0, 'used' => 0.0, 'over' => 0];
    $people[$id]['rows'][] = $b;
    $people[$id]['total'] += (float) $b['total_days'];
    $people[$id]['used'] += (float) $b['used_days'];
    $people[$id]['over'] += (float) $b['remaining_days'] < 0 ? 1 : 0;
}
$sumTotal = array_sum(array_column($people, 'total'));
$sumUsed = array_sum(array_column($people, 'used'));
$open = hr_get('employee');
$person = $people[$open] ?? null;

require APP_ROOT . '/resources/views/hr3/leave/employee-leave-balance.php';
