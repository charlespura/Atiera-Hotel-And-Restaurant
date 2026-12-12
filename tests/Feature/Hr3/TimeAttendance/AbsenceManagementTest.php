<?php

namespace Tests\Feature\Hr3\TimeAttendance;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class AbsenceManagementTest extends TestCase
{
    private string $base = '/hr3/time-attendance/absence-management';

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
            $table->unsignedTinyInteger('status')->default(1);
            $table->date('hire_date')->nullable();
            $table->date('end_date')->nullable();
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
            $table->time('start_time');
            $table->time('end_time');
            $table->boolean('is_overnight')->default(false);
        });
        Schema::create('employee_schedules', function (Blueprint $table) {
            $table->string('schedule_id')->primary();
            $table->string('employee_id');
            $table->string('shift_id')->nullable();
            $table->date('work_date');
            $table->string('status')->default('scheduled');
        });
        Schema::create('attendance', function (Blueprint $table) {
            $table->string('attendance_id')->primary();
            $table->string('schedule_id');
            $table->dateTime('clock_in')->nullable();
            $table->dateTime('clock_out')->nullable();
        });
        Schema::create('absences', function (Blueprint $table) {
            $table->string('absence_id')->primary();
            $table->string('schedule_id');
            $table->string('employee_id');
            $table->date('absence_date');
            $table->string('absence_type');
            $table->decimal('days', 3, 2)->default(1);
            $table->unsignedBigInteger('leave_request_id')->nullable();
            $table->text('reason')->nullable();
            $table->boolean('auto_detected')->default(true);
            $table->boolean('penalty_applied')->default(false);
            $table->decimal('deducted_amount', 8, 2)->default(0);
            $table->string('status')->default('Recorded');
            $table->string('reviewed_by')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->string('payroll_period_id')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });
        Schema::create('leave_types', function (Blueprint $table) {
            $table->string('leave_type_id')->primary();
            $table->string('leave_name');
        });
        Schema::create('leave_requests', function (Blueprint $table) {
            $table->increments('leave_request_id');
            $table->string('employee_id');
            $table->string('leave_type_id');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('half_day')->nullable();
            $table->text('counted_dates')->nullable();
            $table->string('status');
            $table->text('reason')->nullable();
        });
        Schema::create('holiday_types', function (Blueprint $table) {
            $table->string('holiday_type_id')->primary();
            $table->string('pay_rule');
        });
        Schema::create('holidays', function (Blueprint $table) {
            $table->string('holiday_id')->primary();
            $table->string('holiday_type_id');
            $table->string('holiday_name');
            $table->date('holiday_date');
            $table->string('status');
        });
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
        DB::table('permissions')->insert([
            ['permission_id' => 'attendance-view', 'name' => 'attendance.view'],
            ['permission_id' => 'attendance-approve', 'name' => 'attendance.correction.approve'],
        ]);
    }

    private function user(string $id, string $department, string $scope = 'all', bool $canManage = true): User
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
        DB::table('role_permissions')->insert([
            ['role_id' => $id, 'permission_id' => 'attendance-view', 'scope' => $scope],
            ...($canManage ? [['role_id' => $id, 'permission_id' => 'attendance-approve', 'scope' => $scope]] : []),
        ]);

        return User::findOrFail($id);
    }

    private function employee(string $id, string $department): void
    {
        DB::table('employees')->insert([
            'employee_id' => $id,
            'employee_code' => strtoupper($id),
            'first_name' => 'Employee',
            'last_name' => $id,
            'department_id' => $department,
            'status' => 1,
        ]);
        DB::table('departments')->updateOrInsert(['department_id' => $department], ['name' => strtoupper($department)]);
        DB::table('shifts')->updateOrInsert(['shift_id' => 'day'], [
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'is_overnight' => 0,
        ]);
    }

    private function schedule(string $employeeId, string $date, string $scheduleId): void
    {
        DB::table('employee_schedules')->insert([
            'schedule_id' => $scheduleId,
            'employee_id' => $employeeId,
            'shift_id' => 'day',
            'work_date' => $date,
            'status' => 'scheduled',
        ]);
    }

    public function test_department_scope_only_lists_its_own_absences(): void
    {
        $today = CarbonImmutable::today()->toDateString();
        $this->employee('a', 'dept-a');
        $this->employee('b', 'dept-b');
        $this->schedule('a', $today, 'schedule-a');
        $this->schedule('b', $today, 'schedule-b');
        foreach (['a', 'b'] as $employee) {
            DB::table('absences')->insert([
                'absence_id' => 'absence-'.$employee,
                'schedule_id' => 'schedule-'.$employee,
                'employee_id' => $employee,
                'absence_date' => $today,
                'absence_type' => 'Unexcused',
                'reason' => 'No clock-in',
            ]);
        }
        $manager = $this->user('manager', 'dept-a', 'department', false);

        $this->actingAs($manager)->get($this->base)
            ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr3/time-attendance/absence-management')
            ->where('scope', 'department')
            ->has('absences', 1)
            ->where('absences.0.employee_id', 'a')
            ->where('canManage', false));
    }

    public function test_hr_can_record_a_scheduled_absence_with_a_uuid_and_detect_ended_shifts(): void
    {
        $now = CarbonImmutable::today()->setTime(23, 0);
        $this->travelTo($now);
        $date = $now->subDay()->toDateString();
        $this->employee('worker', 'dept-a');
        $this->schedule('worker', $date, 'schedule-worker');
        $hr = $this->user('hr', 'dept-a');

        $this->actingAs($hr)->post($this->base.'?new=1', [
            'action' => 'create',
            'employee_id' => 'worker',
            'absence_date' => $date,
            'reason' => 'Manager report',
        ])->assertRedirect($this->base.'?new=1')->assertSessionHas('success');

        $manualId = DB::table('absences')->where('schedule_id', 'schedule-worker')->value('absence_id');
        $this->assertIsString($manualId);
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/i', $manualId);
        $this->assertDatabaseHas('absences', [
            'absence_id' => $manualId,
            'absence_type' => 'Unexcused',
            'auto_detected' => 0,
        ]);

        $this->employee('detected', 'dept-a');
        $this->schedule('detected', $date, 'schedule-detected');
        $this->employee('on-leave', 'dept-a');
        $this->schedule('on-leave', $date, 'schedule-on-leave');
        DB::table('leave_types')->insert(['leave_type_id' => 'annual', 'leave_name' => 'Annual Leave']);
        DB::table('leave_requests')->insert([
            'employee_id' => 'on-leave',
            'leave_type_id' => 'annual',
            'start_date' => $date,
            'end_date' => $date,
            'status' => 'Approved',
        ]);
        $this->employee('on-official-business', 'dept-a');
        $this->schedule('on-official-business', $date, 'schedule-on-official-business');
        Schema::create('ob_requests', function (Blueprint $table) {
            $table->increments('request_id');
            $table->string('employee_id');
            $table->date('work_date');
            $table->string('status');
            $table->boolean('whole_day')->default(false);
            $table->decimal('hours', 5, 2)->default(0);
            $table->string('destination');
        });
        DB::table('ob_requests')->insert([
            'employee_id' => 'on-official-business',
            'work_date' => $date,
            'status' => 'Approved',
            'whole_day' => 1,
            'hours' => 8,
            'destination' => 'Client site',
        ]);
        $this->post($this->base, [
            'action' => 'detect',
            'start_date' => $date,
            'end_date' => $date,
        ])->assertRedirect($this->base)->assertSessionHas('success');

        $detectedId = DB::table('absences')->where('schedule_id', 'schedule-detected')->value('absence_id');
        $this->assertIsString($detectedId);
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/i', $detectedId);
        $this->assertDatabaseHas('absences', [
            'absence_id' => $detectedId,
            'absence_type' => 'Unexcused',
            'auto_detected' => 1,
        ]);
        $this->assertDatabaseHas('absences', [
            'schedule_id' => 'schedule-on-leave',
            'absence_type' => 'Approved Leave',
            'status' => 'Excused',
        ]);
        $this->assertDatabaseMissing('absences', ['schedule_id' => 'schedule-on-official-business']);
        $this->travelBack();
    }

    public function test_employee_cannot_record_an_absence(): void
    {
        $employee = $this->user('worker', 'dept-a', 'own', false);

        $this->actingAs($employee)->post($this->base, [
            'action' => 'create',
            'employee_id' => 'emp-worker',
            'absence_date' => CarbonImmutable::today()->toDateString(),
        ])->assertForbidden();
    }

    public function test_absence_decisions_reject_self_decisions_and_locked_payroll_dates(): void
    {
        $hr = $this->user('hr', 'dept-a');
        $this->employee('worker', 'dept-a');
        $date = CarbonImmutable::today()->subDay()->toDateString();
        $this->schedule('worker', $date, 'schedule-worker');
        DB::table('employee_schedules')->insert([
            'schedule_id' => 'schedule-hr',
            'employee_id' => 'emp-hr',
            'shift_id' => 'day',
            'work_date' => $date,
            'status' => 'scheduled',
        ]);
        DB::table('absences')->insert([
            [
                'absence_id' => 'own-absence',
                'schedule_id' => 'schedule-hr',
                'employee_id' => 'emp-hr',
                'absence_date' => $date,
                'absence_type' => 'Unexcused',
                'reason' => 'No clock-in',
            ],
            [
                'absence_id' => 'locked-absence',
                'schedule_id' => 'schedule-worker',
                'employee_id' => 'worker',
                'absence_date' => $date,
                'absence_type' => 'Unexcused',
                'reason' => 'No clock-in',
            ],
        ]);
        DB::table('payroll_periods')->insert([
            'period_id' => 'payroll',
            'start_date' => $date,
            'end_date' => $date,
            'run_type' => 'Regular',
            'status' => 'Approved',
        ]);

        $this->actingAs($hr)->post($this->base.'?decide=own-absence', [
            'action' => 'decide',
            'absence_id' => 'own-absence',
            'decision' => 'excused',
            'reason' => 'Self decision',
        ])->assertRedirect($this->base.'?decide=own-absence')
            ->assertSessionHas('danger', 'Absences are decided by HR, never by the employee.');

        $this->post($this->base.'?decide=locked-absence', [
            'action' => 'decide',
            'absence_id' => 'locked-absence',
            'decision' => 'excused',
            'reason' => 'Payroll already closed',
        ])->assertRedirect($this->base.'?decide=locked-absence')
            ->assertSessionHas('danger', 'This absence is in a closed cut-off or an approved payroll and can no longer change.');

        $this->assertDatabaseHas('absences', ['absence_id' => 'own-absence', 'absence_type' => 'Unexcused']);
        $this->assertDatabaseHas('absences', ['absence_id' => 'locked-absence', 'absence_type' => 'Unexcused']);
    }

    private function obTable(): void
    {
        Schema::create('ob_requests', function (Blueprint $table) {
            $table->increments('request_id');
            $table->string('employee_id');
            $table->date('work_date');
            $table->string('status');
            $table->boolean('whole_day')->default(false);
            $table->decimal('hours', 5, 2)->default(0);
            $table->string('destination')->default('');
        });
    }

    public function test_the_browser_detection_endpoint_keeps_the_legacy_address_and_answers(): void
    {
        $url = '/hr3/time-attendance/cronjob-absence.php';
        $this->travelTo(CarbonImmutable::today()->setTime(23, 0));
        $this->obTable();
        $yesterday = CarbonImmutable::yesterday()->toDateString();
        $this->employee('worker', 'dept-a');
        $this->schedule('worker', $yesterday, 'schedule-worker');

        $this->actingAs($this->user('own', 'dept-a', 'own'))->getJson($url.'?run_cron=1')->assertForbidden()
            ->assertExactJson(['success' => false, 'error' => 'Only attendance approvers can run absence detection.']);
        $this->actingAs($this->user('hr', 'dept-a'));
        $this->getJson($url)->assertStatus(400)->assertExactJson(['success' => false, 'error' => 'Nothing to do.']);

        $today = CarbonImmutable::today()->toDateString();
        $this->getJson($url.'?run_cron=1')->assertOk()->assertExactJson([
            'success' => true, 'detected' => 1, 'start_date' => $yesterday, 'end_date' => $today,
            'message' => "Absence detection completed for $yesterday to $today",
        ]);
        $this->assertDatabaseHas('absences', ['schedule_id' => 'schedule-worker', 'auto_detected' => 1, 'status' => 'Recorded']);
        $this->getJson($url.'?run_cron=1&action=stats&start_date='.$yesterday)->assertOk()
            ->assertJsonPath('stats.total', 1)->assertJsonPath('stats.unexcused', 1)->assertJsonPath('start_date', $yesterday);
        // A browser run covers at most 92 days.
        $this->getJson($url.'?run_cron=1&start_date=2020-01-01&end_date='.$today)
            ->assertJsonPath('start_date', CarbonImmutable::today()->subDays(92)->toDateString());
        $this->travelBack();
    }

    public function test_the_command_scans_all_dates_in_windows_and_reports_stats(): void
    {
        $this->travelTo(CarbonImmutable::today()->setTime(23, 0));
        $this->obTable();
        $old = CarbonImmutable::today()->subDays(200)->toDateString();
        $recent = CarbonImmutable::yesterday()->toDateString();
        $this->employee('worker', 'dept-a');
        $this->schedule('worker', $old, 'schedule-old');
        $this->schedule('worker', $recent, 'schedule-recent');

        $this->artisan('hr3:detect-absences', ['action' => 'all'])->assertSuccessful()
            ->expectsOutputToContain('"detected": 2');
        $this->assertSame(2, DB::table('absences')->count());
        $this->artisan('hr3:detect-absences', ['action' => $recent])->assertSuccessful()->expectsOutputToContain('"detected": 0');
        $this->artisan('hr3:detect-absences', ['action' => 'stats', 'start' => $old, 'end' => $recent])->assertSuccessful()
            ->expectsOutputToContain('"start_date": "'.$old.'"');
        $this->travelBack();
    }
}
