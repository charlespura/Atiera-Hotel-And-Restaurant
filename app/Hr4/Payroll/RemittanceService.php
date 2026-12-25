<?php

namespace App\Hr4\Payroll;

use App\Hr4\Loans\LoanAccounts;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\FieldCrypto;
use App\Support\Format;
use Illuminate\Support\Facades\DB as LaravelDB;

/**
 * HR4 Payroll → Remittances (legacy app/Hr4/Payroll/RemittanceService.php and remittances.php): the monthly SSS,
 * PhilHealth, Pag-IBIG and BIR 1601-C reports and the yearly BIR alphalist, built from RELEASED payslips only, so a
 * report never shows money that was not paid. A payroll belongs to the month its period ends in. Government ID
 * numbers are shown in full only when $fullIds (employee.sensitive.view for everyone); otherwise masked.
 */
final class RemittanceService
{
    /** Tab => title. */
    public const TABS = [
        'sss' => 'SSS contributions (R3)', 'sss_loans' => 'SSS loans', 'philhealth' => 'PhilHealth RF-1',
        'pagibig' => 'Pag-IBIG MCRF', 'pagibig_loans' => 'Pag-IBIG loans', 'other_loans' => 'Other loans',
        'bir' => 'BIR 1601-C', 'alphalist' => 'Alphalist (year)',
    ];

    /** When and how each report is filed. */
    public const DUE = [
        'sss' => 'Pay by the due date for your employer number in the month after (My.SSS / PRN).',
        'sss_loans' => 'Remit with the contributions, using the loan collection list.',
        'philhealth' => 'Pay and file RF-1 through the PhilHealth EPRS by the 15th of the next month.',
        'pagibig' => 'Remit through Pag-IBIG eSRS / Virtual Pag-IBIG by the 15th of the next month.',
        'pagibig_loans' => 'Remit with the contributions (STLRF).',
        'other_loans' => 'Review payroll deductions for configured government loan agencies other than SSS and Pag-IBIG.',
        'bir' => 'File BIR Form 1601-C (eFPS or eBIRForms) by the 10th of the next month; December by January 15.',
        'alphalist' => 'Submit with BIR Form 1604-C by January 31; give each employee a BIR 2316.',
    ];

    /** The labels of the employer details form, by setting key. */
    public const EMPLOYER_FIELDS = [
        'employer_name' => 'Registered name', 'employer_address' => 'Registered address', 'employer_tin' => 'TIN', 'employer_rdo' => 'RDO code',
        'employer_sss_no' => 'SSS employer number', 'employer_philhealth_no' => 'PhilHealth employer number', 'employer_pagibig_no' => 'Pag-IBIG employer ID',
    ];

    private const IDS = ['sss_no', 'philhealth_no', 'pagibig_no', 'tin'];

    public function __construct(private PayrollRules $rules, private FieldCrypto $crypto, private AuditTrail $audit) {}

    /**
     * rem_month_bounds(): first and last day of a "YYYY-MM" month (the current month when invalid).
     *
     * @return array{string, string}
     */
    public static function monthBounds(string $month): array
    {
        if (! preg_match('/^(\d{4})-(\d{2})$/', $month, $m) || (int) $m[2] < 1 || (int) $m[2] > 12) {
            $month = date('Y-m');
        }
        $start = $month.'-01';

        return [$start, date('Y-m-t', (int) strtotime($start))];
    }

