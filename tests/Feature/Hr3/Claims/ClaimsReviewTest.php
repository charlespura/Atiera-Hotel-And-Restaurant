<?php

namespace Tests\Feature\Hr3\Claims;

use Illuminate\Support\Str;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class ClaimsReviewTest extends TestCase
{
    private string $base = '/hr3/claims/view-assign-claim';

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

    private function seedClaims(): void
    {
        foreach ([['owner', 'own', 'dept', 1, 'Test', 'Owner'], ['same', null, 'dept', 0, 'Same', 'Employee'], ['foreign', null, 'other', 1, 'Foreign', 'Employee']] as [$id, $user, $dept, $status, $first, $last]) {
            DB::table('employees')->insert(['employee_id' => $id, 'user_id' => $user, 'department_id' => $dept, 'status' => $status, 'first_name' => $first, 'last_name' => $last]);
        }
        // The own-scope viewer's personnel link is the seeded owner.
        DB::table('employees')->where('employee_id', 'employee-own')->delete();
        $now = date('Y-m-d H:i:s');
        $lastYear = date('Y-m-d H:i:s', strtotime('-1 year'));
        foreach ([
            ['OWN-1', 'owner', 'Submitted', 1250, 'PHP', 'event', $now],
            ['OWN-OLD', 'owner', 'Initiated', 200, 'USD', 'meal', $lastYear],
            ['OWN-APP', 'owner', 'Approved', 3000, 'PHP', 'event', date('Y-m-d H:i:s', strtotime('-1 day'))],
            ['SAME-1', 'same', 'Endorsed', 15000, 'PHP', 'event', $now],
            ['FOREIGN-1', 'foreign', 'Paid', 60000, 'PHP', 'event', $now],
        ] as [$id, $employee, $status, $amount, $currency, $event, $created]) {
            DB::table('claims')->insert(['claim_id' => $id, 'reference_id' => $id, 'employee_id' => $employee, 'status' => $status, 'total_amount' => $amount, 'currency_code' => $currency, 'event_type_id' => $event, 'created_at' => $created]);
        }
    }

    private function unlocked(): static
    {
        return $this->withSession(['step_up_until' => time() + 300]);
    }

    public function test_authentication_lock_and_old_links(): void
    {
        $this->get($this->base)->assertRedirect('/index.php');
        $this->actingAs($this->user('none'))->get($this->base)->assertForbidden();
        $this->actingAs($this->user('own'))->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr3/claims/view-assign-claim')->where('locked', true)->missing('employees')->missing('metrics')->missing('filters'));
        $this->get($this->base.'.php?status=Submitted')->assertStatus(308)->assertRedirect($this->base.'?status=Submitted');
        $this->head($this->base.'.php?currency=PHP')->assertStatus(308)->assertRedirect($this->base.'?currency=PHP');
        $this->post($this->base, ['amounts' => 'reveal', 'money_password' => 'test-password'])->assertSessionHas('danger');
    }

    public function test_scope_matches_legacy_and_forged_department_filters_never_expand_it(): void
    {
        $owner = $this->user('own');
        $manager = $this->user('department');
        $admin = $this->user('all');
        $this->seedClaims();
        $this->actingAs($owner)->unlocked()->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->where('scope', 'own')->where('metrics', null)->has('employees', 1)->where('employees.0.employee_id', 'owner')->where('employees.0.total_claims', 3)->has('departments', 0));
        $this->get($this->base.'?department_id=other')->assertInertia(fn (AssertableInertia $p) => $p->has('employees', 0));
        $this->actingAs($manager)->get($this->base)->assertInertia(fn (AssertableInertia $p) => $p
            ->where('scope', 'department')->has('employees', 2)->where('metrics.total', 4)->where('metrics.pending', 2)->where('metrics.approved', 1)->has('departments', 0));
        $this->get($this->base.'?department_id=other')->assertInertia(fn (AssertableInertia $p) => $p->has('employees', 0)->where('metrics.total', 4));
        $this->actingAs($admin)->get($this->base)->assertInertia(fn (AssertableInertia $p) => $p
            ->where('scope', 'all')->has('employees', 3)->where('metrics.total', 5)->where('metrics.paid', 1)->has('departments', 2));
    }

    public function test_missing_approval_permission_or_department_falls_back_to_own_records(): void
    {
        $owner = $this->user('own');
        $this->seedClaims();
        // Viewing all records does not grant a company-wide claims review scope.
        DB::table('role_permissions')->where('role_id', 'own')->where('permission_id', 'view')->update(['scope' => 'all']);
        DB::table('role_permissions')->where('role_id', 'own')->where('permission_id', 'approve')->delete();
        $this->actingAs($owner)->unlocked()->get($this->base)->assertInertia(fn (AssertableInertia $p) => $p->where('scope', 'own')->has('employees', 1));
        $this->app->forgetInstance(\App\Support\Access::class);
        DB::table('role_permissions')->insert(['role_id' => 'own', 'permission_id' => 'approve', 'scope' => 'department']);
        DB::table('employees')->where('employee_id', 'owner')->update(['department_id' => null]);
        $this->get($this->base)->assertInertia(fn (AssertableInertia $p) => $p->where('scope', 'own')->has('employees', 1)->where('employees.0.employee_id', 'owner'));
    }

    public function test_every_filter_is_applied_to_grouped_claims_while_metrics_remain_scope_wide(): void
    {
        $admin = $this->user('all');
        $this->seedClaims();
        $this->actingAs($admin)->unlocked();
        foreach ([
            ['employee_name=Test+Owner', 'owner', 3], ['reference_id=OWN-1', 'owner', 1],
            ['department_id=other', 'foreign', 1], ['event_type=Meals', 'owner', 1], ['status=Approved', 'owner', 1],
            ['currency=USD', 'owner', 1], ['amount_range=0-1000', 'owner', 1], ['amount_range=1000-5000', 'owner', 2],
            ['amount_range=10000-50000', 'same', 1], ['amount_range=50000%2B', 'foreign', 1],
        ] as [$query, $employee, $count]) {
            $this->get($this->base.'?'.$query)->assertInertia(fn (AssertableInertia $p) => $p->has('employees', 1)->where('employees.0.employee_id', $employee)->where('employees.0.total_claims', $count)->where('metrics.total', 5));
        }
        $this->get($this->base.'?amount_range=5000-10000')->assertInertia(fn (AssertableInertia $p) => $p->has('employees', 0));
        $this->get($this->base.'?current_only=1')->assertInertia(fn (AssertableInertia $p) => $p->has('employees', 2)->where('filters.current_only', true));
        $this->get($this->base)->assertInertia(fn (AssertableInertia $p) => $p->has('employees', 3)->where('filters.current_only', false));
        $today = date('Y-m-d');
        $this->get($this->base.'?from_date='.$today.'&to_date='.$today)->assertInertia(fn (AssertableInertia $p) => $p->has('employees', 3)->where('employees.1.total_claims', 1));
        foreach (['today', 'week', 'month', 'quarter', 'year'] as $age) {
            $this->get($this->base.'?claim_age='.$age.'&reference_id=OWN-OLD')->assertInertia(fn (AssertableInertia $p) => $p->has('employees', 0));
        }
        $this->get($this->base.'?from_date=bad&to_date=2026-02-30')->assertInertia(fn (AssertableInertia $p) => $p->has('employees', 3)->where('filters.from_date', '')->where('filters.to_date', ''));
    }

    public function test_password_controls_mask_amounts_preserve_filters_and_expire(): void
    {
        $admin = $this->user('all');
        $this->seedClaims();
        $this->actingAs($admin)->post($this->base.'?status=Submitted', ['verify_password' => '1', 'user_password' => 'test-password'])->assertRedirect($this->base.'?status=Submitted')->assertSessionHas('success');
        $this->get($this->base.'?status=Submitted')->assertInertia(fn (AssertableInertia $p) => $p->where('employees.0.total_amount', null)->where('metrics.amount', null)->where('metrics.average', null));
        $this->post($this->base.'?status=Submitted', ['amounts' => 'reveal', 'money_password' => 'wrong'])->assertSessionHas('danger');
        $this->post($this->base.'?status=Submitted', ['amounts' => 'reveal', 'money_password' => 'test-password'])->assertRedirect($this->base.'?status=Submitted')->assertSessionHas('success');
        $this->get($this->base.'?status=Submitted')->assertInertia(fn (AssertableInertia $p) => $p->where('employees.0.total_amount', 1250)->where('metrics.amount', 79450));
        $this->post($this->base.'?status=Submitted', ['amounts' => 'hide'])->assertRedirect($this->base.'?status=Submitted')->assertSessionHas('info');
        $this->get($this->base)->assertInertia(fn (AssertableInertia $p) => $p->where('employees.0.total_amount', null));
        $this->withSession(['step_up_until' => time() - 1])->get($this->base)->assertInertia(fn (AssertableInertia $p) => $p->where('locked', true)->missing('employees'));
    }

    public function test_review_posts_do_not_decide_claims_and_reset_only_clears_the_draft_selection(): void
    {
        $this->actingAs($this->user('all'))->unlocked();
        $this->seedClaims();
        $this->post($this->base, ['action' => 'approve', 'claim_id' => 'OWN-1'])->assertRedirect($this->base);
        $this->assertDatabaseHas('claims', ['claim_id' => 'OWN-1', 'status' => 'Submitted']);
        $this->withSession(['claims.created_claim_id' => 'OWN-1'])->get($this->base.'?reset=1')->assertRedirect('/hr3/claims/claims')->assertSessionMissing('claims.created_claim_id');
        $this->assertDatabaseCount('claims', 5);
    }
}
