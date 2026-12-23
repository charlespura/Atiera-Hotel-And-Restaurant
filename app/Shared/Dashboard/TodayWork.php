<?php

namespace App\Shared\Dashboard;

use App\Hr3\Timesheet\DashboardService;
use App\Log1\Logistics\StockLedger;
use App\Models\User;
use App\Shared\Navigation\PageAccess;
use App\Support\Access;
use App\Support\Db;
use App\Support\Format;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Home dashboard, "Today": the people, guests and items behind today's work. Each list shows only to someone whose
 * permission covers it, and only while something is on it. DashboardOverview counts the same work for "Needs your
 * attention"; staff who are late are added there from here.
 */
final class TodayWork
{
    /** Names shown in one list; its link opens the page with the rest. */
    public const ROWS = 5;

    public function __construct(
        private Access $access,
        private PageAccess $pages,
        private DashboardService $attendance,
    ) {}

    /**
     * List: key, title, count, link (null when the person may not open the page), icon, rows of title, sub, end, tone.
     *
     * @return array{lists: list<array<string, mixed>>, todos: list<array<string, mixed>>}
     */
    public function today(User $user, ?int $now = null): array
    {
        $now ??= time();
        $lists = [];
        $todos = [];
        foreach ([
            'attendance.view' => function () use ($user, $now, &$todos): array {
                [$list, $todo] = $this->lateStaff($user, $now);
                $todos = $todo ? [$todo] : [];

                return [$list];
            },
            'frontdesk.manage' => fn (): array => [$this->arrivals($now), $this->departures($now)],
            'table.manage' => fn (): array => [$this->tables($now)],
            'banquet.manage' => fn (): array => [$this->events($now)],
            'trip.dispatch' => fn (): array => [$this->trips($now)],
            'inventory.manage' => fn (): array => [$this->lowStock()],
        ] as $permission => $build) {
            if ($this->access->scope($user, $permission) === null) {
                continue;
            }
            try {
                array_push($lists, ...$build());
            } catch (Throwable $error) {
                Log::warning("Dashboard: today's $permission list skipped: ".$error->getMessage()); // the module is not installed
            }
        }

        return [
            'lists' => array_values(array_map(
                fn (array $list): array => ['link' => $this->pages->link($user, $list['link'])] + $list,
                array_filter($lists, static fn (?array $list): bool => $list !== null && $list['count'] > 0),
            )),
            'todos' => $todos,
        ];
    }

    /** @return array{0: ?array<string, mixed>, 1: ?array<string, mixed>} the list and its line in "Needs your attention" */
    private function lateStaff(User $user, int $now): array
    {
        $scope = $this->attendance->scope($user);
        if ($scope === 'own') {
            return [null, null]; // their own clock-in is in My day
        }
        $late = $this->attendance->lateToday($user, $scope, $now);
        $missing = count(array_filter($late, static fn (array $row): bool => $row['state'] === 'not_in'));
        $path = '/hr3/time-attendance/time.php';
        $list = $this->list('staff', __('Staff late or not in'), count($late), $path, 'alarm-clock', array_map(static fn (array $row): array => [
            'title' => $row['name'],
            'sub' => implode(' · ', array_filter([$row['department'], $row['shift'], DashboardService::time($row['starts'])])),
            'end' => $row['state'] === 'late' ? __(':minutes min late', ['minutes' => $row['minutes']]) : __('Not in yet'),
            'tone' => $row['state'] === 'late' ? 'warning' : 'danger',
        ], array_slice($late, 0, self::ROWS)));

        return [$list, $late === [] || $this->pages->link($user, $path) === null ? null : [
            'dept' => 'HR3', 'label' => __('Staff late or not in'), 'count' => count($late),
            'note' => __(':missing not in yet · :late came in late', ['missing' => $missing, 'late' => count($late) - $missing]),
            'href' => $path, 'icon' => 'alarm-clock', 'tone' => $missing > 0 ? 'danger' : 'warning', 'overdue' => false, 'approval' => false,
        ]];
    }

    /** @return array<string, mixed> */
    private function arrivals(int $now): array
    {
        $today = date('Y-m-d', $now);
        $where = "r.status = 'Confirmed' AND r.arrival <= ?";

        return $this->list('arrivals', __('Guests arriving'), $this->stays($where, $today), '/core1/hotel/frontdesk.php', 'log-in',
            array_map(static fn (array $row): array => [
                'title' => $row['first_name'].' '.$row['last_name'],
                'sub' => implode(' · ', array_filter([$row['room_type'], $row['room_no'] ? __('Room :value1', ['value1' => $row['room_no']]) : __('No room yet')])),
                'end' => $row['arrival'] < $today ? __('Since :date', ['date' => Format::date($row['arrival'], 'M j')]) : __('Today'),
                'tone' => $row['arrival'] < $today ? 'danger' : 'info',
            ], $this->stayRows($where, 'r.arrival', $today)));
    }

    /** @return array<string, mixed> */
    private function departures(int $now): array
    {
        $today = date('Y-m-d', $now);
        $where = "r.status = 'Checked in' AND r.departure <= ?";

        return $this->list('departures', __('Guests leaving'), $this->stays($where, $today), '/core1/hotel/frontdesk.php', 'log-out',
            array_map(static fn (array $row): array => [
                'title' => $row['first_name'].' '.$row['last_name'],
                'sub' => $row['room_no'] ? __('Room :value1', ['value1' => $row['room_no']]) : (string) $row['room_type'],
                'end' => $row['departure'] < $today ? __('Since :date', ['date' => Format::date($row['departure'], 'M j')]) : __('Today'),
                'tone' => $row['departure'] < $today ? 'danger' : 'info',
            ], $this->stayRows($where, 'r.departure', $today)));
    }

