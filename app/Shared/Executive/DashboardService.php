<?php

namespace App\Shared\Executive;

use App\Core1\Hotel\SeniorPwdDiscount;
use App\Fin\Financials\LedgerService;
use App\Log1\Logistics\StockLedger;
use App\Shared\Approvals\ApprovalInbox;
use App\Shared\Notifications\NotificationRoutes;
use App\Support\Db;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Owner / GM dashboard (legacy app/Shared/Executive/DashboardService.php and executive.php): every department on one
 * screen for a month (a running month counts up to today), compared with the same days of the month before. Money
 * comes from the FIN general ledger (posted entries); operations from each department's tables.
 *   Occupancy  room nights sold (CORE1 folio room-night lines) ÷ (active rooms × days)
 *   ADR        revenue of those room nights without VAT, after senior/PWD discounts ÷ room nights sold
 *   RevPAR     revenue of those room nights without VAT ÷ (active rooms × days)
 *   Labor cost payrolls of the period (gross without the service charge share, plus the employer share) ÷ total revenue
 */
final class DashboardService
{
    public function __construct(private LedgerService $ledger, private StockLedger $stock, private Settings $settings) {}

    /**
     * The period a "YYYY-MM" filter means: [month, from, to, prevFrom, prevTo]. Anything else is this month; a running
     * month counts up to today and a future month is its first day.
     *
     * @return array{0: string, 1: string, 2: string, 3: string, 4: string}
     */
    public function period(string $month, ?CarbonImmutable $today = null): array
    {
        $today = ($today ?? CarbonImmutable::today())->startOfDay();
        $month = preg_match('/^\d{4}-\d{2}$/', $month) && checkdate((int) substr($month, 5, 2), 1, (int) substr($month, 0, 4)) ? $month : $today->format('Y-m');
        $first = CarbonImmutable::parse($month.'-01');
        $from = $first->format('Y-m-d');
        $to = min($first->endOfMonth()->format('Y-m-d'), $today->format('Y-m-d'));
        if ($to < $from) {
            $to = $from;
        }
        $span = (int) $first->diffInDays(CarbonImmutable::parse($to));
        $prevFirst = $first->subMonthNoOverflow();
        $prevTo = min($prevFirst->addDays($span)->format('Y-m-d'), $prevFirst->endOfMonth()->format('Y-m-d'));

        return [$month, $from, $to, $prevFirst->format('Y-m-d'), $prevTo];
    }

    /**
     * Every figure on the dashboard, keyed by the name the page uses.
     *
     * @return array<string, mixed>
     */
    public function figures(string $from, string $to, string $prevFrom, string $prevTo, bool $seesSecurityAlerts, ?CarbonImmutable $today = null): array
    {
        $today = ($today ?? CarbonImmutable::today())->startOfDay();
        $revenue = $this->revenue($from, $to);
        $labor = $this->labor($from, $to);
        $waiting = $this->waiting(); // ages count from now, not from midnight

        return [
            'rooms' => $this->rooms($from, $to),
            'roomsBefore' => $this->rooms($prevFrom, $prevTo),
            'revenue' => $revenue,
            'revenueBefore' => $this->revenue($prevFrom, $prevTo),
            'restaurant' => $this->restaurant($from, $to),
            'labor' => $labor,
            'laborPct' => $revenue['total'] > 0 ? round($labor / $revenue['total'] * 100, 1) : null,
            'today' => $this->today($today),
            'money' => $this->money($today),
            'logistics' => $this->logistics(),
            'waiting' => $waiting,
            'waitingTotal' => array_sum(array_map(static fn (array $list): int => array_sum(array_column($list, 1)), $waiting)),
            'highSecurityAlerts' => $seesSecurityAlerts ? (int) Db::val("SELECT COUNT(*) FROM security_alerts WHERE severity = 'High' AND checked_at IS NULL") : 0,
            // Tonight's room nights are posted by the night audit, so a running month's charts end yesterday (not at a false 0%).
            'trend' => $this->trend($to >= $today->format('Y-m-d') ? $today->subDay()->format('Y-m-d') : $to),
        ];
    }

