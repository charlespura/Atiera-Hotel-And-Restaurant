<?php

namespace Tests\Database;

use App\Hr3\Shift\HolidayService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class Hr3HolidaysTest extends TestCase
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

    private function legacy(string $script, array $env = [], array $args = []): mixed
    {
        $mysql = config('database.connections.mysql');
        $process = new Process([PHP_BINARY, '-r', "require 'app/System/hr.php'; require_once 'app/System/audit.php'; ".$script, ...$args], base_path('legacy'), array_merge([
            'APP_ENV' => 'local', 'LOCAL_DB_HOST' => $mysql['host'].':'.$mysql['port'], 'LOCAL_DB_USER' => $mysql['username'],
            'LOCAL_DB_PASS' => $mysql['password'], 'LOCAL_DB_NAME' => $mysql['database'], 'HR3_AUDIT_DISABLED' => '1',
        ], $env));
        $process->mustRun();

        return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_holiday_reads_match_legacy_and_demo_permissions_are_preserved(): void
    {
        $year = (int) now()->year;
        $expected = $this->legacy(<<<'PHP'
            $s = new Atiera\Hr3\Shift\HolidayService();
            $y = (int) getenv('TEST_YEAR');
            echo json_encode([$s->types(), $s->holidays($y, 0), $s->holidays($y, 12), $s->stats(), $s->next()], JSON_THROW_ON_ERROR);
            PHP, ['TEST_YEAR' => (string) $year]);
        $service = app(HolidayService::class);
        $this->assertEquals($expected, [$service->types(), $service->holidays($year, 0), $service->holidays($year, 12), $service->stats(), $service->next()]);
        $base = '/hr3/shift/holiday';
        $this->actingAs(User::where('username', 'demo.manager')->firstOrFail())->get($base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr3/shift/holiday')->where('canEdit', false)->where('types', $expected[0])->where('holidays', $expected[1]));
        $this->post($base, ['action' => 'copy_recurring', 'year' => $year])->assertForbidden();
        $this->actingAs(User::where('username', 'demo.employee')->firstOrFail())->get($base)->assertForbidden();
        $this->actingAs(User::where('username', 'demo.admin')->firstOrFail())->get($base.'?tab=types')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('canEdit', true)->where('tab', 'types'));
    }

    public function test_holiday_mutations_and_recurring_copy_match_legacy(): void
    {
        $prefix = 'Migration holiday '.bin2hex(random_bytes(5));
        $userId = User::where('username', 'demo.admin')->firstOrFail()->user_id;
        $fixture = base_path('tests/Fixtures/hr3-holiday-scenario.php');
        $expected = $this->legacy(<<<'PHP'
            $scenario = require $argv[1];
            hr_db()->begin_transaction();
            try {
                echo json_encode($scenario(new Atiera\Hr3\Shift\HolidayService(), getenv('TEST_PREFIX'), getenv('TEST_USER')), JSON_THROW_ON_ERROR);
            } finally { hr_db()->rollback(); }
            PHP, ['TEST_PREFIX' => $prefix, 'TEST_USER' => $userId], [$fixture]);
        $scenario = require $fixture;
        $this->assertEquals($expected, $scenario(app(HolidayService::class), $prefix, $userId));
    }
}
