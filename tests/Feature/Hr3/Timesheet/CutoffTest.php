<?php

namespace Tests\Feature\Hr3\Timesheet;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class CutoffTest extends TestCase
{
    private const PAGE = '/hr3/timesheet/cutoff';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Carbon::setTestNow('2026-12-11 10:00:00');
        TimesheetSchema::create();

        DB::table('departments')->insert([
            ['department_id' => 'dept-1', 'name' => 'Kitchen'],
            ['department_id' => 'dept-2', 'name' => 'Front Office'],
        ]);
        DB::table('permissions')->insert([
            ['permission_id' => 'ts-view', 'name' => 'timesheet.view'],
            ['permission_id' => 'ts-approve', 'name' => 'timesheet.approve'],
            ['permission_id' => 'pay-run', 'name' => 'payroll.run'],
        ]);
        TimesheetSchema::user('user-1', 'emp-1', 'Ana', 'Cruz', 'dept-1', 'staff', ['ts-view' => 'own']);
        TimesheetSchema::user('user-2', 'emp-2', 'Ben', 'Reyes', 'dept-1', 'manager', ['ts-view' => 'department', 'ts-approve' => 'department']);
        TimesheetSchema::user('user-3', 'emp-3', 'Cara', 'Lim', 'dept-2', 'staff2', ['ts-view' => 'own']);
        TimesheetSchema::user('user-4', 'emp-4', 'Dan', 'Sy', 'dept-2', 'hr', ['ts-view' => 'all', 'ts-approve' => 'all']);
        TimesheetSchema::user('user-5', 'emp-5', 'Eve', 'Go', 'dept-2', 'payroll', ['pay-run' => 'all']);

        foreach ([['ts-1', 'user-1', '2026-11-17', 'Pending'], ['ts-2', 'user-3', '2026-11-18', 'Pending'], ['ts-3', 'user-1', '2026-11-19', 'Approved'], ['ts-4', 'user-1', '2026-12-02', 'Pending']] as [$id, $user, $date, $status]) {
            DB::table('timesheet')->insert([
                'timesheet_id' => $id, 'user_id' => $user, 'period_start' => $date, 'period_end' => $date, 'total_hours' => 8,
                'overtime_hours' => 0, 'undertime_hours' => 0, 'break_hours' => 1, 'status' => $status,
            ]);
        }
        DB::table('attendance_exceptions')->insert([
            'exception_id' => 'x-1', 'employee_id' => 'emp-1', 'work_date' => '2026-11-20', 'severity' => 'info', 'type' => 'left_early', 'status' => 'Open',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array<string, int> */
    private static function counts(AssertableInertia $page): array
    {
        $counts = [];
        foreach ($page->toArray()['props']['checklist'] as $item) {
            $counts[$item['label']] = $item['count'];
        }

        return $counts;
    }

    public function test_who_opens_the_page_and_what_they_see(): void
    {
        $this->actingAs(User::findOrFail('user-1'))->get(self::PAGE)->assertForbidden();

        // A manager sees their department's list; the last finished period is the default.
        $this->actingAs(User::findOrFail('user-2'))->get(self::PAGE.'?department=dept-2')->assertOk()
            ->assertInertia(function (AssertableInertia $page): void {
                $page->component('hr3/timesheet/cutoff')
                    ->where('start', '2026-11-16')->where('end', '2026-11-30')->where('label', 'Nov 16–30')
                    ->where('departments', [])->where('departmentId', 'dept-1')
                    ->where('blocking', 1)->where('ended', true)->where('hr', false)->where('canRefresh', true)
                    ->where('periods.0.label', 'Dec 1–15, 2026')->where('periods.0.state', 'in progress')
                    ->where('periods.1.state', 'open')->has('periods', 8);
                $counts = self::counts($page);
                $this->assertSame(1, $counts['Timesheets not approved']);
                $this->assertSame(1, $counts['Small items (left a few minutes early)']);
            });

        // HR sees everyone, or one department; payroll sees the status but cannot run the check.
        $this->actingAs(User::findOrFail('user-4'))->get(self::PAGE)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('blocking', 2)->where('hr', true)->has('departments', 2));
        $this->get(self::PAGE.'?department=dept-2')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('blocking', 1)->where('departmentId', 'dept-2'));
        $this->get(self::PAGE.'?start=2026-12-05')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('start', '2026-12-01')->where('end', '2026-12-15')
                ->where('ended', false)->where('closableFrom', 'Dec 16, 2026'));

