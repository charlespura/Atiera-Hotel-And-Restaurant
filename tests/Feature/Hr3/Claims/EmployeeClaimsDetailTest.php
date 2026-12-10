<?php

namespace Tests\Feature\Hr3\Claims;

use Illuminate\Support\Str;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class EmployeeClaimsDetailTest extends TestCase
{
    private string $base = '/hr3/claims/employee-claims-detail';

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
        Schema::table('employees', function (Blueprint $table) {
            $table->decimal('salary_amount')->nullable();
            $table->string('personal_email')->nullable();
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

    private function histories(): void
    {
        DB::table('positions')->insert(['position_id' => 'position', 'title' => 'Front desk']);
        DB::table('employees')->where('employee_id', 'employee-own')->update(['first_name' => 'Test', 'last_name' => 'Owner', 'position_id' => 'position', 'salary_amount' => 76543, 'personal_email' => 'private@example.test']);
        DB::table('employees')->insert(['employee_id' => 'foreign', 'department_id' => 'other', 'first_name' => 'Other', 'last_name' => 'Person', 'status' => 0]);
        foreach (['Initiated', 'Submitted', 'Endorsed', 'Approved', 'Paid', 'Rejected', 'Cancelled'] as $index => $status) {
            $number = $index + 1;
            DB::table('claims')->insert(['claim_id' => 'claim-'.$number, 'reference_id' => 'REF-'.$number, 'employee_id' => 'employee-own',
                'event_type_id' => $number === 1 ? null : 'event', 'currency_code' => $number === 3 ? 'USD' : 'PHP', 'remarks' => 'Claim '.$number,
                'created_at' => date('Y-m-d H:i:s', strtotime('-'.$number.' days')), 'total_amount' => 100 * $number, 'status' => $status]);
        }
        DB::table('claims')->insert(['claim_id' => 'foreign-claim', 'reference_id' => 'FOREIGN', 'employee_id' => 'foreign', 'created_at' => date('Y-m-d H:i:s'), 'status' => 'Approved', 'total_amount' => 15000]);
    }

    private function url(string $id = 'employee-own'): string
    {
        return $this->base.'?employee_id='.urlencode($id);
    }

    private function unlocked(): static
    {
        return $this->withSession(['step_up_until' => time() + 300]);
    }

    public function test_authentication_scope_and_employee_id_are_checked_before_password_forms(): void
    {
        $this->get($this->url())->assertRedirect('/index.php');
        $none = $this->user('none');
        $owner = $this->user('own');
        $manager = $this->user('department');
        $admin = $this->user('all');
        $this->histories();
        $this->actingAs($none)->get($this->url())->assertForbidden();
        $this->actingAs($owner)->get($this->url())->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('hr3/claims/employee-claims-detail')->where('locked', true)->missing('employee')->missing('claims')->missing('counts')->missing('total_amount'));
        $this->get($this->url('foreign'))->assertForbidden();
        $this->post($this->url('foreign'), ['verify_password' => '1', 'user_password' => 'test-password', 'employee_id' => 'employee-own'])->assertForbidden();
        $this->assertDatabaseCount('security_stepup_attempts', 0);
        $this->actingAs($manager)->unlocked()->get($this->url())->assertOk();
        $this->get($this->url('foreign'))->assertForbidden();
        $this->actingAs($admin)->get($this->url('foreign'))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->has('claims', 1)->where('employee.employee_id', 'foreign'));
    }

    public function test_complete_history_counts_dates_and_totals_preserve_legacy_fields_without_employee_secrets(): void
    {
        $owner = $this->user('own');
        $this->histories();
        $this->actingAs($owner)->unlocked()->withSession(['claims.amounts_revealed' => true])->get($this->url())->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->has('claims', 7)->where('claims.0.claim_id', 'claim-1')->where('claims.0.event_name', null)
            ->where('claims.0.submitted_date', date('Y-m-d', strtotime('-1 day')))->where('claims.2.currency_code', 'USD')
            ->where('counts', array_fill_keys(['Initiated', 'Submitted', 'Endorsed', 'Approved', 'Paid', 'Rejected', 'Cancelled'], 1))
            ->where('total_amount', 2800)->where('employee.department_name', 'Sales')->where('employee.position_title', 'Front desk')
            ->missing('employee.salary_amount')->missing('employee.personal_email')->missing('employee.user_id'));
        $this->get('/hr3/claims/claims?claim_id=claim-1')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('hr3/claims/claims')->where('claim.claim_id', 'claim-1'));
    }

    public function test_approval_scope_does_not_override_the_employee_view_scope(): void
    {
        $owner = $this->user('own');
        $this->histories();
        DB::table('role_permissions')->where('role_id', 'own')->where('permission_id', 'approve')->update(['scope' => 'all']);
        $this->actingAs($owner)->unlocked()->get($this->url('foreign'))->assertForbidden();
        $this->get($this->url())->assertOk();
    }

    public function test_missing_employees_redirect_and_empty_history_is_supported(): void
    {
        $this->actingAs($this->user('own'))->unlocked();
        $this->get($this->base)->assertRedirect('/hr3/claims/claims');
        $this->get($this->url('missing'))->assertRedirect('/hr3/claims/claims');
        $this->get($this->base.'?employee_id[]=bad')->assertRedirect('/hr3/claims/claims');
        $this->get($this->base.'?employee_id=%20%20')->assertRedirect('/hr3/claims/claims');
        $this->get($this->url())->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->has('claims', 0)->where('counts', [])->where('total_amount', null));
        $this->withSession(['claims.amounts_revealed' => true])->get($this->url())->assertInertia(fn (AssertableInertia $p) => $p->where('total_amount', 0));
    }

    public function test_password_and_amount_controls_keep_the_selected_employee_and_expire(): void
    {
        $owner = $this->user('own');
        $this->histories();
        $this->actingAs($owner);
        $this->post($this->url(), ['amounts' => 'reveal', 'money_password' => 'test-password'])->assertRedirect($this->url())->assertSessionHas('danger');
        $this->post($this->url(), ['verify_password' => '1', 'user_password' => 'wrong'])->assertSessionHas('danger');
        $this->post($this->url(), ['verify_password' => '1', 'user_password' => 'test-password'])->assertRedirect($this->url())->assertSessionHas('success');
        $this->get($this->url())->assertInertia(fn (AssertableInertia $p) => $p->where('claims.0.total_amount', null)->where('total_amount', null));
        $this->post($this->url(), ['amounts' => 'reveal', 'money_password' => 'wrong'])->assertSessionHas('danger');
        $this->post($this->url(), ['amounts' => 'reveal', 'money_password' => 'test-password', 'employee_id' => 'foreign'])->assertRedirect($this->url())->assertSessionHas('success');
        $this->get($this->url())->assertInertia(fn (AssertableInertia $p) => $p->where('employee.employee_id', 'employee-own')->where('claims.0.total_amount', 100)->where('total_amount', 2800));
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'claims.amounts.reveal']);
        $this->post($this->url(), ['amounts' => 'hide'])->assertRedirect($this->url())->assertSessionHas('info');
        $this->get($this->url())->assertInertia(fn (AssertableInertia $p) => $p->where('claims.0.total_amount', null)->where('total_amount', null));
        $this->withSession(['step_up_until' => time() - 1])->get($this->url())->assertInertia(fn (AssertableInertia $p) => $p->where('locked', true)->missing('claims'));
    }

    public function test_the_detail_page_is_read_only_and_old_links_keep_queries(): void
    {
        $owner = $this->user('own');
        $this->histories();
        $this->actingAs($owner)->unlocked();
        $this->post($this->url(), ['action' => 'approve', 'claim_id' => 'claim-2'])->assertRedirect($this->url());
        $this->assertDatabaseHas('claims', ['claim_id' => 'claim-2', 'status' => 'Submitted']);
        $this->assertDatabaseCount('claims', 8);
        $this->get($this->base.'.php?employee_id=employee-own&from=notification')->assertStatus(308)->assertRedirect($this->base.'?employee_id=employee-own&from=notification');
        $this->head($this->base.'.php?employee_id=employee-own')->assertStatus(308)->assertRedirect($this->url());
    }
}