    /**
     * exec_revenue(): revenue by stream from the ledger (rooms, fnb, banquets, other, total), without VAT.
     *
     * @return array<string, float>
     */
    public function revenue(string $from, string $to): array
    {
        $out = ['rooms' => 0.0, 'fnb' => 0.0, 'banquets' => 0.0, 'other' => 0.0, 'total' => 0.0];
        foreach (Db::all("SELECT l.account_code, l.department_id, SUM(l.credit - l.debit) AS amount
                            FROM fin_journal j JOIN fin_journal_lines l ON l.entry_id = j.entry_id JOIN fin_accounts a ON a.account_code = l.account_code
                           WHERE j.status = 'Posted' AND a.type = 'Revenue' AND j.entry_date BETWEEN ? AND ? GROUP BY l.account_code, l.department_id", [$from, $to]) as $row) {
            $out[$this->stream($row)] += (float) $row['amount'];
            $out['total'] += (float) $row['amount'];
        }

        return array_map(static fn (float $amount): float => round($amount, 2), $out);
    }

    /**
     * Where a revenue line belongs: rooms, fnb, banquets or other. A senior/PWD discount comes off what it was given on.
     *
     * @param  array<string, mixed>  $row  account_code and department_id
     */
    private function stream(array $row): string
    {
        return match ((string) $row['account_code']) {
            '4000' => 'rooms',
            '4100', '4110' => 'fnb',
            '4200' => 'banquets',
            SeniorPwdDiscount::ACCOUNT => (string) $row['department_id'] === trim((string) $this->settings->get('hotel_department_id', '')) ? 'rooms' : 'fnb',
            default => 'other',
        };
    }

    /** exec_labor(): payrolls whose period ends in the span (Computed, Approved, Released). */
    public function labor(string $from, string $to): float
    {
        return round((float) Db::val("SELECT COALESCE(SUM(ps.gross_pay - ps.service_charge + ps.sss_er + ps.sss_ec + ps.philhealth_er + ps.pagibig_er), 0)
                                        FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
                                       WHERE pp.status IN ('Computed', 'Approved', 'Released') AND pp.end_date BETWEEN ? AND ?", [$from, $to]), 2);
    }

    /**
     * exec_rooms(): active rooms, room nights available and sold, occupancy, ADR and RevPAR.
     *
     * @return array<string, float|int>
     */
    public function rooms(string $from, string $to): array
    {
        $rooms = (int) Db::val('SELECT COUNT(*) FROM hotel_rooms WHERE is_active = 1');
        $days = max(1, (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) + 1);
        $nights = Db::one("SELECT COUNT(*) AS sold, COALESCE(SUM(amount), 0) AS amount FROM hotel_folio_items
                            WHERE kind = 'Room' AND source = 'Room night' AND posted_date BETWEEN ? AND ?", [$from, $to]) ?? ['sold' => 0, 'amount' => 0];
        $discount = (float) Db::val("SELECT COALESCE(SUM(d.benefit_discount), 0) FROM hotel_folio_items d JOIN hotel_folio_items n ON n.item_id = d.benefit_of
                                      WHERE n.source = 'Room night' AND d.posted_date BETWEEN ? AND ?", [$from, $to]);
        $sold = (int) $nights['sold'];
        $revenue = round($this->vatSplit((float) $nights['amount'])[0] - $discount, 2);
        $available = $rooms * $days;

        return [
            'rooms' => $rooms, 'available' => $available, 'sold' => $sold, 'revenue' => $revenue,
            'occupancy' => $available > 0 ? round($sold / $available * 100, 1) : 0.0,
            'adr' => $sold > 0 ? round($revenue / $sold, 2) : 0.0,
            'revpar' => $available > 0 ? round($revenue / $available, 2) : 0.0,
        ];
    }

    /**
     * exec_restaurant(): closed bills, covers and average check (VAT included, without service charge).
     *
     * @return array<string, float|int>
     */
    public function restaurant(string $from, string $to): array
    {
        $row = Db::one("SELECT COUNT(*) AS bills, COALESCE(SUM(covers), 0) AS covers, COALESCE(SUM(total - service_charge), 0) AS sales, COALESCE(SUM(service_charge), 0) AS service_charge
                          FROM rest_orders WHERE status IN ('Paid', 'Charged to room') AND DATE(closed_at) BETWEEN ? AND ?", [$from, $to]) ?? [];
        $covers = (int) ($row['covers'] ?? 0);

        return ['bills' => (int) ($row['bills'] ?? 0), 'covers' => $covers, 'sales' => round((float) ($row['sales'] ?? 0), 2),
            'service_charge' => round((float) ($row['service_charge'] ?? 0), 2), 'average_check' => $covers > 0 ? round((float) $row['sales'] / $covers, 2) : 0.0];
    }

    /**
     * exec_today(): hotel, people, restaurant and fleet today.
     *
     * @return array<string, mixed>
     */
    public function today(CarbonImmutable $today): array
    {
        $day = $today->format('Y-m-d');
        $rooms = max(1, (int) Db::val('SELECT COUNT(*) FROM hotel_rooms WHERE is_active = 1'));
        $inHouse = (int) Db::val("SELECT COUNT(*) FROM hotel_reservations WHERE status = 'Checked in'");
        $events = Db::one("SELECT COUNT(*) AS events, COALESCE(SUM(pax), 0) AS guests FROM rest_events WHERE status = 'Confirmed' AND event_date BETWEEN ? AND ?",
            [$day, $today->addDays(7)->format('Y-m-d')]) ?? [];

        return [
            'in_house' => $inHouse, 'occupancy_tonight' => round($inHouse / $rooms * 100, 1),
            'arrivals' => (int) Db::val("SELECT COUNT(*) FROM hotel_reservations WHERE status = 'Confirmed' AND arrival = ?", [$day]),
            'departures' => (int) Db::val("SELECT COUNT(*) FROM hotel_reservations WHERE status = 'Checked in' AND departure = ?", [$day]),
            'out_of_order' => (int) Db::val("SELECT COUNT(*) FROM hotel_rooms WHERE is_active = 1 AND housekeeping_status = 'Out of order'"),
            'headcount' => (int) Db::val('SELECT COUNT(*) FROM employees WHERE status IN (1, 2)'),
            'clocked_in' => (int) Db::val('SELECT COUNT(DISTINCT user_id) FROM attendance WHERE DATE(clock_in) = ?', [$day]),
            'on_leave' => (int) Db::val("SELECT COUNT(DISTINCT employee_id) FROM leave_requests WHERE status = 'Approved' AND ? BETWEEN start_date AND end_date", [$day]),
            'open_tables' => (int) Db::val("SELECT COUNT(*) FROM rest_orders WHERE status = 'Open'"),
            'table_bookings' => (int) Db::val("SELECT COUNT(*) FROM rest_table_bookings WHERE status IN ('Requested', 'Booked') AND DATE(reserved_at) = ?", [$day]),
            'trips' => (int) Db::val("SELECT COUNT(*) FROM fleet_trips WHERE status IN ('Approved', 'Dispatched') AND DATE(depart_at) = ?", [$day]),
            'events_week' => ['events' => (int) ($events['events'] ?? 0), 'guests' => (int) ($events['guests'] ?? 0)],
        ];
    }

    /**
     * exec_money(): cash, receivables, payables, service charge owed to staff, budget used this year.
     *
     * @return array<string, float|int|null>
     */
    public function money(CarbonImmutable $today): array
    {
        $cash = 0.0;
        foreach (Db::all('SELECT account_code FROM fin_accounts WHERE is_cash = 1 AND is_active = 1') as $account) {
            $cash += $this->ledger->balance((string) $account['account_code']);
        }
        $year = (int) $today->format('Y');
        $budget = (float) Db::val('SELECT COALESCE(SUM(amount), 0) FROM fin_budgets WHERE fiscal_year = ?', [$year]);
        $used = (float) Db::val("SELECT COALESCE(SUM(amount), 0) FROM fin_budget_usage WHERE fiscal_year = ? AND kind = 'Actual'", [$year]);

        return [
            'cash' => round($cash, 2),
            'receivables' => round($this->ledger->balance('1100') + $this->ledger->balance('1110'), 2),
            'payables' => round(-$this->ledger->balance('2000'), 2),
            'service_charge' => round(-$this->ledger->balance('2170'), 2),
            'budget' => round($budget, 2), 'budget_used' => round($used, 2), 'budget_pct' => $budget > 0 ? round($used / $budget * 100, 1) : null,
            'year' => $year,
        ];
    }

    /**
     * exec_logistics(): low stock, open purchase orders, open work orders, vehicles.
     *
     * @return array<string, float|int>
     */
    public function logistics(): array
    {
        $po = Db::one("SELECT COUNT(*) AS n, COALESCE(SUM(total), 0) AS value FROM purchase_orders WHERE status IN ('Pending approval', 'Issued', 'Partially received')") ?? [];

        return [
            'low_stock' => count($this->stock->lowStock()),
            'open_pos' => (int) ($po['n'] ?? 0), 'open_po_value' => round((float) ($po['value'] ?? 0), 2),
            'work_orders' => (int) Db::val("SELECT COUNT(*) FROM maintenance_orders WHERE status IN ('Open', 'In progress')"),
            'vehicles' => (int) Db::val('SELECT COUNT(*) FROM fleet_vehicles'),
        ];
    }

    /**
     * exec_waiting(): everything waiting for a decision anywhere, by department: [department => [[label, count, oldest days]]].
     * A source whose query cannot run (its tables are not installed) is skipped, as before.
     *
     * @return array<array-key, list<array{mixed, int, int}>>
     */
    public function waiting(?CarbonImmutable $now = null): array
    {
        $out = [];
        foreach (ApprovalInbox::sources() as [$label, , $source, $sql]) {
            try {
                $row = Db::one("SELECT COUNT(*) AS n, MIN(q.since) AS oldest FROM ($sql) q");
            } catch (Throwable) {
                continue;
            }
            if ((int) ($row['n'] ?? 0) > 0) {
                $out[NotificationRoutes::meta($source)['department']][] = [$label, (int) $row['n'], ApprovalInbox::age($row['oldest'], ($now ?? CarbonImmutable::now())->getTimestamp())];
            }
        }
        ksort($out);

        return $out;
    }

    /**
     * exec_trend(): daily revenue by stream and occupancy for the $days days up to $to.
     *
     * @return array<string, list<float|string>>
     */
    public function trend(string $to, int $days = 30): array
    {
        $end = CarbonImmutable::parse($to);
        $from = $end->subDays($days - 1)->format('Y-m-d');
        $rooms = max(1, (int) Db::val('SELECT COUNT(*) FROM hotel_rooms WHERE is_active = 1'));
        $revenue = [];
        foreach (Db::all("SELECT j.entry_date AS day, l.account_code, l.department_id, SUM(l.credit - l.debit) AS amount
                            FROM fin_journal j JOIN fin_journal_lines l ON l.entry_id = j.entry_id JOIN fin_accounts a ON a.account_code = l.account_code
                           WHERE j.status = 'Posted' AND a.type = 'Revenue' AND j.entry_date BETWEEN ? AND ? GROUP BY j.entry_date, l.account_code, l.department_id", [$from, $to]) as $row) {
            $stream = $this->stream($row);
            $stream = $stream === 'banquets' ? 'other' : $stream; // the chart has no line for banquets
            $day = substr((string) $row['day'], 0, 10);
            $revenue[$day][$stream] = ($revenue[$day][$stream] ?? 0) + (float) $row['amount'];
        }
        $nights = [];
        foreach (Db::all("SELECT posted_date AS day, COUNT(*) AS n FROM hotel_folio_items WHERE kind = 'Room' AND source = 'Room night' AND posted_date BETWEEN ? AND ? GROUP BY posted_date", [$from, $to]) as $row) {
            $nights[substr((string) $row['day'], 0, 10)] = (int) $row['n'];
        }
        $out = ['labels' => [], 'days' => [], 'rooms' => [], 'fnb' => [], 'other' => [], 'occupancy' => []];
        for ($day = CarbonImmutable::parse($from); $day <= $end; $day = $day->addDay()) {
            $key = $day->format('Y-m-d');
            $out['days'][] = $key;
            $out['labels'][] = $day->format('M j');
            foreach (['rooms', 'fnb', 'other'] as $stream) {
                $out[$stream][] = round($revenue[$key][$stream] ?? 0, 2);
            }
            $out['occupancy'][] = round(($nights[$key] ?? 0) / $rooms * 100, 1);
        }

        return $out;
    }

    /**
     * fin_vat_split(): [net, VAT] of a VAT-inclusive amount.
     *
     * @return array{float, float}
     */
    private function vatSplit(float $inclusive): array
    {
        $rate = $this->settings->get('vat_rate', 0.12);
        $rate = is_numeric($rate) ? (float) $rate : 0.12;
        $net = round($inclusive / (1 + $rate), 2);

        return [$net, round($inclusive - $net, 2)];
    }
}
