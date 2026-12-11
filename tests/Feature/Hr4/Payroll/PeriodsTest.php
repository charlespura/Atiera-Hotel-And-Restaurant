<?php

namespace Tests\Feature\Hr4\Payroll;

use App\Hr4\Payroll\PayrollCompute;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class PeriodsTest extends TestCase
{
    private string $base = '/hr4/payroll/periods';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Hr4Schema::periods();
        DB::table('departments')->insert([['department_id' => 'd1', 'name' => 'Restaurant']]);
        DB::table('employees')->insert([
            ['employee_id' => 'e1', 'user_id' => 'u1', 'employee_code' => 'EMP-1', 'first_name' => 'Ana', 'last_name' => 'Cruz', 'department_id' => 'd1', 'status' => '1', 'salary_amount' => 22000, 'hire_date' => '2025-01-06'],
            ['employee_id' => 'e2', 'user_id' => 'u2', 'employee_code' => 'EMP-2', 'first_name' => 'Ben', 'last_name' => 'Reyes', 'department_id' => 'd1', 'status' => '1', 'salary_amount' => 33000, 'hire_date' => '2025-01-06'],
            ['employee_id' => 'e3', 'user_id' => 'u3', 'employee_code' => 'EMP-3', 'first_name' => 'Cy', 'last_name' => 'Lim', 'department_id' => 'd1', 'status' => '3', 'salary_amount' => 30000, 'hire_date' => '2025-01-06'],
        ]);
        DB::table('payroll_periods')->insert([
            ['period_id' => 'p-old', 'name' => 'Oct 16–31, 2026', 'start_date' => '2026-10-16', 'end_date' => '2026-10-31', 'pay_date' => '2026-11-05', 'status' => 'Released'],
            ['period_id' => 'p-nov', 'name' => 'Nov 1–15, 2026', 'start_date' => '2026-11-01', 'end_date' => '2026-11-15', 'pay_date' => '2026-11-20', 'status' => 'Open'],
        ]);
        DB::table('timesheet')->insert([
            ['timesheet_id' => 't1', 'user_id' => 'u1', 'employee_id' => 'e1', 'period_start' => '2026-11-03', 'total_hours' => 10, 'overtime_hours' => 2, 'undertime_hours' => 0.5, 'late_minutes' => 30, 'status' => 'Approved'],
            ['timesheet_id' => 't2', 'user_id' => 'u1', 'employee_id' => 'e1', 'period_start' => '2026-11-04', 'total_hours' => 8, 'overtime_hours' => 0, 'undertime_hours' => 0, 'late_minutes' => 0, 'status' => 'Pending'],
        ]);
        DB::table('absences')->insert(['absence_id' => 'a1', 'employee_id' => 'e1', 'absence_date' => '2026-11-05', 'days' => 1]);
        DB::table('benefit_plans')->insert(['plan_id' => 'bp1', 'name' => 'HMO', 'type' => 'HMO', 'employee_share' => 200]);
        DB::table('benefit_enrollments')->insert(['enrollment_id' => 'be1', 'plan_id' => 'bp1', 'employee_id' => 'e1', 'status' => 'Active']);
        DB::table('employee_loans')->insert(['loan_id' => 'l1', 'loan_no' => 'LN-1', 'employee_id' => 'e1', 'loan_type' => 'Cash advance', 'principal' => 1000, 'installment' => 500, 'installments' => 2, 'status' => 'Active']);
    }

    public function test_list_and_legacy_address(): void
    {
        $this->actingAs(Hr4Schema::user('u-rel', ['payroll.release' => 'all']))
            ->get($this->base)
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/payroll/periods')
                ->where('period', null)
                ->has('periods', 2)
                ->where('periods.0.period_id', 'p-nov')
                ->where('can.run', false)
                ->where('can.approve', false));
        $this->get('/hr4/payroll/periods.php?id=p-nov')->assertRedirect($this->base.'?id=p-nov')->assertStatus(308);
        $this->post($this->base, ['action' => 'create', 'start_date' => '2026-12-01', 'end_date' => '2026-12-15', 'pay_date' => '2026-12-20'])->assertForbidden();
    }

    public function test_create_checks_dates_overlaps_and_13th_month_year(): void
    {
        $this->actingAs(Hr4Schema::user('u-run', ['payroll.run' => 'all']));
        $this->post($this->base, ['action' => 'create', 'start_date' => '2026-11-10', 'end_date' => '2026-11-25', 'pay_date' => '2026-11-30'])
            ->assertRedirect($this->base)->assertSessionHas('danger', 'This period overlaps an existing payroll period.');
        $this->post($this->base, ['action' => 'create', 'start_date' => '2026-02-30', 'end_date' => '2026-03-15', 'pay_date' => '2026-03-20'])
            ->assertSessionHas('danger', 'Enter a valid start, end and pay date.');
        $response = $this->post($this->base, ['action' => 'create', 'start_date' => '2026-11-16', 'end_date' => '2026-11-30', 'pay_date' => '2026-12-05']);
        $id = DB::table('payroll_periods')->where('start_date', '2026-11-16')->value('period_id');
        $response->assertRedirect($this->base.'?id='.$id)->assertSessionHas('success', 'Payroll period created. Compute it when HR3 timesheets are approved.');
        $this->assertSame('Nov 16–30, 2026', DB::table('payroll_periods')->where('period_id', $id)->value('name'));

        $year = (int) date('Y');
        $this->post($this->base, ['action' => 'create', 'run_type' => '13th Month', 'year' => (string) $year, 'pay_date' => "$year-12-15"])
            ->assertSessionHas('success', "13th-month run for $year created. Compute it after the last regular payroll you want included is released.");
        $this->assertSame("$year-01-01", DB::table('payroll_periods')->where('run_type', '13th Month')->value('start_date'));
        $this->post($this->base, ['action' => 'create', 'run_type' => '13th Month', 'year' => (string) $year, 'pay_date' => "$year-12-15"])
            ->assertSessionHas('danger', "There is already a 13th-month run for $year.");
        $this->post($this->base, ['action' => 'create', 'run_type' => '13th Month', 'year' => '1999', 'pay_date' => '1999-12-15'])
            ->assertSessionHas('danger', 'Choose the year of the 13th-month pay.');
    }

    public function test_compute_builds_payslips_from_hr3_and_flags_people_without_records(): void
    {
        $this->actingAs(Hr4Schema::user('u-run', ['payroll.run' => 'all']))
            ->post($this->base, ['action' => 'compute', 'id' => 'p-nov'])
            ->assertRedirect($this->base.'?id=p-nov')
            ->assertSessionHas('success', fn (string $text) => str_starts_with($text, 'Computed 2 payslip(s): gross '))
            ->assertSessionHas('warning', '1 employee(s) have no HR3 schedule, attendance or leave in this period but are paid the full salary: Ben Reyes. Check them in HR3 before approving.');

        // Ana: 22,000 a month → 1,000 a day, 125 an hour.
        $ana = (array) DB::table('payslips')->where('period_id', 'p-nov')->where('employee_id', 'e1')->first();
        $this->assertEquals(11000, $ana['basic_pay']);
        $this->assertEquals(312.5, $ana['overtime_pay']);             // 2 h × 125 × 1.25
        $this->assertEquals(125, $ana['late_undertime_deduction']);   // (30 min + 0.5 h) × 125
        $this->assertEquals(1000, $ana['absence_deduction']);
        $this->assertEquals(10187.5, $ana['gross_pay']);
        $this->assertEquals(100, $ana['benefit_deductions']);         // half the monthly employee share
        $this->assertEquals(500, $ana['loan_deductions']);
        $this->assertEquals(round($ana['gross_pay'] - $ana['total_deductions'], 2), (float) $ana['net_pay']);
        $this->assertSame(1, (int) $ana['timesheet_count']);           // the Pending timesheet is not paid
        $this->assertNull($ana['notes']);
        $this->assertSame('p-nov', DB::table('absences')->where('absence_id', 'a1')->value('payroll_period_id'));
        $this->assertSame(500.0, (float) DB::table('employee_loan_deductions')->where('loan_id', 'l1')->where('period_id', 'p-nov')->value('amount'));

        $ben = (array) DB::table('payslips')->where('period_id', 'p-nov')->where('employee_id', 'e2')->first();
        $this->assertSame(PayrollCompute::NO_HR3_RECORD, $ben['notes']);
        $this->assertFalse(DB::table('payslips')->where('employee_id', 'e3')->exists()); // separated
        $period = DB::table('payroll_periods')->where('period_id', 'p-nov')->first();
        $this->assertSame(['Computed', 'u-run'], [$period->status, $period->computed_by]);
        $this->assertTrue(DB::table('user_audit_logs')->where('action', 'hr4.payroll.compute')->exists());

        // Recomputing replaces the payslips (on MySQL their loan lines go with them, ON DELETE CASCADE) and takes the
        // same installment again rather than counting the old line as already taken.
        $this->post($this->base, ['action' => 'compute', 'id' => 'p-nov']);
        $this->assertSame(2, DB::table('payslips')->where('period_id', 'p-nov')->count());
        $this->assertSame(500.0, (float) DB::table('payslips')->where('period_id', 'p-nov')->where('employee_id', 'e1')->value('loan_deductions'));

        $this->get($this->base.'?id=p-nov')
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/payroll/periods')
                ->where('period.period_id', 'p-nov')
                ->where('period.computed_name', 'u-run')
                ->has('payslips', 2)
                ->where('pendingTimesheets', 1)
                ->where('cutoff.closed', false)
                ->where('hr3Missing', [])                       // only an approver sees the list
                ->where('totals.employees', 2));
    }

    public function test_approve_needs_another_person_a_closed_cut_off_a_confirmation_and_a_step_up(): void
    {
        $this->actingAs(Hr4Schema::user('u-run', ['payroll.run' => 'all', 'payroll.approve' => 'all']))
            ->post($this->base, ['action' => 'compute', 'id' => 'p-nov']);
        $this->withSession(['step_up_until' => time() + 600])
            ->post($this->base.'/approve', ['id' => 'p-nov'])
            ->assertSessionHas('danger', fn (string $text) => str_starts_with($text, 'Payroll cannot be approved until HR3 closes the cut-off. HR3 has not closed the cut-off for'));
        DB::table('timesheet_cutoffs')->insert(['cutoff_id' => 'c1', 'status' => 'Closed', 'period_start' => '2026-11-01', 'period_end' => '2026-11-15', 'closed_at' => '2026-11-16 09:00:00']);
        $this->post($this->base.'/approve', ['id' => 'p-nov'])
            ->assertSessionHas('danger', 'You computed this payroll, so another person must approve it.');

        $approver = Hr4Schema::user('u-appr', ['payroll.approve' => 'all']);
        $this->actingAs($approver)->withSession(['step_up_until' => 0]);
        $this->post($this->base.'/approve', ['id' => 'p-nov'])->assertRedirectContains('/shared/user/step-up');
        $this->withSession(['step_up_until' => time() + 600]);
        $this->get($this->base.'?id=p-nov')->assertInertia(fn (AssertableInertia $page) => $page->where('hr3Missing', ['Ben Reyes'])->where('cutoff.closed', true));
        $this->post($this->base.'/approve', ['id' => 'p-nov'])
            ->assertSessionHas('danger', '1 employee(s) have no HR3 schedule, attendance or leave in this period (Ben Reyes). Check them, or tick "I checked the employees without HR3 records" to approve anyway.');
        $this->post($this->base.'/approve', ['id' => 'p-nov', 'confirm_unscheduled' => '1'])
            ->assertRedirect($this->base.'?id=p-nov')
            ->assertSessionHas('success', 'Payroll approved. Finance releases it in FIN → Payments; employees see their payslips after that.');
        $period = DB::table('payroll_periods')->where('period_id', 'p-nov')->first();
        $this->assertSame(['Approved', 'u-appr'], [$period->status, $period->approved_by]);
        $this->assertTrue(DB::table('user_audit_logs')->where('action', 'hr4.payroll.approve')->exists());

        $this->post($this->base, ['action' => 'release', 'id' => 'p-nov'])->assertSessionHas('danger', 'Payroll is released in FIN → Payments now.');
        $this->post($this->base.'/reopen', ['id' => 'p-nov'])
            ->assertSessionHas('info', 'Sent back to Computed for corrections. The FIN payment voucher was cancelled.');
        $this->assertSame('Computed', DB::table('payroll_periods')->where('period_id', 'p-nov')->value('status'));
        $this->post($this->base.'/reopen', ['id' => 'p-nov'])->assertSessionHas('danger', 'Only an Approved payroll can be sent back.');
    }
}
