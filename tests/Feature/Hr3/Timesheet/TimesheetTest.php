<?php

namespace Tests\Feature\Hr3\Timesheet;

use App\Hr3\Timesheet\TimeRules;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class TimesheetTest extends TestCase
{
    private const PAGE = '/hr3/timesheet/timesheet';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        TimesheetSchema::create();

        DB::table('departments')->insert([
            ['department_id' => 'dept-1', 'name' => 'Kitchen'],
            ['department_id' => 'dept-2', 'name' => 'Front Office'],
        ]);
        DB::table('positions')->insert(['position_id' => 'pos-1', 'title' => 'Cook', 'department_id' => 'dept-1']);
        DB::table('permissions')->insert([
            ['permission_id' => 'ts-view', 'name' => 'timesheet.view'],
            ['permission_id' => 'ts-approve', 'name' => 'timesheet.approve'],
        ]);
        TimesheetSchema::user('user-1', 'emp-1', 'Ana', 'Cruz', 'dept-1', 'staff', ['ts-view' => 'own']);
        TimesheetSchema::user('user-2', 'emp-2', 'Ben', 'Reyes', 'dept-1', 'manager', ['ts-view' => 'department', 'ts-approve' => 'department']);
        TimesheetSchema::user('user-3', 'emp-3', 'Cara', 'Lim', 'dept-2', 'staff2', ['ts-view' => 'own']);
        DB::table('shifts')->insert([
            'shift_id' => 'shift-am', 'shift_code' => 'AM', 'name' => 'Morning', 'start_time' => '08:00:00', 'end_time' => '17:00:00',
            'break_minutes' => 60, 'is_overnight' => 0, 'updated_at' => '2020-01-01 00:00:00',
        ]);
    }

    public function test_the_day_rules_match_legacy_arithmetic(): void
    {
        $shift = ['work_date' => '2026-12-01', 'start_time' => '08:00:00', 'end_time' => '17:00:00', 'break_minutes' => 60, 'is_overnight' => 0];
        $day = TimeRules::dayResult($shift, ['clock_in' => '2026-12-01 08:10:00', 'clock_out' => '2026-12-01 18:00:00'], ['grace' => 5, 'ot_min' => 30]);

        $this->assertSame(10, $day['late_minutes']);
        $this->assertSame(7.83, $day['regular_hours']);
        $this->assertSame(1.0, $day['overtime_hours']);
        $this->assertSame(8.83, $day['total_hours']);
        $this->assertSame(0.0, $day['undertime_hours']);
        $this->assertSame(1.0, $day['break_hours']);

        $early = TimeRules::dayResult($shift, ['clock_in' => '2026-12-01 07:55:00', 'clock_out' => '2026-12-01 16:00:00'], ['grace' => 5, 'ot_min' => 30]);
        $this->assertSame(0, $early['late_minutes']);
        $this->assertSame(7.0, $early['total_hours']);
        $this->assertSame(1.0, $early['undertime_hours']);

        $this->assertSame(8.0, TimeRules::shiftHours($shift));
        $this->assertSame(['2026-12-16', '2026-12-31'], TimeRules::halfMonth('2026-12-20'));
        $this->assertSame(TimeRules::window('2026-12-01', '22:00:00', '06:00:00')[1], strtotime('2026-12-02 06:00:00'));
    }

    public function test_attendance_becomes_a_pending_timesheet_and_the_employee_sees_only_their_own(): void
    {
        $date = now()->subDays(2)->toDateString();
        $this->worked('emp-1', 'user-1', $date, '08:10:00', '18:00:00');
        $this->worked('emp-3', 'user-3', $date, '08:00:00', '17:00:00');

        $this->actingAs(User::findOrFail('user-1'))->get(self::PAGE)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('hr3/timesheet/timesheet')
                ->where('scope', 'own')
                ->where('canEdit', false)
                ->has('rows', 1)
                ->where('rows.0.employee_name', 'Ana Cruz')
                ->where('rows.0.total_hours', 8.83)
                ->where('rows.0.overtime_hours', 1)
                ->where('rows.0.status', 'Pending')
                ->where('stats.pending', 1)
                ->where('filters.start_date', now()->subDays(31)->toDateString()));

        $this->assertDatabaseHas('timesheet', [
            'user_id' => 'user-1', 'period_start' => $date, 'late_minutes' => 10, 'calc_version' => TimeRules::VERSION, 'status' => 'Pending',
        ]);
    }

    public function test_a_missing_clock_out_is_noted_and_an_approved_timesheet_is_never_recalculated(): void
    {
        $date = now()->subDays(2)->toDateString();
        $this->worked('emp-1', 'user-1', $date, '08:00:00', null);
        $this->actingAs(User::findOrFail('user-1'))->get(self::PAGE)->assertOk();
        $this->assertDatabaseHas('timesheet', ['user_id' => 'user-1', 'remarks' => 'Missing clock-out', 'total_hours' => 0]);

        DB::table('timesheet')->update(['status' => 'Approved', 'updated_at' => '2020-01-01 00:00:00']);
        DB::table('attendance')->update(['clock_out' => $date.' 17:00:00', 'updated_at' => now()]);
        $this->get(self::PAGE)->assertOk();
        $this->assertDatabaseHas('timesheet', ['user_id' => 'user-1', 'status' => 'Approved', 'total_hours' => 0]);
    }

    public function test_a_manager_approves_their_department_and_the_employee_is_told(): void
    {
        $date = now()->subDays(2)->toDateString();
        $this->worked('emp-1', 'user-1', $date, '08:00:00', '17:00:00');
        // The employee's visit makes the timesheet; their approver is told (the person who made it never is).
        $this->actingAs(User::findOrFail('user-1'))->get(self::PAGE)->assertOk();
        $this->assertDatabaseHas('notifications', [
            'recipient_id' => 'user-2', 'source_table' => 'timesheet', 'source_id' => 'waiting:dept-1:'.date('Y-m-d'), 'title' => 'Timesheets to approve',
            'message' => 'New timesheets are waiting for approval in Kitchen: Ana Cruz ('.date('M j', strtotime($date)).').',
        ]);
        $this->assertDatabaseMissing('notifications', ['recipient_id' => 'user-1', 'title' => 'Timesheets to approve']);

        $this->actingAs(User::findOrFail('user-2'))->get(self::PAGE)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('scope', 'department')->where('canEdit', true)->has('rows', 1));

        $id = (string) DB::table('timesheet')->value('timesheet_id');
        $this->post(self::PAGE, ['decision' => 'Approved', 'timesheet_id' => $id, 'review_note' => 'Checked'])
            ->assertRedirect(self::PAGE)->assertSessionHas('success', '1 timesheet(s) approved.');

        $this->assertDatabaseHas('timesheet', ['timesheet_id' => $id, 'status' => 'Approved', 'reviewed_by' => 'user-2', 'remarks' => 'Approved: Checked']);
        $this->assertDatabaseHas('notifications', [
            'recipient_id' => 'user-1', 'title' => 'Timesheet approved',
            'message' => 'Your timesheet for '.date('D, M j', strtotime($date)).' (8 hours) was approved.',
        ]);

        // The waiting notice goes out once a day per department.
        $this->get(self::PAGE)->assertOk();
        $this->assertSame(1, DB::table('notifications')->where('title', 'Timesheets to approve')->count());
    }

    public function test_decisions_skip_own_other_department_decided_and_locked_timesheets(): void
    {
        $date = now()->subDays(2)->toDateString();
        $locked = now()->subDays(3)->toDateString();
        $this->worked('emp-2', 'user-2', $date, '08:00:00', '17:00:00');
        $this->worked('emp-3', 'user-3', $date, '08:00:00', '17:00:00');
        $this->worked('emp-1', 'user-1', $locked, '08:00:00', '17:00:00');
        $this->actingAs(User::findOrFail('user-2'))->get(self::PAGE)->assertOk();
        DB::table('payroll_periods')->insert(['run_type' => 'Regular', 'status' => 'Approved', 'start_date' => $locked, 'end_date' => $locked]);

        $ids = DB::table('timesheet')->orderBy('user_id')->pluck('timesheet_id', 'user_id');
        $this->post(self::PAGE, ['decision' => 'Approved', 'timesheet_ids' => [$ids['user-2'], $ids['user-3']]])
            ->assertSessionHas('danger', 'Nothing changed. 1 skipped: your own timesheet; 1 skipped: outside your department.');
        $this->post(self::PAGE, ['decision' => 'Rejected', 'timesheet_ids' => [$ids['user-1']]])
            ->assertSessionHas('danger', 'Nothing changed. 1 skipped: the payroll for that date is approved.');
        $this->assertSame(0, DB::table('timesheet')->where('status', '<>', 'Pending')->count());

        // The payroll lock also keeps the timesheet out of a recalculation.
        $this->assertSame(0, DB::table('timesheet')->where('timesheet_id', $ids['user-1'])->value('late_minutes'));
    }

    public function test_the_form_checks_match_the_legacy_messages(): void
    {
        $this->actingAs(User::findOrFail('user-1'))->post(self::PAGE, ['decision' => 'Approved', 'timesheet_id' => 'x'])
            ->assertSessionHas('danger', 'You do not approve timesheets.');
        $this->actingAs(User::findOrFail('user-2'))->post(self::PAGE, ['decision' => 'Maybe', 'timesheet_id' => 'x'])
            ->assertSessionHas('danger', 'Choose approve or reject.');
        $this->post(self::PAGE, ['decision' => 'Approved'])
            ->assertSessionHas('danger', 'Tick at least one timesheet.');
    }

    public function test_approved_leave_makes_an_approved_timesheet_that_goes_when_the_leave_is_cancelled(): void
    {
        $date = now()->subDays(4)->toDateString();
        DB::table('employee_schedules')->insert([
            'schedule_id' => 'sch-leave', 'employee_id' => 'emp-1', 'work_date' => $date, 'status' => 'scheduled', 'shift_id' => 'shift-am',
            'rest_day_work' => 0, 'updated_at' => '2020-01-01 00:00:00',
        ]);
        DB::table('leave_types')->insert(['leave_type_id' => 1, 'leave_name' => 'Vacation leave', 'is_paid' => 1]);
        DB::table('leave_requests')->insert([
            'leave_request_id' => 7, 'employee_id' => 'emp-1', 'leave_type_id' => 1, 'start_date' => $date, 'end_date' => $date,
            'half_day' => null, 'counted_dates' => json_encode([$date]), 'status' => 'Approved',
        ]);

        $this->actingAs(User::findOrFail('user-1'))->get(self::PAGE)->assertOk();
        $this->assertDatabaseHas('timesheet', [
            'user_id' => 'user-1', 'period_start' => $date, 'leave_request_id' => 7, 'total_hours' => 8, 'status' => 'Approved',
            'remarks' => 'Vacation leave (Paid)', 'schedule_id' => 'sch-leave',
        ]);

        DB::table('leave_requests')->update(['status' => 'Cancelled']);
        $this->get(self::PAGE)->assertOk();
        $this->assertDatabaseMissing('timesheet', ['user_id' => 'user-1', 'period_start' => $date]);
    }

    public function test_the_old_address_redirects_with_its_query_string(): void
    {
        $this->actingAs(User::findOrFail('user-1'))->get('/hr3/timesheet/timesheet.php?id=abc&status=Pending')
            ->assertStatus(308)->assertRedirect(self::PAGE.'?id=abc&status=Pending');
    }

    public function test_people_without_timesheet_access_cannot_open_it(): void
    {
        DB::table('users')->insert(['user_id' => 'user-9', 'username' => 'user-9']);
        $this->actingAs(User::findOrFail('user-9'))->get(self::PAGE)->assertForbidden();
    }

    private function worked(string $employeeId, string $userId, string $date, string $in, ?string $out): void
    {
        $schedule = 'sch-'.$employeeId.'-'.$date;
        DB::table('employee_schedules')->insert([
            'schedule_id' => $schedule, 'employee_id' => $employeeId, 'work_date' => $date, 'status' => 'scheduled', 'shift_id' => 'shift-am',
            'rest_day_work' => 0, 'updated_at' => '2020-01-01 00:00:00',
        ]);
        DB::table('attendance')->insert([
            'attendance_id' => 'att-'.$schedule, 'schedule_id' => $schedule, 'user_id' => $userId, 'employee_id' => $employeeId,
            'clock_in' => "$date $in", 'clock_out' => $out ? "$date $out" : null, 'updated_at' => '2020-01-01 00:00:00',
        ]);
    }
}
