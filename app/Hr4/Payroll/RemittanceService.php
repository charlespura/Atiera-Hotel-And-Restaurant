<?php

namespace Atiera\Hr4\Payroll;

/**
 * HR4 Payroll → Remittances: the monthly SSS, PhilHealth, Pag-IBIG and BIR 1601-C reports and the yearly BIR
 * alphalist, built from released payslips only. Each report's columns come from app/Hr4/Payroll/remittances.php;
 * this class picks the report of a tab and keeps the employer's registration numbers.
 *
 * Needs app/Hr4/Payroll/remittances.php.
 */
final class RemittanceService
{
    /** Tab => [title, badge] in the format erp_tabs() takes. */
    public const TABS = [
        'sss' => ['SSS contributions (R3)', null], 'sss_loans' => ['SSS loans', null], 'philhealth' => ['PhilHealth RF-1', null],
        'pagibig' => ['Pag-IBIG MCRF', null], 'pagibig_loans' => ['Pag-IBIG loans', null], 'other_loans' => ['Other loans', null],
        'bir' => ['BIR 1601-C', null], 'alphalist' => ['Alphalist (year)', null],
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

    /**
     * The report of one tab: 'rows' (one per employee or loan) and, for BIR 1601-C, 'bir' (the whole form).
     * Monthly reports cover $from to $to; the alphalist covers $year.
     */
    public function report(string $tab, string $from, string $to, int $year): array
    {
        switch ($tab) {
            case 'sss':
                return ['rows' => rem_sss($from, $to), 'bir' => null];
            case 'sss_loans':
                return ['rows' => rem_loans('SSS', $from, $to), 'bir' => null];
            case 'philhealth':
                return ['rows' => rem_philhealth($from, $to), 'bir' => null];
            case 'pagibig':
                return ['rows' => rem_pagibig($from, $to), 'bir' => null];
            case 'pagibig_loans':
                return ['rows' => rem_loans('Pag-IBIG', $from, $to), 'bir' => null];
            case 'other_loans':
                return ['rows' => rem_loans('Other', $from, $to), 'bir' => null];
            case 'bir':
                $bir = rem_bir_1601c($from, $to);
                return ['rows' => $bir['schedule'], 'bir' => $bir];
            default:
                return ['rows' => rem_alphalist($year), 'bir' => null];
        }
    }

    /** Payroll periods in the dates that are not released yet, so the report leaves them out. */
    public function unreleased(string $from, string $to): array
    {
        return rem_unreleased($from, $to);
    }

    /** The employer's name, address and registration numbers, by setting key. */
    public function employer(): array
    {
        return rem_employer();
    }

    /** Save the employer details ($values by setting key; each at most 255 characters). */
    public function saveEmployer(array $values): void
    {
        $before = $this->employer();
        $after = [];
        foreach (array_keys($before) as $key) {
            $after[$key] = mb_substr((string) ($values[$key] ?? ''), 0, 255);
            hr_exec('INSERT INTO erp_settings (setting_key, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$key, $after[$key]]);
        }
        hr_audit('hr4.remittance.employer', [], null, ['before' => $before, 'after' => $after]);
    }
}
