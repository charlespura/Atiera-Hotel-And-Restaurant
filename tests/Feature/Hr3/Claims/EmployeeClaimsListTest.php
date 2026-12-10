<?php

namespace Tests\Feature\Hr3\Claims;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class EmployeeClaimsListTest extends TestCase
{
    private string $base = '/hr3/claims/employee-claims-list';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        DB::connection()->getPdo()->sqliteCreateFunction('CURDATE', fn () => now()->toDateString());
        Schema::create('users', function (Blueprint $table) {
            $table->string('user_id')->primary();
            $table->string('username');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->string('role_id')->primary();
            $table->string('name');
        });
        Schema::create('permissions', function (Blueprint $table) {
            $table->string('permission_id')->primary();
            $table->string('name');
        });
        Schema::create('role_permissions', function (Blueprint $table) {
            $table->string('role_id');
            $table->string('permission_id');
            $table->string('scope');
        });
        Schema::create('user_roles', function (Blueprint $table) {
            $table->string('role_id');
            $table->string('user_id');
        });
        Schema::create('employees', function (Blueprint $table) {
            $table->string('employee_id')->primary();
            $table->string('user_id')->nullable();
            $table->string('department_id')->nullable();
            $table->string('first_name')->default('Test');
            $table->string('last_name')->default('Employee');
            $table->integer('status')->default(1);
            $table->decimal('salary_amount')->nullable();
            $table->string('personal_email')->nullable();
        });
        DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', fn (...$parts) => implode('', $parts));
        Schema::create('departments', function (Blueprint $table) {
            $table->string('department_id')->primary();
            $table->string('name');
        });
        Schema::create('claims', function (Blueprint $table) {
            $table->string('claim_id')->primary();
            $table->string('employee_id');
            $table->string('status');
            $table->decimal('total_amount');
        });
        DB::table('departments')->insert([['department_id' => 'dept', 'name' => 'Sales'], ['department_id' => 'other', 'name' => 'Other']]);
        Schema::create('user_audit_logs', function (Blueprint $table) {
            $table->string('audit_id')->primary();
            $table->string('actor_user_id')->nullable();
            $table->string('target_user_id')->nullable();
            $table->string('action');
            $table->text('details');
            $table->timestamp('created_at')->nullable();
        });
        DB::table('permissions')->insert([['permission_id' => 'view', 'name' => 'claims.view'], ['permission_id' => 'approve', 'name' => 'claims.approve']]);
    }

    private function user(string $scope): User
    {
        DB::table('users')->insert(['user_id' => $scope, 'username' => $scope]);
        DB::table('roles')->insert(['role_id' => $scope, 'name' => $scope]);
        DB::table('user_roles')->insert(['role_id' => $scope, 'user_id' => $scope]);
        if ($scope !== 'none') {
            DB::table('role_permissions')->insert([['role_id' => $scope, 'permission_id' => 'view', 'scope' => $scope], ['role_id' => $scope, 'permission_id' => 'approve', 'scope' => $scope]]);
        }

        DB::table('employees')->insert(['employee_id' => 'employee-'.$scope, 'user_id' => $scope, 'department_id' => 'dept']);

        return User::findOrFail($scope);
    }

    private function samples(): void
    {
        DB::table('employees')->where('employee_id', 'employee-own')->update(['first_name' => 'Owner', 'last_name' => 'Employee', 'salary_amount' => 70000, 'personal_email' => 'private@example.test']);
        foreach ([['same', 'dept', 2], ['retired', 'dept', 4], ['foreign', 'other', 1], ['unassigned', null, 1]] as [$id, $dept, $status]) {
            DB::table('employees')->insert(['employee_id' => $id, 'first_name' => $id, 'last_name' => 'Employee', 'department_id' => $dept, 'status' => $status]);
        }
        foreach (['Initiated', 'Submitted', 'Endorsed', 'Approved', 'Paid', 'Rejected', 'Cancelled'] as $index => $status) {
            DB::table('claims')->insert(['claim_id' => 'claim-'.$index, 'employee_id' => 'employee-own', 'status' => $status, 'total_amount' => ($index + 1) * 100]);
        }
        DB::table('claims')->insert([['claim_id' => 'retired-claim', 'employee_id' => 'retired', 'status' => 'Approved', 'total_amount' => 999],
            ['claim_id' => 'foreign-claim', 'employee_id' => 'foreign', 'status' => 'Approved', 'total_amount' => 1500]]);
    }

    public function test_sign_in_and_page_permission_are_required(): void
    {
        $this->get($this->base)->assertRedirect('/index.php');
        $this->actingAs($this->user('none'))->get($this->base)->assertForbidden();
        $this->actingAs($this->user('own'))->get($this->base)->assertOk();
    }

    public function test_own_totals_count_every_status_and_match_the_legacy_direct_access_behavior(): void
    {
        $owner = $this->user('own');
        $this->samples();
        $this->actingAs($owner)->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('hr3/claims/employee-claims-list')->has('employees', 1)->where('employees.0.employee_id', 'employee-own')
            ->where('employees.0.pending_claims', 2)->where('employees.0.approved_claims', 1)->where('employees.0.paid_claims', 1)
            ->where('employees.0.rejected_claims', 1)->where('employees.0.total_claims', 7)->where('employees.0.total_amount', 2800)
            ->missing('employees.0.salary_amount')->missing('employees.0.personal_email')->missing('employees.0.user_id')->missing('locked'));
        $this->get($this->base.'?employee_id=foreign&department_id=other&scope=all')->assertInertia(fn (AssertableInertia $p) => $p->has('employees', 1)->where('employees.0.employee_id', 'employee-own'));
    }

    public function test_department_and_all_scopes_include_current_zero_claim_employees_but_exclude_retired_staff(): void
    {
        $this->user('own');
        $manager = $this->user('department');
        $admin = $this->user('all');
        $this->samples();
        $this->actingAs($manager)->get($this->base)->assertInertia(fn (AssertableInertia $p) => $p->has('employees', 4)
            ->where('employees', function ($rows) {
                $ids = array_column($rows->toArray(), 'employee_id');
                return in_array('same', $ids, true) && !in_array('foreign', $ids, true) && !in_array('retired', $ids, true);
            }));
        $this->actingAs($admin)->get($this->base)->assertInertia(fn (AssertableInertia $p) => $p->has('employees', 6)
            ->where('employees', function ($rows) {
                $values = array_column($rows->toArray(), null, 'employee_id');
                return !isset($values['retired']) && $values['same']['total_claims'] === 0 && $values['same']['total_amount'] === 0
                    && $values['foreign']['total_amount'] === 1500 && $values['unassigned']['department_name'] === null;
            }));
    }

    public function test_missing_approval_permission_or_department_uses_own_scope_and_unlinked_users_see_nobody(): void
    {
        $owner = $this->user('own');
        $this->samples();
        DB::table('role_permissions')->where('role_id', 'own')->where('permission_id', 'approve')->delete();
        DB::table('role_permissions')->where('role_id', 'own')->where('permission_id', 'view')->update(['scope' => 'all']);
        $this->actingAs($owner)->get($this->base)->assertInertia(fn (AssertableInertia $p) => $p->has('employees', 1));
        $this->app->forgetInstance(\App\Support\Access::class);
        DB::table('role_permissions')->insert(['role_id' => 'own', 'permission_id' => 'approve', 'scope' => 'department']);
        DB::table('employees')->where('employee_id', 'employee-own')->update(['department_id' => null]);
        $this->get($this->base)->assertInertia(fn (AssertableInertia $p) => $p->has('employees', 1)->where('employees.0.employee_id', 'employee-own'));
        $this->app->forgetInstance(\App\Support\Access::class);
        DB::table('employees')->where('employee_id', 'employee-own')->delete();
        $this->get($this->base)->assertInertia(fn (AssertableInertia $p) => $p->has('employees', 0));
    }

    public function test_the_list_has_no_mutations_and_old_links_preserve_queries(): void
    {
        $owner = $this->user('own');
        $this->samples();
        $this->actingAs($owner);
        $this->post($this->base, ['action' => 'approve', 'claim_id' => 'claim-1'])->assertStatus(405);
        $this->assertDatabaseHas('claims', ['claim_id' => 'claim-1', 'status' => 'Submitted']);
        $this->assertDatabaseCount('claims', 9);
        $this->get($this->base.'.php?from=chatbot')->assertStatus(308)->assertRedirect($this->base.'?from=chatbot');
        $this->head($this->base.'.php?from=email')->assertStatus(308)->assertRedirect($this->base.'?from=email');
    }
}
