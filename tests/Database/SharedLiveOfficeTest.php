<?php

namespace Tests\Database;

use App\Shared\Executive\FloorBoard;
use App\Shared\Executive\LiveOffice;
use App\Shared\Executive\Presence;
use App\Support\Db;
use Carbon\CarbonImmutable;
use Tests\TestCase;

final class SharedLiveOfficeTest extends TestCase
{
    use Hr4Parity;

    public function test_staff_scenes_viewing_and_presence_match_legacy(): void
    {
        $script = <<<'PHP'
            require_once APP_ROOT . '/app/Shared/Executive/live-office.php';
            require_once APP_ROOT . '/app/Shared/Executive/presence.php';
            $admin = hr_val("SELECT user_id FROM users WHERE username = 'demo.admin'");
            hr_presence_save(hr_db(), $admin, 'fin/financials/reports.php', 'financials');
            hr_presence_save(hr_db(), $admin, 'fin/financials/reports.php', 'financials');
            $out['presence'] = hr_one('SELECT page, module, opened_at = seen_at AS same FROM user_presence WHERE user_id = ?', [$admin]);
            $staff = lo_staff();
            $byUser = [];
            foreach ($staff as $p) { if ($p['user']) { $byUser[$p['user']] = $p; } }
            $out['staff'] = $staff;
            $out['viewing'] = lo_viewing($staff);
            $out['recent'] = lo_events('', $byUser, 25, true);
            $cursor = '2000-01-01 00:00:00|';
            $out['events'] = lo_events($cursor, $byUser, 40, false, $last);
            $out['last'] = $last;
            $out['counts'] = lo_today_counts();
            $out['scenes'] = array_map(static fn ($r) => lo_scene($r, 'adm'), hr_all('SELECT action, action_group, module, status FROM user_audit_logs ORDER BY created_at DESC LIMIT 200'));
            PHP;
        $expected = $this->legacy('demo.admin', $script);

        $admin = (string) Db::val("SELECT user_id FROM users WHERE username = 'demo.admin'");
        $presence = app(Presence::class);
        // One fixed instant: two saves a second apart would move seen_at away from opened_at and make this flaky.
        $now = CarbonImmutable::now('UTC');
        $presence->save($admin, 'fin/financials/reports.php', 'financials', $now);
        $presence->save($admin, 'fin/financials/reports.php', 'financials', $now);
        $this->assertEquals($expected['presence'], Db::one('SELECT page, module, opened_at = seen_at AS same FROM user_presence WHERE user_id = ?', [$admin]));

        $office = app(LiveOffice::class);
        $staff = $office->staff();
        $byUser = [];
        foreach ($staff as $p) {
            if ($p['user']) {
                $byUser[$p['user']] = $p;
            }
        }
        $this->assertSame($expected['staff'], $staff);
        $viewing = $office->viewing($staff);
        foreach ($viewing as $id => $row) { // seconds since the page was opened, and the two sides are read a moment apart
            $this->assertEqualsWithDelta($expected['viewing'][$id]['age'] ?? null, $row['age'], 10);
            $viewing[$id]['age'] = $expected['viewing'][$id]['age'];
        }
        $this->assertEquals($expected['viewing'], $viewing);
        $this->assertSame($expected['recent'], $office->events('', $byUser, 25, true)[0]);
        [$events, $last] = $office->events('2000-01-01 00:00:00|', $byUser, 40);
        $this->assertSame($expected['events'], $events);
        $this->assertSame($expected['last'], $last);
        $this->assertSame($expected['counts'], $office->todayCounts());
        $this->assertSame($expected['scenes'], array_map(static fn ($r) => LiveOffice::scene($r, 'adm'), Db::all('SELECT action, action_group, module, status FROM user_audit_logs ORDER BY created_at DESC LIMIT 200')));
    }

    public function test_the_board_reads_every_part_from_mariadb(): void
    {
        $board = app(FloorBoard::class)->now();
        $count = static fn (string $from): int => (int) Db::val("SELECT COUNT(*) FROM $from");

        $this->assertCount($count('hotel_rooms WHERE is_active = 1'), $board['rooms']);
        $this->assertCount(min(12, $count('rest_tables t JOIN rest_outlets u ON u.outlet_id = t.outlet_id WHERE t.is_active = 1 AND u.is_active = 1')), $board['tables']);
        $this->assertCount(min(2, $count('fleet_vehicles')), $board['vehicles']);
        $this->assertSame($count('inventory_items WHERE is_active = 1 AND reorder_level > 0'), $board['stock']['items'] ?? null);
        $taken = Db::all("SELECT DISTINCT r.room_no FROM hotel_rooms r JOIN hotel_reservations s ON s.room_id = r.room_id
            WHERE r.is_active = 1 AND s.status = 'Checked in' ORDER BY r.room_no");
        $stays = array_column(array_filter($board['rooms'], static fn (array $room): bool => $room['state'] === 'stay'), 'no');
        sort($stays);
        $this->assertSame(array_column($taken, 'room_no'), $stays);
    }
}
