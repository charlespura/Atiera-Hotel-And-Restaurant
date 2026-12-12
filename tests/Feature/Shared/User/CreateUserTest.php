<?php

namespace Tests\Feature\Shared\User;

use App\Shared\User\AccountCreationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class CreateUserTest extends TestCase
{
    private string $base = '/shared/user/create-user';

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
            $t->string('personal_email')->nullable();
            $t->string('phone')->nullable();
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
        DB::table('departments')->insert([['department_id' => 'd1', 'name' => 'Food and Beverage', 'code' => 'FNB'], ['department_id' => 'd2', 'name' => 'Front Office', 'code' => 'FRO']]);
        DB::table('positions')->insert([['position_id' => 'p1', 'title' => 'Line Cook', 'department_id' => 'd1'], ['position_id' => 'p2', 'title' => 'Front Desk Agent', 'department_id' => 'd2']]);
        DB::table('roles')->insert([
            ['role_id' => 'r-emp', 'name' => 'Employee', 'description' => 'Own profile'],
            ['role_id' => 'r-kit', 'name' => 'Kitchen Staff', 'description' => null],
            ['role_id' => 'r-fd', 'name' => 'Front Desk Officer', 'description' => null],
            ['role_id' => 'r-adm', 'name' => 'Admin', 'description' => null],
        ]);
        DB::table('employees')->insert([
            ['employee_id' => 'e1', 'user_id' => null, 'employee_code' => 'E1', 'first_name' => 'Lia', 'last_name' => 'Tan', 'department_id' => 'd1', 'position_id' => 'p1', 'status' => '1', 'personal_email' => 'lia@example.test'],
            ['employee_id' => 'e2', 'user_id' => null, 'employee_code' => 'E2', 'first_name' => 'Ben', 'last_name' => 'Uy', 'department_id' => 'd2', 'position_id' => 'p2', 'status' => '1', 'personal_email' => null],
            ['employee_id' => 'e3', 'user_id' => null, 'employee_code' => 'E3', 'first_name' => 'Old', 'last_name' => 'Hand', 'department_id' => 'd1', 'position_id' => 'p1', 'status' => '4', 'personal_email' => null],
        ]);
    }

    public function test_suggested_roles_follow_the_legacy_rules(): void
    {
        $this->assertSame(['Kitchen Staff', 'Restaurant Server', 'Restaurant Supervisor', 'Banquet Coordinator', 'Employee'], AccountCreationService::suggestedRoles('FNB', 'Line Cook'));
        $this->assertSame(['Housekeeping Supervisor', 'Manager', 'Front Desk Officer', 'Room Attendant', 'Employee'], AccountCreationService::suggestedRoles('HSK', 'Housekeeping Supervisor'));
        $this->assertSame(['Employee'], AccountCreationService::suggestedRoles('', 'Clerk'));
        $this->assertSame('LOG2', AccountCreationService::departmentArea(' logi1 '));
    }

    public function test_one_person_with_an_invite_and_the_rules(): void
    {
        $this->actingAs(Hr4Schema::user('u-hr', ['user.invite' => 'all']));
        $this->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('shared/user/create-user')
            ->where('mode', 'single')->where('scope', 'all')->has('people', 2)->where('stepUpFresh', false)
            ->where('people.0.name', 'Lia Tan')->where('people.0.username', 'lia.tan')->where('people.0.suggested', ['r-kit', 'r-emp'])
            ->where('people.1.dept', 'FRO')->where('people.1.suggested', ['r-fd', 'r-emp'])
            ->where('departments', ['FNB' => 'FNB · Food and Beverage', 'FRO' => 'FRO · Front Office'])
            ->where('employeeRoleId', 'r-emp')->where('roles.0.name', 'Admin')->where('roles.0.blocked', 'Only a Super Admin can give this role.'));

        $form = ['action' => 'create', 'employee_id' => 'e1', 'username' => 'lia.tan', 'email' => 'lia@example.test', 'role_ids' => ['r-kit', 'r-emp'], 'method' => 'invite'];
        $this->withSession(['step_up_until' => 0])->post($this->base, $form)->assertRedirectContains('/shared/user/step-up');
        $this->withSession(['step_up_until' => time() + 600]);
        $this->post($this->base, ['role_ids' => ['r-adm']] + $form)->assertRedirect($this->base)->assertSessionHasErrors(['form' => 'Admin: Only a Super Admin can give this role.']);
        $this->post($this->base, ['username' => 'L!'] + $form)->assertSessionHasErrors(['form' => 'Username: 3 to 32 letters, numbers, dots, dashes or underscores.']);
        $this->post($this->base, ['role_ids' => []] + $form)->assertSessionHasErrors(['form' => 'Choose at least one role.']);
        $this->post($this->base, ['employee_id' => 'e3'] + $form)->assertSessionHasErrors(['form' => 'Old Hand is no longer employed.']);

        $this->post($this->base, $form)->assertRedirect($this->base)
            ->assertSessionHas('account_results.results.0.username', 'lia.tan')->assertSessionHas('account_results.results.0.method', 'invite')
            ->assertSessionHas('account_results.results.0.emailed', true)->assertSessionHas('account_results.failures', []);
        $userId = (string) DB::table('employees')->where('employee_id', 'e1')->value('user_id');
        $this->assertDatabaseHas('users', ['user_id' => $userId, 'username' => 'lia.tan', 'created_by' => 'u-hr']);
        $this->assertSame(2, DB::table('user_roles')->where('user_id', $userId)->count());
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'user.create', 'target_user_id' => $userId]);
        $this->get($this->base)->assertInertia(fn (AssertableInertia $page) => $page->has('people', 1)->where('shown.results.0.name', 'Lia Tan'));
        $this->get($this->base)->assertInertia(fn (AssertableInertia $page) => $page->where('shown', null));
        $this->get($this->base.'.php?mode=bulk')->assertStatus(308)->assertRedirect($this->base.'?mode=bulk');
    }

    public function test_several_people_get_the_same_roles(): void
    {
        $this->actingAs(Hr4Schema::user('u-hr', ['user.manage' => 'all']));
        $this->withSession(['step_up_until' => time() + 600]);
        $this->post($this->base, ['action' => 'bulk', 'employee_ids' => [], 'role_ids' => ['r-emp']])
            ->assertRedirect($this->base.'?mode=bulk')->assertSessionHasErrors(['form' => 'Tick at least one employee.']);
        $this->post($this->base, ['action' => 'bulk', 'employee_ids' => array_map(fn ($i) => "x$i", range(1, 51)), 'role_ids' => ['r-emp']])
            ->assertSessionHasErrors(['form' => 'Create at most 50 accounts at a time.']);
        $this->post($this->base, ['action' => 'bulk', 'employee_ids' => ['e1', 'e2', 'e3', 'gone'], 'role_ids' => ['r-emp'], 'method' => 'invite'])
            ->assertRedirect($this->base.'?mode=bulk')
            ->assertSessionHas('account_results.results.0.method', 'invite')
            ->assertSessionHas('account_results.results.1.username', 'ben.uy')->assertSessionHas('account_results.results.1.method', 'otp')
            ->assertSessionHas('account_results.failures', ['Old Hand: Old Hand is no longer employed.']);
        $this->assertSame(2, DB::table('users')->whereIn('username', ['lia.tan', 'ben.uy'])->count());
    }

    public function test_a_department_creator_sees_only_their_department(): void
    {
        DB::table('employees')->insert(['employee_id' => 'e-mgr', 'user_id' => 'u-mgr', 'first_name' => 'May', 'last_name' => 'Go', 'department_id' => 'd2', 'status' => '1']);
        $this->actingAs(Hr4Schema::user('u-mgr', ['user.invite' => 'department']));
        $this->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('scope', 'department')->has('people', 1)->where('people.0.id', 'e2'));
        $this->withSession(['step_up_until' => time() + 600]);
        $this->post($this->base, ['action' => 'create', 'employee_id' => 'e1', 'username' => 'lia.tan', 'email' => '', 'role_ids' => ['r-emp']])
            ->assertSessionHasErrors(['form' => 'You can only create accounts for your own department.']);
        $this->actingAs(Hr4Schema::user('u-staff'));
        $this->get($this->base)->assertForbidden();
        $this->post($this->base, ['action' => 'create'])->assertForbidden();
    }
}
