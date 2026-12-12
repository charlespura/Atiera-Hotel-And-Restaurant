<?php

namespace Tests\Feature\Hr3\TimeAttendance;

use App\Hr3\TimeAttendance\AttendanceReportService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Exports\ExportSchema;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class AttendanceReportTest extends TestCase
{
    private string $base = '/hr3/time-attendance/employee-attendance-report';

    protected function setUp(): void
    {
        parent::setUp();
        Hr4Schema::access();
        Hr4Schema::shared();
        DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', fn (...$parts) => implode('', $parts));
        Schema::create('positions', function (Blueprint $table) {
            $table->string('position_id')->primary();
            $table->string('title');
        });
        Schema::create('employee_schedules', function (Blueprint $table) {
            $table->string('schedule_id')->primary();
            $table->string('employee_id');
            $table->date('work_date');
        });
        Schema::create('attendance', function (Blueprint $table) {
            $table->string('attendance_id')->primary();
            $table->string('user_id');
            $table->string('schedule_id');
            $table->dateTime('clock_in')->nullable();
            $table->dateTime('clock_out')->nullable();
            $table->dateTime('break_in')->nullable();
            $table->dateTime('break_out')->nullable();
            $table->boolean('break_violation')->default(false);
            $table->integer('break_over_minutes')->nullable();
            $table->decimal('hours_worked', 8, 2)->nullable();
            $table->text('remarks')->nullable();
        });
        DB::table('departments')->insert([['department_id' => 'd1', 'name' => 'Kitchen'], ['department_id' => 'd2', 'name' => 'Hotel']]);
        DB::table('positions')->insert(['position_id' => 'p1', 'title' => 'Cook']);
        DB::table('users')->insert([['user_id' => 'u-ana', 'username' => 'ana'], ['user_id' => 'u-ben', 'username' => 'ben']]);
        DB::table('employees')->insert([
            ['employee_id' => 'e1', 'user_id' => 'u-ana', 'first_name' => 'Ana', 'last_name' => 'Cruz', 'department_id' => 'd1', 'position_id' => 'p1'],
            ['employee_id' => 'e2', 'user_id' => 'u-ben', 'first_name' => 'Ben', 'last_name' => 'Reyes', 'department_id' => 'd2', 'position_id' => 'p1'],
        ]);
        DB::table('employee_schedules')->insert([
            ['schedule_id' => 's1', 'employee_id' => 'e1', 'work_date' => '2026-12-01'],
            ['schedule_id' => 's2', 'employee_id' => 'e1', 'work_date' => '2026-12-02'],
            ['schedule_id' => 's3', 'employee_id' => 'e2', 'work_date' => '2026-12-01'],
        ]);
        DB::table('attendance')->insert([
            ['attendance_id' => 'a1', 'user_id' => 'u-ana', 'schedule_id' => 's1', 'clock_in' => '2026-12-01 08:00:00', 'hours_worked' => 7.5,
                'break_violation' => 1, 'break_over_minutes' => 12, 'remarks' => '<late>'],
            ['attendance_id' => 'a2', 'user_id' => 'u-ana', 'schedule_id' => 's2', 'clock_in' => '2026-12-02 08:00:00', 'hours_worked' => null,
                'break_violation' => 0, 'break_over_minutes' => null, 'remarks' => null],
            ['attendance_id' => 'a3', 'user_id' => 'u-ben', 'schedule_id' => 's3', 'clock_in' => '2026-12-01 09:00:00', 'hours_worked' => 0,
                'break_violation' => 0, 'break_over_minutes' => null, 'remarks' => null],
        ]);
    }

    public function test_permission_dates_and_old_links(): void
    {
        $this->get($this->base)->assertRedirect('/index.php');
        $this->actingAs(Hr4Schema::user('none'))->get($this->base)->assertForbidden();

        $this->actingAs(Hr4Schema::user('hr', ['attendance.view' => 'all']));
        $this->get($this->base.'?start=2026-02-30')->assertStatus(400)
            ->assertSeeText('Choose valid From and To dates on the Attendance log, then export again.');
        $this->get($this->base.'?start=2026-12-05&end=2026-12-01')->assertStatus(400)
            ->assertSeeText('The From date is after the To date. Fix the dates on the Attendance log, then export again.');
        $this->get($this->base.'?start=2025-01-01&end=2026-12-01')->assertStatus(400)->assertSeeText('Export at most one year at a time.');
        // Valid dates go on to the protected export: a locked PDF and its one-time password.
        $root = ExportSchema::create();
        $this->get($this->base.'?start=2026-12-01&end=2026-12-02')->assertOk()->assertSee('Your export is ready');
        $this->assertDatabaseHas('report_exports', ['report_key' => 'attendance_report', 'format' => 'pdf', 'protection' => 'password']);
        File::deleteDirectory($root);

        $this->get('/hr3/time-attendance/employee-attendance-report.php?start=2026-12-01')->assertStatus(308)
            ->assertRedirect($this->base.'?start=2026-12-01');
    }

    public function test_rows_follow_the_scope_and_filters_and_the_layout_matches_legacy(): void
    {
        $report = app(AttendanceReportService::class);
        $all = Hr4Schema::user('hr', ['attendance.view' => 'all']);
        $this->assertSame(['a1-2026-12-02', 'a1-2026-12-01', 'b-2026-12-01'], array_map(
            static fn (array $row) => ($row['employee_id'] === 'e1' ? 'a1-' : 'b-').$row['work_date'], $report->rows($all, '', '', ''),
        ));
        $this->assertCount(1, $report->rows($all, 'ben', '', ''));
        $this->assertCount(2, $report->rows($all, '', '2026-12-01', '2026-12-01'));

        DB::table('employees')->insert(['employee_id' => 'e-head', 'user_id' => 'head', 'first_name' => 'H', 'last_name' => 'D', 'department_id' => 'd2']);
        $head = Hr4Schema::user('head', ['attendance.view' => 'department']);
        $this->assertSame(['e2'], array_column($report->rows($head, '', '', ''), 'employee_id'));
        $this->assertSame([], $report->rows(Hr4Schema::user('own', ['attendance.view' => 'own']), '', '', ''));

        $html = $report->html($report->rows($all, 'ana', '', ''), '2026-12-12 09:00');
        $this->assertStringContainsString('<p>Generated on: 2026-12-12 09:00</p>', $html);
        $this->assertStringContainsString('<tr class="violation">', $html);
        $this->assertStringContainsString('Exceeded 12 min', $html);
        $this->assertStringContainsString('&lt;late&gt;', $html);
        $this->assertStringContainsString('<td>7h 30m</td>', $html);
        $this->assertStringContainsString('<td>-</td>', $html);
        $this->assertStringContainsString('No attendance records found', $report->html([], 'x'));
        $this->assertSame(['0m', '-', '8h ', '45m'], [AttendanceReportService::hours(0), AttendanceReportService::hours(null), AttendanceReportService::hours(8), AttendanceReportService::hours(0.75)]);
    }
}