    /**
     * The report of one tab: 'rows' (one per employee or loan) and, for BIR 1601-C, 'bir' (the whole form).
     * Monthly reports cover $from to $to; the alphalist covers $year.
     *
     * @return array<string, mixed>
     */
    public function report(string $tab, string $from, string $to, int $year, bool $fullIds): array
    {
        return match ($tab) {
            'sss' => ['rows' => $this->sss($from, $to, $fullIds), 'bir' => null],
            'sss_loans' => ['rows' => $this->loans('SSS', $from, $to, $fullIds), 'bir' => null],
            'philhealth' => ['rows' => $this->philhealth($from, $to, $fullIds), 'bir' => null],
            'pagibig' => ['rows' => $this->pagibig($from, $to, $fullIds), 'bir' => null],
            'pagibig_loans' => ['rows' => $this->loans('Pag-IBIG', $from, $to, $fullIds), 'bir' => null],
            'other_loans' => ['rows' => $this->loans('Other', $from, $to, $fullIds), 'bir' => null],
            'bir' => (function () use ($from, $to, $fullIds) {
                $bir = $this->bir1601c($from, $to, $fullIds);

                return ['rows' => $bir['schedule'], 'bir' => $bir];
            })(),
            default => ['rows' => $this->alphalist($year, $fullIds), 'bir' => null],
        };
    }

    /**
     * Payroll periods in the dates that are not released yet, so the report leaves them out.
     *
     * @return list<array<string, mixed>>
     */
    public function unreleased(string $from, string $to): array
    {
        return Db::all("SELECT name, status, run_type FROM payroll_periods WHERE end_date BETWEEN ? AND ? AND status <> 'Released' ORDER BY end_date", [$from, $to]);
    }

    /**
     * The employer's name, address and registration numbers, by setting key (erp_setting, '' when unset).
     *
     * @return array<string, string>
     */
    public function employer(): array
    {
        $values = array_column(Db::all('SELECT setting_key, value FROM erp_settings'), 'value', 'setting_key');

        return array_map(static fn (string $key): string => (string) ($values[$key] ?? ''), array_combine(array_keys(self::EMPLOYER_FIELDS), array_keys(self::EMPLOYER_FIELDS)));
    }

    /**
     * Save the employer details ($values by setting key; each at most 255 characters).
     *
     * @param array<string, string> $values
     */
    public function saveEmployer(array $values): void
    {
        $before = $this->employer();
        $after = [];
        foreach (array_keys($before) as $key) {
            $after[$key] = mb_substr((string) ($values[$key] ?? ''), 0, 255);
            LaravelDB::table('erp_settings')->upsert(['setting_key' => $key, 'value' => $after[$key]], ['setting_key'], ['value']);
        }
        $this->audit->log('hr4.remittance.employer', [], ['before' => $before, 'after' => $after]);
    }

    /**
     * SSS contribution list (R3 layout): SS and MPF parts of the employee and employer shares, and EC.
     *
     * @return list<mixed>
     */
    public function sss(string $from, string $to, bool $fullIds): array
    {
        $totals = $this->payslipTotals($from, $to);
        $people = $this->people(array_keys($totals), $fullIds);
        $threshold = $this->rules->setting('sss_mpf_threshold', 20000);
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

        return self::sort($rows);
    }

    /** @return list<mixed> */
    public function philhealth(string $from, string $to, bool $fullIds): array
    {
        $totals = $this->payslipTotals($from, $to);
        $people = $this->people(array_keys($totals), $fullIds);
        $rows = [];
        foreach ($totals as $employeeId => $t) {
            $rows[] = $people[$employeeId] + ['monthly_salary' => (float) $t['monthly_salary'], 'ee' => (float) $t['philhealth'], 'er' => (float) $t['philhealth_er'],
                'total' => round((float) $t['philhealth'] + (float) $t['philhealth_er'], 2)];
        }

        return self::sort($rows);
    }

    /** @return list<mixed> */
    public function pagibig(string $from, string $to, bool $fullIds): array
    {
        $totals = $this->payslipTotals($from, $to);
        $people = $this->people(array_keys($totals), $fullIds);
        $rows = [];
        foreach ($totals as $employeeId => $t) {
            $rows[] = $people[$employeeId] + ['compensation' => min($this->rules->setting('pagibig_max_base', 10000), (float) $t['monthly_salary']),
                'ee' => (float) $t['pagibig'], 'er' => (float) $t['pagibig_er'], 'total' => round((float) $t['pagibig'] + (float) $t['pagibig_er'], 2)];
        }

        return self::sort($rows);
    }

