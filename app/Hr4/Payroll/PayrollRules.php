<?php

namespace App\Hr4\Payroll;

use App\Support\Db;

/**
 * The payroll arithmetic from legacy app/Hr4/hr4.php: payroll settings (hr_setting), government contributions,
 * withholding and annual tax, day overlaps and night hours. Each method keeps the legacy rounding, so the
 * amounts match the old pages to the centavo. Settings are read once per instance, as hr_setting() read them
 * once per request.
 */
class PayrollRules
{
    /** @var array<string, float>|null */
    private ?array $settings = null;

    /** hr_setting(): a payroll setting as a number, or $default when it is not set. */
    public function setting(string $key, float $default = 0.0): float
    {
        if ($this->settings === null) {
            $this->settings = [];
            foreach (Db::all('SELECT setting_key, value FROM payroll_settings') as $row) {
                $this->settings[$row['setting_key']] = (float) $row['value'];
            }
        }

        return $this->settings[$key] ?? $default;
    }

    /** Forget the settings read so far (after the rates change). */
    public function refresh(): void
    {
        $this->settings = null;
    }

    /** hr4_overlap_days(): days that [aStart, aEnd] and [bStart, bEnd] share, both ends counted. */
    public static function overlapDays(string $aStart, string $aEnd, string $bStart, string $bEnd): int
    {
        $start = max(strtotime($aStart), strtotime($bStart));
        $end = min(strtotime($aEnd), strtotime($bEnd));

        return $end >= $start ? (int) round(($end - $start) / 86400) + 1 : 0;
    }

    /** hr4_night_hours(): hours of [in, out] that fall between 22:00 and 06:00. */
    public static function nightHours(int $in, int $out): float
    {
        $hours = 0.0;
        for ($day = (int) strtotime(date('Y-m-d', $in).' -1 day'); $day <= $out; $day += 86400) {
            $windowStart = (int) strtotime(date('Y-m-d', $day).' 22:00:00');
            $windowEnd = $windowStart + 8 * 3600;
            $hours += max(0, min($out, $windowEnd) - max($in, $windowStart)) / 3600;
        }

        return round($hours, 2);
    }

    /**
     * hr4_statutory(): employee share of SSS, PhilHealth and Pag-IBIG for one semi-monthly payslip.
     *
     * @return array<string, float>
     */
    public function statutory(float $monthly): array
    {
        [$msc, $philhealthBase, $pagibigBase] = $this->bases($monthly);

        return [
            'sss' => round($msc * $this->setting('sss_employee_rate', 0.05) / 2, 2),
            'philhealth' => round($philhealthBase * $this->setting('philhealth_employee_rate', 0.025) / 2, 2),
            'pagibig' => round($pagibigBase * $this->setting('pagibig_employee_rate', 0.02) / 2, 2),
        ];
    }

    /**
     * hr4_employer_shares(): employer share of SSS (with EC), PhilHealth and Pag-IBIG for one semi-monthly
     * payslip, and the SSS monthly salary credit (msc). Paid by ATIERA on top of the salary, never deducted.
     *
     * @return array<string, float>
     */
    public function employerShares(float $monthly): array
    {
        [$msc, $philhealthBase, $pagibigBase] = $this->bases($monthly);
        $ec = $msc >= $this->setting('sss_ec_threshold', 15000) ? $this->setting('sss_ec_high', 30) : $this->setting('sss_ec_low', 10);

        return [
            'msc' => (float) $msc,
            'sss_er' => round($msc * $this->setting('sss_employer_rate', 0.10) / 2, 2),
            'sss_ec' => round($ec / 2, 2),
            'philhealth_er' => round($philhealthBase * $this->setting('philhealth_employer_rate', 0.025) / 2, 2),
            'pagibig_er' => round($pagibigBase * $this->setting('pagibig_employer_rate', 0.02) / 2, 2),
        ];
    }

    /** hr4_withholding_tax(): BIR semi-monthly withholding tax on a taxable amount. */
    public function withholdingTax(float $taxable): float
    {
        return self::bracketTax('tax_brackets', $taxable);
    }

    /** hr4_annual_tax(): BIR annual income tax (annual_tax_brackets) on a year's taxable compensation. */
    public function annualTax(float $taxable): float
    {
        return self::bracketTax('annual_tax_brackets', $taxable);
    }

    /** @return array{0: float, 1: float, 2: float} SSS monthly salary credit, PhilHealth base and Pag-IBIG base */
    private function bases(float $monthly): array
    {
        return [
            min($this->setting('sss_msc_max', 35000), max($this->setting('sss_msc_min', 5000), round($monthly / 500) * 500)),
            min($this->setting('philhealth_ceiling', 100000), max($this->setting('philhealth_floor', 10000), $monthly)),
            min($this->setting('pagibig_max_base', 10000), $monthly),
        ];
    }

    private static function bracketTax(string $table, float $taxable): float
    {
        $bracket = Db::one("SELECT * FROM $table WHERE lower_bound <= ? ORDER BY lower_bound DESC LIMIT 1", [max(0, $taxable)]);
        if (! $bracket) {
            return 0.0;
        }

        return round(max(0, (float) $bracket['base_tax'] + ($taxable - (float) $bracket['lower_bound']) * (float) $bracket['rate']), 2);
    }
}
