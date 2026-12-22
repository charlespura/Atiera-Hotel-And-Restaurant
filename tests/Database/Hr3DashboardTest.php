<?php

namespace Tests\Database;

use App\Hr3\Timesheet\DashboardService;
use App\Models\User;
use App\Shared\Dashboard\DashboardOverview;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * The home dashboard against the legacy one (app/Shared/dashboard.php), for demo accounts of every department:
 * department figures, "Needs your attention", quick actions, My day, and the workforce or personal view.
 * Both sides run inside a transaction that is rolled back (the FIN figures post approved HR payments first).
 */
final class Hr3DashboardTest extends TestCase
{
    private const ACCOUNTS = ['demo.admin', 'demo.manager', 'demo.employee', 'demo.hr3admin', 'demo.payroll', 'demo.finmanager', 'demo.accountant',
        'demo.frontdesk', 'demo.housekeeping', 'demo.inventory', 'demo.procurement', 'demo.recruiter', 'demo.interviewer', 'demo.trainer',
        'demo.dispatcher', 'demo.restaurant', 'demo.adminofficer'];

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('ATIERA_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Enable ATIERA_MARIADB_TEST for a seeded disposable MariaDB database.');
        }

        config(['database.connections.mysql.database' => 'atiera_db_test']);
        DB::setDefaultConnection('mysql');
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        $this->withoutVite();
    }

    public function test_every_block_matches_legacy_for_each_department_account(): void
    {
        foreach (self::ACCOUNTS as $username) {
            $user = User::where('username', $username)->firstOrFail();
            $legacy = $this->legacy($username);
            $now = $legacy['now'];

            $overview = app(DashboardOverview::class);
            $board = $overview->overview($user);
            $this->assertEquals($legacy['overview']['cards'], $board['cards'], "$username: department snapshot");
            $this->assertEquals($legacy['overview']['todos'], $board['todos'], "$username: needs your attention");
            $this->assertSame($legacy['overview']['approvals'], $board['approvals'], "$username: approvals");
            // Renamed on purpose since the port: buttons no longer say "Submit" (docs/ui-architecture.md, "Button words").
            $quick = array_map(fn (array $action): array => ['label' => $action['label'] === 'Submit a claim' ? 'File a claim' : $action['label']] + $action, $legacy['quick']);
            $this->assertEquals($quick, $overview->quickActions($user, $board['approvals']), "$username: quick actions");

            $dashboard = app(DashboardService::class);
            $this->assertSame($legacy['scope'], $dashboard->scope($user), "$username: scope");
            $this->assertSame($legacy['withPay'], $dashboard->canSeePay($user), "$username: pay");
            $this->assertEquals($legacy['myDay'], $dashboard->myDay($user, $now), "$username: my day");
            if ($legacy['scope'] !== 'own') {
                $this->assertEquals($legacy['workforce'], $dashboard->workforce($user, $legacy['scope'], '', 30, $legacy['withPay'], $now), "$username: workforce");
            } else {
                $this->assertEquals($legacy['personal'], $dashboard->personal($user, $now), "$username: personal");
            }
        }
    }

    public function test_department_filter_and_period_match_legacy_for_company_scope(): void
    {
        $admin = User::where('username', 'demo.hr3admin')->firstOrFail();
        $department = (string) DB::table('employees')->whereNotNull('department_id')->value('department_id');
        $legacy = $this->legacy('demo.hr3admin', $department, 7);
        $this->assertSame('all', $legacy['scope']);
        $this->assertEquals($legacy['workforce'], app(DashboardService::class)->workforce($admin, 'all', $department, 7, $legacy['withPay'], $legacy['now']));
    }

    public function test_the_page_renders_for_a_manager_and_an_employee_and_the_old_address_redirects(): void
    {
        $manager = User::where('username', 'demo.manager')->firstOrFail();
        $this->actingAs($manager)->get('/hr3/timesheet/dashboard.php?days=7')->assertStatus(308)->assertRedirect('/shared/dashboard?days=7');
        $this->actingAs($manager)->get('/shared/dashboard?days=7')
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shared/dashboard')
                ->where('scope', 'department')->where('days', 7)->where('departments', [])
                ->has('workforce.trend', 7)->where('personal', null));

        $employee = User::where('username', 'demo.employee')->firstOrFail();
        $this->actingAs($employee)->get('/shared/dashboard?days=90&dept=x')
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shared/dashboard')
                ->where('scope', 'own')->where('days', 90)->where('department', '')->where('workforce', null)
                ->has('personal.strip', 14)->where('scopeLabel', 'Your own records'));
    }

    /** The legacy dashboard data for one account, inside a transaction that is rolled back. */
    private function legacy(string $username, string $department = '', int $days = 30): array
    {
        $mysql = config('database.connections.mysql');
        $process = new Process([PHP_BINARY, '-r', <<<'PHP'
            require 'tests/support/database-test.php';
            require 'app/Shared/dashboard.php';
            // Load the department modules first: they start the session, which would clear the signed-in account.
            foreach (['Hr1/hr1.php', 'Log1/log1.php', 'Core2/core2.php', 'Log2/log2.php', 'Shared/Approvals/approvals.php'] as $module) {
                require_once "app/$module";
            }
            [$username, $department, $days] = json_decode($argv[1], true);
            db_as($username);
            $out = null;
            try {
                hr_tx(static function () use (&$out, $department, $days) {
                    $now = time();
                    $scope = dash_scope();
                    $withPay = dash_can_see_pay();
                    $overview = dash_overview();
                    $out = ['now' => $now, 'scope' => $scope, 'withPay' => $withPay, 'overview' => $overview,
                        'quick' => dash_quick_actions($overview['approvals']), 'myDay' => dash_my_day(),
                        'workforce' => $scope !== 'own' ? dash_workforce($scope, $department, $days, $withPay) : null,
                        'personal' => $scope === 'own' ? dash_personal() : null];
                    throw new DbTestRollback();
                });
            } catch (DbTestRollback) {
            }
            echo json_encode($out, JSON_THROW_ON_ERROR);
            PHP, '--', json_encode([$username, $department, $days], JSON_THROW_ON_ERROR)], OldCode::root(), [
            'APP_ENV' => 'local', 'ATIERA_DB_TEST' => '1', 'LOCAL_DB_HOST' => $mysql['host'],
            'LOCAL_DB_USER' => $mysql['username'], 'LOCAL_DB_PASS' => $mysql['password'], 'LOCAL_DB_NAME' => $mysql['database'],
        ]);
        $process->mustRun();

        return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }
}
