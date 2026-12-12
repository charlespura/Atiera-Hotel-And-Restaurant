<?php

namespace Tests\Database;

use App\Shared\Executive\DashboardService;
use Tests\TestCase;

final class SharedExecutiveDashboardTest extends TestCase
{
    use Hr4Parity;

    public function test_figures_match_legacy_for_this_month_and_a_past_month(): void
    {
        $script = <<<'PHP'
            require_once APP_ROOT . '/app/Shared/Notifications/notification-meta.php';
            $s = new Atiera\Shared\Executive\DashboardService();
            foreach (['', date('Y-m', strtotime('first day of -2 months'))] as $month) {
                [$m, $from, $to, $pf, $pt] = $s->period($month);
                $f = $s->figures($from, $to, $pf, $pt, true);
                unset($f['restaurantBefore']);
                $out[] = ['period' => [$m, $from, $to, $pf, $pt], 'figures' => $f];
            }
            PHP;
        $expected = $this->legacy('demo.admin', $script);

        $s = app(DashboardService::class);
        foreach (['', date('Y-m', strtotime('first day of -2 months'))] as $i => $month) {
            $period = $s->period($month);
            $this->assertSame($expected[$i]['period'], $period);
            $figures = $s->figures($period[1], $period[2], $period[3], $period[4], true);
            unset($figures['money']['year']);
            $this->assertEquals($expected[$i]['figures'], json_decode(json_encode($figures), true), "month $month");
        }
    }
}
