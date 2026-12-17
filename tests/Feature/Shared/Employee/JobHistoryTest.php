<?php

namespace Tests\Feature\Shared\Employee;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class JobHistoryTest extends TestCase
{
    private string $base = '/shared/employee/job-history';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Hr4Schema::shared();
        DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', fn (...$p) => implode('', array_map('strval', $p)));
        Schema::table('users', fn (Blueprint $t) => $t->string('email')->nullable());
        Schema::table('employees', function (Blueprint $t) {
            $t->string('contract_type_id')->nullable();
            $t->string('personal_email')->nullable();
            $t->string('phone')->nullable();
        });
        Schema::create('positions', function (Blueprint $t) {
            $t->string('position_id')->primary();
            $t->string('title');
            $t->string('grade')->nullable();
            $t->string('department_id')->nullable();
        });
        Schema::create('contract_types', function (Blueprint $t) {
            $t->string('contract_type_id')->primary();
            $t->string('name');
        });
        Schema::create('employee_statuses', function (Blueprint $t) {
            $t->integer('status_id')->primary();
            $t->string('name');
        });
        Schema::create('employee_job_history', function (Blueprint $t) {
            $t->string('history_id')->primary();
            $t->string('employee_id');
            $t->string('change_type');
            $t->string('from_department_id')->nullable();
            $t->string('to_department_id')->nullable();
            $t->string('from_position_id')->nullable();
            $t->string('to_position_id')->nullable();
            $t->decimal('from_salary', 12, 2)->nullable();
            $t->decimal('to_salary', 12, 2)->nullable();
            $t->date('effective_date');
            $t->string('remarks')->nullable();
            $t->string('changed_by')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
        Schema::create('employee_documents', function (Blueprint $t) {
            $t->string('doc_id')->primary();
            $t->string('employee_id');
            $t->string('doc_name');
            $t->string('doc_type');
            $t->string('file_reference')->nullable();
            $t->dateTime('uploaded_at')->nullable();
        });
        DB::table('departments')->insert([['department_id' => 'd1', 'name' => 'Kitchen'], ['department_id' => 'd2', 'name' => 'Hotel']]);
        DB::table('positions')->insert([['position_id' => 'p1', 'title' => 'Cook', 'department_id' => 'd1'], ['position_id' => 'p2', 'title' => 'Head cook', 'department_id' => 'd1']]);
        DB::table('employee_statuses')->insert(['status_id' => 1, 'name' => 'Active']);
        DB::table('users')->insert(['user_id' => 'u-ana', 'username' => 'ana', 'email' => 'ana@atiera.test']);
        DB::table('employees')->insert(['employee_id' => 'e1', 'user_id' => 'u-ana', 'first_name' => 'Ana', 'last_name' => 'Cruz', 'department_id' => 'd1',
            'position_id' => 'p1', 'status' => '1', 'salary_amount' => 20000, 'hire_date' => '2025-01-06']);
    }

    public function test_view_scope_hides_salary_without_sensitive_access(): void
    {
        DB::table('employees')->insert(['employee_id' => 'e-head', 'user_id' => 'head', 'first_name' => 'H', 'last_name' => 'D', 'department_id' => 'd2']);
        $this->actingAs(Hr4Schema::user('head', ['employee.view' => 'department']))->get($this->base.'?employee=e1')->assertForbidden();

        DB::table('employee_job_history')->insert(['history_id' => 'h1', 'employee_id' => 'e1', 'change_type' => 'Promotion', 'from_salary' => 18000, 'to_salary' => 20000,
            'effective_date' => '2026-01-01']);
        $this->actingAs(Hr4Schema::user('viewer', ['employee.view' => 'all']))->get($this->base.'?employee=e1')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shared/employee/job-history')->where('employee.full_name', 'Ana Cruz')
                ->where('employee.status_name', 'Active')->missing('employee.salary_amount')->missing('history.0.to_salary')
                ->where('canSensitive', false)->where('canChange', false)->where('documents', []));
        $this->post($this->base, ['employee' => 'e1', 'change_type' => 'Transfer', 'department_id' => 'd2'])->assertForbidden();
        $this->get('/shared/employee/job-history.php?employee=e1')->assertStatus(308)->assertRedirect($this->base.'?employee=e1');
    }

    public function test_record_a_transfer_and_the_legacy_refusals(): void
    {
        $this->actingAs(Hr4Schema::user('hr', ['employee.view' => 'all', 'employee.status.change' => 'all', 'employee.sensitive.view' => 'all']));
        $back = $this->base.'?employee=e1';
        $this->post($this->base, ['employee' => 'e1', 'change_type' => 'Raise'])->assertRedirect($back)->assertSessionHas('danger', 'Choose the type of change.');
        $this->post($this->base, ['employee' => 'e1', 'change_type' => 'Transfer'])->assertSessionHas('warning', 'Nothing changed.');
        $this->post($this->base, ['employee' => 'e1', 'change_type' => 'Transfer', 'department_id' => 'd2'])
            ->assertSessionHas('danger', 'Choose a position that belongs to the selected department.');
        $this->assertDatabaseCount('employee_job_history', 0);
        $this->post($this->base, ['employee' => 'e1', 'change_type' => 'Promotion', 'position_id' => 'p2', 'salary' => '25000', 'effective_date' => '2026-12-15', 'remarks' => 'Well done'])
            ->assertSessionHas('success', 'Promotion saved. HR3 schedules, leave approvals and timesheets now follow the new department.');
        $this->assertDatabaseHas('employees', ['employee_id' => 'e1', 'position_id' => 'p2', 'salary_amount' => 25000, 'department_id' => 'd1']);
        $this->assertDatabaseHas('employee_job_history', ['employee_id' => 'e1', 'change_type' => 'Promotion', 'from_position_id' => 'p1', 'to_position_id' => 'p2',
            'from_salary' => 20000, 'to_salary' => 25000, 'effective_date' => '2026-12-15', 'changed_by' => 'hr']);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'hr4.employee.promotion', 'target_user_id' => 'u-ana']);
        $this->get($back)->assertInertia(fn (AssertableInertia $page) => $page->where('employee.salary_amount', 25000)->where('history.0.to_pos', 'Head cook')
            ->where('canChange', true)->has('positions', 2));
    }
}
