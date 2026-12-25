<?php

namespace App\Hr4\Payroll;

use App\Support\Audit\AuditTrail;
use App\Support\Db;

/**
 * HR4 Payroll → Rates (legacy app/Hr4/Payroll/PayrollRateService.php): the payroll settings and the withholding
 * tax brackets, per payslip and per year. Only payroll approvers change them (checked by the controller).
 */
final class PayrollRateService
{
    /** The monthly salary the page uses to show an example payslip. */
    public const EXAMPLE_SALARY = 18000;

    public function __construct(private PayrollRules $rules, private AuditTrail $audit) {}

    /** @return list<array<string, mixed>> */
    public function settings(): array
    {
        return Db::all('SELECT * FROM payroll_settings ORDER BY setting_key');
    }

    /**
     * Withholding tax brackets per payslip.
     *
     * @return list<array<string, mixed>>
     */
    public function taxBrackets(): array
    {
        return Db::all('SELECT * FROM tax_brackets ORDER BY lower_bound');
    }

    /**
     * Yearly withholding tax brackets (year-end adjustment).
     *
     * @return list<array<string, mixed>>
     */
    public function annualTaxBrackets(): array
    {
        return Db::all('SELECT * FROM annual_tax_brackets ORDER BY lower_bound');
    }

    /**
     * Save the form in one transaction. $settings is setting_key => value; $brackets and $annual are
     * bracket_id => ['lower', 'base', 'rate' (percent)]. Values that are not numbers are skipped.
     *
     * @param array<mixed> $annual
     * @param array<mixed> $brackets
     * @param array<mixed> $settings
     */
    public function save(array $settings, array $brackets, array $annual): void
    {
        Db::tx(function () use ($settings, $brackets, $annual) {
            foreach ($settings as $key => $value) {
                if (is_numeric($value)) {
                    Db::exec('UPDATE payroll_settings SET value = ? WHERE setting_key = ?', [(float) $value, (string) $key]);
                }
            }
            foreach (['tax_brackets' => $brackets, 'annual_tax_brackets' => $annual] as $table => $rows) {
                foreach ($rows as $id => $row) {
                    if (self::isBracket($row)) {
                        Db::exec("UPDATE $table SET lower_bound = ?, base_tax = ?, rate = ? WHERE bracket_id = ?", [(float) $row['lower'], (float) $row['base'], (float) $row['rate'] / 100, (string) $id]);
                    }
                }
            }
        });
        $this->rules->refresh();
        $this->audit->log('hr4.payroll.rates_update', ['settings' => array_keys($settings)]);
    }

    /**
     * What one semi-monthly payslip of $monthlySalary deducts: 'statutory' (sss, philhealth, pagibig),
     * 'employer' (sss_er, sss_ec, philhealth_er, pagibig_er) and 'tax'.
     *
     * @return array<string, mixed>
     */
    public function example(float $monthlySalary): array
    {
        $statutory = $this->rules->statutory($monthlySalary);

        return [
            'statutory' => $statutory,
            'employer' => $this->rules->employerShares($monthlySalary),
            'tax' => $this->rules->withholdingTax($monthlySalary / 2 - array_sum($statutory)),
        ];
    }

    private static function isBracket(mixed $row): bool
    {
        return is_array($row) && is_numeric($row['lower'] ?? null) && is_numeric($row['base'] ?? null) && is_numeric($row['rate'] ?? null);
    }
}