    private function stays(string $where, string $today): int
    {
        return (int) Db::val("SELECT COUNT(*) FROM hotel_reservations r WHERE $where", [$today]);
    }

    /** @return array<array<string, mixed>> */
    private function stayRows(string $where, string $first, string $today): array
    {
        return Db::all("SELECT r.arrival, r.departure, g.first_name, g.last_name, t.name room_type, m.room_no
                          FROM hotel_reservations r
                          JOIN hotel_guests g ON g.guest_id = r.guest_id
                          LEFT JOIN hotel_room_types t ON t.type_id = r.type_id
                          LEFT JOIN hotel_rooms m ON m.room_id = r.room_id
                         WHERE $where ORDER BY $first, g.last_name, g.first_name LIMIT ".self::ROWS, [$today]);
    }

    /** @return array<string, mixed> */
    private function tables(int $now): array
    {
        $rows = Db::all("SELECT b.guest_name, b.party_size, b.reserved_at, t.name table_name, o.name outlet
                           FROM rest_table_bookings b LEFT JOIN rest_tables t ON t.table_id = b.table_id LEFT JOIN rest_outlets o ON o.outlet_id = b.outlet_id
                          WHERE b.status = 'Booked' AND b.reserved_at >= ? AND b.reserved_at < ? ORDER BY b.reserved_at", self::day($now));

        return $this->list('tables', __('Table bookings today'), count($rows), '/core2/restaurant/tables.php', 'utensils', array_map(static fn (array $row): array => [
            'title' => $row['guest_name'],
            'sub' => implode(' · ', array_filter([$row['outlet'], $row['table_name'] ? __('Table :no', ['no' => $row['table_name']]) : __('No table yet'),
                __(':count guest(s)', ['count' => (int) $row['party_size']])])),
            'end' => DashboardService::time($row['reserved_at']), 'tone' => strtotime($row['reserved_at']) < $now ? 'warning' : 'info',
        ], array_slice($rows, 0, self::ROWS)));
    }

    /** @return array<string, mixed> */
    private function events(int $now): array
    {
        $rows = Db::all("SELECT event_name, start_time, pax, contact_name FROM rest_events WHERE status = 'Confirmed' AND event_date = ? ORDER BY start_time", [date('Y-m-d', $now)]);

        return $this->list('events', __('Banquets today'), count($rows), '/core2/restaurant/banquets.php', 'sparkles', array_map(static fn (array $row): array => [
            'title' => $row['event_name'],
            'sub' => implode(' · ', array_filter([$row['contact_name'], __(':count guest(s)', ['count' => (int) $row['pax']])])),
            'end' => DashboardService::time(date('Y-m-d', $now).' '.$row['start_time']), 'tone' => 'info',
        ], array_slice($rows, 0, self::ROWS)));
    }

    /** @return array<string, mixed> */
    private function trips(int $now): array
    {
        $rows = Db::all("SELECT trip_no, destination, purpose, depart_at, status FROM fleet_trips
                          WHERE status IN ('Approved', 'Dispatched') AND depart_at >= ? AND depart_at < ? ORDER BY depart_at", self::day($now));

        return $this->list('trips', __('Trips today'), count($rows), '/log2/fleet/trips.php', 'route', array_map(static fn (array $row): array => [
            'title' => $row['destination'],
            'sub' => implode(' · ', array_filter([$row['trip_no'], $row['purpose']])),
            'end' => DashboardService::time($row['depart_at']),
            'tone' => $row['status'] === 'Approved' && strtotime($row['depart_at']) < $now ? 'warning' : 'info',
        ], array_slice($rows, 0, self::ROWS)));
    }

    /** @return array<string, mixed> */
    private function lowStock(): array
    {
        $items = app(StockLedger::class)->lowStock();
        // What has run out first, then what is furthest below its reorder level.
        usort($items, static fn (array $a, array $b): int => $a['on_hand'] / $a['reorder_level'] <=> $b['on_hand'] / $b['reorder_level']);

        return $this->list('stock', __('Low stock'), count($items), '/log1/logistics/inventory.php', 'package', array_map(static fn (array $item): array => [
            'title' => $item['name'],
            'sub' => __('Reorder at :level :unit', ['level' => DashboardService::num((float) $item['reorder_level']), 'unit' => $item['unit']]),
            'end' => (float) $item['on_hand'] <= 0 ? __('Out of stock') : __(':count :unit left', ['count' => DashboardService::num((float) $item['on_hand']), 'unit' => $item['unit']]),
            'tone' => (float) $item['on_hand'] <= 0 ? 'danger' : 'warning',
        ], array_slice($items, 0, self::ROWS)));
    }

    /** @return array{0: string, 1: string} the start of today and of tomorrow */
    private static function day(int $now): array
    {
        return [date('Y-m-d 00:00:00', $now), date('Y-m-d 00:00:00', (int) strtotime('+1 day', $now))];
    }

    /**
     * @param  array<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function list(string $key, string $title, int $count, string $link, string $icon, array $rows): array
    {
        return ['key' => $key, 'title' => $title, 'count' => $count, 'link' => $link, 'icon' => $icon, 'rows' => array_values($rows)];
    }
}
