<?php

namespace Atiera\Shared\Executive;

/**
 * Owner / GM dashboard figures: the chosen month (or the running part of it), the same days of the month
 * before, and every department's figures for those spans. The per-department queries are in
 * app/Shared/Executive/executive.php.
 */
final class DashboardService
{
    public function __construct()
    {
        require_once APP_ROOT . '/app/Shared/Executive/executive.php';
    }

    /**
     * The period a "YYYY-MM" filter means: [month, from, to, prevFrom, prevTo]. Anything else is this month;
     * a running month counts up to today and a future month is its first day.
     */
    public function period(string $month): array
    {
        $month = preg_match('/^\d{4}-\d{2}$/', $month) ? $month : date('Y-m');
        $from = $month . '-01';
        $to = min(date('Y-m-t', strtotime($from)), date('Y-m-d'));
        if ($to < $from) { // a future month: nothing has happened yet
            $to = $from;
        }
        $span = (int) ((strtotime($to) - strtotime($from)) / 86400);
        $prevFrom = date('Y-m-01', strtotime("$from -1 month"));
        $prevTo = min(date('Y-m-d', strtotime("$prevFrom +$span days")), date('Y-m-t', strtotime($prevFrom)));

        return [$month, $from, $to, $prevFrom, $prevTo];
    }

    /** Every figure on the dashboard, keyed by the name the page uses. */
    public function figures(string $from, string $to, string $prevFrom, string $prevTo, bool $seesSecurityAlerts): array
    {
        $revenue = exec_revenue($from, $to);
        $labor = exec_labor($from, $to);
        $waiting = exec_waiting();

        return [
            'rooms' => exec_rooms($from, $to),
            'roomsBefore' => exec_rooms($prevFrom, $prevTo),
            'revenue' => $revenue,
            'revenueBefore' => exec_revenue($prevFrom, $prevTo),
            'restaurant' => exec_restaurant($from, $to),
            'restaurantBefore' => exec_restaurant($prevFrom, $prevTo),
            'labor' => $labor,
            'laborPct' => $revenue['total'] > 0 ? round($labor / $revenue['total'] * 100, 1) : null,
            'today' => exec_today(),
            'money' => exec_money(),
            'logistics' => exec_logistics(),
            'waiting' => $waiting,
            'waitingTotal' => array_sum(array_map(static fn ($list) => array_sum(array_column($list, 1)), $waiting)),
            'highSecurityAlerts' => $seesSecurityAlerts ? (int) hr_val("SELECT COUNT(*) FROM security_alerts WHERE severity = 'High' AND checked_at IS NULL") : 0,
            // Tonight's room nights are posted by the night audit, so a running month's charts end yesterday (not at a false 0%).
            'trend' => exec_trend($to >= date('Y-m-d') ? date('Y-m-d', strtotime('-1 day')) : $to),
        ];
    }
}
