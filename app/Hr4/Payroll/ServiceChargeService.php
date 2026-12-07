<?php

namespace Atiera\Hr4\Payroll;

/**
 * HR4 Payroll → Service charge (RA 11360, the Service Charge Law; the rules are in app/Support/hr4/service-charge.php):
 * what CORE2 collected, what each payroll shared and with whom, and which positions are managerial (not covered).
 * Only the HR head (payroll.approve, checked by app/Http/Controllers/Hr4/Payroll/ServiceChargeController.php) changes
 * the rate, which bills carry it, and which positions are managerial.
 *
 * Needs app/Support/hr4/hr4.php.
 */
final class ServiceChargeService
{
    /** Restaurant bill types that can carry the service charge. */
    public const ORDER_TYPES = ['Dine-in', 'Room service', 'Take-out'];

    /** The highest rate, in percent. */
    public const MAX_RATE_PERCENT = 20;

    /**
     * Save the rate (percent, kept between 0 and 20), the bill types that carry it (others are ignored) and
     * whether banquets carry it. Open restaurant bills use them the next time they change.
     */
    public function saveSettings(float $ratePercent, array $orderTypes, bool $banquets): void
    {
        $rate = round(max(0, min(self::MAX_RATE_PERCENT, $ratePercent)) / 100, 4);
        $types = array_values(array_intersect($orderTypes, self::ORDER_TYPES));
        $values = ['service_charge_rate' => (string) $rate, 'service_charge_order_types' => implode(',', $types), 'service_charge_banquets' => $banquets ? '1' : '0'];
        $before = ['rate' => sc_rate(), 'order_types' => sc_order_types(), 'banquets' => sc_applies_to_banquets()];
        foreach ($values as $key => $value) {
            hr_exec('INSERT INTO erp_settings (setting_key, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$key, $value]);
        }
        hr_audit('hr4.service_charge.settings', [], null, ['before' => $before, 'after' => ['rate' => $rate, 'order_types' => $types, 'banquets' => $values['service_charge_banquets'] === '1']]);
    }

    /** Mark the positions in $managerialIds as managerial and every other one as not. Returns how many changed. */
    public function saveManagerialPositions(array $managerialIds): int
    {
        $changed = 0;
        foreach (hr_all('SELECT position_id, is_managerial FROM positions') as $position) {
            $flag = in_array($position['position_id'], $managerialIds, true) ? 1 : 0;
            if ((int) $position['is_managerial'] !== $flag) {
                $changed += hr_exec('UPDATE positions SET is_managerial = ? WHERE position_id = ?', [$flag, $position['position_id']]);
            }
        }
        hr_audit('hr4.service_charge.positions', ['changed' => $changed, 'managerial' => count($managerialIds)]);
        return $changed;
    }

    /** What every payroll shared, newest first. */
    public function pools(): array
    {
        return hr_all("SELECT pp.period_id, pp.name, pp.start_date, pp.end_date, pp.status, s.collected, s.available, s.distributed, s.carried, s.covered_count, s.total_days, s.per_day
                         FROM payroll_periods pp JOIN service_charge_pools s ON s.period_id = pp.period_id ORDER BY pp.start_date DESC");
    }

    /** One payroll with what it shared (distributed, per_day), or null. */
    public function pool(string $periodId): ?array
    {
        return hr_one("SELECT pp.*, s.distributed, s.per_day FROM payroll_periods pp JOIN service_charge_pools s ON s.period_id = pp.period_id WHERE pp.period_id = ?", [$periodId]);
    }

    /** Each employee's share of one payroll, by department and name. */
    public function shares(string $periodId): array
    {
        return hr_all("SELECT ps.service_charge, ps.service_charge_days, CONCAT(e.first_name, ' ', e.last_name) AS name, e.employee_code, d.name AS department_name, p.title AS position_title
                         FROM payslips ps JOIN employees e ON e.employee_id = ps.employee_id LEFT JOIN departments d ON d.department_id = e.department_id
                         LEFT JOIN positions p ON p.position_id = e.position_id
                        WHERE ps.period_id = ? AND ps.service_charge > 0 ORDER BY d.name, name", [$periodId]);
    }

    /** Every position with its department and number of active people; managerial ones first. */
    public function positions(): array
    {
        return hr_all("SELECT p.position_id, p.title, p.is_managerial, d.name AS department_name,
                              (SELECT COUNT(*) FROM employees e WHERE e.position_id = p.position_id AND e.status IN (1, 2)) AS people
                         FROM positions p LEFT JOIN departments d ON d.department_id = p.department_id ORDER BY p.is_managerial DESC, d.name, p.title");
    }

    /** The current rate in percent, without trailing zeros ("10", "7.5"). */
    public function ratePercent(): string
    {
        return rtrim(rtrim(number_format(sc_rate() * 100, 2), '0'), '.');
    }
}
