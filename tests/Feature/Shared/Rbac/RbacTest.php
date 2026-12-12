<?php

namespace Tests\Feature\Shared\Rbac;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class RbacTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Hr4Schema::shared();
        DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', fn (...$p) => implode('', array_map(fn ($v) => (string) $v, $p)));
        Schema::table('users', fn (Blueprint $t) => $t->string('email')->nullable());
        Schema::table('roles', function (Blueprint $t) {
            $t->string('description')->nullable();
            $t->dateTime('created_at')->nullable();
            $t->unique('name');
        });
        Schema::table('permissions', function (Blueprint $t) {
            $t->string('module')->nullable();
            $t->string('description')->nullable();
        });
        Schema::table('user_roles', fn (Blueprint $t) => $t->string('assigned_by')->nullable());
        DB::table('roles')->insert([['role_id' => 'r-super', 'name' => 'Super Admin'], ['role_id' => 'r-admin', 'name' => 'Admin'], ['role_id' => 'r-emp', 'name' => 'Employee']]);
        $this->withSession(['step_up_until' => time() + 600]);
    }

    public function test_super_admin_creates_renames_and_deletes_custom_roles(): void
    {
        $this->actingAs(Hr4Schema::user('u-super', ['rbac.manage' => 'all']));
        DB::table('user_roles')->insert(['user_id' => 'u-super', 'role_id' => 'r-super']);
        $this->get('/shared/rbac/roles')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('shared/rbac/roles')
            ->where('canManage', true)->where('roles.0.name', 'Employee')->where('roles.1.name', 'Admin')->where('roles.2.name', 'Super Admin')->where('roles.2.users', 1)->where('roles.2.builtIn', true));

        $this->withSession(['step_up_until' => 0])->post('/shared/rbac/roles', ['action' => 'create', 'name' => 'Night Auditor'])->assertRedirectContains('/shared/user/step-up');
        $this->assertDatabaseMissing('roles', ['name' => 'Night Auditor']);
        $this->withSession(['step_up_until' => time() + 600]);
        $response = $this->post('/shared/rbac/roles', ['action' => 'create', 'name' => '  Night   Auditor ', 'description' => 'Overnight desk']);
        $id = DB::table('roles')->where('name', 'Night Auditor')->value('role_id');
        $response->assertRedirect('/shared/rbac/matrix?role='.$id)->assertSessionHas('success', 'Role "Night Auditor" created with no permissions. Choose what it can do below.');
        $this->post('/shared/rbac/roles', ['action' => 'create', 'name' => 'Night Auditor'])->assertSessionHas('danger', 'A role with that name already exists.');

        $this->post('/shared/rbac/roles', ['action' => 'rename', 'role_id' => $id, 'name' => 'Night Manager'])->assertSessionHas('success', 'Renamed "Night Auditor" to "Night Manager".');
        $this->post('/shared/rbac/roles', ['action' => 'rename', 'role_id' => 'r-admin', 'name' => 'Boss'])->assertSessionHas('danger', 'Built-in roles cannot be renamed.');
        $this->post('/shared/rbac/roles', ['action' => 'rename', 'role_id' => $id, 'name' => 'Admin'])->assertSessionHas('danger', 'A role with that name already exists.');
        $this->post('/shared/rbac/roles', ['action' => 'describe', 'role_id' => 'r-emp', 'description' => 'Everyone'])->assertSessionHas('success', 'Description saved.');
        $this->assertDatabaseHas('roles', ['role_id' => 'r-emp', 'description' => 'Everyone']);

        DB::table('user_roles')->insert(['user_id' => 'u-super', 'role_id' => $id]);
        $this->post('/shared/rbac/roles', ['action' => 'delete', 'role_id' => $id])->assertSessionHas('danger', '"Night Manager" still has 1 user(s). Remove it from them in User roles first.');
        DB::table('user_roles')->where('role_id', $id)->delete();
        $this->post('/shared/rbac/roles', ['action' => 'delete', 'role_id' => $id])->assertSessionHas('info', 'Role "Night Manager" deleted.');
        $this->post('/shared/rbac/roles', ['action' => 'delete', 'role_id' => 'r-emp'])->assertSessionHas('danger', 'Built-in roles cannot be deleted.');
        $this->assertSame(4, DB::table('user_audit_logs')->whereIn('action', ['rbac.role.create', 'rbac.role.rename', 'rbac.role.describe', 'rbac.role.delete'])->count());

        $this->get('/shared/user/role-type.php')->assertStatus(308)->assertRedirect('/shared/rbac/roles');
    }

    public function test_role_assigners_view_but_cannot_manage_roles(): void
    {
        $this->actingAs(Hr4Schema::user('u-hr', ['role.assign' => 'all']));
        $this->get('/shared/rbac/roles')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('canManage', false));
        $this->post('/shared/rbac/roles', ['action' => 'create', 'name' => 'X'])->assertForbidden();
        $this->post('/shared/rbac/matrix', ['role_id' => 'r-emp'])->assertForbidden();
        $this->get('/shared/rbac/matrix?role=r-emp')->assertInertia(fn (AssertableInertia $page) => $page->where('editRole', ''));
        $this->actingAs(Hr4Schema::user('u-nobody'));
        $this->get('/shared/rbac/roles')->assertForbidden();
    }

    public function test_the_matrix_saves_scopes_but_never_rbac_manage_or_super_admin(): void
    {
        $this->actingAs(Hr4Schema::user('u-super', ['rbac.manage' => 'all']));
        DB::table('permissions')->insert([
            ['permission_id' => 'p-leave', 'name' => 'leave.approve', 'module' => 'HR3', 'description' => 'Approve leave'],
            ['permission_id' => 'p-pay', 'name' => 'payroll.view', 'module' => 'HR4', 'description' => null],
            ['permission_id' => 'p-old', 'name' => 'oldstyle', 'module' => 'HR1', 'description' => null],
        ]);
        DB::table('permissions')->where('permission_id', 'rbac.manage')->update(['module' => 'SYS']);
        DB::table('role_permissions')->insert(['role_id' => 'r-emp', 'permission_id' => 'p-pay', 'scope' => 'own']);

        $this->get('/shared/rbac/matrix')->assertInertia(fn (AssertableInertia $page) => $page->component('shared/rbac/matrix')
            ->where('roles.0.name', 'u-super')->where('roles.1.name', 'Employee')->where('roles.2.name', 'Admin')->where('roles.3.name', 'Super Admin')
            ->has('permissions', 3)->where('permissions.0.name', 'leave.approve')->where('permissions.2.name', 'rbac.manage')
            ->where('grants.r-emp.p-pay', 'own'));
        $this->post('/shared/rbac/matrix', ['role_id' => 'r-super', 'scope' => []])->assertSessionHas('danger', 'Super Admin always has every permission.');
        $this->post('/shared/rbac/matrix', ['role_id' => 'r-emp', 'scope' => ['p-leave' => 'department', 'p-pay' => '', 'rbac.manage' => 'all']])
            ->assertRedirect('/shared/rbac/matrix?role=r-emp')->assertSessionHas('success', "Saved 2 change(s) for Employee. They apply on the users' next click.");
        $this->assertDatabaseHas('role_permissions', ['role_id' => 'r-emp', 'permission_id' => 'p-leave', 'scope' => 'department']);
        $this->assertDatabaseMissing('role_permissions', ['role_id' => 'r-emp', 'permission_id' => 'p-pay']);
        $this->assertDatabaseMissing('role_permissions', ['role_id' => 'r-emp', 'permission_id' => 'rbac.manage']);
        $this->post('/shared/rbac/matrix', ['role_id' => 'r-emp', 'scope' => ['p-leave' => 'department']])->assertSessionHas('success', "Saved 0 change(s) for Employee. They apply on the users' next click.");
    }

    public function test_user_roles_follow_the_protection_rules(): void
    {
        $this->actingAs(Hr4Schema::user('u-hr', ['role.assign' => 'all']));
        Hr4Schema::user('u-cook');
        DB::table('employees')->insert(['employee_id' => 'e1', 'user_id' => 'u-cook', 'first_name' => 'Cy', 'last_name' => 'Cook', 'status' => 1]);
        $this->get('/shared/rbac/assignments?q=Cy')->assertInertia(fn (AssertableInertia $page) => $page->component('shared/rbac/assignments')
            ->has('users', 1)->where('users.0.username', 'u-cook')->where('users.0.role_ids', ['u-cook'])->where('canManage', false));

        $this->withSession(['step_up_until' => 0])->post('/shared/rbac/assignments', ['action' => 'add', 'user_id' => 'u-cook', 'role_id' => 'r-emp'])
            ->assertRedirectContains('/shared/user/step-up');
        $this->withSession(['step_up_until' => time() + 600]);
        $this->post('/shared/rbac/assignments?q=Cy', ['action' => 'add', 'user_id' => 'u-cook', 'role_id' => 'r-emp'])
            ->assertRedirect('/shared/rbac/assignments?q=Cy')->assertSessionHas('success', 'Added Employee to u-cook. It applies on their next click.');
        $this->assertDatabaseHas('user_roles', ['user_id' => 'u-cook', 'role_id' => 'r-emp', 'assigned_by' => 'u-hr']);
        $this->post('/shared/rbac/assignments', ['action' => 'add', 'user_id' => 'u-cook', 'role_id' => 'r-admin'])->assertSessionHas('danger', 'Only a Super Admin can grant or remove Admin.');
        $this->post('/shared/rbac/assignments', ['action' => 'add', 'user_id' => 'u-hr', 'role_id' => 'r-emp'])->assertSessionHas('danger', 'You cannot change your own roles. Ask another administrator.');
        $this->post('/shared/rbac/assignments', ['action' => 'remove', 'user_id' => 'u-cook', 'role_id' => 'r-emp'])->assertSessionHas('success', 'Removed Employee from u-cook. It applies on their next click.');
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'rbac.role.add']);

        $this->actingAs(Hr4Schema::user('u-super', ['rbac.manage' => 'all']));
        DB::table('user_roles')->insert(['user_id' => 'u-super', 'role_id' => 'r-super']);
        $this->actingAs(User::findOrFail('u-hr'));
        $this->post('/shared/rbac/assignments', ['action' => 'remove', 'user_id' => 'u-super', 'role_id' => 'r-super'])->assertSessionHas('danger', 'Only a Super Admin can grant or remove Super Admin.');
        $this->actingAs(Hr4Schema::user('u-super2', ['rbac.manage' => 'all']));
        $this->post('/shared/rbac/assignments', ['action' => 'remove', 'user_id' => 'u-super', 'role_id' => 'r-super'])->assertSessionHas('danger', 'At least one Super Admin must remain.');
    }
}
