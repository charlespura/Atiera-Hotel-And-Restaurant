<?php

/**
 * HR4 government remittance reports (/hr4/payroll/remittances.php). Everything comes from RELEASED payslips,
 * so a report never shows money that was not paid. A payroll belongs to the month its period ends in.
 *
 *   SSS        contribution list in the R3 layout (SS and MPF split, EC) and the SSS loan list
 *   PhilHealth RF-1 (personal and employer share)
 *   Pag-IBIG   MCRF (employee and employer share) and the loan list (STLRF)
 *   BIR        1601-C monthly remittance of tax withheld on compensation, with a per-employee schedule
 *              alphalist of employees for the year (1604-C schedule): tax due vs tax withheld
 *
 * Government ID numbers are shown in full only to people with employee.sensitive.view for everyone (scope all);
 * others see them masked (every employee has it for their own record only).
 */
require_once dirname(__DIR__) . '/hr4/hr4.php';

/** First and last day of a "YYYY-MM" month (the current month when invalid). */
function rem_month_bounds(string $month): array
{
    if (!preg_match('/^(\d{4})-(\d{2})$/', $month, $m) || (int) $m[2] < 1 || (int) $m[2] > 12) {
        $month = date('Y-m');
    }
    $start = $month . '-01';
    return [$start, date('Y-m-t', strtotime($start))];
}

/** Payroll periods in a date range that are not released yet (left out of the reports). */
function rem_unreleased(string $from, string $to): array
{
    return hr_all("SELECT name, status, run_type FROM payroll_periods WHERE end_date BETWEEN ? AND ? AND status <> 'Released' ORDER BY end_date", [$from, $to]);
}

/** Whether the viewer may see every employee's full government ID numbers. */
function rem_full_ids(): bool
{
    return hr_scope('employee.sensitive.view') === 'all';
}

