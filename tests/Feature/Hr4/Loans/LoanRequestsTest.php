<?php

namespace Tests\Feature\Hr4\Loans;

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class LoanRequestsTest extends TestCase
{
    private string $base = '/hr4/loans/requests';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Hr4Schema::loans();
        DB::table('departments')->insert([['department_id' => 'd1', 'name' => 'Kitchen'], ['department_id' => 'd2', 'name' => 'Front office']]);
        DB::table('hr_loan_types')->insert([
            ['loan_type_id' => 't1', 'name' => 'Cash advance', 'category' => 'Company', 'agency' => 'None', 'account_code' => '1120', 'is_active' => 1],
            ['loan_type_id' => 't3', 'name' => 'SSS salary loan', 'category' => 'Government', 'agency' => 'SSS', 'account_code' => '2115', 'is_active' => 1],
        ]);
        Hr4Schema::user('ella');
        Hr4Schema::user('ben');
        DB::table('employees')->insert([
            ['employee_id' => 'e1', 'user_id' => 'ella', 'department_id' => 'd1', 'first_name' => 'Ella', 'last_name' => 'Cruz', 'employee_code' => 'EMP-1', 'status' => 1, 'salary_amount' => 20000],
            ['employee_id' => 'e2', 'user_id' => 'ben', 'department_id' => 'd2', 'first_name' => 'Ben', 'last_name' => 'Reyes', 'employee_code' => 'EMP-2', 'status' => 1, 'salary_amount' => 18000],
        ]);
        DB::table('employee_loans')->insert([
            ['loan_id' => 'l1', 'loan_no' => 'LN-1', 'employee_id' => 'e1', 'loan_type' => 'Cash advance', 'principal' => 1000, 'installment' => 500, 'installments' => 2, 'status' => 'Pending', 'reason' => 'Rent', 'created_at' => '2026-12-01 08:00:00'],
            ['loan_id' => 'l2', 'loan_no' => 'LN-2', 'employee_id' => 'e2', 'loan_type' => 'Cash advance', 'principal' => 2000, 'installment' => 1000, 'installments' => 2, 'status' => 'Active', 'reason' => 'Fees', 'created_at' => '2026-11-01 08:00:00'],
            ['loan_id' => 'l3', 'loan_no' => 'LN-3', 'employee_id' => 'e2', 'loan_type' => 'SSS salary loan', 'principal' => 600, 'installment' => 100, 'installments' => 6, 'status' => 'Active', 'reason' => null, 'created_at' => '2026-10-01 08:00:00'],
        ]);
        DB::table('payroll_periods')->insert(['period_id' => 'p1', 'status' => 'Released']);
        DB::table('employee_loan_deductions')->insert(['deduction_id' => 'x1', 'loan_id' => 'l2', 'period_id' => 'p1', 'amount' => 500]);
    }

    public function test_who_can_open_it_and_what_each_role_sees(): void
    {
        $this->get($this->base)->assertRedirect('/index.php');
        $this->actingAs(Hr4Schema::user('none', ['loan.request' => 'own']))->get($this->base)->assertForbidden();
        $this->actingAs(Hr4Schema::user('head', ['loan.approve' => 'all']))->get($this->base)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/loans/requests')
                ->where('canApprove', true)->where('canManage', false)->where('employees', [])
                ->where('queue.0.loan_id', 'l1')->where('queue.0.department_name', 'Kitchen')
                ->where('all', fn ($all) => collect($all)->pluck('loan_id')->sort()->values()->all() === ['l2', 'l3'])
                ->where('outstanding', ['company' => 1500, 'government' => 600]));
        $this->actingAs(Hr4Schema::user('pay', ['loan.manage' => 'department']));
        DB::table('employees')->insert(['employee_id' => 'ep', 'user_id' => 'pay', 'department_id' => 'd2', 'first_name' => 'Pia', 'last_name' => 'Lim', 'status' => 1]);
        $this->get($this->base.'?show=all')->assertInertia(fn (AssertableInertia $page) => $page->where('canApprove', false)->where('canManage', true)
            ->where('queue', [])->where('show', 'all')->where('canManageTypes', false)->where('governmentLoanTypes', ['SSS salary loan'])
            ->where('all', fn ($all) => collect($all)->pluck('loan_id')->sort()->values()->all() === ['l2', 'l3'])
            ->where('employees', [['value' => 'e2', 'label' => 'Ben Reyes · Front office'], ['value' => 'ep', 'label' => 'Pia Lim · Front office']]));
        $this->get($this->base.'.php?show=closed')->assertStatus(308)->assertRedirect($this->base.'?show=closed');
    }

    public function test_approve_reject_and_cancel_follow_the_legacy_rules(): void
    {
        $this->actingAs(Hr4Schema::user('head', ['loan.approve' => 'all']));
        DB::table('employees')->insert(['employee_id' => 'eh', 'user_id' => 'head', 'department_id' => 'd2', 'first_name' => 'Hana', 'last_name' => 'Go', 'status' => 1]);
        $this->post($this->base, ['action' => 'reject', 'loan_id' => 'l1'])->assertRedirect($this->base)
            ->assertSessionHas('danger', 'Add a short note so the employee knows why it was rejected.');
        $this->post($this->base.'?show=all', ['action' => 'approve', 'loan_id' => 'l1', 'note' => ''])->assertRedirect($this->base.'?show=all')
            ->assertSessionHas('success', "Ella Cruz's cash advance approved. It now waits in FIN → Payments.");
        $this->assertDatabaseHas('employee_loans', ['loan_id' => 'l1', 'status' => 'Approved', 'reviewed_by' => 'head', 'review_note' => null, 'closed_at' => null]);
        $this->assertDatabaseHas('notifications', ['recipient_id' => 'ella', 'title' => 'Cash advance approved', 'message' => 'LN-1 (₱1,000.00) was approved. Finance will pay it out.']);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'hr4.loan.approve', 'target_user_id' => 'ella']);
        $this->post($this->base, ['action' => 'approve', 'loan_id' => 'l1'])->assertSessionHas('warning', 'This request is no longer pending.');
        $this->post($this->base, ['action' => 'cancel', 'loan_id' => 'l2'])->assertSessionHas('warning', 'Only an approved loan that Finance has not paid out yet can be cancelled.');
        $this->post($this->base, ['action' => 'cancel', 'loan_id' => 'l1'])->assertSessionHas('info', 'Loan LN-1 cancelled; its FIN payment voucher was voided.');
        $this->assertDatabaseHas('employee_loans', ['loan_id' => 'l1', 'status' => 'Cancelled', 'review_note' => 'Cancelled by HR before it was paid out.']);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'hr4.loan.cancel']);

        DB::table('employee_loans')->insert(['loan_id' => 'l4', 'loan_no' => 'LN-4', 'employee_id' => 'eh', 'loan_type' => 'Cash advance', 'principal' => 700, 'installment' => 700, 'installments' => 1, 'status' => 'Pending']);
        $this->post($this->base, ['action' => 'approve', 'loan_id' => 'l4'])->assertSessionHas('danger', 'You cannot approve your own loan.');
        DB::table('employee_loans')->where('loan_id', 'l4')->update(['employee_id' => 'e2']);
        $this->post($this->base, ['action' => 'reject', 'loan_id' => 'l4', 'note' => 'Over limit'])->assertSessionHas('success', "Ben Reyes's cash advance rejected.");
        $this->assertDatabaseHas('employee_loans', ['loan_id' => 'l4', 'status' => 'Rejected', 'review_note' => 'Over limit']);
        $this->assertNotNull(DB::table('employee_loans')->where('loan_id', 'l4')->value('closed_at'));
        $this->assertDatabaseHas('notifications', ['recipient_id' => 'ben', 'message' => 'LN-4 (₱700.00) was rejected: Over limit']);
    }

    public function test_department_approvers_and_managers_only_act_inside_their_scope(): void
    {
        $this->actingAs(Hr4Schema::user('dhead', ['loan.approve' => 'department']));
        DB::table('employees')->insert(['employee_id' => 'ed', 'user_id' => 'dhead', 'department_id' => 'd2', 'first_name' => 'Dan', 'last_name' => 'Uy', 'status' => 1]);
        $this->get($this->base)->assertInertia(fn (AssertableInertia $page) => $page->where('queue', []));
        $this->post($this->base, ['action' => 'approve', 'loan_id' => 'l1'])->assertForbidden();
        $this->assertDatabaseHas('employee_loans', ['loan_id' => 'l1', 'status' => 'Pending']);
        $this->actingAs(Hr4Schema::user('dpay', ['loan.manage' => 'department']));
        DB::table('employees')->insert(['employee_id' => 'ex', 'user_id' => 'dpay', 'department_id' => 'd1', 'first_name' => 'Xia', 'last_name' => 'Tan', 'status' => 1]);
        $this->post($this->base, ['action' => 'stop', 'loan_id' => 'l2', 'note' => 'Paid'])->assertForbidden();
        $this->post($this->base, ['action' => 'add_government', 'employee_id' => 'e2', 'loan_type' => 'SSS salary loan', 'monthly_amortization' => '100', 'months' => '2', 'start_date' => '2026-12-15', 'reference_no' => 'R1'])
            ->assertSessionHas('danger', 'Choose an employee.');
    }

    public function test_stop_deductions_and_add_a_government_loan(): void
    {
        $this->actingAs(Hr4Schema::user('pay', ['loan.manage' => 'all']));
        $this->post($this->base, ['action' => 'stop', 'loan_id' => 'l1', 'note' => 'x'])->assertSessionHas('warning', 'Only an active loan can be stopped.');
        $this->post($this->base, ['action' => 'stop', 'loan_id' => 'l2', 'note' => ''])->assertSessionHas('danger', 'Say why deductions stop (for example: paid in full at the cashier).');
        $this->post($this->base, ['action' => 'stop', 'loan_id' => 'l2', 'note' => 'Paid at the cashier'])->assertSessionHas('info', 'Deductions for LN-2 stopped. Recompute any open payroll that already took an installment.');
        $this->assertDatabaseHas('employee_loans', ['loan_id' => 'l2', 'status' => 'Stopped', 'review_note' => 'Paid at the cashier']);
        $this->assertDatabaseHas('notifications', ['recipient_id' => 'ben', 'title' => 'Loan deductions stopped', 'message' => 'LN-2: Paid at the cashier']);
        $this->assertStringContainsString('"balance":1500', (string) DB::table('user_audit_logs')->where('action', 'hr4.loan.stop')->value('details'));

        $add = fn (array $fields) => $this->post($this->base, $fields + ['action' => 'add_government', 'employee_id' => 'e2', 'loan_type' => 'SSS salary loan', 'monthly_amortization' => '1000.50', 'months' => '24', 'start_date' => '2026-12-15', 'reference_no' => 'SSS-77']);
        foreach ([
            [['employee_id' => 'missing'], 'Choose an employee.'],
            [['loan_type' => 'Cash advance'], 'Choose an active government loan type.'],
            [['monthly_amortization' => '0'], 'Enter the monthly amortization and the months still to pay (1 to 60) from the agency billing.'],
            [['months' => '61'], 'Enter the monthly amortization and the months still to pay (1 to 60) from the agency billing.'],
            [['reference_no' => ''], 'Enter the agency loan number so the remittance report can list it.'],
            [['start_date' => '2026-02-30'], 'Choose the date of the first payroll that deducts it.'],
        ] as [$fields, $message]) {
            $add($fields)->assertSessionHas('danger', $message);
        }
        $year = date('Y');
        $add([])->assertSessionHas('success', 'SSS salary loan SSS-77 added for Ben Reyes: ₱500.25 per payroll.');
        $this->assertDatabaseHas('employee_loans', ['loan_no' => "LN-$year-0001", 'employee_id' => 'e2', 'principal' => 24012, 'installment' => 500.25, 'installments' => 48, 'reference_no' => 'SSS-77', 'start_date' => '2026-12-15', 'status' => 'Active', 'requested_by' => 'pay', 'reviewed_by' => 'pay']);
        $this->assertDatabaseHas('notifications', ['recipient_id' => 'ben', 'title' => 'SSS salary loan added to payroll', 'message' => 'Payroll deducts ₱500.25 each payday (₱1,000.50 a month) for loan SSS-77 from Dec 15, 2026.']);
        $add([])->assertSessionHas('danger', 'This loan number is already active for this employee.');
        $this->post($this->base, ['action' => 'approve', 'loan_id' => 'l1'])->assertForbidden();
    }
}
