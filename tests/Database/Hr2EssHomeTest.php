<?php

namespace Tests\Database;

use App\Hr2\Ess\HomeService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class Hr2EssHomeTest extends TestCase
{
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

    public function test_employee_dashboard_matches_legacy_data_and_requires_ess_access(): void
    {
        $employee = User::where('username', 'demo.employee')->firstOrFail();
        $me = $employee->employee;
        $mysql = config('database.connections.mysql');
        $legacy = new Process([PHP_BINARY, '-r', <<<'PHP'
            require 'tests/support/database-test.php';
            require 'app/Hr3/Shift/roster-sql.php';
            $me = db_as($argv[1]);
            $home = new Atiera\Hr2\Ess\HomeService();
            echo json_encode([$home->summary($me['employee_id'], (string) ($me['department_id'] ?? '')), hr_employee($me['employee_id'])], JSON_THROW_ON_ERROR);
            PHP,
            $employee->username,
        ], base_path('legacy'), [
            'APP_ENV' => 'local', 'ATIERA_DB_TEST' => '1', 'LOCAL_DB_HOST' => $mysql['host'],
            'LOCAL_DB_USER' => $mysql['username'], 'LOCAL_DB_PASS' => $mysql['password'], 'LOCAL_DB_NAME' => $mysql['database'],
        ]);
        $legacy->mustRun();
        [$legacySummary, $legacyEmployee] = json_decode($legacy->getOutput(), true, flags: JSON_THROW_ON_ERROR);

        $home = app(HomeService::class);
        $this->assertEquals($legacySummary, $home->summary($me->employee_id, $me->department_id));
        $this->assertEquals($legacyEmployee, $home->employee($me->employee_id));
        $this->actingAs($employee)->get('/hr2/ess/home')
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr2/ess/home')
                ->where('employee.employee_id', $me->employee_id)
                ->where('balances', $legacySummary['balances'])
                ->where('toAcknowledge', $legacySummary['toAcknowledge']));
        $outsider = (new User)->forceFill(['user_id' => 'hr2-ess-no-permission', 'username' => 'No ESS permission', 'is_active' => true]);
        $this->actingAs($outsider)->get('/hr2/ess/home')->assertForbidden();
    }
}
