<?php

namespace Tests\Feature\Shared\Employee;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class PersonalDetailsTest extends TestCase
{
    private string $base = '/shared/employee/view-personal-details';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Hr4Schema::shared();
        Schema::table('employees', function (Blueprint $t) {
            foreach (['preferred_name', 'dob', 'gender', 'personal_email', 'phone', 'contract_type_id', 'salary_currency'] as $c) {
                $t->string($c)->nullable();
            }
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
        DB::table('contract_types')->insert([['contract_type_id' => 'reg', 'name' => 'Regular', 'is_active' => 1], ['contract_type_id' => 'old', 'name' => 'Old', 'is_active' => 0]]);
        DB::table('employee_statuses')->insert([['status_id' => 1, 'name' => 'Active'], ['status_id' => 4, 'name' => 'Terminated']]);
        DB::table('users')->insert(['user_id' => 'u-ana', 'username' => 'ana', 'is_active' => 1]);
        DB::table('employees')->insert(['employee_id' => 'e1', 'user_id' => 'u-ana', 'employee_code' => 'E1', 'first_name' => 'Ana', 'last_name' => 'Cruz', 'department_id' => 'd1',
            'position_id' => 'p1', 'status' => '1', 'salary_amount' => 20000, 'hire_date' => '2025-01-06', 'contract_type_id' => 'reg']);
    }

    private function form(array $override = []): array
    {
        return $override + ['id' => 'e1', 'employee_code' => 'E1', 'first_name' => 'Ana', 'last_name' => 'Cruz', 'department_id' => 'd1', 'position_id' => 'p1',
            'contract_type_id' => 'reg', 'status' => '1', 'hire_date' => '2025-01-06', 'salary_amount' => '20000', 'salary_currency' => 'PHP'];
    }

    public function test_viewers_get_a_read_only_page_without_salary(): void
    {
        $this->actingAs(Hr4Schema::user('viewer', ['employee.view' => 'all']))->get($this->base.'?id=e1')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shared/employee/view-personal-details')->where('canEdit', false)
                ->where('showSalary', false)->missing('employee.salary_amount')->has('contracts', 1));
        $this->post($this->base, $this->form())->assertForbidden();
        $this->get($this->base.'?id=missing')->assertNotFound();
        $this->get('/shared/employee/view-personal-details.php?id=e1')->assertStatus(308)->assertRedirect($this->base.'?id=e1');
    }

    public function test_edit_checks_and_terminated_turns_the_account_off(): void
    {
        $this->actingAs(Hr4Schema::user('hr', ['employee.view' => 'all', 'employee.edit' => 'all']));
        $back = $this->base.'?id=e1';
        $this->post($this->base, $this->form(['position_id' => 'p2']))->assertRedirect($back)
            ->assertSessionHas('danger', 'Choose a position that belongs to the selected department.');
        $this->post($this->base, $this->form(['contract_type_id' => 'old']))->assertSessionHas('danger', 'Choose an active employment type.');
        $this->post($this->base, $this->form(['dob' => '2015-01-01']))->assertSessionHas('danger', 'Date of birth makes the employee younger than 18 on the hire date.');
        $this->post($this->base, $this->form(['end_date' => '2024-01-01']))->assertSessionHas('danger', 'End date is before the hire date.');

        $this->post($this->base, $this->form(['department_id' => 'd2', 'position_id' => 'p2', 'phone' => '0917', 'status' => '4', 'end_date' => '2026-12-31']))
            ->assertSessionHas('success', 'Employee updated successfully!');
        $this->assertDatabaseHas('employees', ['employee_id' => 'e1', 'department_id' => 'd2', 'position_id' => 'p2', 'status' => '4', 'phone' => '0917', 'end_date' => '2026-12-31']);
        $this->assertDatabaseHas('users', ['user_id' => 'u-ana', 'is_active' => 0]);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'employee.employee.update', 'target_user_id' => 'u-ana']);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'user.disable', 'target_user_id' => 'u-ana']);
    }
}
