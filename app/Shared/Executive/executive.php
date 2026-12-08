<?php

/**
 * Owner / GM dashboard figures (/shared/executive/dashboard.php). Money comes from the FIN general ledger
 * (posted entries), so it matches the financial statements; operations come from each department's tables.
 *
 *   Occupancy  room nights sold (CORE1 folio room-night lines) ÷ (active rooms × days)
 *   ADR        revenue of those room nights without VAT ÷ room nights sold
 *   RevPAR     revenue of those room nights without VAT ÷ (active rooms × days)
 *   Labor cost payrolls of the period (gross without the service charge share, plus the employer share) ÷ total revenue
 */
require_once dirname(__DIR__, 2) . '/Fin/fin.php';
require_once dirname(__DIR__, 2) . '/Log1/log1.php';
require_once dirname(__DIR__) . '/Approvals/approvals.php';

/** Revenue by stream from the ledger between two dates: rooms, fnb, banquets, other, total (without VAT). */
function exec_revenue(string $from, string $to): array
{
    $rows = array_column(hr_all("SELECT l.account_code, SUM(l.credit - l.debit) AS amount
                                   FROM fin_journal j JOIN fin_journal_lines l ON l.entry_id = j.entry_id JOIN fin_accounts a ON a.account_code = l.account_code
                                  WHERE j.status = 'Posted' AND a.type = 'Revenue' AND j.entry_date BETWEEN ? AND ? GROUP BY l.account_code", [$from, $to]), 'amount', 'account_code');
    $sum = static fn (array $codes): float => round(array_sum(array_map(static fn ($c) => (float) ($rows[$c] ?? 0), $codes)), 2);
    $total = round(array_sum(array_map('floatval', $rows)), 2);
    $out = ['rooms' => $sum(['4000']), 'fnb' => $sum(['4100', '4110']), 'banquets' => $sum(['4200'])];
    $out['other'] = round($total - $out['rooms'] - $out['fnb'] - $out['banquets'], 2);
    $out['total'] = $total;
    return $out;
}

/**
 * Labor cost of the payrolls whose period ends between two dates (when the work was done, not when it was paid):
 * gross pay without the service charge share (that is the guests' money) plus the employer's SSS, EC, PhilHealth
 * and Pag-IBIG. Computed, approved and released payrolls count; 13th-month runs too.
 */
function exec_labor(string $from, string $to): float
{
    return round((float) hr_val("SELECT COALESCE(SUM(ps.gross_pay - ps.service_charge + ps.sss_er + ps.sss_ec + ps.philhealth_er + ps.pagibig_er), 0)
                                   FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
                                  WHERE pp.status IN ('Computed', 'Approved', 'Released') AND pp.end_date BETWEEN ? AND ?", [$from, $to]), 2);
}

/** Rooms: active rooms, room nights available and sold, occupancy, ADR and RevPAR between two dates. */
function exec_rooms(string $from, string $to): array
{
    $rooms = (int) hr_val('SELECT COUNT(*) FROM hotel_rooms WHERE is_active = 1');
    $days = max(1, (int) ((strtotime($to) - strtotime($from)) / 86400) + 1);
    // Nights sold and their revenue come from the same folio room-night lines, so ADR and RevPAR always agree.
    $nights = hr_one("SELECT COUNT(*) AS sold, COALESCE(SUM(amount), 0) AS amount FROM hotel_folio_items
                       WHERE kind = 'Room' AND source = 'Room night' AND posted_date BETWEEN ? AND ?", [$from, $to]);
    $sold = (int) $nights['sold'];
    $revenue = fin_vat_split((float) $nights['amount'])[0];
    $available = $rooms * $days;
    return [
        'rooms' => $rooms, 'available' => $available, 'sold' => $sold, 'revenue' => $revenue,
        'occupancy' => $available > 0 ? round($sold / $available * 100, 1) : 0.0,
        'adr' => $sold > 0 ? round($revenue / $sold, 2) : 0.0,
        'revpar' => $available > 0 ? round($revenue / $available, 2) : 0.0,
    ];
}

/** Restaurant: closed bills, covers and average check (VAT included, without service charge). */
function exec_restaurant(string $from, string $to): array
{
    $row = hr_one("SELECT COUNT(*) AS bills, COALESCE(SUM(covers), 0) AS covers, COALESCE(SUM(total - service_charge), 0) AS sales, COALESCE(SUM(service_charge), 0) AS service_charge
                     FROM rest_orders WHERE status IN ('Paid', 'Charged to room') AND DATE(closed_at) BETWEEN ? AND ?", [$from, $to]);
    $covers = (int) $row['covers'];
    return ['bills' => (int) $row['bills'], 'covers' => $covers, 'sales' => round((float) $row['sales'], 2), 'service_charge' => round((float) $row['service_charge'], 2),
        'average_check' => $covers > 0 ? round((float) $row['sales'] / $covers, 2) : 0.0];
}

/** Today at a glance: hotel, people, restaurant and fleet. */
function exec_today(): array
{
    $today = date('Y-m-d');
    $rooms = max(1, (int) hr_val('SELECT COUNT(*) FROM hotel_rooms WHERE is_active = 1'));
    $inHouse = (int) hr_val("SELECT COUNT(*) FROM hotel_reservations WHERE status = 'Checked in'");
    return [
        'in_house' => $inHouse, 'occupancy_tonight' => round($inHouse / $rooms * 100, 1),
        'arrivals' => (int) hr_val("SELECT COUNT(*) FROM hotel_reservations WHERE status = 'Confirmed' AND arrival = ?", [$today]),
        'departures' => (int) hr_val("SELECT COUNT(*) FROM hotel_reservations WHERE status = 'Checked in' AND departure = ?", [$today]),
        'out_of_order' => (int) hr_val("SELECT COUNT(*) FROM hotel_rooms WHERE is_active = 1 AND housekeeping_status = 'Out of order'"),
        'headcount' => (int) hr_val('SELECT COUNT(*) FROM employees WHERE status IN (1, 2)'),
        'clocked_in' => (int) hr_val('SELECT COUNT(DISTINCT user_id) FROM attendance WHERE DATE(clock_in) = ?', [$today]),
        'on_leave' => (int) hr_val("SELECT COUNT(DISTINCT employee_id) FROM leave_requests WHERE status = 'Approved' AND ? BETWEEN start_date AND end_date", [$today]),
        'open_tables' => (int) hr_val("SELECT COUNT(*) FROM rest_orders WHERE status = 'Open'"),
        'table_bookings' => (int) hr_val("SELECT COUNT(*) FROM rest_table_bookings WHERE status IN ('Requested', 'Booked') AND DATE(reserved_at) = ?", [$today]),
        'trips' => (int) hr_val("SELECT COUNT(*) FROM fleet_trips WHERE status IN ('Approved', 'Dispatched') AND DATE(depart_at) = ?", [$today]),
        'events_week' => hr_one(
            "SELECT COUNT(*) AS events, COALESCE(SUM(pax), 0) AS guests FROM rest_events WHERE status = 'Confirmed' AND event_date BETWEEN ? AND ?",
            [$today, date('Y-m-d', strtotime('+7 days'))]
        ),
    ];
}

/** Money position today: cash, receivables, payables, service charge owed to staff, budget used this year. */
function exec_money(): array
{
    $cash = 0.0;
    foreach (hr_all('SELECT account_code FROM fin_accounts WHERE is_cash = 1 AND is_active = 1') as $account) {
        $cash += fin_account_balance($account['account_code']);
    }
    $year = (int) date('Y');
    $budget = (float) hr_val('SELECT COALESCE(SUM(amount), 0) FROM fin_budgets WHERE fiscal_year = ?', [$year]);
    $used = (float) hr_val("SELECT COALESCE(SUM(amount), 0) FROM fin_budget_usage WHERE fiscal_year = ? AND kind = 'Actual'", [$year]);
    return [
        'cash' => round($cash, 2),
        'receivables' => round(fin_account_balance('1100') + fin_account_balance('1110'), 2),
        'payables' => round(-fin_account_balance('2000'), 2),
        'service_charge' => round(-fin_account_balance('2170'), 2),
        'budget' => round($budget, 2), 'budget_used' => round($used, 2), 'budget_pct' => $budget > 0 ? round($used / $budget * 100, 1) : null,
    ];
}

/** Logistics: low stock, open purchase orders, open work orders, vehicles in service. */
function exec_logistics(): array
{
    $po = hr_one("SELECT COUNT(*) AS n, COALESCE(SUM(total), 0) AS value FROM purchase_orders WHERE status IN ('Pending approval', 'Issued', 'Partially received')");
    return [
        'low_stock' => count(log_low_stock()),
        'open_pos' => (int) $po['n'], 'open_po_value' => round((float) $po['value'], 2),
        'work_orders' => (int) hr_val("SELECT COUNT(*) FROM maintenance_orders WHERE status IN ('Open', 'In progress')"),
        'vehicles' => (int) hr_val('SELECT COUNT(*) FROM fleet_vehicles'),
    ];
}

/** Everything waiting for a decision anywhere in the company, by department: [department => [[label, count, oldest days]]]. */
function exec_waiting(): array
{
    $out = [];
    foreach (approval_sources() as $key => [$label, $permission, $source, $sql]) {
        try {
            $row = hr_one("SELECT COUNT(*) AS n, MIN(q.since) AS oldest FROM ($sql) q");
        } catch (Throwable $error) {
            continue;
        }
        if ((int) $row['n'] > 0) {
            $out[hr_notification_meta($source)['department']][] = [$label, (int) $row['n'], approvals_age($row['oldest'])];
        }
    }
    ksort($out);
    return $out;
}

/** Daily revenue by stream and occupancy for the $days days up to $to (charts). */
function exec_trend(string $to, int $days = 30): array
{
    $from = date('Y-m-d', strtotime("$to -" . ($days - 1) . ' days'));
    $rooms = max(1, (int) hr_val('SELECT COUNT(*) FROM hotel_rooms WHERE is_active = 1'));
    $revenue = [];
    foreach (hr_all("SELECT j.entry_date AS day, l.account_code, SUM(l.credit - l.debit) AS amount
                       FROM fin_journal j JOIN fin_journal_lines l ON l.entry_id = j.entry_id JOIN fin_accounts a ON a.account_code = l.account_code
                      WHERE j.status = 'Posted' AND a.type = 'Revenue' AND j.entry_date BETWEEN ? AND ? GROUP BY j.entry_date, l.account_code", [$from, $to]) as $row) {
        $stream = $row['account_code'] === '4000' ? 'rooms' : (in_array($row['account_code'], ['4100', '4110'], true) ? 'fnb' : 'other');
        $revenue[$row['day']][$stream] = ($revenue[$row['day']][$stream] ?? 0) + (float) $row['amount'];
    }
    $nights = array_column(hr_all(
        "SELECT posted_date AS day, COUNT(*) AS n FROM hotel_folio_items WHERE kind = 'Room' AND source = 'Room night' AND posted_date BETWEEN ? AND ? GROUP BY posted_date",
        [$from, $to]
    ), 'n', 'day');
    $out = ['labels' => [], 'days' => [], 'rooms' => [], 'fnb' => [], 'other' => [], 'occupancy' => []];
    for ($day = $from; $day <= $to; $day = date('Y-m-d', strtotime("$day +1 day"))) {
        $out['days'][] = $day;
        $out['labels'][] = date('M j', strtotime($day));
        foreach (['rooms', 'fnb', 'other'] as $stream) {
            $out[$stream][] = round($revenue[$day][$stream] ?? 0, 2);
        }
        $out['occupancy'][] = round(((int) ($nights[$day] ?? 0)) / $rooms * 100, 1);
    }
    return $out;
}

/** "+4.2 pts" / "−₱1,200.00": change against the same days of the month before. */
function exec_delta(float $now, float $before, bool $money = false, bool $points = false): string
{
    $diff = $now - $before;
    if (abs($before) < 0.005 && abs($now) >= 0.005) {
        return 'No figures for the month before';
    }
    if (abs($diff) < 0.005) {
        return 'Same as the month before';
    }
    $sign = $diff > 0 ? '+' : '−';
    if ($points) {
        return $sign . number_format(abs($diff), 1) . ' pts vs the month before';
    }
    if ($money) {
        return $sign . hr_money(abs($diff)) . ($before > 0 ? ' (' . $sign . number_format(abs($diff) / $before * 100, 0) . '%)' : '') . ' vs the month before';
    }
    return $sign . number_format(abs($diff)) . ' vs the month before';
}
