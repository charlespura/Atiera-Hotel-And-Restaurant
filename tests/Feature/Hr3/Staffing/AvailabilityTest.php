<?php

use App\Hr3\Staffing\Availability;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function staffingAvailabilityTables(): void
{
    Schema::create('employees', function (Blueprint $table): void {
        $table->string('employee_id')->primary();
        $table->string('first_name');
        $table->string('last_name');
    });
    Schema::create('leave_types', function (Blueprint $table): void {
        $table->string('leave_type_id')->primary();
        $table->string('leave_name');
    });
    Schema::create('leave_requests', function (Blueprint $table): void {
        $table->string('leave_id')->primary();
        $table->string('employee_id');
        $table->string('leave_type_id')->nullable();
        $table->date('start_date');
        $table->date('end_date');
        $table->string('half_day')->nullable();
        $table->string('status');
    });
    Schema::create('shifts', function (Blueprint $table): void {
        $table->string('shift_id')->primary();
        $table->string('name');
        $table->time('start_time');
        $table->time('end_time');
        $table->boolean('is_overnight')->default(false);
    });
    Schema::create('employee_schedules', function (Blueprint $table): void {
        $table->string('employee_id');
        $table->string('shift_id');
        $table->date('work_date');
    });
}

test('whole-day approved leave blocks an assignment before considering the shift', function () {
    staffingAvailabilityTables();
    DB::table('leave_types')->insert(['leave_type_id' => 'annual', 'leave_name' => 'Annual leave']);
    DB::table('leave_requests')->insert([
        'leave_id' => 'leave-1', 'employee_id' => 'e1', 'leave_type_id' => 'annual',
        'start_date' => '2026-12-09', 'end_date' => '2026-12-09', 'status' => 'Approved',
    ]);
    DB::table('shifts')->insert([
        'shift_id' => 'day', 'name' => 'Day', 'start_time' => '08:00:00', 'end_time' => '17:00:00', 'is_overnight' => false,
    ]);
    DB::table('employee_schedules')->insert([
        'employee_id' => 'e1', 'shift_id' => 'day', 'work_date' => '2026-12-09',
    ]);

    $check = app(Availability::class)->check('e1', '2026-12-09 09:00:00', '2026-12-09 10:00:00', 'Mia');

    expect($check['state'])->toBe('on_leave')
        ->and($check['block'])->toContain('Mia is on approved Annual leave')
        ->and($check['warn'])->toBeNull()
        ->and($check['shift'])->toBeNull();
});

test('half-day leave warns and reports an overlapping overnight shift', function () {
    staffingAvailabilityTables();
    DB::table('leave_types')->insert(['leave_type_id' => 'sick', 'leave_name' => 'Sick leave']);
    DB::table('leave_requests')->insert([
        'leave_id' => 'leave-2', 'employee_id' => 'e2', 'leave_type_id' => 'sick',
        'start_date' => '2026-12-10', 'end_date' => '2026-12-10', 'half_day' => 'AM', 'status' => 'Approved',
    ]);
    DB::table('shifts')->insert([
        'shift_id' => 'night', 'name' => 'Night', 'start_time' => '22:00:00', 'end_time' => '06:00:00', 'is_overnight' => true,
    ]);
    DB::table('employee_schedules')->insert([
        'employee_id' => 'e2', 'shift_id' => 'night', 'work_date' => '2026-12-09',
    ]);

    $check = app(Availability::class)->check('e2', '2026-12-10 01:00:00', '2026-12-10 02:00:00', 'Bo');

    expect($check['state'])->toBe('half_day')
        ->and($check['block'])->toBeNull()
        ->and($check['warn'])->toContain('half-day (AM) Sick leave')
        ->and($check['shift'])->toBe('Night 22:00–06:00');
});

test('staff availability choices are sorted by state and mark employees on leave disabled', function () {
    staffingAvailabilityTables();
    DB::table('leave_types')->insert(['leave_type_id' => 'annual', 'leave_name' => 'Annual leave']);
    DB::table('leave_requests')->insert([
        'leave_id' => 'leave-3', 'employee_id' => 'e3', 'leave_type_id' => 'annual',
        'start_date' => '2026-12-09', 'end_date' => '2026-12-09', 'status' => 'Approved',
    ]);
    DB::table('shifts')->insert([
        'shift_id' => 'day', 'name' => 'Day', 'start_time' => '08:00:00', 'end_time' => '17:00:00', 'is_overnight' => false,
    ]);
    DB::table('employee_schedules')->insert([
        'employee_id' => 'e1', 'shift_id' => 'day', 'work_date' => '2026-12-09',
    ]);

    $rows = app(Availability::class)->options(['e2' => 'Alex', 'e3' => 'Casey', 'e1' => 'Bea'], '2026-12-09 09:00:00', '2026-12-09 10:00:00', 'e3');

    expect(array_column($rows, 'id'))->toBe(['e1', 'e2', 'e3'])
        ->and($rows[0]['check']['state'])->toBe('on_shift')
        ->and($rows[1]['check']['state'])->toBe('no_shift')
        ->and($rows[2]['disabled'])->toBeTrue()
        ->and($rows[2]['selected'])->toBeTrue();
});
