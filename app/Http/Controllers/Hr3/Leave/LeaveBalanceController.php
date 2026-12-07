<?php

/**
 * HR3 Leave balances (/hr3/leave/leave-balance.php through public/router.php, which signs the user in first): everyone sees their own balance
 * for the year. Balances are given by HR (leave.balance.manage), one per employee, leave type and YEAR.
 *   leave.balance.manage (department or all): give or change an employee's balance. Never below the days already
 *                         used, never in a closed year, never for a leave type of the other gender.
 *   leave.balance.manage (all): start the next leave year (yearly credits) and close a leave year (carry-over up to
 *                         each type's limit, unused Service Incentive Leave converted to cash in the next payroll).
 * Each employee's balances are listed and changed in Staff balances (employee-leave-balance.php). Rules:
 * app/Hr3/Leave/LeaveBalanceService.php and app/Support/hr3/leave.php; page: resources/views/hr3/leave/leave-balance.php.
 */

use Atiera\Hr3\Leave\LeaveBalanceService;

require_once APP_ROOT . '/app/Support/hr3/leave.php';
hr_require_any('leave.view', 'leave.request', 'leave.balance.manage');

$leaveBalances = new LeaveBalanceService();
$me = hr_me();
$balanceScope = hr_scope('leave.balance.manage');
$canManageBalance = in_array($balanceScope, ['department', 'all'], true);
$thisYear = (int) date('Y');

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');

    // Start next leave year (credits) / close a leave year (carry-over and SIL cash conversion): HR for all departments.
    if (in_array($action, ['start_year', 'close_year'], true)) {
        $year = (int) hr_in('year');
        if ($balanceScope !== 'all') {
            hr_flash('danger', 'Only HR (leave balances for all departments) can start or close a leave year.');
        } elseif ($year < 2020 || $year > $thisYear + 1) {
            hr_flash('danger', 'Choose a valid year.');
        } else {
            try {
                if ($action === 'start_year') {
                    $made = $leaveBalances->startYear($year);
                    hr_flash('success', "Leave year $year started: $made new balance(s) with the yearly credits.");
                } else {
                    $closed = $leaveBalances->closeYear($year);
                    hr_flash('success', "Leave year $year closed: {$closed['closed']} balance(s), " . hr3_num($closed['carried']) . ' day(s) carried over to ' . ($year + 1)
                        . ', ' . hr3_num($closed['converted']) . ' unused SIL day(s) to be paid in cash in the next payroll.');
                }
            } catch (Throwable $error) {
                hr_flash('danger', $error->getMessage());
            }
        }
    }

    if ($action === 'assign') {
        $target = hr3_person(hr_in('employee_id'));
        $year = (int) hr_in('year', (string) $thisYear);
        $total = round(max(0, hr_num('total_days')), 2);
        $typeIds = array_values(array_filter(array_map('intval', (array) ($_POST['leave_type_id'] ?? []))));
        if (!$canManageBalance) {
            hr_flash('danger', 'Only HR can give leave balances.');
        } elseif (!$target || !hr_can('leave.balance.manage', $target)) {
            hr_flash('danger', 'Choose an employee you manage balances for.');
        } elseif ($year < $thisYear - 1 || $year > $thisYear + 1) {
            hr_flash('danger', 'Balances can be given for last year, this year or next year.');
        } elseif (!$typeIds) {
            hr_flash('danger', 'Please select at least one leave type before assigning.');
        } else {
            ['processed' => $processed, 'skipped' => $skipped] = $leaveBalances->assign($target, $year, $total, $typeIds);
            $message = ($processed ? 'Leave balances updated for ' . count($processed) . ' leave type(s).' : 'No leave types could be assigned.')
                . ($skipped ? ' Skipped (gender, closed year, days already used or unknown type): ' . implode(', ', $skipped) . '.' : '');
            hr_flash($processed ? 'success' : 'danger', $message);
        }
    }
    hr_redirect(hr_self());
}

$year = (int) hr_get('year', (string) $thisYear);
$year = $year >= 2020 && $year <= $thisYear + 1 ? $year : $thisYear;
$balances = $leaveBalances->forEmployee((string) ($me['employee_id'] ?? ''), $year);
$leaveTypes = $canManageBalance ? $leaveBalances->leaveTypes() : [];

require APP_ROOT . '/resources/views/hr3/leave/leave-balance.php';
