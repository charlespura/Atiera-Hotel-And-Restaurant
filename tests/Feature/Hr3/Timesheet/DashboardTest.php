<?php

namespace Tests\Feature\Hr3\Timesheet;

use App\Hr3\Timesheet\DashboardService;
use App\Http\Controllers\Shared\DashboardController;
use App\Models\User;
use App\Shared\Dashboard\DashboardOverview;
use App\Shared\Navigation\PageAccess;
use Tests\TestCase;

/**
 * The dashboard's own rules. Its figures use MariaDB date functions, so the page itself is compared with the legacy
 * one in tests/Database/Hr3DashboardTest.php.
 */
final class DashboardTest extends TestCase
{
    public function test_the_shared_dashboard_requires_sign_in_and_old_bookmarks_keep_their_filters(): void
    {
        $this->get('/shared/dashboard')->assertRedirect('/index.php');
        $this->get('/hr3/timesheet/dashboard')->assertRedirect('/index.php');
        $this->get('/hr3/timesheet/dashboard.php')->assertRedirect('/index.php');

        TimesheetSchema::create();
        $user = (new User)->forceFill(['user_id' => 'dash-user', 'username' => 'dash', 'is_active' => true]);
        $this->actingAs($user)->get('/index.php')->assertRedirect('/shared/dashboard');
        foreach (['dashboard', 'dashboard.php', 'dashboard2.php', 'employee_dashboard.php'] as $bookmark) {
            $this->get('/hr3/timesheet/'.$bookmark.'?dept=d1&days=7')
                ->assertStatus(308)->assertRedirect('/shared/dashboard?days=7&dept=d1');
        }
    }

    public function test_the_signed_in_landing_url_omits_the_front_controller(): void
    {
        TimesheetSchema::create();
        $user = (new User)->forceFill(['user_id' => 'dash-user', 'username' => 'dash', 'is_active' => true]);
        $this->actingAs($user);

        foreach (['', '/atiera'] as $basePath) {
            $script = $basePath.'/index.php';
            $response = $this->withServerVariables([
                'SCRIPT_NAME' => $script,
                'SCRIPT_FILENAME' => public_path('index.php'),
                'PHP_SELF' => $script,
            ])->get('http://localhost'.$script)->assertRedirect();

            $this->assertSame($basePath.'/shared/dashboard', parse_url($response->headers->get('Location'), PHP_URL_PATH));
        }
    }

    public function test_shift_state_follows_the_grace_minutes(): void
    {
        $now = strtotime('2026-12-11 09:00:00');
        $state = static fn (string $date, ?string $starts, ?string $in, bool $leave = false) => DashboardService::shiftState($date, $starts, $in, $leave, $now, 5);

        $this->assertSame('on_time', $state('2026-12-11', '2026-12-11 08:00:00', '2026-12-11 08:05:00'));
        $this->assertSame('late', $state('2026-12-11', '2026-12-11 08:00:00', '2026-12-11 08:05:01'));
        $this->assertSame('on_time', $state('2026-12-11', null, '2026-12-11 11:00:00'), 'no shift time: a clock-in is on time');
        $this->assertSame('leave', $state('2026-12-10', '2026-12-10 08:00:00', null, true));
        $this->assertSame('upcoming', $state('2026-12-11', '2026-12-11 08:56:00', null), 'inside the grace minutes');
        $this->assertSame('upcoming', $state('2026-12-11', null, null), 'no start to be late for');
        $this->assertSame('upcoming', $state('2026-12-12', '2026-12-12 08:00:00', null));
        $this->assertSame('not_in', $state('2026-12-11', '2026-12-11 08:00:00', null));
        $this->assertSame('absent', $state('2026-12-10', '2026-12-10 08:00:00', null));
        $this->assertSame(65, DashboardService::minutesLate('2026-12-11 08:00:00', '2026-12-11 09:05:59'));
        $this->assertSame(0, DashboardService::minutesLate('2026-12-11 08:00:00', '2026-12-11 07:50:00'));
    }

    public function test_labels_match_the_legacy_helpers(): void
    {
        $now = strtotime('2026-12-11 15:00:00');
        $this->assertSame('just now', DashboardService::ago('2026-12-11 14:59:30', $now));
        $this->assertSame('12 min ago', DashboardService::ago('2026-12-11 14:48:00', $now));
        $this->assertSame('3 h ago', DashboardService::ago('2026-12-11 11:40:00', $now));
        $this->assertSame('Yesterday, 4:10 PM', DashboardService::ago('2026-12-10 16:10:00', $now));
        $this->assertSame('Nov 21', DashboardService::ago('2026-11-21 10:00:00', $now));
        $this->assertSame('Nov 21, 2025', DashboardService::ago('2025-11-21 10:00:00', $now));
        $this->assertSame('Dec 12', DashboardService::ago('2026-12-12 10:00:00', $now));
        $this->assertSame('—', DashboardService::ago(null, $now));

        $this->assertSame('AC', DashboardService::initials('Ana (Annie) de la Cruz'));
        $this->assertSame('B', DashboardService::initials('Ben'));
        $this->assertSame('8:05 AM', DashboardService::time('2026-12-11 08:05:00'));
        $this->assertSame('1.5', DashboardService::num(1.5));
        $this->assertSame('2', DashboardService::num(2.0));

        $this->assertSame('Payroll Officer', DashboardController::displayRole(['Employee', 'Manager', 'Payroll Officer']));
        $this->assertSame('Night Auditor', DashboardController::displayRole(['Employee', 'Night Auditor']));
        $this->assertSame('Employee', DashboardController::displayRole(['Employee']));
        $this->assertSame('hr', DashboardOverview::groupOf('HR4'));
        $this->assertSame('logistics', DashboardOverview::groupOf('LOG2'));
        $this->assertSame('other', DashboardOverview::groupOf('ME'));
    }

    public function test_page_links_exist_only_for_routed_or_real_legacy_pages(): void
    {
        $pages = app(PageAccess::class);
        $this->assertTrue($pages->exists('/hr3/timesheet/timesheet.php'));
        $this->assertTrue($pages->exists('/hr4/diagnostics/requests.php?status=Completed'), 'the query string is ignored');
        $this->assertFalse($pages->exists('/hr3/timesheet/no-such-page.php'));
        $this->assertFalse($pages->exists(''));
    }
}
