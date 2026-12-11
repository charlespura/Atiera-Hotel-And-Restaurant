<?php

namespace Tests\Feature\Hr4\Payroll;

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class RemittancesTest extends TestCase
{
    private string $base = '/hr4/payroll/remittances';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Hr4Schema::loans();
        Hr4Schema::payroll();
        DB::table('employees')->insert([
            ['employee_id' => 'e1', 'employee_code' => 'EMP-1', 'first_name' => 'Ana', 'middle_name' => 'maria', 'last_name' => 'Cruz', 'hire_date' => '2026-03-01', 'status' => '1'],
            ['employee_id' => 'e2', 'employee_code' => 'EMP-2', 'first_name' => 'Ben', 'middle_name' => null, 'last_name' => 'Bautista', 'hire_date' => null, 'status' => '1'],
        ]);
        DB::table('employee_government_ids')->insert(['employee_id' => 'e1', 'sss_no' => '34-1234567-8', 'philhealth_no' => '12-345678901-2', 'pagibig_no' => '', 'tin' => '123-456-789-000']);
        DB::table('payroll_periods')->insert([
            ['period_id' => 'p1', 'name' => 'Nov 1-15', 'run_type' => 'Regular', 'start_date' => '2026-11-01', 'end_date' => '2026-11-15', 'pay_date' => '2026-11-15', 'status' => 'Released'],
            ['period_id' => 'p2', 'name' => 'Nov 16-30', 'run_type' => 'Regular', 'start_date' => '2026-11-16', 'end_date' => '2026-11-30', 'pay_date' => '2026-11-30', 'status' => 'Released'],
            ['period_id' => 'p3', 'name' => 'Nov bonus', 'run_type' => '13th Month', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30', 'pay_date' => '2026-11-30', 'status' => 'Approved'],
            ['period_id' => 'p4', 'name' => '13th month 2026', 'run_type' => '13th Month', 'start_date' => '2026-12-01', 'end_date' => '2026-12-15', 'pay_date' => '2026-12-15', 'status' => 'Released'],
        ]);
        $slip = static fn (string $id, string $period, string $employee, array $values): array => $values + [
            'payslip_id' => $id, 'period_id' => $period, 'employee_id' => $employee, 'monthly_salary' => 0, 'sss_msc' => 0, 'gross_pay' => 0, 'basic_pay' => 0,
            'sss' => 0, 'sss_er' => 0, 'sss_ec' => 0, 'philhealth' => 0, 'philhealth_er' => 0, 'pagibig' => 0, 'pagibig_er' => 0, 'withholding_tax' => 0,
            'tax_adjustment' => 0, 'leave_conversion_pay' => 0,
        ];
        $cruz = ['monthly_salary' => 25000, 'sss_msc' => 25000, 'gross_pay' => 12500, 'basic_pay' => 12500, 'sss' => 625, 'sss_er' => 1250, 'sss_ec' => 15,
            'philhealth' => 312.5, 'philhealth_er' => 312.5, 'pagibig' => 100, 'pagibig_er' => 100, 'withholding_tax' => 400];
        $bautista = ['monthly_salary' => 9000, 'sss_msc' => 9000, 'gross_pay' => 4500, 'basic_pay' => 4500, 'sss' => 225, 'sss_er' => 450, 'sss_ec' => 5,
            'philhealth' => 125, 'philhealth_er' => 125, 'pagibig' => 90, 'pagibig_er' => 90];
        DB::table('payslips')->insert([
            $slip('s1', 'p1', 'e1', $cruz), $slip('s2', 'p2', 'e1', ['leave_conversion_pay' => 800, 'tax_adjustment' => -50] + $cruz),
            $slip('s3', 'p1', 'e2', $bautista), $slip('s4', 'p3', 'e1', ['gross_pay' => 99000]), $slip('s5', 'p4', 'e1', ['gross_pay' => 95000]),
        ]);
        DB::table('hr_loan_types')->insert([
            ['loan_type_id' => 'lt1', 'name' => 'SSS Salary Loan', 'category' => 'Government', 'agency' => 'SSS', 'account_code' => '2115', 'is_active' => 1],
            ['loan_type_id' => 'lt2', 'name' => 'GSIS Loan', 'category' => 'Government', 'agency' => 'GSIS', 'account_code' => '2115', 'is_active' => 1],
        ]);
        DB::table('employee_loans')->insert([
            ['loan_id' => 'l1', 'loan_no' => 'LN-1', 'employee_id' => 'e1', 'loan_type' => 'SSS Salary Loan', 'principal' => 10000, 'installment' => 500, 'installments' => 20, 'reference_no' => 'SSS-77', 'status' => 'Active'],
            ['loan_id' => 'l2', 'loan_no' => 'LN-2', 'employee_id' => 'e2', 'loan_type' => 'Pag-IBIG MPL', 'principal' => 5000, 'installment' => 250, 'installments' => 20, 'reference_no' => null, 'status' => 'Active'],
            ['loan_id' => 'l3', 'loan_no' => 'LN-3', 'employee_id' => 'e2', 'loan_type' => 'GSIS Loan', 'principal' => 5000, 'installment' => 100, 'installments' => 50, 'reference_no' => null, 'status' => 'Active'],
        ]);
        DB::table('employee_loan_deductions')->insert([
            ['deduction_id' => 'd1', 'loan_id' => 'l1', 'payslip_id' => 's1', 'period_id' => 'p1', 'amount' => 500],
            ['deduction_id' => 'd2', 'loan_id' => 'l1', 'payslip_id' => 's2', 'period_id' => 'p2', 'amount' => 500],
            ['deduction_id' => 'd3', 'loan_id' => 'l2', 'payslip_id' => 's3', 'period_id' => 'p1', 'amount' => 250],
            ['deduction_id' => 'd4', 'loan_id' => 'l3', 'payslip_id' => 's3', 'period_id' => 'p1', 'amount' => 100],
        ]);
        DB::table('annual_tax_brackets')->insert([
            ['bracket_id' => 'a1', 'lower_bound' => 0, 'base_tax' => 0, 'rate' => 0],
            ['bracket_id' => 'a2', 'lower_bound' => 250000, 'base_tax' => 0, 'rate' => 0.15],
        ]);
        DB::table('erp_settings')->insert(['setting_key' => 'employer_name', 'value' => 'ATIERA Hotel & Restaurant']);
    }

    private function page(string $query = ''): AssertableInertia
    {
        $page = null;
        $this->get($this->base.$query)->assertOk()->assertInertia(function (AssertableInertia $inertia) use (&$page) {
            $page = $inertia;
        });

        return $page;
    }

    public function test_access_and_the_old_address(): void
    {
        $this->get($this->base)->assertRedirect('/index.php');
        $this->actingAs(Hr4Schema::user('none'))->get($this->base)->assertForbidden();
        $this->get($this->base.'.php?tab=bir&month=2026-11')->assertStatus(308)->assertRedirect($this->base.'?month=2026-11&tab=bir');
        $this->actingAs(Hr4Schema::user('fin', ['fin.reports.view' => 'all']))->get($this->base.'?module=fin&tab=nope')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/payroll/remittances')->where('isFin', true)->where('tab', 'sss')
                ->where('canEdit', false)->where('month', date('Y-m', strtotime('first day of last month')))->where('year', (int) date('Y')));
        $this->post($this->base, ['action' => 'employer', 'employer_name' => 'X'])->assertForbidden();
    }

    public function test_sss_list_splits_mpf_masks_ids_and_warns_about_unreleased_payrolls(): void
    {
        $this->actingAs(Hr4Schema::user('runner', ['payroll.run' => 'all']))->get($this->base.'?month=2026-11')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('period', 'November 2026')->where('showFullIds', false)
                ->where('due', 'Pay by the due date for your employer number in the month after (My.SSS / PRN).')
                ->where('unreleased', [['name' => 'Nov bonus', 'status' => 'Approved', 'run_type' => '13th Month']])
                ->where('rows.0.last_name', 'Bautista')->where('rows.0.sss_no', '')->where('rows.0.middle_initial', '')
                ->where('rows.0.ss_ee', 225)->where('rows.0.mpf_ee', 0)->where('rows.0.total', 680)
                ->where('rows.1.sss_no', '••••••••67-8')->where('rows.1.middle_initial', 'M.')
                // 25,000 credit, 20,000 SS ceiling: a fifth of each share is MPF.
                ->where('rows.1.msc', 25000)->where('rows.1.ss_ee', 1000)->where('rows.1.ss_er', 2000)->where('rows.1.mpf_ee', 250)
                ->where('rows.1.mpf_er', 500)->where('rows.1.ec', 30)->where('rows.1.total', 3780));
    }

    public function test_other_reports_match_the_legacy_formulas(): void
    {
        $this->actingAs(Hr4Schema::user('viewer', ['payroll.approve' => 'all', 'employee.sensitive.view' => 'all']));
        $philhealth = $this->page('?tab=philhealth&month=2026-11');
        $philhealth->where('showFullIds', true)->where('rows.1.philhealth_no', '12-345678901-2')->where('rows.1.monthly_salary', 25000)
            ->where('rows.1.ee', 625)->where('rows.1.total', 1250);
        $this->page('?tab=pagibig&month=2026-11')->where('rows.0.compensation', 9000)->where('rows.1.compensation', 10000)->where('rows.1.total', 400);
        $this->page('?tab=sss_loans&month=2026-11')->where('rows', fn ($rows) => count($rows) === 1 && $rows[0]['loan_no'] === 'LN-1' && (float) $rows[0]['amount'] === 1000.0);
        $this->page('?tab=pagibig_loans&month=2026-11')->where('rows.0.loan_no', 'LN-2')->where('rows.0.agency', 'Pag-IBIG');
        $this->page('?tab=other_loans&month=2026-11')->where('rows.0.loan_no', 'LN-3')->where('rows.0.agency', 'GSIS');
        // November: two Cruz payslips (25,000 gross, 800 converted leave, 2,075 statutory) and Bautista's.
        $this->page('?tab=bir&month=2026-11')->where('rows.1.gross', 25000)->where('rows.1.deminimis', 800)->where('rows.1.statutory', 2075)
            ->where('rows.1.taxable', 22125)->where('rows.1.tax', 800)->where('rows.1.adjustment', -50)
            ->where('lines.0', ['14', 'Total amount of compensation', 29500])->where('lines.3.1', '13th-month pay and other benefits (non-taxable, up to ₱90,000.00)')
            ->where('lines.11', ['27', 'Taxes withheld for remittance (25 plus 26)', 750]);
        // The year: Cruz's 95,000 released 13th month is 5,000 over the ceiling and taxable.
        $this->page('?tab=alphalist&year=2026')->where('isYear', true)->where('period', '2026')->where('unreleased.0.name', 'Nov bonus')
            ->where('rows.1.gross', 120000)->where('rows.1.nontaxable_13th', 90000)->where('rows.1.taxable', 27925)->where('rows.1.tax_due', 0)
            ->where('rows.1.from', '2026-03-01')->where('rows.1.to', '2026-12-31')->where('rows.1.difference', -750)->where('rows.0.from', '2026-01-01');
    }

    public function test_the_payroll_approver_saves_the_employer_details(): void
    {
        $this->actingAs(Hr4Schema::user('approver', ['payroll.approve' => 'all']));
        $this->page('?tab=bir')->where('canEdit', true)->where('employer.employer_name', 'ATIERA Hotel & Restaurant')->where('employer.employer_tin', '');
        $this->post($this->base.'?module=fin&tab=bir&month=2026-11', ['action' => 'employer', 'employer_name' => ' ATIERA Inc. ', 'employer_tin' => '000-111-222-00000', 'employer_rdo' => str_repeat('9', 300)])
            ->assertRedirect($this->base.'?module=fin&tab=bir&month=2026-11')->assertSessionHas('success', 'Employer details saved.');
        $this->assertSame('ATIERA Inc.', DB::table('erp_settings')->where('setting_key', 'employer_name')->value('value'));
        $this->assertSame(255, strlen(DB::table('erp_settings')->where('setting_key', 'employer_rdo')->value('value')));
        $this->assertSame('', DB::table('erp_settings')->where('setting_key', 'employer_sss_no')->value('value'));
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'hr4.remittance.employer']);
        $this->post($this->base, ['action' => 'other'])->assertForbidden();
    }
}
