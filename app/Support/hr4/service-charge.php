<?php

/**
 * Service charge (RA 11360, the Service Charge Law): CORE2 collects it, HR4 payroll shares it, FIN books it.
 *
 *   Collect  dine-in and room-service bills and banquets carry the service charge (settings). It is VAT-able,
 *            so the guest pays rate × bill (VAT included); the part without VAT goes to 2170 Service charges
 *            payable, the VAT to 2200.
 *   Share    each regular payroll shares 100% of what is available equally among the covered employees by
 *            days worked: available = everything collected up to the period's last day, minus what other
 *            payrolls already shared. Covered = in that payroll and not in a managerial position
 *            (positions.is_managerial). Days worked = days with a completed clock-in (HR3 attendance).
 *            Amounts are rounded down to the centavo; the remainder waits for the next payroll.
 *   Book     FIN debits 2170 for the shares when it releases the payroll (they are not salary expense).
 */
require_once dirname(__DIR__, 2) . '/Fin/fin.php';

function sc_rate(): float
{
    return max(0.0, min(0.5, erp_amount_setting('service_charge_rate', 0.10)));
}

/** Order types that carry the service charge. */
function sc_order_types(): array
{
    return array_values(array_intersect(
        array_map('trim', explode(',', erp_setting('service_charge_order_types', 'Dine-in,Room service'))),
        ['Dine-in', 'Take-out', 'Room service']
    ));
}

function sc_applies_to_order(string $orderType): bool
{
    return sc_rate() > 0 && in_array($orderType, sc_order_types(), true);
}

function sc_applies_to_banquets(): bool
{
    return sc_rate() > 0 && erp_setting('service_charge_banquets', '1') === '1';
}

/** Service charge (VAT included) on a VAT-inclusive amount. */
function sc_amount(float $inclusive): float
{
    return fin_round(max(0, $inclusive) * sc_rate());
}

/** Service charge without VAT billed between two dates (closed restaurant bills and completed banquets). */
function sc_collected(?string $from, string $to): float
{
    $orders = (float) hr_val("SELECT COALESCE(SUM(service_charge_net), 0) FROM rest_orders WHERE status IN ('Paid', 'Charged to room')
                                 AND DATE(closed_at) <= ? AND (? IS NULL OR DATE(closed_at) >= ?)", [$to, $from, $from]);
    $events = (float) hr_val("SELECT COALESCE(SUM(service_charge_net), 0) FROM rest_events WHERE status = 'Completed'
                                 AND event_date <= ? AND (? IS NULL OR event_date >= ?)", [$to, $from, $from]);
    return fin_round($orders + $events);
}

/** Days with a completed clock-in, per user, in the period: [user_id => days]. */
function sc_days_worked(array $userIds, string $start, string $end): array
{
    $userIds = array_values(array_filter(array_map('strval', $userIds)));
    if (!$userIds) {
        return [];
    }
    $marks = implode(', ', array_fill(0, count($userIds), '?'));
    return array_map('floatval', array_column(hr_all("SELECT user_id, COUNT(DISTINCT DATE(clock_in)) AS days FROM attendance
                                                        WHERE user_id IN ($marks) AND clock_out IS NOT NULL AND clock_in BETWEEN ? AND ?
                                                        GROUP BY user_id", [...$userIds, "$start 00:00:00", "$end 23:59:59"]), 'days', 'user_id'));
}

/**
 * Shares for one regular payroll period. $employees: rows with employee_id and user_id (the payroll's employees).
 * Returns ['shares' => [employee_id => ['amount' => x, 'days' => d]], 'pool' => the service_charge_pools row].
 */
function sc_distribution(array $period, array $employees): array
{
    $available = fin_round(max(0, sc_collected(null, $period['end_date'])
        - (float) hr_val("SELECT COALESCE(SUM(ps.service_charge), 0) FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
                           WHERE pp.run_type = 'Regular' AND ps.period_id <> ?", [$period['period_id']])));
    $ids = array_column($employees, 'employee_id');
    $managerial = [];
    if ($ids) {
        $marks = implode(', ', array_fill(0, count($ids), '?'));
        $managerial = array_flip(array_column(hr_all("SELECT e.employee_id FROM employees e JOIN positions p ON p.position_id = e.position_id
                                                      WHERE p.is_managerial = 1 AND e.employee_id IN ($marks)", $ids), 'employee_id'));
    }
    $covered = array_values(array_filter($employees, static fn (array $e): bool => !isset($managerial[$e['employee_id']])));
    $days = sc_days_worked(array_column($covered, 'user_id'), $period['start_date'], $period['end_date']);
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
    $distributed = fin_round($distributed);
    return ['shares' => $shares, 'pool' => [
        'period_id' => $period['period_id'], 'collected' => sc_collected($period['start_date'], $period['end_date']), 'available' => $available,
        'distributed' => $distributed, 'carried' => fin_round($available - $distributed), 'covered_count' => count($shares),
        'total_days' => $totalDays, 'per_day' => round($perDay, 4),
    ]];
}

function sc_save_pool(array $pool): void
{
    hr_exec(
        'REPLACE INTO service_charge_pools (period_id, collected, available, distributed, carried, covered_count, total_days, per_day, computed_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())',
        [$pool['period_id'], $pool['collected'], $pool['available'], $pool['distributed'], $pool['carried'], $pool['covered_count'], $pool['total_days'], $pool['per_day']]
    );
}

/** Service charge collected but not shared by any payroll yet (what the next payroll can share). */
function sc_waiting(): float
{
    return fin_round(max(0, sc_collected(null, date('Y-m-d'))
        - (float) hr_val("SELECT COALESCE(SUM(ps.service_charge), 0) FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id WHERE pp.run_type = 'Regular'")));
}
