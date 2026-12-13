<?php

namespace Tests\Feature\Shared\Navigation;

use App\Models\User;
use App\Shared\Navigation\PageAccess;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

/**
 * Pages decide access from permissions only (the old tests/php/permission-scopes.php): the user and settings menus,
 * the shared HR3 menus and the page rules. A role name opens nothing by itself.
 */
final class PermissionScopesTest extends TestCase
{
    private int $users = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Hr4Schema::access();
    }

    /** A user whose role holds $grants, in department $department (null: no department). */
    private function as(array $grants, ?string $department = 'd'): User
    {
        $id = 'u'.++$this->users;
        $user = Hr4Schema::user($id, $grants);
        DB::table('employees')->insert(['employee_id' => 'e'.$id, 'user_id' => $id, 'department_id' => $department]);

        return $user;
    }

    private function pages(): PageAccess
    {
        return app(PageAccess::class);
    }

    public function test_menu_scopes_follow_permissions(): void
    {
        $hr = $this->as(['leave.approve' => 'all', 'schedule.manage' => 'all']);
        $this->assertSame('own', $this->pages()->adminMenuScope($hr), 'company-wide HR without user.manage gets no user/settings menus');
        $this->assertSame('all', $this->pages()->hr3Scope($hr), 'company-wide leave and schedules = HR admin');

        $users = $this->as(['user.manage' => 'all']);
        $this->assertSame('all', $this->pages()->adminMenuScope($users), 'user.manage = user and settings admin');
        $this->assertSame('own', $this->pages()->hr3Scope($users), 'user.manage alone is not HR');

        $scheduler = $this->as(['schedule.manage' => 'department']);
        $this->assertSame('department', $this->pages()->adminMenuScope($scheduler));
        $this->assertSame('department', $this->pages()->hr3Scope($scheduler), 'department scheduler');

        $noDepartment = $this->as(['leave.approve' => 'department'], null);
        $this->assertSame('own', $this->pages()->hr3Scope($noDepartment), 'department scope without a department = own records');

        $viewer = $this->as(['leave.view' => 'all']);
        $this->assertSame('own', $this->pages()->hr3Scope($viewer), 'viewing never grants approve buttons');
        $this->assertSame('own', $this->pages()->hr3Scope($this->as([])), 'no permissions = own');
    }

    public function test_page_rules_follow_permissions(): void
    {
        $approver = $this->as(['leave.approve' => 'department']);
        $this->assertTrue($this->pages()->ruleAllows($approver, ['any' => [['user.manage', 'all'], ['leave.approve', 'department']]]), 'any-of rule: one is enough');
        $this->assertTrue($this->pages()->ruleAllows($approver, ['admin_menu' => true]), 'a department approver opens the admins-and-managers pages');
        $this->assertFalse($this->pages()->ruleAllows($approver, ['user.manage', 'all']), 'single rule');
        $this->assertTrue($this->pages()->allowed($approver, 'hr3/leave/leave-type.php'), 'pages follow their rules');
        $this->assertFalse($this->pages()->allowed($approver, 'shared/settings/system-health.php'));
        $this->assertTrue($this->pages()->allowed($approver, 'hr3/timesheet/dashboard.php'), 'a page without a rule is open to signed-in people');

        $hr3Admin = $this->as(['leave.approve' => 'all', 'schedule.manage' => 'all']);
        $this->assertFalse($this->pages()->ruleAllows($hr3Admin, ['admin_menu' => true]), 'HR3 Admin does not (as before)');
    }

    public function test_a_role_name_without_permissions_opens_nothing(): void
    {
        DB::table('roles')->insert(['role_id' => 'super', 'name' => 'Super Admin']);
        $user = $this->as([]);
        DB::table('user_roles')->insert(['role_id' => 'super', 'user_id' => $user->user_id]);

        $this->assertSame('own', $this->pages()->hr3Scope($user));
        $this->assertSame('own', $this->pages()->adminMenuScope($user));
        $this->assertFalse($this->pages()->atLeast($user, 'user.manage', 'own'));
    }
}
