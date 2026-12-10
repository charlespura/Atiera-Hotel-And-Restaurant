<?php

namespace Tests\Database;

use App\Hr2\Ess\ResignationService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class Hr2EssResignationTest extends TestCase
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

    public function test_resignation_data_matches_legacy_and_page_checks_permission(): void
    {
        $employee = User::where('username', 'demo.employee')->firstOrFail();
        $mysql = config('database.connections.mysql');
        $legacy = new Process([PHP_BINARY, '-r', <<<'PHP'
            require 'tests/support/database-test.php';
            $me = db_as($argv[1]);
            $service = new Atiera\Hr2\Ess\ResignationService();
            echo json_encode([$service->open($me['employee_id']), $service->history($me['employee_id']), $service->resignationType()], JSON_THROW_ON_ERROR);
            PHP,
            $employee->username,
        ], base_path('legacy'), [
            'APP_ENV' => 'local', 'ATIERA_DB_TEST' => '1', 'LOCAL_DB_HOST' => $mysql['host'],
            'LOCAL_DB_USER' => $mysql['username'], 'LOCAL_DB_PASS' => $mysql['password'], 'LOCAL_DB_NAME' => $mysql['database'],
        ]);
        $legacy->mustRun();
        [$open, $history, $type] = json_decode($legacy->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $service = app(ResignationService::class);
        $this->assertEquals($open, $service->open((string) $employee->employee?->employee_id));
        $this->assertEquals($history, $service->history((string) $employee->employee?->employee_id));
        $this->assertSame($type, $service->resignationType());
        $this->actingAs($employee)->get('/hr2/ess/resign')
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr2/ess/resign')->where('open', $open)->where('history', $history));
        $outsider = (new User)->forceFill(['user_id' => 'hr2-resign-no-permission', 'username' => 'No resignation permission', 'is_active' => true]);
        $this->actingAs($outsider)->get('/hr2/ess/resign')->assertForbidden();
    }

    public function test_employee_can_file_and_withdraw_a_pending_resignation(): void
    {
        $employee = User::where('username', 'demo.employee')->firstOrFail();
        $employeeId = (string) $employee->employee?->employee_id;
        $this->assertNull(app(ResignationService::class)->open($employeeId));
        $lastDay = date('Y-m-d', strtotime('+45 days'));
        $this->actingAs($employee)->post('/hr2/ess/resign', ['last_day' => $lastDay, 'reason' => 'I am moving to another city.'])
            ->assertRedirect()->assertSessionHas('success', 'Resignation filed. HR will start your clearance.');
        $row = DB::table('separations')->where('employee_id', $employeeId)->where('last_day', $lastDay)->latest('created_at')->first();
        $this->assertNotNull($row);
        $this->assertSame('Pending', $row->status);
        $this->actingAs($employee)->post('/hr2/ess/resign', ['action' => 'withdraw'])
            ->assertRedirect()->assertSessionHas('info', 'Resignation withdrawn.');
        $this->assertSame('Cancelled', DB::table('separations')->where('separation_id', $row->separation_id)->value('status'));
    }
}
