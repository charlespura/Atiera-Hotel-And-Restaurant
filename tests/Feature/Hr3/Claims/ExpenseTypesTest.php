<?php

namespace Tests\Feature\Hr3\Claims;

use App\Hr3\Claims\ExpenseTypeService;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class ExpenseTypesTest extends TestCase
{
    private string $base = '/hr3/claims/expenses-type';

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
        });
        DB::connection()->getPdo()->sqliteCreateFunction('NOW', fn () => now()->format('Y-m-d H:i:s'));
        Schema::create('claim_expense_types', function (Blueprint $table) {
            $table->string('expense_type_id')->primary();
            $table->string('expense_name')->unique();
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->decimal('max_amount')->nullable();
            $table->boolean('receipt_required')->default(true);
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('claim_expenses', function (Blueprint $table) {
            $table->string('expense_id')->primary();
            $table->string('expense_type_id');
        });
        Schema::create('user_audit_logs', function (Blueprint $table) {
            $table->string('audit_id')->primary();
            $table->string('actor_user_id')->nullable();
            $table->string('target_user_id')->nullable();
            $table->string('action');
            $table->text('details');
            $table->timestamp('created_at')->nullable();
        });
        DB::table('permissions')->insert(['permission_id' => 'schedule', 'name' => 'claims.approve']);
    }

    private function user(string $scope): User
    {
        DB::table('users')->insert(['user_id' => $scope, 'username' => $scope]);
        DB::table('roles')->insert(['role_id' => $scope, 'name' => $scope]);
        DB::table('user_roles')->insert(['role_id' => $scope, 'user_id' => $scope]);
        if ($scope !== 'none') {
            DB::table('role_permissions')->insert(['role_id' => $scope, 'permission_id' => 'schedule', 'scope' => $scope]);
        }

        return User::findOrFail($scope);
    }

    private function input(array $overrides = []): array
    {
        return array_merge(['action' => 'save', 'expense_name' => 'Travel', 'description' => 'Travel expenses', 'max_amount' => '1000.50', 'is_active' => '1', 'receipt_required' => '1'], $overrides);
    }

    public function test_viewing_and_mutation_require_the_existing_scopes(): void
    {
        $this->get($this->base)->assertRedirect('/index.php');
        foreach (['none', 'own'] as $scope) {
            $this->actingAs($this->user($scope))->get($this->base)->assertForbidden();
        }
        $this->actingAs($this->user('department'))->get($this->base.'?edit=new')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr3/claims/expenses-type')->where('canEdit', false)->where('editing', null));
        foreach (['save', 'delete'] as $action) {
            $this->post($this->base, $this->input(['action' => $action]))->assertForbidden();
        }
        $this->assertDatabaseCount('claim_expense_types', 0);
    }

    public function test_finance_can_add_edit_and_delete_unused_types_with_named_audits(): void
    {
        $this->actingAs($this->user('all'))->get($this->base.'?edit=new')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('canEdit', true)->where('editing', []));
        $this->post($this->base, $this->input())->assertSessionHas('success', 'Expense type Travel added.');
        $id = DB::table('claim_expense_types')->value('expense_type_id');
        $this->assertDatabaseHas('claim_expense_types', ['expense_type_id' => $id, 'max_amount' => 1000.50, 'receipt_required' => 1, 'is_active' => 1]);
        $this->get($this->base.'?edit='.$id)->assertInertia(fn (AssertableInertia $page) => $page->where('editing.expense_type_id', $id));
        $this->post($this->base, $this->input(['expense_type_id' => $id, 'expense_name' => 'Meals', 'max_amount' => '', 'receipt_required' => '', 'is_active' => '']))->assertSessionHas('success', 'Expense type updated.');
        $this->assertDatabaseHas('claim_expense_types', ['expense_type_id' => $id, 'expense_name' => 'Meals', 'max_amount' => null, 'receipt_required' => 0, 'is_active' => 0]);
        $this->post($this->base, ['action' => 'delete', 'expense_type_id' => $id])->assertSessionHas('success', 'Expense type deleted.');
        $this->assertDatabaseCount('claim_expense_types', 0);
        foreach (['create', 'update', 'delete'] as $action) {
            $this->assertDatabaseHas('user_audit_logs', ['action' => 'claims.expense_type.'.$action]);
        }
    }

    public function test_a_type_used_by_claims_is_deactivated_without_removing_history(): void
    {
        $this->actingAs($this->user('all'))->post($this->base, $this->input());
        $id = DB::table('claim_expense_types')->value('expense_type_id');
        DB::table('claim_expenses')->insert(['expense_id' => 'line', 'expense_type_id' => $id]);
        $this->get($this->base)->assertInertia(fn (AssertableInertia $page) => $page->where('expenses.0.used', 1));
        $this->post($this->base, ['action' => 'delete', 'expense_type_id' => $id])->assertSessionHas('success', 'This expense type is used in claims, so it was switched off instead of deleted.');
        $this->assertDatabaseHas('claim_expense_types', ['expense_type_id' => $id, 'is_active' => 0]);
        $this->assertDatabaseHas('claim_expenses', ['expense_id' => 'line', 'expense_type_id' => $id]);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'claims.expense_type.deactivate']);
        $this->post($this->base, $this->input(['expense_type_id' => $id]))->assertSessionHas('success');
        $this->assertDatabaseHas('claim_expense_types', ['expense_type_id' => $id, 'is_active' => 1]);
    }

    public function test_invalid_names_duplicates_and_missing_records_keep_legacy_messages(): void
    {
        $this->actingAs($this->user('all'))->post($this->base, $this->input(['expense_name' => '']))->assertSessionHas('danger', 'Expense name is required.')->assertRedirect($this->base.'?edit=new');
        $this->post($this->base, $this->input());
        $this->post($this->base, $this->input())->assertSessionHas('danger', 'An expense type with the same name already exists.');
        $this->post($this->base, ['action' => 'delete', 'expense_type_id' => 'missing'])->assertSessionHas('danger', 'Expense type not found.');
        $this->post($this->base, $this->input(['max_amount' => 'bad']))->assertSessionHasErrors('max_amount');
        $this->post($this->base, ['action' => 'invalid'])->assertSessionHasErrors('action');
        $this->assertDatabaseCount('claim_expense_types', 1);
        $clean = ExpenseTypeService::clean(['expense_name' => str_repeat('a', 101), 'description' => str_repeat('b', 256), 'max_amount' => '-5']);
        $this->assertSame([100, 255, 0.0], [strlen($clean['expense_name']), strlen($clean['description']), (float) $clean['max_amount']]);
    }

    public function test_legacy_links_keep_query_parameters_for_get_and_head(): void
    {
        $this->actingAs($this->user('all'))->get($this->base.'.php?edit=new&from=email')->assertStatus(308)->assertRedirect($this->base.'?edit=new&from=email');
        $this->head($this->base.'.php?edit=new')->assertStatus(308)->assertRedirect($this->base.'?edit=new');
    }
}
