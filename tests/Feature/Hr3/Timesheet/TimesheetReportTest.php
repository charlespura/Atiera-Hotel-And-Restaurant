<?php

namespace Tests\Feature\Hr3\Timesheet;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class TimesheetReportTest extends TestCase
{
    private const PAGE = '/hr3/timesheet/timesheet-report';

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
        DB::table('employees')->insert(['employee_id' => 'emp-9', 'first_name' => 'No', 'last_name' => 'Login', 'department_id' => 'dept-1']);

        foreach ([['ts-1', 'user-1', '2026-11-03', 8.5, 1, 'Approved'], ['ts-2', 'user-1', '2026-11-04', 7.25, 0, 'Pending'], ['ts-3', 'user-1', '2026-10-01', 8, 0, 'Approved'], ['ts-4', 'user-3', '2026-11-03', 8, 0, 'Approved']] as [$id, $user, $date, $hours, $ot, $status]) {
            DB::table('timesheet')->insert([
                'timesheet_id' => $id, 'user_id' => $user, 'period_start' => $date, 'period_end' => $date, 'total_hours' => $hours,
                'overtime_hours' => $ot, 'undertime_hours' => 0.5, 'break_hours' => 1, 'status' => $status,
            ]);
        }
    }

    public function test_a_manager_reports_on_one_employee_of_their_department(): void
    {
        $this->actingAs(User::findOrFail('user-2'))->get(self::PAGE)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('hr3/timesheet/timesheet-report')
                ->where('employees', [['value' => 'user-1', 'label' => 'Ana Cruz'], ['value' => 'user-2', 'label' => 'Ben Reyes']])
                ->where('filters.employee_id', ''));

        $this->get(self::PAGE.'?employee_id=user-1&start_date=2026-11-01&end_date=2026-11-30')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('selectedName', 'Ana Cruz')
                ->has('rows', 2)
                ->where('rows.0.period_start', '2026-11-04')
                ->where('stats.totalHours', 15.75)
                ->where('stats.overtime', 1)
                ->where('stats.undertime', 1)
                ->where('stats.approved', 1));

        // Another department's employee: nothing, even when asked for by id.
        $this->get(self::PAGE.'?employee_id=user-3')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('rows', 0)->where('selectedName', ''));
    }

    public function test_own_scope_cannot_open_it_and_old_links_redirect(): void
    {
        $this->actingAs(User::findOrFail('user-1'))->get(self::PAGE)->assertForbidden();
        $this->actingAs(User::findOrFail('user-2'))->get(self::PAGE.'.php?employee_id=user-1')
            ->assertStatus(308)->assertRedirect(self::PAGE.'?employee_id=user-1');
    }
}
