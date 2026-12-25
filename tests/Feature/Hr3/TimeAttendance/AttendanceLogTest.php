<?php

namespace Tests\Feature\Hr3\TimeAttendance;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class AttendanceLogTest extends TestCase
{
    private string $base = '/hr3/time-attendance/time';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Schema::create('users', function (Blueprint $table) {
            $table->string('user_id')->primary();
            $table->string('username');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->string('role_id')->primary();
            $table->string('name');
        });
        Schema::create('permissions', function (Blueprint $table) {
            $table->string('permission_id')->primary();
            $table->string('name');
        });
        Schema::create('role_permissions', function (Blueprint $table) {
            $table->string('role_id');
            $table->string('permission_id');
            $table->string('scope');
        });
        Schema::create('user_roles', function (Blueprint $table) {
            $table->string('role_id');
            $table->string('user_id');
        });
        Schema::create('employees', function (Blueprint $table) {
            $table->string('employee_id')->primary();
            $table->string('user_id')->nullable();
            $table->string('employee_code')->nullable();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('department_id')->nullable();
            $table->string('position_id')->nullable();
        });
        Schema::create('departments', function (Blueprint $table) {
            $table->string('department_id')->primary();
            $table->string('name');
        });
        Schema::create('positions', function (Blueprint $table) {
            $table->string('position_id')->primary();
            $table->string('title');
        });
        Schema::create('shifts', function (Blueprint $table) {
            $table->string('shift_id')->primary();
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->integer('break_minutes')->default(0);
            $table->boolean('is_overnight')->default(false);
        });
        Schema::create('employee_schedules', function (Blueprint $table) {
            $table->string('schedule_id')->primary();
            $table->string('employee_id');
            $table->string('shift_id')->nullable();
            $table->date('work_date');
        });
        Schema::create('attendance', function (Blueprint $table) {
            $table->string('attendance_id')->primary();
            $table->string('schedule_id');
            $table->dateTime('clock_in')->nullable();
            $table->dateTime('clock_out')->nullable();
            $table->dateTime('break_in')->nullable();
            $table->dateTime('break_out')->nullable();
            $table->boolean('break_violation')->default(false);
            $table->decimal('break_over_minutes', 8, 2)->nullable();
            $table->string('clock_in_image')->nullable();
            $table->string('clock_out_image')->nullable();
            $table->decimal('hours_worked', 8, 2)->nullable();
            $table->text('remarks')->nullable();
        });
        Schema::create('payroll_settings', function (Blueprint $table) {
            $table->string('setting_key')->primary();
            $table->string('value');
        });
        DB::table('permissions')->insert(['permission_id' => 'attendance', 'name' => 'attendance.view']);
    }

    private function user(string $id, string $scope, string $department = 'dept-a'): User
    {
        DB::table('users')->insert(['user_id' => $id, 'username' => $id]);
        DB::table('employees')->insert([
            'employee_id' => 'emp-'.$id,
            'user_id' => $id,
            'employee_code' => strtoupper($id),
            'first_name' => 'Test',
            'last_name' => ucfirst($id),
            'department_id' => $department,
        ]);
        DB::table('roles')->insert(['role_id' => $id, 'name' => $id]);
        DB::table('user_roles')->insert(['role_id' => $id, 'user_id' => $id]);
        DB::table('role_permissions')->insert(['role_id' => $id, 'permission_id' => 'attendance', 'scope' => $scope]);

        return User::findOrFail($id);
    }

    private function attendance(string $id, string $department, string $clockIn): void
    {
        DB::table('departments')->updateOrInsert(['department_id' => $department], ['name' => strtoupper($department)]);
        DB::table('employees')->updateOrInsert(
            ['employee_id' => $id],
            [
                'employee_code' => strtoupper($id),
                'first_name' => 'Employee',
                'last_name' => $id,
                'department_id' => $department,
            ],
        );
        DB::table('shifts')->updateOrInsert(
            ['shift_id' => 'shift'],
            ['start_time' => '09:00:00', 'end_time' => '17:00:00', 'break_minutes' => 15, 'is_overnight' => 0],
        );
        $scheduleId = 'schedule-'.$id;
        DB::table('employee_schedules')->insert([
            'schedule_id' => $scheduleId,
            'employee_id' => $id,
            'shift_id' => 'shift',
            'work_date' => substr($clockIn, 0, 10),
        ]);
        DB::table('attendance')->insert([
            'attendance_id' => 'attendance-'.$id,
            'schedule_id' => $scheduleId,
            'clock_in' => $clockIn,
            'hours_worked' => 8,
        ]);
    }

    public function test_department_managers_only_see_their_records_and_status_filters_apply(): void
    {
        $this->travelTo(CarbonImmutable::today()->setTime(12, 0)); // before the 17:00 shift end, or the record is a missing clock-out
        $today = CarbonImmutable::today();
        $this->attendance('a', 'dept-a', $today->setTime(9, 10)->toDateTimeString());
        $this->attendance('b', 'dept-b', $today->setTime(9, 1)->toDateTimeString());
        DB::table('payroll_settings')->insert(['setting_key' => 'attendance_grace_minutes', 'value' => '5']);
        $manager = $this->user('manager', 'department');

        $this->actingAs($manager)->get($this->base.'?from='.$today->toDateString().'&to='.$today->toDateString().'&filter=late')
            ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr3/time-attendance/time')
            ->where('scope', 'department')
            ->where('total', 1)
            ->where('records.0.employee_id', 'a')
            ->where('records.0.status', 'Late 10m')
            ->where('stats.employees', 2));
    }

    public function test_employee_can_start_and_end_a_break_only_on_open_attendance(): void
    {
        $this->travelTo(CarbonImmutable::today()->setTime(12, 0));
        $employee = $this->user('worker', 'own');
        $this->attendance('emp-worker', 'dept-a', now()->subHour()->toDateTimeString());

        $this->actingAs($employee)->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr3/time-attendance/time')
            ->where('scope', 'own')
            ->has('mine', 1));
        $this->post($this->base, ['action' => 'break_in'])->assertRedirect($this->base)->assertSessionHas('success', 'Break started.');
        $this->travel(20)->minutes();
        $this->post($this->base, ['action' => 'break_out'])
            ->assertRedirect($this->base)
            ->assertSessionHas('danger', 'Break exceeded allowed 15 minutes by 5 minutes.');
        $this->assertDatabaseHas('attendance', [
            'attendance_id' => 'attendance-emp-worker',
            'break_violation' => 1,
            'break_over_minutes' => 5,
        ]);
        $this->travelBack();
    }
}
