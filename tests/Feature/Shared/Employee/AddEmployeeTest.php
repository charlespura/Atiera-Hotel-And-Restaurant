<?php

namespace Tests\Feature\Shared\Employee;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class AddEmployeeTest extends TestCase
{
    private string $base = '/shared/employee/addemployee';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['mail.default' => 'array']);
        Hr4Schema::access();
        Hr4Schema::shared();
        Schema::table('users', function (Blueprint $t) {
            $t->string('email')->nullable();
            $t->string('password_hash')->nullable();
            $t->boolean('is_verified')->default(false);
            $t->dateTime('created_at')->nullable();
            $t->string('created_by')->nullable();
            $t->dateTime('invited_at')->nullable();
            $t->boolean('must_change_password')->default(false);
            $t->dateTime('temp_password_expires')->nullable();
        });
        Schema::table('user_roles', fn (Blueprint $t) => $t->string('assigned_by')->nullable());
        Schema::table('roles', fn (Blueprint $t) => $t->string('description')->nullable());
        if (! Schema::hasColumn('departments', 'code')) {
            Schema::table('departments', fn (Blueprint $t) => $t->string('code')->nullable());
        }
        Schema::table('employees', function (Blueprint $t) {
            foreach (['preferred_name', 'dob', 'gender', 'personal_email', 'phone', 'contract_type_id', 'salary_currency'] as $c) {
                $t->string($c)->nullable();
            }
        });
        Schema::create('user_profiles', function (Blueprint $t) {
            $t->string('user_id')->primary();
            $t->string('first_name')->nullable();
            $t->string('last_name')->nullable();
            $t->string('phone')->nullable();
        });
        Schema::create('password_resets', function (Blueprint $t) {
            $t->string('user_id');
            $t->string('token');
            $t->dateTime('expires_at');
        });
        Schema::create('positions', function (Blueprint $t) {
            $t->string('position_id')->primary();
            $t->string('title');
            $t->string('department_id')->nullable();
        });
        Schema::create('contract_types', function (Blueprint $t) {
            $t->string('contract_type_id')->primary();
            $t->string('name');
            $t->boolean('is_active')->default(true);
        });
        Schema::create('employee_statuses', function (Blueprint $t) {
            $t->integer('status_id')->primary();
            $t->string('name');
        });
        DB::table('departments')->insert([['department_id' => 'd1', 'name' => 'Kitchen'], ['department_id' => 'd2', 'name' => 'Hotel']]);
        DB::table('positions')->insert([['position_id' => 'p1', 'title' => 'Cook', 'department_id' => 'd1'], ['position_id' => 'p2', 'title' => 'Clerk', 'department_id' => 'd2']]);
        DB::table('employee_statuses')->insert(['status_id' => 1, 'name' => 'Active']);
        DB::table('roles')->insert(['role_id' => 'r-employee', 'name' => 'Employee']);
    }

    private function form(array $override = []): array
    {
        return $override + ['employee_code' => 'E-100', 'first_name' => 'Lia', 'last_name' => 'Tan', 'phone' => '09171234567', 'hire_date' => '2026-12-01',
            'department_id' => 'd1', 'position_id' => 'p1', 'status' => '1', 'salary_currency' => 'php', 'salary_amount' => '18000', 'personal_email' => 'lia@example.test'];
    }

    public function test_validation_messages_and_access(): void
    {
        $this->actingAs(Hr4Schema::user('dept', ['employee.edit' => 'department']))->get($this->base)->assertForbidden();
        $this->actingAs(Hr4Schema::user('hr', ['employee.edit' => 'all']));
        $this->get('/shared/employee/addemployee.php')->assertStatus(308);
        $this->post($this->base, $this->form(['employee_code' => 'bad code', 'first_name' => 'L1a', 'phone' => '123', 'position_id' => 'p2', 'dob' => '2015-01-01',
            'end_date' => '2026-11-01', 'salary_currency' => 'pesos']))
            ->assertRedirect($this->base)->assertSessionHas('danger', 'Please correct the errors below.')
            ->assertSessionHas('formErrors', [
                'Employee code can only contain letters, numbers, hyphens, and underscores.',
                'First name can only contain letters, spaces, hyphens, and apostrophes.',
                'Phone number must be exactly 11 digits.',
                'Employee must be at least 18 years old.',
                'End date must be after hire date.',
                'Please choose a position that belongs to the selected department.',
                'Currency must be a 3-letter currency code (e.g., PHP, USD).',
            ]);
        $this->assertSame(0, DB::table('employees')->count());
    }

    public function test_add_with_an_invited_account(): void
    {
        $this->actingAs(Hr4Schema::user('hr', ['employee.edit' => 'all', 'user.invite' => 'all']));
        $this->get($this->base)->assertInertia(fn (AssertableInertia $page) => $page->component('shared/employee/addemployee')->where('canCreateAccount', true)->has('positions', 2));
        $this->post($this->base, $this->form(['create_account' => '1']))->assertRedirect($this->base)
            ->assertSessionHas('success', 'Employee added successfully! Account lia.tan was created and an invite was emailed to lia@example.test.');
        $employee = (array) DB::table('employees')->where('employee_code', 'E-100')->first();
        $this->assertSame(['PHP', 'Lia', 'd1'], [$employee['salary_currency'], $employee['first_name'], $employee['department_id']]);
        $this->assertDatabaseHas('users', ['username' => 'lia.tan', 'email' => 'lia@example.test', 'user_id' => $employee['user_id']]);
        $this->assertDatabaseHas('user_roles', ['user_id' => $employee['user_id'], 'role_id' => 'r-employee']);
        $this->assertSame(1, DB::table('password_resets')->where('user_id', $employee['user_id'])->count());
        $this->assertCount(1, app('mailer')->getSymfonyTransport()->messages());
        foreach (['employee.employee.create', 'user.create', 'rbac.role.add', 'user.invite.sent'] as $action) {
            $this->assertDatabaseHas('user_audit_logs', ['action' => $action]);
        }
        $this->post($this->base, $this->form())->assertSessionHas('formErrors', ['Employee code already exists. Please use a unique code.']);

        // Without an email a one-time password is shown once.
        $this->post($this->base, $this->form(['employee_code' => 'E-101', 'personal_email' => '', 'create_account' => '1']))
            ->assertSessionHas('success', fn (string $m) => str_starts_with($m, 'Employee added successfully! Account lia.tan2 was created. One-time password (shown only now): '));
    }
}
