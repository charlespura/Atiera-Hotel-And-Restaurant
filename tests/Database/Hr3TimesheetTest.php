<?php

namespace Tests\Database;

use App\Hr3\Timesheet\PayPeriodService;
use App\Hr3\Timesheet\TimeRules;
use App\Hr3\Timesheet\TimesheetReportService;
use App\Hr3\Timesheet\TimesheetService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class Hr3TimesheetTest extends TestCase
{
    private const NO_FILTER = ['employee_name' => '', 'department' => '', 'position' => '', 'status' => '', 'start_date' => '', 'end_date' => ''];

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

    public function test_the_day_rules_list_and_pay_periods_match_legacy(): void
    {
        $shift = ['work_date' => '2026-11-03', 'start_time' => '22:00:00', 'end_time' => '06:00:00', 'break_minutes' => 60, 'is_overnight' => 1];
        $days = [
            ['clock_in' => '2026-11-03 22:12:00', 'clock_out' => '2026-11-04 07:05:00'],
            ['clock_in' => '2026-11-03 21:40:00', 'clock_out' => '2026-11-04 04:30:00'],
            ['clock_in' => '2026-11-03 22:00:00', 'clock_out' => null],
        ];
        $legacy = $this->legacy(<<<'PHP'
            require 'app/Hr3/time.php';
            require 'vendor/autoload.php';
            [$shift, $days, $filter] = json_decode($argv[1], true);
            $rules = hr3_rules();
            echo json_encode([
                array_map(fn ($day) => hr3_day_result($shift, $day, $rules), $days),
                (new Atiera\Hr3\Timesheet\TimesheetService())->rows('all', '', null, $filter),
                (new Atiera\Hr3\Timesheet\PayPeriodService())->totals('all', '', $filter),
                $rules,
            ], JSON_THROW_ON_ERROR);
            PHP, [$shift, $days, self::NO_FILTER]);
        [$legacyDays, $legacyRows, $legacyTotals, $legacyRules] = $legacy;

        $rules = app(TimeRules::class)->rules();
        $this->assertEquals($legacyRules, $rules);
        foreach ($days as $i => $day) {
            $this->assertEquals($legacyDays[$i], TimeRules::dayResult($shift, $day, $rules), "day $i");
        }
        $this->assertEquals($legacyRows, app(TimesheetService::class)->rows('all', '', null, self::NO_FILTER));

        $sort = static function (array $rows): array {
            usort($rows, static fn (array $a, array $b): int => [$b['period_start_15'], $a['user_id']] <=> [$a['period_start_15'], $b['user_id']]);

            return array_map(static fn (array $row): array => array_map(static fn ($v) => is_numeric($v) ? round((float) $v, 2) : $v, $row), $rows);
        };
        $this->assertSame($sort($legacyTotals), $sort(app(PayPeriodService::class)->totals('all', '', self::NO_FILTER)));
    }

    public function test_the_employee_report_matches_legacy(): void
    {
        $manager = User::where('username', 'demo.manager')->firstOrFail();
        $department = (string) DB::table('employees')->where('user_id', $manager->user_id)->value('department_id');
        $legacy = $this->legacy(<<<'PHP'
            require 'app/System/hr.php';
            require 'vendor/autoload.php';
            [$department] = json_decode($argv[1], true);
            $report = new Atiera\Hr3\Timesheet\TimesheetReportService();
            echo json_encode([
                $report->employees('all', null),
                $report->employees('department', $department),
                $report->rows('all', null, '', '', '2026-11-01', '2026-11-15'),
                $report->rows('department', $department, '', '', '', ''),
            ], JSON_THROW_ON_ERROR);
            PHP, [$department]);

        $report = app(TimesheetReportService::class);
        $this->assertEquals($legacy[0], $report->employees('all', null));
        $this->assertEquals($legacy[1], $report->employees('department', $department));
        $this->assertEquals($legacy[2], $report->rows('all', null, '', '', '2026-11-01', '2026-11-15'));
        $this->assertEquals($legacy[3], $report->rows('department', $department, '', '', '', ''));

        $this->actingAs($manager)->get('/hr3/timesheet/timesheet-report')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr3/timesheet/timesheet-report'));
        $this->actingAs(User::where('username', 'demo.employee')->firstOrFail())->get('/hr3/timesheet/timesheet-report')->assertForbidden();
    }

    public function test_seeded_people_open_the_timesheet_pages_with_their_legacy_access(): void
    {
        $employee = User::where('username', 'demo.employee')->firstOrFail();
        $manager = User::where('username', 'demo.manager')->firstOrFail();
        $hr = User::where('username', 'demo.hr3admin')->firstOrFail();

        $this->actingAs($employee)->get('/hr3/timesheet/timesheet?start_date=2026-11-01&end_date=2026-11-15')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr3/timesheet/timesheet')->where('scope', 'own')->where('canEdit', false));
        $this->get('/hr3/timesheet/timesheet15day')->assertForbidden();
        $this->actingAs($manager)->get('/hr3/timesheet/timesheet')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('scope', 'department')->where('canEdit', true));

        $this->actingAs($manager)->get('/hr3/timesheet/timesheet15day')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr3/timesheet/timesheet15day')->where('scope', 'department')->where('canEdit', true));
        $this->actingAs($hr)->get('/hr3/timesheet/timesheet15day?period=2026-11-01')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('scope', 'all')->where('detail.start', '2026-11-01')->where('detail.end', '2026-11-15'));
    }

    /** Run $code in the legacy app against the same database; $argv[1] is $input as JSON. */
    private function legacy(string $code, array $input): array
    {
        $mysql = config('database.connections.mysql');
        $process = new Process([PHP_BINARY, '-r', $code, '--', json_encode($input, JSON_THROW_ON_ERROR)], base_path('legacy'), [
            'APP_ENV' => 'local', 'LOCAL_DB_HOST' => $mysql['host'], 'LOCAL_DB_USER' => $mysql['username'],
            'LOCAL_DB_PASS' => $mysql['password'], 'LOCAL_DB_NAME' => $mysql['database'],
        ]);
        $process->mustRun();

        return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }
}
