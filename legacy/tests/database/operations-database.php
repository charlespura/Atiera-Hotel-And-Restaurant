<?php

/**
 * Database checks for the payroll, service charge, loans, remittance, approvals and GM dashboard features,
 * run against the operations demo (database/seeds/20261214_operations_seed.php). CI loads the demo into its
 * throw-away database and runs this; locally use a copy of the database, never the live one:
 *
 *   HR3_OPERATIONS_DB_TEST=1 php tests/database/operations-database.php
 *
 * It only reads, except for one year-end scenario in 2031 and one backup approver, which it removes again.
 */
if (PHP_SAPI !== 'cli' || getenv('HR3_OPERATIONS_DB_TEST') !== '1') {
    fwrite(STDERR, "Set HR3_OPERATIONS_DB_TEST=1 (and point .env or LOCAL_DB_NAME at a test copy of the database).\n");
    exit(1);
}
putenv('HR3_AUDIT_DISABLED=1');
require_once dirname(__DIR__, 2) . '/app/Hr4/Payroll/remittances.php';
require_once dirname(__DIR__, 2) . '/app/Shared/Executive/executive.php';

$checks = 0;
$failed = 0;
$check = static function (bool $pass, string $message) use (&$checks, &$failed): void {
    $checks++;
    if (!$pass) {
        $failed++;
        fwrite(STDERR, "FAIL $message\n");
    }
};
$as = static function (string $username): void {
    $user = hr_one("SELECT u.user_id, e.employee_id, e.department_id FROM users u LEFT JOIN employees e ON e.user_id = u.user_id WHERE u.username = ?", [$username]);
    $_SESSION = ['user_id' => $user['user_id'], 'employee_id' => $user['employee_id'], 'department_id' => $user['department_id'], 'user_name' => $username];
    $access = hr_load_access(hr_db(), $user['user_id']);
    $_SESSION += ['rbac_loaded' => true, 'role_list' => $access['roles'], 'permissions' => $access['permissions']];
};
if (!hr_val("SELECT 1 FROM erp_settings WHERE setting_key = 'demo_ops_seeded'")) {
    fwrite(STDERR, "Load the operations demo first: php database/seeds/20261214_operations_seed.php\n");
    exit(1);
}
$near = static fn (float $a, float $b, float $tolerance = 0.011): bool => abs($a - $b) <= $tolerance;

// Books: every posted entry balances, so the trial balance does.
$check((int) hr_val('SELECT COUNT(*) FROM (SELECT entry_id FROM fin_journal_lines GROUP BY entry_id HAVING ABS(SUM(debit) - SUM(credit)) > 0.005) x') === 0, 'every journal entry balances');

