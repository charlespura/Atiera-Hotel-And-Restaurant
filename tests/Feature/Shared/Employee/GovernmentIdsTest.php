<?php

namespace Tests\Feature\Shared\Employee;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class GovernmentIdsTest extends TestCase
{
    private string $base = '/shared/employee/government-ids';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['atiera.data_key' => base64_encode(str_repeat('k', 32))]);
        Hr4Schema::access();
        Hr4Schema::shared();
        DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', fn (...$p) => implode('', array_map('strval', $p)));
        Schema::table('users', fn (Blueprint $t) => $t->string('email')->nullable());
        Schema::table('employees', fn (Blueprint $t) => $t->string('contract_type_id')->nullable());
        foreach (['positions' => 'position_id', 'contract_types' => 'contract_type_id'] as $table => $key) {
            Schema::create($table, function (Blueprint $t) use ($key) {
                $t->string($key)->primary();
                $t->string('title')->nullable();
                $t->string('name')->nullable();
                $t->string('grade')->nullable();
            });
        }
        Schema::create('employee_statuses', function (Blueprint $t) {
            $t->integer('status_id')->primary();
            $t->string('name');
        });
        Schema::create('employee_government_ids', function (Blueprint $t) {
            $t->string('employee_id')->primary();
            foreach (['sss_no', 'philhealth_no', 'pagibig_no', 'tin'] as $c) {
                $t->text($c)->nullable();
            }
        });
        Schema::create('employee_bank_accounts', function (Blueprint $t) {
            $t->string('employee_id')->primary();
            $t->string('bank_name');
            $t->string('account_name')->nullable();
            $t->text('account_no');
        });
        Schema::create('employee_bank_changes', function (Blueprint $t) {
            $t->string('change_id')->primary();
            $t->string('employee_id');
            $t->string('old_account_last4')->nullable();
            $t->string('new_bank_name');
            $t->string('new_account_name')->nullable();
            $t->text('new_account_no');
            $t->string('new_account_last4');
            $t->string('requested_by');
            $t->string('status');
            $t->string('confirmed_by')->nullable();
            $t->dateTime('confirmed_at')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('onboarding_tasks', function (Blueprint $t) {
            $t->id();
            $t->string('employee_id');
            $t->string('title');
            $t->dateTime('completed_at')->nullable();
            $t->string('completed_by')->nullable();
        });
        DB::table('departments')->insert(['department_id' => 'd1', 'name' => 'Kitchen']);
        DB::table('users')->insert(['user_id' => 'u-ana', 'username' => 'ana']);
        DB::table('employees')->insert(['employee_id' => 'e1', 'user_id' => 'u-ana', 'first_name' => 'Ana', 'last_name' => 'Cruz', 'department_id' => 'd1']);
        DB::table('onboarding_tasks')->insert(['employee_id' => 'e1', 'title' => 'Submit government ID numbers']);
    }

    private function hr(string $id): User
    {
        return Hr4Schema::user($id, ['employee.sensitive.view' => 'all', 'employee.edit' => 'all']);
    }

    public function test_save_ids_then_a_bank_change_needs_a_step_up_and_another_person(): void
    {
        $back = $this->base.'?employee=e1';
        $this->actingAs($this->hr('hr1'))->withSession(['step_up_until' => 0]);
        $ids = ['employee' => 'e1', 'sss_no' => '34-1234567-8', 'philhealth_no' => '12-345678901-2', 'pagibig_no' => '1234-5678-9012', 'tin' => '123-456-789'];
        $this->post($this->base, $ids)->assertRedirect($back)->assertSessionHas('success', 'Saved. Payroll uses these details.');
        $stored = (array) DB::table('employee_government_ids')->first();
        $this->assertNotSame('34-1234567-8', $stored['sss_no']); // encrypted at rest
        $this->assertNotNull(DB::table('onboarding_tasks')->value('completed_at'));

        $bank = $ids + ['bank_name' => 'BDO', 'account_name' => 'Ana Cruz', 'account_no' => '0012-3456-78'];
        $this->post($this->base, $bank)->assertRedirectContains('/shared/user/step-up');
        $this->withSession(['step_up_until' => time() + 600]);
        $this->post($this->base, ['account_no' => ''] + $bank)->assertSessionHas('danger', 'Enter both the bank and account number, or leave the bank fields blank.');
        $this->post($this->base, $bank)->assertSessionHas('success', 'Saved. Payroll uses these details.'); // a first account is saved at once
        $this->post($this->base, ['account_no' => '9999-0000-11'] + $bank)
            ->assertSessionHas('success', 'Government IDs saved. The new account ••••0011 will take effect after another HR person confirms it.');
        $this->post($this->base, ['account_no' => '9999-0000-22'] + $bank)
            ->assertSessionHas('danger', 'A bank account change is already waiting for another HR person to confirm.');
        $change = DB::table('employee_bank_changes')->value('change_id');
        $this->post($this->base, ['employee' => 'e1', 'action' => 'confirm_bank_change', 'change_id' => $change])
            ->assertSessionHas('danger', 'The person who entered this bank change cannot confirm it.');

        $this->actingAs($this->hr('hr2'))->withSession(['step_up_until' => time() + 600]);
        $this->get($back)->assertInertia(fn (AssertableInertia $page) => $page->where('bank.account_no', '0012-3456-78')->where('pending.mine', false)
            ->where('ids.tin', '123-456-789'));
        $this->post($this->base, ['employee' => 'e1', 'action' => 'confirm_bank_change', 'change_id' => $change])
            ->assertSessionHas('success', 'The bank account change was confirmed. Payroll will use the new account.');
        $this->assertDatabaseHas('employee_bank_changes', ['change_id' => $change, 'status' => 'Confirmed', 'confirmed_by' => 'hr2']);
        foreach (['hr4.employee.government_ids', 'hr4.employee.bank.change.request', 'hr4.employee.bank.change.confirm'] as $action) {
            $this->assertDatabaseHas('user_audit_logs', ['action' => $action]);
        }
        $this->get($back)->assertInertia(fn (AssertableInertia $page) => $page->where('bank.account_no', '9999-0000-11')->where('pending', null));
    }

    public function test_viewers_see_masked_numbers_and_cannot_save(): void
    {
        $this->actingAs($this->hr('hr1'))->post($this->base, ['employee' => 'e1', 'sss_no' => '34-1234567-8', 'tin' => '']);
        $this->actingAs(Hr4Schema::user('payroll-viewer', ['employee.sensitive.view' => 'all']))
            ->get($this->base.'?employee=e1')->assertInertia(fn (AssertableInertia $page) => $page->component('shared/employee/government-ids')
            ->where('canEdit', false)->where('ids.sss_no', '••••••••67-8')->where('ids.tin', '—')->where('bank', null));
        $this->post($this->base, ['employee' => 'e1', 'sss_no' => 'x'])->assertForbidden();
        $this->actingAs(Hr4Schema::user('none'))->get($this->base.'?employee=e1')->assertForbidden();
        $this->get('/shared/employee/government-ids.php?employee=e1')->assertStatus(308);
    }
}
