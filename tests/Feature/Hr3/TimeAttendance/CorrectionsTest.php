<?php

namespace Tests\Feature\Hr3\TimeAttendance;

use App\Hr3\TimeAttendance\CorrectionService;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Notifications\Notifier;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class CorrectionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('payroll_periods', function (Blueprint $table) {
            $table->string('period_id')->primary();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('run_type');
            $table->string('status');
        });
        Schema::create('timesheet_cutoffs', function (Blueprint $table) {
            $table->string('cutoff_id')->primary();
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status');
        });
        Schema::create('employee_schedules', function (Blueprint $table) {
            $table->string('schedule_id')->primary();
            $table->string('employee_id');
            $table->string('shift_id');
            $table->date('work_date');
            $table->string('status');
        });
        Schema::create('shifts', function (Blueprint $table) {
            $table->string('shift_id')->primary();
            $table->string('name');
            $table->time('start_time');
            $table->time('end_time');
            $table->boolean('is_overnight')->default(false);
        });
        Schema::create('attendance', function (Blueprint $table) {
            $table->string('attendance_id')->primary();
            $table->string('schedule_id');
            $table->dateTime('clock_in')->nullable();
            $table->dateTime('clock_out')->nullable();
        });
        Schema::create('attendance_corrections', function (Blueprint $table) {
            $table->string('correction_id')->primary();
            $table->string('employee_id');
            $table->date('work_date');
            $table->string('status');
        });
    }

    public function test_correctable_days_hide_closed_cutoffs_and_mark_days_with_pending_requests(): void
    {
        $today = CarbonImmutable::today();
        $pendingDate = $today->subDay()->toDateString();
        $lockedDate = $today->subDays(2)->toDateString();

        DB::table('shifts')->insert([
            'shift_id' => 'day', 'name' => 'Day shift', 'start_time' => '09:00:00', 'end_time' => '17:00:00', 'is_overnight' => false,
        ]);
        DB::table('employee_schedules')->insert([
            ['schedule_id' => 'pending-shift', 'employee_id' => 'emp-1', 'shift_id' => 'day', 'work_date' => $pendingDate, 'status' => 'scheduled'],
            ['schedule_id' => 'locked-shift', 'employee_id' => 'emp-1', 'shift_id' => 'day', 'work_date' => $lockedDate, 'status' => 'scheduled'],
        ]);
        DB::table('attendance')->insert([
            'attendance_id' => 'attendance-1',
            'schedule_id' => 'pending-shift',
            'clock_in' => $pendingDate.' 09:03:00',
            'clock_out' => $pendingDate.' 17:01:00',
        ]);
        DB::table('attendance_corrections')->insert([
            'correction_id' => 'correction-1', 'employee_id' => 'emp-1', 'work_date' => $pendingDate, 'status' => 'Pending',
        ]);
        DB::table('timesheet_cutoffs')->insert([
            'cutoff_id' => 'cutoff-1', 'period_start' => $lockedDate, 'period_end' => $lockedDate, 'status' => 'Closed',
        ]);
        $service = new CorrectionService(new Access, new AuditTrail, new Notifier, new Settings);

        $days = $service->days('emp-1', false);

        self::assertCount(1, $days);
        self::assertSame($pendingDate, $days[0]['date']);
        self::assertTrue($days[0]['pending']);
        self::assertSame('09:03', $days[0]['in']);
        self::assertSame('17:01', $days[0]['out']);
    }
}