        $this->actingAs(User::findOrFail('user-5'))->get(self::PAGE)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('canRefresh', false)->where('hr', false));
        $this->post(self::PAGE, ['action' => 'refresh', 'start' => '2026-11-16'])->assertForbidden();

        $this->get('/hr3/timesheet/cutoff.php?start=2026-11-16')->assertStatus(308)->assertRedirect(self::PAGE.'?start=2026-11-16');
    }

    public function test_hr_closes_and_reopens_a_cut_off(): void
    {
        // Only HR closes, only once the period is over, and open items need a reason.
        $this->actingAs(User::findOrFail('user-2'))->post(self::PAGE, ['action' => 'close', 'start' => '2026-11-16'])
            ->assertRedirect(self::PAGE.'?start=2026-11-16')->assertSessionHas('danger', 'Only HR closes the cut-off.');
        $this->actingAs(User::findOrFail('user-4'))->post(self::PAGE, ['action' => 'close', 'start' => '2026-12-01'])
            ->assertSessionHas('danger', 'The period is not over yet. It can be closed from Dec 16, 2026.');
        $this->post(self::PAGE, ['action' => 'close', 'start' => '2026-11-16'])
            ->assertSessionHas('danger', '2 item(s) are still open. Decide them, or give the reason to close anyway.');
        $this->assertSame(0, DB::table('timesheet_cutoffs')->count());

        $this->post(self::PAGE, ['action' => 'close', 'start' => '2026-11-16', 'override' => ' Payroll must be released today ', 'department' => 'dept-2'])
            ->assertRedirect(self::PAGE.'?start=2026-11-16&department=dept-2')
            ->assertSessionHas('success', 'Cut-off Nov 16–30 closed. Its HR3 records are now final and payroll was told.');
        $row = DB::table('timesheet_cutoffs')->first();
        $this->assertSame('Closed', $row->status);
        $this->assertSame('user-4', $row->closed_by);
        $this->assertSame('Payroll must be released today', $row->override_reason);
        $this->assertSame(2, json_decode((string) $row->checklist, true)['timesheets']);
        $notice = DB::table('notifications')->where('recipient_id', 'user-5')->first();
        $this->assertSame('HR3 cut-off Nov 16–30 closed', $notice->title);
        $this->assertSame('HR closed the attendance cut-off for Nov 16–30. Payroll can be computed from the approved timesheets. Closed with 2 open item(s): Payroll must be released today', $notice->message);

        $this->post(self::PAGE, ['action' => 'close', 'start' => '2026-11-16'])->assertSessionHas('danger', 'This cut-off is already closed.');
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page->where('closed', true)
            ->where('cutoff.closed_by', 'user-4')->where('cutoff.override_reason', 'Payroll must be released today')
            ->where('periods.1.state', 'closed'));

        // Reopen needs a reason, and is refused once the payroll is approved.
        $this->post(self::PAGE, ['action' => 'reopen', 'start' => '2026-11-16'])->assertSessionHas('danger', 'Give the reason for reopening.');
        DB::table('payroll_periods')->insert(['name' => 'Nov 16-30', 'run_type' => 'Regular', 'status' => 'Approved', 'start_date' => '2026-11-16', 'end_date' => '2026-11-30']);
        $this->post(self::PAGE, ['action' => 'reopen', 'start' => '2026-11-16', 'reason' => 'Late certificate'])
            ->assertSessionHas('danger', 'The payroll for these dates is already approved. Correct it with an adjustment in the next payroll.');
        DB::table('payroll_periods')->update(['status' => 'Draft']);
        $this->post(self::PAGE, ['action' => 'reopen', 'start' => '2026-11-16', 'reason' => 'Late certificate'])
            ->assertSessionHas('success', 'Cut-off Nov 16–30 reopened. HR3 records of those dates can change again.');
        $row = DB::table('timesheet_cutoffs')->first();
        $this->assertSame('Reopened', $row->status);
        $this->assertSame('Late certificate', $row->reopen_reason);
        $this->get(self::PAGE)->assertInertia(fn (AssertableInertia $page) => $page->where('closed', false)
            ->where('cutoff.status', 'Reopened')->where('payroll', ['name' => 'Nov 16-30', 'status' => 'Draft']));
    }
}
