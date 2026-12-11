<?php

namespace Tests\Feature\Hr3\Claims;

use Illuminate\Support\Str;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class ClaimsBudgetSummaryTest extends TestCase
{
    private string $base = '/hr3/claims/claims-view';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        DB::connection()->getPdo()->sqliteCreateFunction('CURDATE', fn () => now()->toDateString());
        Schema::create('users', function (Blueprint $table) {
            $table->string('user_id')->primary();
            $table->string('username');
            $table->boolean('is_active')->default(true);
            $table->string('password_hash')->nullable();
            $table->dateTime('stepup_locked_until')->nullable();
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
            $table->string('position_id')->nullable();
            $table->string('first_name')->default('Test');
            $table->string('last_name')->default('Employee');
            $table->integer('status')->default(1);
        });
        Schema::create('user_audit_logs', function (Blueprint $table) {
            $table->string('audit_id')->primary();
            $table->string('actor_user_id')->nullable();
            $table->string('target_user_id')->nullable();
            $table->string('action');
            $table->text('details');
            $table->timestamp('created_at')->nullable();
        });
        $this->claimsSchema();
        Schema::create('department_budget_summary', function (Blueprint $table) {
            $table->increments('id');
            $table->string('department_code');
            $table->string('period');
            $table->string('currency')->default('PHP');
            $table->decimal('total_budget')->default(0);
            $table->decimal('allocated')->default(0);
            $table->decimal('spent')->default(0);
            $table->timestamp('updated_at')->useCurrent();
            $table->unique(['department_code', 'period']);
        });
        DB::table('departments')->insert([['department_id' => 'dept', 'name' => 'Sales'], ['department_id' => 'other', 'name' => 'Other']]);
        DB::table('claim_event_types')->insert(['event_type_id' => 'meal', 'event_name' => 'Meals']);
        DB::table('currencies')->insert(['currency_code' => 'USD', 'currency_name' => 'US Dollar']);
        DB::table('permissions')->insert([['permission_id' => 'view', 'name' => 'claims.view'], ['permission_id' => 'approve', 'name' => 'claims.approve']]);
    }

    private function user(string $scope): User
    {
        DB::table('users')->insert(['user_id' => $scope, 'username' => $scope, 'password_hash' => password_hash('test-password', PASSWORD_BCRYPT, ['cost' => 4])]);
        DB::table('roles')->insert(['role_id' => $scope, 'name' => $scope]);
        DB::table('user_roles')->insert(['role_id' => $scope, 'user_id' => $scope]);
        if ($scope !== 'none') {
            DB::table('role_permissions')->insert(['role_id' => $scope, 'permission_id' => 'view', 'scope' => $scope]);
            DB::table('role_permissions')->insert(['role_id' => $scope, 'permission_id' => 'approve', 'scope' => $scope]);
        }
        DB::table('employees')->insert(['employee_id' => 'employee-'.$scope, 'user_id' => $scope, 'department_id' => 'dept']);

        return User::findOrFail($scope);
    }

    private function claimsSchema(): void
    {
        $pdo = DB::connection()->getPdo();
        $pdo->sqliteCreateFunction('NOW', fn () => now()->format('Y-m-d H:i:s'));
        $pdo->sqliteCreateFunction('UUID', fn () => (string) Str::uuid());
        $pdo->sqliteCreateFunction('CONCAT', fn (...$parts) => implode('', $parts));
        $pdo->sqliteCreateFunction('FIELD', fn ($value, ...$fields) => (int) array_search($value, $fields) + 1);
        Schema::create('departments', function (Blueprint $t) {
            $t->string('department_id');
            $t->string('name');
        });
        Schema::create('positions', function (Blueprint $t) {
            $t->string('position_id');
            $t->string('title');
        });
        Schema::create('security_stepup_attempts', function (Blueprint $t) {
            $t->string('user_id');
            $t->dateTime('attempted_at');
        });
        Schema::create('claim_event_types', function (Blueprint $t) {
            $t->string('event_type_id')->primary();
            $t->string('event_name');
            $t->integer('is_active')->default(1);
        });
        Schema::create('currencies', function (Blueprint $t) {
            $t->string('currency_code');
            $t->string('currency_name');
            $t->integer('is_active')->default(1);
        });
        Schema::create('claim_expense_types', function (Blueprint $t) {
            $t->string('expense_type_id')->primary();
            $t->string('expense_name');
            $t->string('description')->default('');
            $t->integer('is_active')->default(1);
            $t->decimal('max_amount')->nullable();
            $t->integer('receipt_required')->default(0);
            $t->dateTime('created_at')->nullable();
        });
        Schema::create('claims', function (Blueprint $t) {
            $t->string('claim_id')->primary();
            $t->string('employee_id');
            $t->string('reference_id')->unique();
            $t->string('event_type_id')->nullable();
            $t->string('status')->default('Initiated');
            $t->string('currency_code')->default('PHP');
            $t->text('remarks')->nullable();
            $t->decimal('total_amount')->default(0);
            foreach (['created_at','updated_at','submitted_at','endorsed_at','approved_at','cancelled_at','paid_at'] as $field) {
                $t->dateTime($field)->nullable();
            }
            foreach (['endorsed_by','approved_by','cancelled_by','paid_by','cancelled_reason','return_note'] as $field) {
                $t->text($field)->nullable();
            }
        });
        Schema::create('claim_expenses', function (Blueprint $t) {
            $t->string('expense_id')->primary();
            $t->string('claim_id');
            $t->string('expense_type_id');
            $t->date('expense_date');
            $t->text('note')->nullable();
            $t->decimal('amount');
            $t->dateTime('created_at')->nullable();
        });
        // The existing MariaDB schema maintains the claim total with this trigger.
        DB::statement('CREATE TRIGGER claim_total AFTER INSERT ON claim_expenses BEGIN UPDATE claims SET total_amount = (SELECT SUM(amount) FROM claim_expenses WHERE claim_id = NEW.claim_id) WHERE claim_id = NEW.claim_id; END');
        Schema::create('claim_attachments', function (Blueprint $t) {
            $t->string('attachment_id')->primary();
            $t->string('claim_id');
            $t->string('file_name');
            $t->string('file_type');
            $t->integer('file_size');
            $t->string('file_path');
            $t->string('description')->default('');
            $t->dateTime('date_added')->nullable();
            $t->string('added_by')->nullable();
        });
        Schema::create('notifications', function (Blueprint $t) {
            $t->increments('id');
            foreach (['recipient_role','recipient_id','department_id','source_table','source_id','title','message'] as $field) {
                $t->text($field)->nullable();
            } $t->boolean('is_enabled');
            $t->boolean('needs_action');
        });
        DB::table('claim_event_types')->insert(['event_type_id' => 'event', 'event_name' => 'Travel']);
        DB::table('currencies')->insert(['currency_code' => 'PHP', 'currency_name' => 'Philippine Peso']);
        DB::table('claim_expense_types')->insert(['expense_type_id' => 'expense', 'expense_name' => 'Travel', 'max_amount' => 1000]);
    }

    private string $endpoint = '/hr3/claims/claims-summary.php';

    private function sampleBudgets(): void
    {
        DB::table('department_budget_summary')->insert([
            ['department_code' => 'HR3', 'period' => 'monthly', 'total_budget' => 1000, 'allocated' => 500, 'spent' => 950],
            ['department_code' => 'HR3', 'period' => 'yearly', 'total_budget' => 10000, 'allocated' => 1000, 'spent' => 9000],
            ['department_code' => 'FIN', 'period' => 'quarterly', 'total_budget' => 0, 'allocated' => 50, 'spent' => 100],
        ]);
    }

    private function unlocked(): static
    {
        return $this->withSession(['step_up_until' => time() + 300]);
    }

    private function revealed(): static
    {
        return $this->unlocked()->withSession(['claims.amounts_revealed' => true]);
    }

    public function test_page_and_json_authentication_and_permission_levels(): void
    {
        $this->get($this->base)->assertRedirect('/index.php');
        $this->get($this->endpoint)->assertStatus(401)->assertJson(['error' => 'Please sign in.']);
        foreach (['none', 'own'] as $scope) {
            $this->actingAs($this->user($scope))->get($this->base)->assertForbidden();
            $this->getJson($this->endpoint.'?department_code=HR3')->assertForbidden();
        }
        $this->actingAs($this->user('department'))->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('hr3/claims/claims-view')->where('locked', true)->missing('budgetRows')->missing('stats'));
        foreach (['POST', 'PUT', 'DELETE'] as $method) {
            $this->json($method, $this->endpoint, ['department_code' => 'HR3', 'period' => 'monthly'])->assertForbidden()->assertJsonPath('error', 'You do not have permission to change budgets.');
        }
        $this->assertDatabaseCount('department_budget_summary', 0);
    }

    public function test_page_password_controls_stats_percentages_and_amount_masking(): void
    {
        $this->sampleBudgets();
        $this->actingAs($this->user('department'));
        $this->post($this->base, ['verify_password' => '1', 'user_password' => 'wrong'])->assertSessionHas('danger');
        $this->post($this->base, ['verify_password' => '1', 'user_password' => 'test-password'])->assertSessionHas('success');
        $this->get($this->base)->assertInertia(fn (AssertableInertia $p) => $p->has('budgetRows', 3)->where('stats.lines', 3)
            ->where('stats.departments', 2)->where('stats.overSpent', 1)->where('budgetRows.0.department_code', 'FIN')
            ->where('budgetRows.0.spent_percent', 0)->where('budgetRows.1.spent_percent', 95)
            ->where('budgetRows.1.allocated_percent', 50)->where('budgetRows.1.total_budget', null)->where('budgetRows.1.spent', null)->where('budgetRows.1.allocated', null));
        $this->getJson($this->endpoint.'?department_code=HR3')->assertStatus(423);
        $this->post($this->base, ['amounts' => 'reveal', 'money_password' => 'wrong'])->assertSessionHas('danger');
        $this->post($this->base, ['amounts' => 'reveal', 'money_password' => 'test-password'])->assertSessionHas('success');
        $this->get($this->base)->assertInertia(fn (AssertableInertia $p) => $p->where('budgetRows.1.total_budget', 1000)->where('budgetRows.1.spent', 950));
        $this->getJson($this->endpoint.'?department_code=HR3')->assertOk()->assertJsonPath('periods.0.remaining', 50);
        $this->post($this->base, ['amounts' => 'hide'])->assertSessionHas('info');
        $this->getJson($this->endpoint.'?department_code=HR3')->assertStatus(423);
        $this->withSession(['claims.amounts_revealed' => true, 'step_up_until' => time() - 1])->get($this->base)->assertInertia(fn (AssertableInertia $p) => $p->where('locked', true)->missing('budgetRows'));
        $this->getJson($this->endpoint.'?department_code=HR3')->assertStatus(423);
    }

    public function test_json_reads_keep_period_order_totals_currency_and_empty_shape(): void
    {
        $this->sampleBudgets();
        $this->actingAs($this->user('department'))->revealed();
        DB::table('department_budget_summary')->insert(['department_code' => 'HR3', 'period' => 'quarterly', 'currency' => 'USD', 'total_budget' => 2000, 'allocated' => 400, 'spent' => 2500]);
        $this->getJson($this->endpoint.'?department_code=HR3')->assertOk()->assertJsonPath('currency', 'PHP')
            ->assertJsonPath('periods.0.period', 'monthly')->assertJsonPath('periods.1.period', 'quarterly')->assertJsonPath('periods.2.period', 'yearly')
            ->assertJsonPath('periods.1.remaining', -500)->assertJsonPath('periods.1.allocated', 400)->assertJsonStructure(['updated_at']);
        $this->getJson($this->endpoint.'?department_code=unknown')->assertExactJson(['department_code' => 'unknown', 'currency' => 'PHP', 'periods' => [], 'updated_at' => date('c')]);
        $this->getJson($this->endpoint)->assertStatus(400)->assertJsonPath('error', 'department_code is required');
    }

    public function test_json_writes_require_both_locks_and_preserve_upsert_partial_update_delete_contract(): void
    {
        $this->actingAs($this->user('all'));
        $body = ['department_code' => 'HR3', 'period' => 'monthly', 'currency' => 'PHP', 'total_budget' => 1000, 'allocated' => 400, 'spent' => 200];
        foreach ([[], ['step_up_until' => time() + 300], ['step_up_until' => time() - 1, 'claims.amounts_revealed' => true]] as $session) {
            $this->withSession($session)->postJson($this->endpoint, $body)->assertStatus(423);
        }
        $this->revealed()->postJson($this->endpoint, $body)->assertOk()->assertJson(['success' => true, 'action' => 'created_or_updated']);
        $this->assertDatabaseCount('department_budget_summary', 1);
        $id = DB::table('department_budget_summary')->value('id');
        $this->postJson($this->endpoint, array_merge($body, ['currency' => 'USD', 'total_budget' => 1500]))->assertOk();
        $this->assertDatabaseCount('department_budget_summary', 1);
        $this->assertDatabaseHas('department_budget_summary', ['id' => $id, 'currency' => 'USD', 'total_budget' => 1500, 'spent' => 200]);
        $this->putJson($this->endpoint, ['department_code' => 'HR3', 'period' => 'monthly', 'spent' => 1200, 'allocated' => null, 'currency' => 'EUR'])->assertJsonPath('action', 'updated');
        $this->assertDatabaseHas('department_budget_summary', ['id' => $id, 'currency' => 'USD', 'total_budget' => 1500, 'allocated' => 400, 'spent' => 1200]);
        $this->putJson($this->endpoint, ['department_code' => 'HR3', 'period' => 'monthly'])->assertStatus(400)->assertJsonPath('error', 'No fields to update');
        $this->deleteJson($this->endpoint.'?department_code=HR3&period=monthly')->assertJsonPath('action', 'deleted');
        $this->assertDatabaseCount('department_budget_summary', 0);
    }

    public function test_missing_inputs_unsupported_methods_and_read_only_page_cannot_change_budgets(): void
    {
        $this->actingAs($this->user('all'))->revealed();
        $this->postJson($this->endpoint, ['department_code' => 'HR3'])->assertStatus(400)->assertJsonPath('error', 'department_code and period are required');
        $this->putJson($this->endpoint, [])->assertStatus(400);
        $this->deleteJson($this->endpoint)->assertStatus(400);
        $this->patchJson($this->endpoint, [])->assertStatus(405)->assertJsonPath('error', 'Method not allowed');
        $this->postJson($this->endpoint, ['department_code' => [], 'period' => 'monthly'])->assertStatus(400);
        $this->post($this->base, ['department_code' => 'HR3', 'period' => 'monthly', 'total_budget' => 10000])->assertRedirect($this->base);
        $this->assertDatabaseCount('department_budget_summary', 0);
        $this->get($this->base)->assertInertia(fn (AssertableInertia $p) => $p->has('budgetRows', 0)->where('stats.lines', 0)->where('stats.overSpent', 0));
        $this->get($this->base.'.php?from=notification')->assertStatus(308)->assertRedirect($this->base.'?from=notification');
        $this->head($this->base.'.php')->assertStatus(308)->assertRedirect($this->base);
    }

    public function test_inactive_api_sessions_are_rejected_even_with_a_saved_unlock(): void
    {
        $user = $this->user('all');
        $this->actingAs($user)->revealed();
        $user->is_active = false;
        $this->get($this->endpoint.'?department_code=HR3')->assertStatus(401)->assertJsonPath('error', 'Please sign in.');
    }

    public function test_json_writes_keep_laravels_request_forgery_protection(): void
    {
        $this->actingAs($this->user('all'))->revealed()->withSession(['_token' => 'budget-csrf-token']);
        app()->instance('env', 'local');
        $body = ['department_code' => 'HR3', 'period' => 'monthly', 'total_budget' => 1000];
        $this->withHeader('Sec-Fetch-Site', 'cross-site')->postJson($this->endpoint, $body)->assertStatus(419);
        $this->assertDatabaseCount('department_budget_summary', 0);
        $this->withHeader('X-CSRF-TOKEN', 'budget-csrf-token')->postJson($this->endpoint, $body)->assertOk();
        $this->assertDatabaseCount('department_budget_summary', 1);
    }
}
