<?php

namespace Atiera\Hr4\Payroll;

/**
 * HR4 Payroll → Rates: the payroll settings (SSS, PhilHealth, Pag-IBIG and other rates) and the withholding tax
 * brackets, per payslip and per year. Only payroll approvers change them (checked by the controller,
 * app/Http/Controllers/Hr4/Payroll/ContributionsController.php), so whoever runs payroll cannot change rates.
 *
 * Needs app/Support/hr4/hr4.php.
 */
final class PayrollRateService
{
    /** The monthly salary the page uses to show an example payslip. */
    public const EXAMPLE_SALARY = 18000;

    public function settings(): array
    {
        return hr_all('SELECT * FROM payroll_settings ORDER BY setting_key');
    }

    /** Withholding tax brackets per payslip. */
    public function taxBrackets(): array
    {
        return hr_all('SELECT * FROM tax_brackets ORDER BY lower_bound');
    }

    /** Yearly withholding tax brackets (year-end adjustment). */
    public function annualTaxBrackets(): array
    {
        return hr_all('SELECT * FROM annual_tax_brackets ORDER BY lower_bound');
    }

    /**
     * Save the form in one transaction. $settings is setting_key => value; $brackets and $annual are
     * bracket_id => ['lower', 'base', 'rate' (percent)]. Values that are not numbers are skipped.
     */
    public function save(array $settings, array $brackets, array $annual): void
    {
        hr_tx(function () use ($settings, $brackets, $annual) {
            foreach ($settings as $key => $value) {
                if (is_numeric($value)) {
                    hr_exec('UPDATE payroll_settings SET value = ? WHERE setting_key = ?', [(float) $value, (string) $key]);
                }
            }
            foreach ($brackets as $id => $row) {
                if (self::isBracket($row)) {
                    hr_exec('UPDATE tax_brackets SET lower_bound = ?, base_tax = ?, rate = ? WHERE bracket_id = ?', [(float) $row['lower'], (float) $row['base'], (float) $row['rate'] / 100, (string) $id]);
                }
            }
            foreach ($annual as $id => $row) {
                if (self::isBracket($row)) {
                    hr_exec('UPDATE annual_tax_brackets SET lower_bound = ?, base_tax = ?, rate = ? WHERE bracket_id = ?', [(float) $row['lower'], (float) $row['base'], (float) $row['rate'] / 100, (string) $id]);
                }
            }
        });
        hr_audit('hr4.payroll.rates_update', ['settings' => array_keys($settings)]);
    }

    /**
     * What one semi-monthly payslip of $monthlySalary deducts: 'statutory' (sss, philhealth, pagibig),
     * 'employer' (sss_er, sss_ec, philhealth_er, pagibig_er) and 'tax'.
     */
    public function example(float $monthlySalary): array
    {
        $statutory = hr4_statutory($monthlySalary);
        return [
            'statutory' => $statutory,
            'employer' => hr4_employer_shares($monthlySalary),
            'tax' => hr4_withholding_tax($monthlySalary / 2 - array_sum($statutory)),
        ];
    }

    private static function isBracket($row): bool
    {
        return is_array($row) && is_numeric($row['lower'] ?? null) && is_numeric($row['base'] ?? null) && is_numeric($row['rate'] ?? null);
    }
}
