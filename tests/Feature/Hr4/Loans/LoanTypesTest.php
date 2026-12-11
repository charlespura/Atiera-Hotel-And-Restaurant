<?php

namespace Tests\Feature\Hr4\Loans;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class LoanTypesTest extends TestCase
{
    private string $base = '/hr4/loans/types';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Hr4Schema::loans();
    }

    private function save(array $fields): TestResponse
    {
        return $this->post($this->base, ['action' => 'save'] + $fields);
    }

    public function test_only_company_wide_payroll_managers_can_open_it(): void
    {
        $this->get($this->base)->assertRedirect('/index.php');
        $this->actingAs(Hr4Schema::user('none'))->get($this->base)->assertForbidden();
        $this->actingAs(Hr4Schema::user('dept', ['loan.manage' => 'department']))->get($this->base)->assertForbidden();
        $this->save(['name' => 'Rice loan', 'category' => 'Company', 'account_code' => '1120'])->assertForbidden();
        $this->assertDatabaseCount('hr_loan_types', 0);
        $this->actingAs(Hr4Schema::user('all', ['loan.manage' => 'all']))->get($this->base.'?edit=new')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/loans/types')->where('editing', [])->where('types', [])
                ->where('accounts', fn ($accounts) => collect($accounts)->pluck('account_code')->all() === ['1120', '2115']));
    }

    public function test_add_change_and_delete_with_agency_names_and_audits(): void
    {
        $this->actingAs(Hr4Schema::user('all', ['loan.manage' => 'all']));
        $this->save(['name' => ' Rice loan ', 'category' => 'Company', 'agency' => 'SSS', 'account_code' => '1120', 'is_active' => '1'])
            ->assertRedirect($this->base)->assertSessionHas('success', 'Loan type added.');
        $id = DB::table('hr_loan_types')->value('loan_type_id');
        $this->assertDatabaseHas('hr_loan_types', ['loan_type_id' => $id, 'name' => 'Rice loan', 'category' => 'Company', 'agency' => 'None', 'account_code' => '1120', 'is_active' => 1]);
        $this->save(['loan_type_id' => $id, 'name' => 'Housing loan', 'category' => 'Government', 'agency' => 'pag ibig', 'account_code' => '2115'])
            ->assertSessionHas('success', 'Loan type updated.');
        $this->assertDatabaseHas('hr_loan_types', ['loan_type_id' => $id, 'name' => 'Housing loan', 'agency' => 'Pag-IBIG', 'account_code' => '2115', 'is_active' => 0]);
        $this->save(['name' => 'Calamity', 'category' => 'Government', 'agency' => 'sss', 'account_code' => '2115'])->assertSessionHas('success', 'Loan type added.');
        $this->assertDatabaseHas('hr_loan_types', ['name' => 'Calamity', 'agency' => 'SSS']);
        $this->get($this->base)->assertInertia(fn (AssertableInertia $page) => $page->where('types.1.name', 'Calamity')->where('types.1.account_name', 'SSS loans payable'));
        $this->post($this->base, ['action' => 'delete', 'loan_type_id' => $id])->assertSessionHas('success', 'Loan type deleted.');
        $this->assertDatabaseMissing('hr_loan_types', ['loan_type_id' => $id]);
        foreach (['create', 'update', 'delete'] as $action) {
            $this->assertDatabaseHas('user_audit_logs', ['action' => 'hr4.loan_type.'.$action]);
        }
    }

    public function test_a_used_type_only_changes_availability(): void
    {
        $this->actingAs(Hr4Schema::user('all', ['loan.manage' => 'all']));
        DB::table('hr_loan_types')->insert(['loan_type_id' => 't1', 'name' => 'Cash advance', 'category' => 'Company', 'agency' => 'None', 'account_code' => '1120', 'is_active' => 1]);
        DB::table('employee_loans')->insert(['loan_id' => 'l1', 'loan_no' => 'L-1', 'employee_id' => 'e1', 'loan_type' => 'Cash advance', 'principal' => 1000, 'installment' => 500, 'installments' => 2]);
        $this->get($this->base.'?edit=t1')->assertInertia(fn (AssertableInertia $page) => $page->where('editingUsed', 1)->where('types.0.used', 1));
        $this->save(['loan_type_id' => 't1', 'name' => 'Renamed', 'category' => 'Government', 'agency' => 'SSS', 'account_code' => '2115'])
            ->assertSessionHas('success', 'Loan type availability updated. Its accounting and agency settings are locked because it is already in use.');
        $this->assertDatabaseHas('hr_loan_types', ['loan_type_id' => 't1', 'name' => 'Cash advance', 'account_code' => '1120', 'is_active' => 0]);
        $this->post($this->base, ['action' => 'delete', 'loan_type_id' => 't1'])
            ->assertSessionHas('info', 'This type is used by loan records, so it was deactivated instead of deleted.');
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'hr4.loan_type.deactivate']);
    }

    public function test_validation_messages_inactive_account_and_legacy_links(): void
    {
        $this->actingAs(Hr4Schema::user('all', ['loan.manage' => 'all']));
        $this->save(['name' => '', 'category' => 'Company', 'account_code' => '1120'])->assertSessionHas('danger', 'Loan type name is required.');
        $this->save(['loan_type_id' => 'missing', 'name' => 'X'])->assertSessionHas('danger', 'Loan type not found.');
        $this->save(['name' => 'X', 'category' => 'Other', 'account_code' => '1120'])->assertSessionHas('danger', 'Choose a company or government loan type and a matching agency.');
        $this->save(['name' => 'X', 'category' => 'Government', 'agency' => '', 'account_code' => '2115'])->assertSessionHas('danger', 'Choose a company or government loan type and a matching agency.');
        $this->save(['name' => 'X', 'category' => 'Company', 'account_code' => '1010'])->assertSessionHas('danger', 'Choose an active non-cash Asset receivable account for this loan type.');
        $this->save(['name' => 'X', 'category' => 'Government', 'agency' => 'SSS', 'account_code' => '2199'])->assertSessionHas('danger', 'Choose an active Liability account for this loan type.');
        $this->save(['name' => 'X', 'category' => 'Company', 'account_code' => '1120']);
        $this->save(['name' => 'X', 'category' => 'Company', 'account_code' => '1120'])->assertSessionHas('danger', 'A loan type with that name already exists.');
        $this->post($this->base, ['action' => 'delete', 'loan_type_id' => 'missing'])->assertSessionHas('danger', 'Loan type not found.');
        $this->post($this->base, ['action' => 'other'])->assertSessionHasErrors('action');
        DB::table('hr_loan_types')->insert(['loan_type_id' => 'old', 'name' => 'Old', 'category' => 'Government', 'agency' => 'GSIS', 'account_code' => '2199', 'is_active' => 0]);
        $this->get($this->base.'?edit=old')->assertInertia(fn (AssertableInertia $page) => $page->where('accounts.0.account_code', '2199')->where('accounts.0.is_active', 0));
        $this->get($this->base.'.php?edit=new')->assertStatus(308)->assertRedirect($this->base.'?edit=new');
    }
}
