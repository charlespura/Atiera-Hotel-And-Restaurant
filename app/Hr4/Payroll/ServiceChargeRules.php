<?php

namespace App\Hr4\Payroll;

use App\Support\Db;

/**
 * Service charge (RA 11360, the Service Charge Law), ported from legacy app/Hr4/Payroll/service-charge.php: CORE2
 * collects it, HR4 payroll shares it, FIN books it.
 *
 *   Collect  dine-in and room-service bills and banquets carry the service charge (erp_settings). The part without
 *            VAT is what is shared.
 *   Share    each regular payroll shares 100% of what is available equally among the covered employees by days
 *            worked: available = everything collected up to the period's last day, minus what other regular
 *            payrolls already shared. Covered = in that payroll and not in a managerial position. Days worked =
 *            days with a completed clock-in (HR3 attendance). Shares are rounded down to the centavo; the remainder
 *            waits for the next payroll.
 *
 * The settings come from erp_settings only, as legacy erp_setting() reads them.
 */
class ServiceChargeRules
{
    /** @var array<string, string>|null */
    private ?array $settings = null;

    public static function round(float|int|string|null $value): float
    {
        return round((float) $value + 0.0, 2);
    }

    public function setting(string $key, string $default = ''): string
    {
        $this->settings ??= array_column(Db::all('SELECT setting_key, value FROM erp_settings'), 'value', 'setting_key');

        return (string) ($this->settings[$key] ?? $default);
    }

    /** Forget the settings read so far (after they are saved). */
    public function refresh(): void
    {
        $this->settings = null;
    }

    public function rate(): float
    {
        $value = $this->setting('service_charge_rate', '0.1');

        return max(0.0, min(0.5, is_numeric($value) ? (float) $value : 0.10));
    }

    /**
     * Bill types that carry the service charge.
     *
     * @return list<string>
     */
    public function orderTypes(): array
    {
        return array_values(array_intersect(
            array_map('trim', explode(',', $this->setting('service_charge_order_types', 'Dine-in,Room service'))),
            ['Dine-in', 'Take-out', 'Room service'],
        ));
    }

    public function appliesToBanquets(): bool
    {
        return $this->rate() > 0 && $this->setting('service_charge_banquets', '1') === '1';
    }

    /** Service charge without VAT billed between two dates (closed restaurant bills and completed banquets). */
    public function collected(?string $from, string $to): float
    {
        $orders = (float) Db::val("SELECT COALESCE(SUM(service_charge_net), 0) FROM rest_orders WHERE status IN ('Paid', 'Charged to room')
                                     AND DATE(closed_at) <= ? AND (? IS NULL OR DATE(closed_at) >= ?)", [$to, $from, $from]);
        $events = (float) Db::val("SELECT COALESCE(SUM(service_charge_net), 0) FROM rest_events WHERE status = 'Completed'
                                     AND event_date <= ? AND (? IS NULL OR event_date >= ?)", [$to, $from, $from]);

        return self::round($orders + $events);
    }

    /**
     * Days with a completed clock-in, per user, in the period: [user_id => days].
     *
     * @param list<mixed> $userIds
     * @return array<array-key, float>
     */
    public function daysWorked(array $userIds, string $start, string $end): array
    {
        $userIds = array_values(array_filter(array_map('strval', $userIds)));
        if (! $userIds) {
            return [];
        }
        $marks = implode(', ', array_fill(0, count($userIds), '?'));

        return array_map('floatval', array_column(Db::all("SELECT user_id, COUNT(DISTINCT DATE(clock_in)) AS days FROM attendance
                WHERE user_id IN ($marks) AND clock_out IS NOT NULL AND clock_in BETWEEN ? AND ?
                GROUP BY user_id", [...$userIds, "$start 00:00:00", "$end 23:59:59"]), 'days', 'user_id'));
    }

    /**
     * Shares for one regular payroll period. $employees: rows with employee_id and user_id (the payroll's employees).
     * Returns ['shares' => [employee_id => ['amount' => x, 'days' => d]], 'pool' => the service_charge_pools row].
     *
     * @param list<array<string, mixed>> $employees
     * @param array<string, mixed> $period
     * @return array<string, array<mixed>>
     */
    public function distribution(array $period, array $employees): array
    {
        $available = self::round(max(0, $this->collected(null, $period['end_date'])
            - (float) Db::val("SELECT COALESCE(SUM(ps.service_charge), 0) FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
                                WHERE pp.run_type = 'Regular' AND ps.period_id <> ?", [$period['period_id']])));
        $ids = array_column($employees, 'employee_id');
        $managerial = [];
        if ($ids) {
            $marks = implode(', ', array_fill(0, count($ids), '?'));
            $managerial = array_flip(array_column(Db::all("SELECT e.employee_id FROM employees e JOIN positions p ON p.position_id = e.position_id
                                                          WHERE p.is_managerial = 1 AND e.employee_id IN ($marks)", $ids), 'employee_id'));
        }
        $covered = array_values(array_filter($employees, static fn (array $e): bool => ! isset($managerial[$e['employee_id']])));
        $days = $this->daysWorked(array_column($covered, 'user_id'), $period['start_date'], $period['end_date']);
        $totalDays = 0.0;
        foreach ($covered as $employee) {
            $totalDays += $days[(string) $employee['user_id']] ?? 0;
        }
        $perDay = $totalDays > 0 ? $available / $totalDays : 0.0;
        $shares = [];
        $distributed = 0.0;
        foreach ($covered as $employee) {
            $worked = $days[(string) $employee['user_id']] ?? 0;
            if ($worked <= 0) {
                continue;
            }
            $amount = floor($perDay * $worked * 100 + 1e-6) / 100; // rounded down: never more than was collected
            $shares[$employee['employee_id']] = ['amount' => $amount, 'days' => $worked];
            $distributed += $amount;
        }
        $distributed = self::round($distributed);

        return ['shares' => $shares, 'pool' => [
            'period_id' => $period['period_id'], 'collected' => $this->collected($period['start_date'], $period['end_date']), 'available' => $available,
            'distributed' => $distributed, 'carried' => self::round($available - $distributed), 'covered_count' => count($shares),
            'total_days' => $totalDays, 'per_day' => round($perDay, 4),
        ]];
    }

    /** @param array<mixed> $pool */
    public function savePool(array $pool): void
    {
        Db::exec(
            'REPLACE INTO service_charge_pools (period_id, collected, available, distributed, carried, covered_count, total_days, per_day, computed_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())',
            [$pool['period_id'], $pool['collected'], $pool['available'], $pool['distributed'], $pool['carried'], $pool['covered_count'], $pool['total_days'], $pool['per_day']]
        );
    }

    /** Service charge collected but not shared by any regular payroll yet (what the next payroll can share). */
    public function waiting(): float
    {
        return self::round(max(0, $this->collected(null, date('Y-m-d'))
            - (float) Db::val("SELECT COALESCE(SUM(ps.service_charge), 0) FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id WHERE pp.run_type = 'Regular'")));
    }
}
