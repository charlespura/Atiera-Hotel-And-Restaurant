<?php

namespace Tests\Feature\Hr4\Loans;

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class MyLoansTest extends TestCase
{
    private string $base = '/hr4/loans/my-loans';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Hr4Schema::loans();
        DB::table('hr_loan_types')->insert([
            ['loan_type_id' => 't1', 'name' => 'Cash advance', 'category' => 'Company', 'agency' => 'None', 'account_code' => '1120', 'is_active' => 1],
            ['loan_type_id' => 't2', 'name' => 'Salary loan', 'category' => 'Company', 'agency' => 'None', 'account_code' => '1120', 'is_active' => 0],
            ['loan_type_id' => 't3', 'name' => 'SSS salary loan', 'category' => 'Government', 'agency' => 'SSS', 'account_code' => '2115', 'is_active' => 1],
        ]);
        DB::table('payroll_settings')->insert([['setting_key' => 'loan_max_salary_months', 'value' => '1.5'], ['setting_key' => 'loan_max_installments', 'value' => '6']]);
        Hr4Schema::user('hr', ['loan.approve' => 'all']);
    }

    private function employee(float $salary = 20000): void
    {
        $this->actingAs(Hr4Schema::user('ella', ['loan.request' => 'own']));
        DB::table('employees')->insert(['employee_id' => 'e1', 'user_id' => 'ella', 'department_id' => 'd1', 'first_name' => 'Ella', 'last_name' => 'Cruz', 'status' => 1, 'salary_amount' => $salary]);
    }

    public function test_only_people_who_can_ask_open_it_and_see_their_limits(): void
    {
        $this->get($this->base)->assertRedirect('/index.php');
        $this->actingAs(Hr4Schema::user('none'))->get($this->base)->assertForbidden();
        $this->actingAs(Hr4Schema::user('nobody', ['loan.request' => 'own']))->get($this->base)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('hasEmployee', false)->where('limits.max_amount', 0));
        $this->employee();
        $this->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/loans/my-loans')
            ->where('hasEmployee', true)->where('limits', ['max_amount' => 30000, 'max_installments' => 6])
            ->where('companyLoanTypes', ['Cash advance'])->where('loans', [])->where('hasOpenCompany', false));
        $this->get($this->base.'.php')->assertStatus(308)->assertRedirect($this->base);
    }

    public function test_request_cancel_and_the_legacy_refusals(): void
    {
        $this->employee();
        $year = date('Y');
        $this->post($this->base, ['action' => 'request', 'loan_type' => 'Cash advance', 'amount' => '1000', 'installments' => '3', 'reason' => 'School fees'])
            ->assertRedirect($this->base)->assertSessionHas('success', "Cash advance request LN-$year-0001 sent to HR. When it is approved, Finance pays it out and each payroll deducts ₱333.34.");
        $this->assertDatabaseHas('employee_loans', ['loan_no' => "LN-$year-0001", 'employee_id' => 'e1', 'principal' => 1000, 'installment' => 333.34, 'installments' => 3, 'status' => 'Pending', 'requested_by' => 'ella']);
        $this->assertDatabaseHas('notifications', ['recipient_id' => 'hr', 'title' => 'Loan request', 'message' => 'Ella Cruz asks for a cash advance of ₱1,000.00 over 3 payroll(s).']);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'hr4.loan.request']);
        $this->get($this->base)->assertInertia(fn (AssertableInertia $page) => $page->where('hasOpenCompany', true)->where('loans.0.balance', 1000));
        $this->post($this->base, ['action' => 'request', 'loan_type' => 'Cash advance', 'amount' => '1000', 'installments' => '1', 'reason' => 'Again'])
            ->assertSessionHas('danger', 'You already have a company loan that is waiting or not yet paid. Pay it off first.');
        $id = DB::table('employee_loans')->value('loan_id');
        $this->post($this->base, ['action' => 'cancel', 'loan_id' => $id])->assertSessionHas('info', 'Request cancelled.');
        $this->post($this->base, ['action' => 'cancel', 'loan_id' => $id])->assertSessionHas('warning', 'Only your own pending requests can be cancelled.');
        $this->assertDatabaseHas('employee_loans', ['loan_id' => $id, 'status' => 'Cancelled']);

        foreach ([
            [['loan_type' => 'Salary loan', 'amount' => '1000', 'installments' => '1'], 'Choose an active company loan type. Government loans are entered by Payroll from the agency billing.'],
            [['loan_type' => 'SSS salary loan', 'amount' => '1000', 'installments' => '1'], 'Choose an active company loan type. Government loans are entered by Payroll from the agency billing.'],
            [['loan_type' => 'Cash advance', 'amount' => '499.99', 'installments' => '1'], 'The smallest amount is ₱500.00.'],
            [['loan_type' => 'Cash advance', 'amount' => '30000.01', 'installments' => '1'], 'You can borrow up to ₱30,000.00 (1.5 month(s) of salary).'],
            [['loan_type' => 'Cash advance', 'amount' => '1000', 'installments' => '7'], 'Choose between 1 and 6 payrolls to pay it back.'],
        ] as [$fields, $message]) {
            $this->post($this->base, $fields + ['action' => 'request', 'reason' => 'x'])->assertSessionHas('danger', $message);
        }
        $form = ['action' => 'request', 'loan_type' => 'Cash advance', 'amount' => '1000', 'installments' => '1', 'reason' => 'x'];
        $this->post($this->base, ['amount' => 'abc'] + $form)->assertSessionHasErrors('amount');
        $this->post($this->base, ['reason' => ''] + $form)->assertSessionHasErrors('reason');
        $this->assertDatabaseCount('employee_loans', 1);
    }

    public function test_balance_owed_and_schedule_count_released_payrolls_only(): void
    {
        $this->employee();
        DB::table('employee_loans')->insert([
            ['loan_id' => 'l1', 'loan_no' => 'LN-1', 'employee_id' => 'e1', 'loan_type' => 'Cash advance', 'principal' => 1000, 'installment' => 400, 'installments' => 3, 'status' => 'Active', 'created_at' => '2026-01-01 08:00:00'],
            ['loan_id' => 'l2', 'loan_no' => 'LN-2', 'employee_id' => 'e1', 'loan_type' => 'SSS salary loan', 'principal' => 500, 'installment' => 250, 'installments' => 2, 'status' => 'Paid', 'created_at' => '2026-02-01 08:00:00'],
        ]);
        DB::table('payroll_periods')->insert([['period_id' => 'p1', 'status' => 'Released'], ['period_id' => 'p2', 'status' => 'Computed']]);
        DB::table('employee_loan_deductions')->insert([
            ['deduction_id' => 'd1', 'loan_id' => 'l1', 'period_id' => 'p1', 'amount' => 400],
            ['deduction_id' => 'd2', 'loan_id' => 'l1', 'period_id' => 'p2', 'amount' => 400],
        ]);
        $this->get($this->base)->assertInertia(fn (AssertableInertia $page) => $page->where('owed', 600)
            ->where('loans.0.loan_id', 'l1')->where('loans.0.balance', 600)->where('loans.0.schedule', [[1, 400, 200], [2, 200, 0]])
            ->where('loans.1.schedule', [])->where('hasOpenCompany', true));
    }
}