    /**
     * Agency loan amortizations deducted in released payrolls of the month ($agency SSS, Pag-IBIG or Other).
     *
     * @return list<mixed>
     */
    public function loans(string $agency, string $from, string $to, bool $fullIds): array
    {
        $agencySql = LoanAccounts::AGENCY_SQL;
        $loans = Db::all("SELECT l.employee_id, l.loan_type, $agencySql AS agency, l.reference_no, l.loan_no, SUM(d.amount) AS amount
                            FROM employee_loan_deductions d JOIN employee_loans l ON l.loan_id = d.loan_id JOIN payroll_periods pp ON pp.period_id = d.period_id
                            ".LoanAccounts::TYPE_JOIN."
                           WHERE pp.status = 'Released' AND pp.end_date BETWEEN ? AND ? AND ".LoanAccounts::CATEGORY_SQL." = 'Government'
                             AND (CASE WHEN $agencySql IN ('SSS', 'Pag-IBIG') THEN $agencySql ELSE 'Other' END) = ?
                           GROUP BY l.loan_id, l.employee_id, l.loan_type, agency, l.reference_no, l.loan_no", [$from, $to, $agency]);
        $people = $this->people(array_values(array_unique(array_column($loans, 'employee_id'))), $fullIds);
        $rows = [];
        foreach ($loans as $loan) {
            $rows[] = $people[$loan['employee_id']] + $loan;
        }

        return self::sort($rows);
    }

    /**
     * BIR 1601-C for a month: the return's lines and a per-employee schedule.
     * Non-taxable: 13th-month pay up to the ceiling and the employee's SSS, PhilHealth and Pag-IBIG.
     *
     * @return array<string, list<mixed>>
     */
    public function bir1601c(string $from, string $to, bool $fullIds): array
    {
        $regular = $this->payslipTotals($from, $to);
        $thirteenth = $this->payslipTotals($from, $to, '13th Month');
        $exempt = $this->rules->setting('thirteenth_month_tax_exempt', 90000);
        $people = $this->people(array_values(array_unique(array_merge(array_keys($regular), array_keys($thirteenth)))), $fullIds);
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
            ['17', '13th-month pay and other benefits (non-taxable, up to '.Format::money($exempt).')', $sum('thirteenth_exempt')],
            ['18', 'De minimis benefits (monetized unused leave)', $sum('deminimis')],
            ['19', 'SSS, PhilHealth and Pag-IBIG contributions (employee share)', $sum('statutory')],
            ['20', 'Other non-taxable compensation', 0.0],
            ['21', 'Total non-taxable compensation (15 to 20)', round($sum('thirteenth_exempt') + $sum('deminimis') + $sum('statutory'), 2)],
            ['22', 'Total taxable compensation (14 less 21)', $sum('taxable')],
            ['25', 'Total taxes withheld', $sum('tax')],
            ['26', 'Adjustment of taxes withheld (year-end adjustment)', $sum('adjustment')],
            ['27', 'Taxes withheld for remittance (25 plus 26)', round($sum('tax') + $sum('adjustment'), 2)],
        ];

        return ['lines' => $lines, 'schedule' => self::sort($schedule)];
    }

    /**
     * Alphalist of employees for a year (BIR 1604-C schedule): compensation, non-taxable parts, taxable compensation,
     * tax due by the annual table, tax withheld during the year and the year-end adjustment.
     *
     * @return list<mixed>
     */
    public function alphalist(int $year, bool $fullIds): array
    {
        $from = "$year-01-01";
        $to = "$year-12-31";
        $regular = $this->payslipTotals($from, $to);
        $thirteenth = $this->payslipTotals($from, $to, '13th Month');
        $exempt = $this->rules->setting('thirteenth_month_tax_exempt', 90000);
        $people = $this->people(array_values(array_unique(array_merge(array_keys($regular), array_keys($thirteenth)))), $fullIds);
        $rows = [];
        foreach ($people as $employeeId => $person) {
            $r = $regular[$employeeId] ?? [];
            $bonus = (float) ($thirteenth[$employeeId]['gross'] ?? 0);
            $statutory = (float) ($r['sss'] ?? 0) + (float) ($r['philhealth'] ?? 0) + (float) ($r['pagibig'] ?? 0);
            $taxable = round((float) ($r['gross'] ?? 0) - $statutory + max(0, $bonus - $exempt), 2);
            $due = $this->rules->annualTax($taxable);
            $withheld = (float) ($r['tax'] ?? 0);
            $adjustment = (float) ($r['tax_adjustment'] ?? 0);
            $rows[] = $person + [
                'from' => max($from, (string) ($person['hire_date'] ?: $from)), 'to' => min($to, (string) ($person['end_date'] ?: $to)),
                'gross' => round((float) ($r['gross'] ?? 0) + $bonus, 2), 'nontaxable_13th' => round(min($bonus, $exempt), 2), 'statutory' => round($statutory, 2),
                'taxable' => $taxable, 'tax_due' => $due, 'withheld' => round($withheld, 2), 'adjustment' => round($adjustment, 2),
                'difference' => round($due - $withheld - $adjustment, 2),
            ];
        }

        return self::sort($rows);
    }