// Payslips add up; released payrolls post exactly what the payslips say.
$check((int) hr_val('SELECT COUNT(*) FROM payslips WHERE ABS(gross_pay - total_deductions - net_pay) > 0.01') === 0, 'gross - deductions = net on every payslip');
$releasedPeriods = hr_all("SELECT pp.period_id, pp.name FROM payroll_periods pp JOIN seed_marks m ON m.table_name = 'payroll_periods' AND m.row_id = pp.period_id WHERE pp.status = 'Released'");
$check(count($releasedPeriods) > 0, 'the seed released at least one payroll (so the checks below run)');
foreach ($releasedPeriods as $period) {
    $slips = hr_one('SELECT SUM(sss_er + sss_ec + philhealth_er + pagibig_er) er, SUM(service_charge) sc, SUM(withholding_tax + tax_adjustment) tax, SUM(loan_deductions) loans FROM payslips WHERE period_id = ?', [$period['period_id']]);
    $lines = array_column(hr_all("SELECT l.account_code, SUM(l.debit) d, SUM(l.credit) c FROM fin_journal j JOIN fin_journal_lines l ON l.entry_id = j.entry_id
                                   WHERE j.source = 'Payroll' AND j.source_id = ? GROUP BY l.account_code", [$period['period_id']]), null, 'account_code');
    $check($near((float) ($lines['5110']['d'] ?? 0), (float) $slips['er']), $period['name'] . ': 5110 = employer shares');
    $check($near((float) ($lines['2170']['d'] ?? 0), (float) $slips['sc']), $period['name'] . ': 2170 debit = service charge shared');
    $check($near((float) ($lines['2140']['c'] ?? 0) - (float) ($lines['2140']['d'] ?? 0), (float) $slips['tax']), $period['name'] . ': 2140 = tax withheld');
    $check($near((float) ($lines['1120']['c'] ?? 0) + (float) ($lines['2115']['c'] ?? 0) + (float) ($lines['2135']['c'] ?? 0), (float) $slips['loans']), $period['name'] . ': loan accounts = loan deductions');
}

// Service charge: managerial staff get nothing; what 2170 holds is exactly what payrolls have not paid out yet.
$check(
    (int) hr_val('SELECT COUNT(*) FROM payslips ps JOIN employees e ON e.employee_id = ps.employee_id JOIN positions p ON p.position_id = e.position_id WHERE p.is_managerial = 1 AND ps.service_charge > 0') === 0,
    'no service charge share for managerial positions'
);
$unreleased = (float) hr_val("SELECT COALESCE(SUM(ps.service_charge), 0) FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id WHERE pp.status <> 'Released'");
$check($near(-fin_account_balance('2170'), sc_waiting() + $unreleased, 0.02), '2170 = service charge not yet shared + shared in unreleased payrolls');
foreach (hr_all('SELECT * FROM service_charge_pools') as $pool) {
    $check($pool['distributed'] <= $pool['available'] + 0.001 && $near((float) $pool['carried'], (float) $pool['available'] - (float) $pool['distributed']), 'pool never shares more than it has');
}

// Loans: what is paid is what released payrolls deducted; Advances to employees matches the open company loans.
$advance = hr_one("SELECT l.* FROM employee_loans l JOIN seed_marks m ON m.table_name = 'employee_loans' AND m.row_id = l.loan_id WHERE l.loan_no = 'LN-001'");
$paid = (float) hr_val("SELECT COALESCE(SUM(d.amount), 0) FROM employee_loan_deductions d JOIN payroll_periods pp ON pp.period_id = d.period_id WHERE d.loan_id = ? AND pp.status = 'Released'", [$advance['loan_id']]);
$check($near(loan_paid($advance['loan_id']), $paid) && $paid > 0, 'cash advance: paid = released deductions');
$owed = 0.0;
foreach (hr_all("SELECT * FROM employee_loans WHERE status IN ('Active', 'Paid', 'Stopped') AND loan_type IN ('Cash advance', 'Salary loan') AND released_at IS NOT NULL") as $loan) {
    $owed += loan_balance($loan);
}
$check($near(fin_account_balance('1120'), $owed), '1120 Advances to employees = company loans still owed');

// Remittances: the reports add up to the payslips of the month.
$month = (string) hr_val("SELECT DATE_FORMAT(MIN(pp.end_date), '%Y-%m') FROM payroll_periods pp JOIN seed_marks m ON m.table_name = 'payroll_periods' AND m.row_id = pp.period_id WHERE pp.status = 'Released'");
[$from, $to] = rem_month_bounds($month);
$sums = hr_one("SELECT SUM(ps.sss) sss, SUM(ps.sss_er + ps.sss_ec) sss_er, SUM(ps.philhealth + ps.philhealth_er) ph, SUM(ps.pagibig + ps.pagibig_er) pi, SUM(ps.withholding_tax + ps.tax_adjustment) tax
                  FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id WHERE pp.status = 'Released' AND pp.run_type = 'Regular' AND pp.end_date BETWEEN ? AND ?", [$from, $to]);
$sss = rem_sss($from, $to);
$check($near(array_sum(array_column($sss, 'ss_ee')) + array_sum(array_column($sss, 'mpf_ee')), (float) $sums['sss'], 0.1), 'SSS list: employee SS + MPF = deducted');
$check($near(array_sum(array_column($sss, 'total')), (float) $sums['sss'] + (float) $sums['sss_er'], 0.1), 'SSS list total = employee + employer + EC');
$check($near(array_sum(array_column(rem_philhealth($from, $to), 'total')), (float) $sums['ph']), 'PhilHealth RF-1 total');
$check($near(array_sum(array_column(rem_pagibig($from, $to), 'total')), (float) $sums['pi']), 'Pag-IBIG MCRF total');
$bir = array_column(rem_bir_1601c($from, $to)['lines'], 2, 0);
$check($near($bir['27'], (float) $sums['tax']) && $near($bir['22'], $bir['14'] - $bir['21']), '1601-C lines 22 and 27');
$check(count(rem_loans('SSS', $from, $to)) === 1, 'SSS loan list has the demo SSS loan');

// Approvals: every source query runs; HR3 Admin sees leave; nobody sees their own request.
foreach (approval_sources() as $key => [, , , $sql]) {
    try {
        hr_all("SELECT * FROM ($sql) q LIMIT 1");
        $check(true, $key);
    } catch (Throwable $error) {
        $check(false, "approval source $key: " . $error->getMessage());
    }
}
$as('demo.admin');
$groups = approvals_for_me();
$check(isset($groups['loans']) && isset($groups['payroll']), 'Admin sees the waiting loan and the payroll to approve');
$as('demo.payroll');
$check(!isset(approvals_for_me()['payroll']), 'whoever computed a payroll does not see it as theirs to approve');

// Backup approver: covers only while the approver is on approved leave, and gets the approver's department scope.
$manager = hr_one("SELECT u.user_id, e.employee_id, e.department_id FROM users u JOIN employees e ON e.user_id = u.user_id WHERE u.username = 'demo.manager'");
$backup = hr_one("SELECT u.user_id, e.department_id FROM users u JOIN employees e ON e.user_id = u.user_id WHERE u.username = 'demo.interviewer'");
hr_exec('REPLACE INTO approval_delegations (approver_user_id, backup_user_id) VALUES (?, ?)', [$manager['user_id'], $backup['user_id']]);
$before = hr_load_access(hr_db(), $backup['user_id'])['permissions'];
[$merged, $covering] = hr_merge_delegated_approvals(hr_db(), $backup['user_id'], $before, $backup['department_id']);
$check(!$covering && ($merged['leave.approve'] ?? null) === ($before['leave.approve'] ?? null), 'no cover while the approver is at work');
$leaveType = hr_val('SELECT leave_type_id FROM leave_types LIMIT 1');
hr_exec(
    "INSERT INTO leave_requests (employee_id, leave_type_id, start_date, end_date, total_days, status, reason) VALUES (?, ?, CURDATE(), CURDATE(), 1, 'Approved', 'operations-database test')",
    [$manager['employee_id'], $leaveType]
);
[$merged, $covering] = hr_merge_delegated_approvals(hr_db(), $backup['user_id'], $before, $backup['department_id']);
$check(count($covering) === 1 && ($merged['leave.approve'] ?? null) === 'department', 'the backup covers with department scope while the approver is on leave');
hr_exec("DELETE FROM leave_requests WHERE reason = 'operations-database test'");
hr_exec('DELETE FROM approval_delegations WHERE approver_user_id = ?', [$manager['user_id']]);

// GM dashboard: the figures are consistent with each other.
$rooms = exec_rooms($from, $to);
$check($rooms['occupancy'] > 0 && $rooms['occupancy'] <= 100 && $near($rooms['adr'] * $rooms['sold'], $rooms['revenue'], 0.5 * max(1, $rooms['sold'])), 'occupancy in range, ADR × nights = room revenue');
$revenue = exec_revenue($from, $to);
$check($near($revenue['rooms'] + $revenue['fnb'] + $revenue['banquets'] + $revenue['other'], $revenue['total']), 'revenue streams add up');
$trend = exec_trend($to);
$check(count($trend['labels']) === 30 && max($trend['occupancy']) <= 100, '30-day trend');
$check(array_sum(array_map(static fn ($list) => array_sum(array_column($list, 1)), exec_waiting())) > 0, 'company-wide waiting list');

// Year-end tax: the last December payroll settles the year (a scenario in 2031, removed afterwards).
$as('demo.payroll');
$p1 = hr_uuid();
$p2 = hr_uuid();
hr_exec("INSERT INTO payroll_periods (period_id, name, start_date, end_date, pay_date, status, run_type) VALUES (?, 'Test Dec 1-15 2031', '2031-12-01', '2031-12-15', '2031-12-15', 'Open', 'Regular'),
         (?, 'Test Dec 16-31 2031', '2031-12-16', '2031-12-31', '2031-12-31', 'Open', 'Regular')", [$p1, $p2]);
hr4_compute_period($p1);
$check((float) hr_val('SELECT SUM(ABS(tax_adjustment)) FROM payslips WHERE period_id = ?', [$p1]) == 0, 'no adjustment before the last payroll of December');
hr4_compute_period($p2);
$top = hr_one('SELECT * FROM payslips WHERE period_id = ? ORDER BY gross_pay DESC LIMIT 1', [$p2]);
$first = hr_one('SELECT * FROM payslips WHERE period_id = ? AND employee_id = ?', [$p1, $top['employee_id']]);
$taxable = ($first['gross_pay'] - $first['sss'] - $first['philhealth'] - $first['pagibig']) + ($top['gross_pay'] - $top['sss'] - $top['philhealth'] - $top['pagibig']);
$check(
    $near((float) $top['tax_adjustment'], max(hr4_annual_tax($taxable) - $first['withholding_tax'] - $top['withholding_tax'], -($first['withholding_tax'] + $top['withholding_tax']))),
    'year-end adjustment = annual tax due - withheld (refund capped at what was withheld)'
);
hr_exec('DELETE FROM payroll_periods WHERE period_id IN (?, ?)', [$p1, $p2]);

echo "$checks operations database checks, $failed failed.\n";
exit($failed ? 1 : 0);
