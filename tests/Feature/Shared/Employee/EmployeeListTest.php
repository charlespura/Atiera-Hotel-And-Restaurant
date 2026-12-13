<?php

namespace Tests\Feature\Shared\Employee;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class EmployeeListTest extends TestCase
{
    private string $base = '/shared/employee/employee';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Hr4Schema::shared();
        DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', fn (...$p) => implode('', array_map('strval', $p)));
        Schema::table('employees', fn (Blueprint $t) => $t->string('preferred_name')->nullable());
        Schema::create('positions', function (Blueprint $t) {
            $t->string('position_id')->primary();
            $t->string('title');
            $t->string('department_id')->nullable();
        });
        DB::table('departments')->insert([['department_id' => 'd1', 'name' => 'Kitchen'], ['department_id' => 'd2', 'name' => 'Hotel']]);
        DB::table('positions')->insert([['position_id' => 'p1', 'title' => 'Cook'], ['position_id' => 'p2', 'title' => 'Clerk']]);
        DB::table('employees')->insert([
            ['employee_id' => 'e1', 'employee_code' => 'E1', 'first_name' => 'Ana', 'last_name' => 'Cruz', 'department_id' => 'd1', 'position_id' => 'p1', 'preferred_name' => 'Annie'],
            ['employee_id' => 'e2', 'employee_code' => 'E2', 'first_name' => 'Ben', 'last_name' => 'Reyes', 'department_id' => 'd2', 'position_id' => 'p2', 'preferred_name' => null],
        ]);
    }

    public function test_scope_and_filters(): void
    {
        DB::table('employees')->insert(['employee_id' => 'e-head', 'user_id' => 'head', 'first_name' => 'Hal', 'last_name' => 'Go', 'department_id' => 'd1']);
        $this->actingAs(Hr4Schema::user('head', ['employee.view' => 'department']))->get($this->base.'?department_id=d2')
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shared/employee/employee')->has('employees', 2)->where('employees.0.first_name', 'Ana')
                ->where('canDelete', false)->where('scope', 'department'));
        $this->actingAs(Hr4Schema::user('hr', ['employee.view' => 'all']));
        $this->get($this->base.'?search_name=annie')->assertInertia(fn (AssertableInertia $page) => $page->has('employees', 1)->where('employees.0.department', 'Kitchen'));
        $this->get($this->base.'?department_id=d2&position_id=p2')->assertInertia(fn (AssertableInertia $page) => $page->has('employees', 1)->where('employees.0.employee_code', 'E2'));
        $this->get($this->base.'?msg=deleted')->assertInertia(fn (AssertableInertia $page) => $page->where('legacyMessage', ['success', 'Employee(s) deleted successfully']));
        $this->get('/shared/employee/employee.php?search_name=x')->assertStatus(308)->assertRedirect($this->base.'?search_name=x');
        $this->actingAs(Hr4Schema::user('none'))->get($this->base)->assertForbidden();
    }

    public function test_delete_needs_company_wide_edit(): void
    {
        $url = '/shared/employee/delete-employee';
        $this->actingAs(Hr4Schema::user('dept-editor', ['employee.view' => 'all', 'employee.edit' => 'department']))
            ->post($url, ['id' => 'e1', 'confirm' => 'yes'])->assertRedirect($this->base)->assertSessionHas('danger', 'You do not have permission to delete employees');
        $this->assertSame(2, DB::table('employees')->whereIn('employee_id', ['e1', 'e2'])->count());
        $this->actingAs(Hr4Schema::user('hr', ['employee.view' => 'all', 'employee.edit' => 'all']));
        $this->post($url, ['ids' => ' , '])->assertSessionHas('danger', 'No employees selected for deletion');
        $this->post($url, ['ids' => 'e1,e2', 'confirm' => 'yes'])->assertSessionHas('success', '2 employee(s) deleted successfully');
        $this->assertSame(0, DB::table('employees')->whereIn('employee_id', ['e1', 'e2'])->count());
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'employee.employee.delete']);
    }
}