/** Employee name parts and government numbers (decrypted, masked unless the viewer may see them). */
function rem_people(array $employeeIds): array
{
    if (!$employeeIds) {
        return [];
    }
    $marks = implode(', ', array_fill(0, count($employeeIds), '?'));
    $full = rem_full_ids();
    $people = [];
    foreach (hr_all("SELECT e.employee_id, e.employee_code, e.first_name, e.middle_name, e.last_name, e.hire_date, e.end_date, e.salary_amount,
                            g.sss_no, g.philhealth_no, g.pagibig_no, g.tin
                       FROM employees e LEFT JOIN employee_government_ids g ON g.employee_id = e.employee_id
                      WHERE e.employee_id IN ($marks)", array_values($employeeIds)) as $row) {
        $row = hr_decrypt_row($row, ['sss_no', 'philhealth_no', 'pagibig_no', 'tin']);
        foreach (['sss_no', 'philhealth_no', 'pagibig_no', 'tin'] as $key) {
            $value = trim((string) ($row[$key] ?? ''));
            $row[$key] = $value === '' ? '' : ($full ? $value : hr_mask($value));
        }
        $row['middle_initial'] = $row['middle_name'] ? mb_strtoupper(mb_substr($row['middle_name'], 0, 1)) . '.' : '';
        $people[$row['employee_id']] = $row;
    }
    return $people;
}

/** Released payslips of one month (by period end date), summed per employee. $runType 'Regular' or '13th Month'. */
function rem_payslip_totals(string $from, string $to, string $runType = 'Regular'): array
{
    return array_column(hr_all("SELECT ps.employee_id, MAX(ps.monthly_salary) AS monthly_salary, MAX(ps.sss_msc) AS sss_msc,
                                       SUM(ps.gross_pay) AS gross, SUM(ps.basic_pay) AS basic, SUM(ps.sss) AS sss, SUM(ps.sss_er) AS sss_er, SUM(ps.sss_ec) AS sss_ec,
                                       SUM(ps.philhealth) AS philhealth, SUM(ps.philhealth_er) AS philhealth_er, SUM(ps.pagibig) AS pagibig, SUM(ps.pagibig_er) AS pagibig_er,
                                       SUM(ps.withholding_tax) AS tax, SUM(ps.tax_adjustment) AS tax_adjustment, SUM(ps.leave_conversion_pay) AS deminimis, COUNT(*) AS payslips
                                  FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
                                 WHERE pp.status = 'Released' AND pp.run_type = ? AND pp.end_date BETWEEN ? AND ?
                                 GROUP BY ps.employee_id", [$runType, $from, $to]), null, 'employee_id');
}

/** Sort report rows by last name, then first name. */
function rem_sort(array $rows): array
{
    usort($rows, static fn (array $a, array $b): int => [$a['last_name'], $a['first_name']] <=> [$b['last_name'], $b['first_name']]);
    return $rows;
}

/** SSS contribution list (R3 layout): SS and MPF parts of the employee and employer shares, and EC. */
function rem_sss(string $from, string $to): array
{
    $totals = rem_payslip_totals($from, $to);
    $people = rem_people(array_keys($totals));
    $threshold = hr_setting('sss_mpf_threshold', 20000);
    $rows = [];
    foreach ($totals as $employeeId => $t) {
        $msc = (float) $t['sss_msc'];
        $mpfShare = $msc > $threshold && $msc > 0 ? ($msc - $threshold) / $msc : 0.0; // part of the credit above the SS ceiling
        $ee = (float) $t['sss'];
        $er = (float) $t['sss_er'];
        $rows[] = $people[$employeeId] + [
            'msc' => $msc,
            'ss_ee' => round($ee * (1 - $mpfShare), 2), 'ss_er' => round($er * (1 - $mpfShare), 2), 'ec' => (float) $t['sss_ec'],
            'mpf_ee' => round($ee * $mpfShare, 2), 'mpf_er' => round($er * $mpfShare, 2),
            'total' => round($ee + $er + (float) $t['sss_ec'], 2),
        ];
    }
    return rem_sort($rows);
}

function rem_philhealth(string $from, string $to): array
{
    $totals = rem_payslip_totals($from, $to);
    $people = rem_people(array_keys($totals));
    $rows = [];
    foreach ($totals as $employeeId => $t) {
        $rows[] = $people[$employeeId] + ['monthly_salary' => (float) $t['monthly_salary'], 'ee' => (float) $t['philhealth'], 'er' => (float) $t['philhealth_er'],
            'total' => round((float) $t['philhealth'] + (float) $t['philhealth_er'], 2)];
    }
    return rem_sort($rows);
}

function rem_pagibig(string $from, string $to): array
{
    $totals = rem_payslip_totals($from, $to);
    $people = rem_people(array_keys($totals));
    $rows = [];
    foreach ($totals as $employeeId => $t) {
        $rows[] = $people[$employeeId] + ['compensation' => min(hr_setting('pagibig_max_base', 10000), (float) $t['monthly_salary']),
            'ee' => (float) $t['pagibig'], 'er' => (float) $t['pagibig_er'], 'total' => round((float) $t['pagibig'] + (float) $t['pagibig_er'], 2)];
    }
    return rem_sort($rows);
}

/** Agency loan amortizations deducted in released payrolls of the month. */
function rem_loans(string $agency, string $from, string $to): array
{
    $agencySql = LOAN_AGENCY_SQL;
    $loans = hr_all("SELECT l.employee_id, l.loan_type, $agencySql AS agency, l.reference_no, l.loan_no, SUM(d.amount) AS amount
                       FROM employee_loan_deductions d JOIN employee_loans l ON l.loan_id = d.loan_id JOIN payroll_periods pp ON pp.period_id = d.period_id
                       " . LOAN_TYPE_JOIN . "
                      WHERE pp.status = 'Released' AND pp.end_date BETWEEN ? AND ? AND " . LOAN_CATEGORY_SQL . " = 'Government'
                        AND (CASE WHEN $agencySql IN ('SSS', 'Pag-IBIG') THEN $agencySql ELSE 'Other' END) = ?
                      GROUP BY l.loan_id", [$from, $to, $agency]);
    $people = rem_people(array_values(array_unique(array_column($loans, 'employee_id'))));
    $rows = [];
    foreach ($loans as $loan) {
        $rows[] = $people[$loan['employee_id']] + $loan;
    }
    return rem_sort($rows);
}

/**
 * BIR 1601-C for a month: the return's lines and a per-employee schedule.
 * Non-taxable: 13th-month pay up to the ceiling and the employee's SSS, PhilHealth and Pag-IBIG.
 */
function rem_bir_1601c(string $from, string $to): array
{
    $regular = rem_payslip_totals($from, $to);
    $thirteenth = rem_payslip_totals($from, $to, '13th Month');
    $exempt = hr_setting('thirteenth_month_tax_exempt', 90000);
    $people = rem_people(array_values(array_unique(array_merge(array_keys($regular), array_keys($thirteenth)))));
    $schedule = [];
    foreach ($people as $employeeId => $person) {
        $r = $regular[$employeeId] ?? null;
        $bonus = (float) ($thirteenth[$employeeId]['gross'] ?? 0);
        $gross = (float) ($r['gross'] ?? 0) + $bonus;
        $statutory = (float) ($r['sss'] ?? 0) + (float) ($r['philhealth'] ?? 0) + (float) ($r['pagibig'] ?? 0);
        $bonusExempt = min($bonus, $exempt);
        $deminimis = (float) ($r['deminimis'] ?? 0); // unused SIL converted to cash (HR3 leave year)
        $schedule[] = $person + [
            'gross' => round($gross, 2), 'thirteenth_exempt' => round($bonusExempt, 2), 'statutory' => round($statutory, 2), 'deminimis' => round($deminimis, 2),
            'taxable' => round($gross - $bonusExempt - $statutory - $deminimis, 2), 'tax' => (float) ($r['tax'] ?? 0), 'adjustment' => (float) ($r['tax_adjustment'] ?? 0),
        ];
    }
    $sum = static fn (string $key): float => round(array_sum(array_column($schedule, $key)), 2);
    $lines = [
        ['14', 'Total amount of compensation', $sum('gross')],
        ['15', 'Statutory minimum wage of minimum wage earners (MWE)', 0.0],
        ['16', 'Holiday, overtime, night differential and hazard pay of MWE', 0.0],
        ['17', '13th-month pay and other benefits (non-taxable, up to ' . hr_money($exempt) . ')', $sum('thirteenth_exempt')],
        ['18', 'De minimis benefits (monetized unused leave)', $sum('deminimis')],
        ['19', 'SSS, PhilHealth and Pag-IBIG contributions (employee share)', $sum('statutory')],
        ['20', 'Other non-taxable compensation', 0.0],
        ['21', 'Total non-taxable compensation (15 to 20)', round($sum('thirteenth_exempt') + $sum('deminimis') + $sum('statutory'), 2)],
        ['22', 'Total taxable compensation (14 less 21)', $sum('taxable')],
        ['25', 'Total taxes withheld', $sum('tax')],
        ['26', 'Adjustment of taxes withheld (year-end adjustment)', $sum('adjustment')],
        ['27', 'Taxes withheld for remittance (25 plus 26)', round($sum('tax') + $sum('adjustment'), 2)],
    ];
    return ['lines' => $lines, 'schedule' => rem_sort($schedule)];
}

/**
 * Alphalist of employees for a year (BIR 1604-C schedule): compensation, non-taxable parts, taxable compensation,
 * tax due by the annual table, tax withheld during the year and the year-end adjustment.
 */
function rem_alphalist(int $year): array
{
    $from = "$year-01-01";
    $to = "$year-12-31";
    $regular = rem_payslip_totals($from, $to);
    $thirteenth = rem_payslip_totals($from, $to, '13th Month');
    $exempt = hr_setting('thirteenth_month_tax_exempt', 90000);
    $people = rem_people(array_values(array_unique(array_merge(array_keys($regular), array_keys($thirteenth)))));
    $rows = [];
    foreach ($people as $employeeId => $person) {
        $r = $regular[$employeeId] ?? [];
        $bonus = (float) ($thirteenth[$employeeId]['gross'] ?? 0);
        $statutory = (float) ($r['sss'] ?? 0) + (float) ($r['philhealth'] ?? 0) + (float) ($r['pagibig'] ?? 0);
        $taxable = round((float) ($r['gross'] ?? 0) - $statutory + max(0, $bonus - $exempt), 2);
        $due = hr4_annual_tax($taxable);
        $withheld = (float) ($r['tax'] ?? 0);
        $adjustment = (float) ($r['tax_adjustment'] ?? 0);
        $rows[] = $person + [
            'from' => max($from, (string) ($person['hire_date'] ?: $from)), 'to' => min($to, (string) ($person['end_date'] ?: $to)),
            'gross' => round((float) ($r['gross'] ?? 0) + $bonus, 2), 'nontaxable_13th' => round(min($bonus, $exempt), 2), 'statutory' => round($statutory, 2),
            'taxable' => $taxable, 'tax_due' => $due, 'withheld' => round($withheld, 2), 'adjustment' => round($adjustment, 2),
            'difference' => round($due - $withheld - $adjustment, 2),
        ];
    }
    return rem_sort($rows);
}

/** Employer details printed on the reports. */
function rem_employer(): array
{
    $keys = ['employer_name', 'employer_address', 'employer_tin', 'employer_rdo', 'employer_sss_no', 'employer_philhealth_no', 'employer_pagibig_no'];
    return array_combine($keys, array_map(static fn ($key) => erp_setting($key, ''), $keys));
}