    /**
     * Employee name parts and government numbers (decrypted, masked unless $fullIds), by employee.
     *
     * @param array<array-key, mixed> $employeeIds
     * @return array<array-key, array<string, mixed>>
     */
    private function people(array $employeeIds, bool $fullIds): array
    {
        if (! $employeeIds) {
            return [];
        }
        $marks = implode(', ', array_fill(0, count($employeeIds), '?'));
        $people = [];
        foreach (Db::all("SELECT e.employee_id, e.employee_code, e.first_name, e.middle_name, e.last_name, e.hire_date, e.end_date, e.salary_amount,
                                 g.sss_no, g.philhealth_no, g.pagibig_no, g.tin
                            FROM employees e LEFT JOIN employee_government_ids g ON g.employee_id = e.employee_id
                           WHERE e.employee_id IN ($marks)", array_values($employeeIds)) as $row) {
            $row = $this->crypto->decryptRow($row, self::IDS);
            foreach (self::IDS as $key) {
                $value = trim((string) ($row[$key] ?? ''));
                $row[$key] = $value === '' ? '' : ($fullIds ? $value : $this->crypto->mask($value));
            }
            $row['middle_initial'] = $row['middle_name'] ? mb_strtoupper(mb_substr($row['middle_name'], 0, 1)).'.' : '';
            $people[$row['employee_id']] = $row;
        }

        return $people;
    }

    /**
     * Released payslips of one month (by period end date), summed per employee. $runType 'Regular' or '13th Month'.
     *
     * @return array<array-key, array<string, mixed>>
     */
    private function payslipTotals(string $from, string $to, string $runType = 'Regular'): array
    {
        return array_column(Db::all("SELECT ps.employee_id, MAX(ps.monthly_salary) AS monthly_salary, MAX(ps.sss_msc) AS sss_msc,
                                            SUM(ps.gross_pay) AS gross, SUM(ps.basic_pay) AS basic, SUM(ps.sss) AS sss, SUM(ps.sss_er) AS sss_er, SUM(ps.sss_ec) AS sss_ec,
                                            SUM(ps.philhealth) AS philhealth, SUM(ps.philhealth_er) AS philhealth_er, SUM(ps.pagibig) AS pagibig, SUM(ps.pagibig_er) AS pagibig_er,
                                            SUM(ps.withholding_tax) AS tax, SUM(ps.tax_adjustment) AS tax_adjustment, SUM(ps.leave_conversion_pay) AS deminimis, COUNT(*) AS payslips
                                       FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
                                      WHERE pp.status = 'Released' AND pp.run_type = ? AND pp.end_date BETWEEN ? AND ?
                                      GROUP BY ps.employee_id", [$runType, $from, $to]), null, 'employee_id');
    }

    /**
     * Sort report rows by last name, then first name.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<mixed>
     */
    private static function sort(array $rows): array
    {
        usort($rows, static fn (array $a, array $b): int => [$a['last_name'], $a['first_name']] <=> [$b['last_name'], $b['first_name']]);

        return $rows;
    }
}
