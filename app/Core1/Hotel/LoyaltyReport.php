<?php

namespace App\Core1\Hotel;

use App\Support\Db;
use Illuminate\Support\Carbon;

/** The numbers behind Loyalty > Reports: points given, used and still owed per month, and what a manager should check. */
final class LoyaltyReport
{
    public function __construct(private LoyaltyRules $rules) {}

    /**
     * @param  string  $from  first day, Y-m-d
     * @param  string  $to  last day, Y-m-d
     * @return array<string, mixed>
     */
    public function build(string $from, string $to): array
    {
        $end = Carbon::parse($to)->addDay()->toDateString();
        $months = $this->months($from, $to, $end);
        $owed = (int) Db::val('SELECT COALESCE(SUM(points), 0) FROM loyalty_points');

        return [
            'from' => $from, 'to' => $to,
            'totals' => [
                'given' => array_sum(array_column($months, 'given')), 'used' => array_sum(array_column($months, 'used')),
                'pesos' => round(array_sum(array_column($months, 'pesos')), 2), 'expired' => array_sum(array_column($months, 'expired')),
                'owed' => $owed, 'owed_worth' => $this->rules->worth($owed),
                'joined' => (int) Db::val('SELECT COUNT(*) FROM loyalty_members WHERE joined_at >= ? AND joined_at < ?', [$from, $end]),
            ],
            'months' => array_reverse($months), // newest first
            'staff' => $this->staff($from, $end),
            'changes' => $this->changes($from, $end),
        ];
    }

    /** @return list<array{month: string, given: int, used: int, pesos: float, removed: int, expired: int, owed: int}> oldest first, months without points included */
    private function months(string $from, string $to, string $end): array
    {
        $rows = array_column(Db::all(
            "SELECT SUBSTR(created_at, 1, 7) AS month,
                    SUM(CASE WHEN kind IN ('Earned', 'Bonus') OR (kind = 'Adjusted' AND points > 0) THEN points ELSE 0 END) AS given,
                    SUM(CASE WHEN kind IN ('Used', 'Returned') THEN -points ELSE 0 END) AS used,
                    SUM(CASE WHEN kind = 'Used' THEN amount WHEN kind = 'Returned' THEN -amount ELSE 0 END) AS pesos,
                    SUM(CASE WHEN kind = 'Adjusted' AND points < 0 THEN -points ELSE 0 END) AS removed,
                    SUM(CASE WHEN kind = 'Expired' THEN -points ELSE 0 END) AS expired,
                    SUM(points) AS net
               FROM loyalty_points WHERE created_at >= ? AND created_at < ? GROUP BY SUBSTR(created_at, 1, 7)",
            [$from, $end],
        ), null, 'month');
        $owed = (int) Db::val('SELECT COALESCE(SUM(points), 0) FROM loyalty_points WHERE created_at < ?', [$from]);
        $months = [];
        for ($month = Carbon::parse($from)->startOfMonth(); $month->toDateString() <= $to; $month->addMonth()) {
            $row = $rows[$month->format('Y-m')] ?? [];
            $owed += (int) ($row['net'] ?? 0);
            $months[] = [
                'month' => $month->toDateString(), 'given' => (int) ($row['given'] ?? 0), 'used' => (int) ($row['used'] ?? 0), 'pesos' => round((float) ($row['pesos'] ?? 0), 2),
                'removed' => (int) ($row['removed'] ?? 0), 'expired' => (int) ($row['expired'] ?? 0), 'owed' => $owed,
            ];
        }

        return $months;
    }

    /**
     * Who put which member on restaurant bills, most often first. The same staff member and the same member many times
     * can mean points are collected on other guests' bills.
     *
     * @return array<int, array<string, mixed>>
     */
    private function staff(string $from, string $end): array
    {
        return Db::all(
            "SELECT b.member_added_by, b.member_id, COALESCE(CONCAT(e.first_name, ' ', e.last_name), u.username) AS staff_name,
                    CONCAT(g.first_name, ' ', g.last_name) AS guest_name, m.member_no, b.bills, b.total, b.points_used
               FROM (SELECT member_added_by, member_id, COUNT(*) AS bills, SUM(total) AS total, SUM(points_used) AS points_used
                       FROM rest_orders WHERE member_added_by IS NOT NULL AND member_id IS NOT NULL AND status IN ('Paid', 'Charged to room') AND closed_at >= ? AND closed_at < ?
                      GROUP BY member_added_by, member_id) b
               JOIN loyalty_members m ON m.member_id = b.member_id JOIN hotel_guests g ON g.guest_id = m.guest_id
               LEFT JOIN users u ON u.user_id = b.member_added_by LEFT JOIN employees e ON e.user_id = b.member_added_by
              ORDER BY b.bills DESC, b.total DESC LIMIT 200",
            [$from, $end],
        );
    }

    /** @return array<int, array<string, mixed>> points added or taken away by hand, newest first */
    private function changes(string $from, string $end): array
    {
        return Db::all(
            "SELECT p.entry_id, p.created_at, p.points, p.description, p.member_id, m.member_no, CONCAT(g.first_name, ' ', g.last_name) AS guest_name,
                    COALESCE(CONCAT(re.first_name, ' ', re.last_name), ru.username) AS requested_by,
                    COALESCE(CONCAT(ae.first_name, ' ', ae.last_name), au.username) AS approved_by
               FROM loyalty_points p JOIN loyalty_members m ON m.member_id = p.member_id JOIN hotel_guests g ON g.guest_id = m.guest_id
               LEFT JOIN users ru ON ru.user_id = p.requested_by LEFT JOIN employees re ON re.user_id = p.requested_by
               LEFT JOIN users au ON au.user_id = p.approved_by LEFT JOIN employees ae ON ae.user_id = p.approved_by
              WHERE p.kind = 'Adjusted' AND p.created_at >= ? AND p.created_at < ? ORDER BY p.entry_id DESC LIMIT 500",
            [$from, $end],
        );
    }
}
