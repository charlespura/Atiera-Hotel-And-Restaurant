<?php

namespace Tests\Database;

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
        $this->assertEquals($expected['viewing'], $office->viewing($staff));
        $this->assertSame($expected['recent'], $office->events('', $byUser, 25, true)[0]);
        [$events, $last] = $office->events('2000-01-01 00:00:00|', $byUser, 40);
        $this->assertSame($expected['events'], $events);
        $this->assertSame($expected['last'], $last);
        $this->assertSame($expected['counts'], $office->todayCounts());
        $this->assertSame($expected['scenes'], array_map(static fn ($r) => LiveOffice::scene($r, 'adm'), Db::all('SELECT action, action_group, module, status FROM user_audit_logs ORDER BY created_at DESC LIMIT 200')));
    }
}
