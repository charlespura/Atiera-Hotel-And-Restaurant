<?php

namespace Tests\Feature\Hr3\Timesheet;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class Timesheet15dayTest extends TestCase
{
    private const PAGE = '/hr3/timesheet/timesheet15day';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        TimesheetSchema::create();

        DB::table('departments')->insert([
            ['department_id' => 'dept-1', 'name' => 'Kitchen'],
            ['department_id' => 'dept-2', 'name' => 'Front Office'],
        ]);
        DB::table('positions')->insert(['position_id' => 'pos-1', 'title' => 'Cook']);
        DB::table('permissions')->insert([
            ['permission_id' => 'ts-view', 'name' => 'timesheet.view'],
            ['permission_id' => 'ts-approve', 'name' => 'timesheet.approve'],
        ]);
        TimesheetSchema::user('user-1', 'emp-1', 'Ana', 'Cruz', 'dept-1', 'staff', ['ts-view' => 'own']);
        TimesheetSchema::user('user-2', 'emp-2', 'Ben', 'Reyes', 'dept-1', 'manager', ['ts-view' => 'department', 'ts-approve' => 'department']);
        TimesheetSchema::user('user-3', 'emp-3', 'Cara', 'Lim', 'dept-2', 'staff2', ['ts-view' => 'own']);
        TimesheetSchema::user('user-4', 'emp-4', 'Dan', 'Abad', 'dept-1', 'staff3', ['ts-view' => 'own']);

        $this->timesheet('ts-1', 'user-1', '2026-11-03', 8, 'Pending');
        $this->timesheet('ts-2', 'user-1', '2026-11-04', 7.5, 'Approved');
        $this->timesheet('ts-3', 'user-4', '2026-11-14', 8, 'Pending');
        $this->timesheet('ts-4', 'user-3', '2026-11-05', 8, 'Pending');
        $this->timesheet('ts-5', 'user-2', '2026-11-06', 8, 'Pending');
        $this->timesheet('ts-6', 'user-1', '2026-11-20', 6, 'Approved');
    }

    public function test_the_manager_sees_their_departments_pay_periods_and_one_periods_employees(): void
    {
        $this->actingAs(User::findOrFail('user-2'))->get(self::PAGE)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('hr3/timesheet/timesheet15day')
                ->where('scope', 'department')
                ->where('canEdit', true)
                ->has('periods', 2)
                ->where('periods.0.start', '2026-11-16')
                ->where('periods.0.end', '2026-11-30')
                ->where('periods.0.status', 'Approved')
                ->where('periods.1.start', '2026-11-01')
                ->where('periods.1.end', '2026-11-15')
                ->where('periods.1.status', 'Mixed')
                ->where('periods.1.timesheets', 4)
                ->where('periods.1.people', 3)
                ->where('periods.1.pending', 3)
                ->where('periods.1.hours', 31.5)
                ->where('detail', null));

        $this->get(self::PAGE.'?period=2026-11-01')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('detail.start', '2026-11-01')
                ->where('detail.end', '2026-11-15')
                ->has('detailRows', 3)
                ->where('detailRows.0.employee_name', 'Dan Abad')
                ->where('detailRows.1.employee_name', 'Ana Cruz')
                ->where('detailRows.1.days_worked', 2)
                ->where('detailRows.1.total_hours', 15.5)
                ->where('detailRows.1.status', 'Pending')
                ->where('detailRows.2.employee_name', 'Ben Reyes'));
    }

    public function test_deciding_a_period_skips_own_other_departments_and_locked_dates(): void
    {
        DB::table('payroll_periods')->insert(['run_type' => 'Regular', 'status' => 'Approved', 'start_date' => '2026-11-14', 'end_date' => '2026-11-14']);

        $this->actingAs(User::findOrFail('user-2'))
            ->post(self::PAGE, ['timesheet_action' => 'Approved', 'period_start_15' => '2026-11-01', 'period_end_15' => '2026-11-15', 'back' => 'detail'])
            ->assertRedirect(self::PAGE.'?period=2026-11-01')
            ->assertSessionHas('success', '1 pending timesheet(s) from 2026-11-01 to 2026-11-15 set to Approved. 2 skipped (your own, or the payroll is approved).');

        $this->assertSame('Approved', DB::table('timesheet')->where('timesheet_id', 'ts-1')->value('status'));
        $this->assertSame('Pending', DB::table('timesheet')->where('timesheet_id', 'ts-3')->value('status'));
        $this->assertSame('Pending', DB::table('timesheet')->where('timesheet_id', 'ts-4')->value('status'));
        $this->assertSame('Pending', DB::table('timesheet')->where('timesheet_id', 'ts-5')->value('status'));
        $this->assertDatabaseHas('notifications', ['recipient_id' => 'user-1', 'title' => 'Timesheet approved']);

        $this->post(self::PAGE, ['timesheet_action' => 'Rejected', 'period_start_15' => '2026-11-16', 'period_end_15' => '2026-11-30'])
            ->assertRedirect(self::PAGE)
            ->assertSessionHas('danger', 'No pending timesheets you can decide in that period.');
        $this->post(self::PAGE, ['timesheet_action' => 'Maybe', 'period_start_15' => '2026-11-16', 'period_end_15' => '2026-11-30'])
            ->assertSessionHas('danger', 'Invalid action or missing period range.');
    }

    public function test_only_department_approvers_open_it_and_old_links_redirect(): void
    {
        $this->actingAs(User::findOrFail('user-1'))->get(self::PAGE)->assertForbidden();
        $this->actingAs(User::findOrFail('user-2'))->get(self::PAGE.'.php?period=2026-11-16')
            ->assertStatus(308)->assertRedirect(self::PAGE.'?period=2026-11-16');
    }

    private function timesheet(string $id, string $userId, string $date, float $hours, string $status): void
    {
        DB::table('timesheet')->insert([
            'timesheet_id' => $id, 'user_id' => $userId, 'period_start' => $date, 'period_end' => $date, 'total_hours' => $hours,
            'regular_hours' => $hours, 'status' => $status, 'calc_version' => 2, 'created_at' => '2026-11-30 00:00:00', 'updated_at' => '2099-01-01 00:00:00',
        ]);
    }
}
