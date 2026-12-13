<?php

namespace Tests\Database;

use App\Models\User;
use App\Shared\Navigation\PageAccess;
use App\Support\Access;
use App\Support\Db;
use Illuminate\Support\Facades\DB as LaravelDb;
use Tests\TestCase;

/**
 * The seeded roles reach exactly what the old per-module role word gave them (the database half of the old
 * tests/php/permission-scopes.php), and the permissions that replaced role-name checks are held by the right roles.
 * Runs in a transaction that is rolled back.
 */
final class SeededRoleScopesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ATIERA_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Enable ATIERA_MARIADB_TEST for a seeded disposable MariaDB database.');
        }
        config(['database.connections.mysql.database' => 'atiera_db_test']);
        LaravelDb::setDefaultConnection('mysql');
        LaravelDb::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => LaravelDb::rollBack());
    }

    /** A throwaway account that holds only $role, in a department. */
    private function holder(string $role): User
    {
        $id = 'scope-'.substr(md5($role), 0, 12);
        Db::exec('INSERT INTO users (user_id, username, password_hash) VALUES (?, ?, ?)', [$id, $id, 'x']);
        Db::exec('INSERT INTO user_roles (user_id, role_id) SELECT ?, role_id FROM roles WHERE name = ?', [$id, $role]);
        Db::exec('INSERT INTO employees (employee_id, employee_code, first_name, last_name, user_id, department_id) VALUES (?, ?, ?, ?, ?, ?)',
            [$id, $id, 'Scope', 'Test', $id, Db::val('SELECT department_id FROM departments ORDER BY department_id LIMIT 1')]);

        return User::findOrFail($id);
    }

    public function test_seeded_roles_keep_their_old_page_areas(): void
    {
        $access = app(Access::class);
        $pages = app(PageAccess::class);
        // hr_view_scope(): department scope without a department sees only their own; no permission = own.
        $view = static fn (User $user, string $permission): string => $access->scope($user, $permission) ?? 'own';
        $areas = [
            'leave' => fn (User $u) => $view($u, 'leave.approve'), 'shift' => fn (User $u) => $view($u, 'schedule.manage'),
            'claims' => fn (User $u) => $view($u, 'claims.approve'), 'timesheet' => fn (User $u) => $view($u, 'timesheet.approve'),
            'attendance' => fn (User $u) => $view($u, 'attendance.view'), 'employee' => fn (User $u) => $view($u, 'employee.view'),
            'user' => fn (User $u) => $pages->adminMenuScope($u), 'settings' => fn (User $u) => $pages->adminMenuScope($u),
            'hr3' => fn (User $u) => $pages->hr3Scope($u),
        ];
        $word = ['Admin' => 'all', 'Manager' => 'department', 'Employee' => 'own'];
        $every = static fn (string $w) => array_fill_keys(array_keys($areas), $w);
        $expected = [
            'Admin' => $every('Admin'), 'Manager' => $every('Manager'), 'Employee' => $every('Employee'), 'Super Admin' => $every('Admin'),
            'HR3 Admin' => ['leave' => 'Admin', 'shift' => 'Admin', 'claims' => 'Employee', 'timesheet' => 'Admin', 'attendance' => 'Admin',
                'employee' => 'Admin', 'user' => 'Employee', 'settings' => 'Employee', 'hr3' => 'Admin'],
            'Finance' => array_merge($every('Employee'), ['claims' => 'Admin']),
            'Payroll Officer' => array_merge($every('Employee'), ['attendance' => 'Admin', 'employee' => 'Admin']),
            'Recruiter' => $every('Employee'),
        ];
        $wrong = [];
        foreach ($expected as $role => $modules) {
            $user = $this->holder($role);
            foreach ($modules as $area => $old) {
                $now = $areas[$area]($user);
                if ($now !== $word[$old]) {
                    $wrong[] = "$role in $area should be {$word[$old]} (was $old), got $now";
                }
            }
        }
        $this->assertSame([], $wrong);
    }

    public function test_the_permissions_that_replaced_role_names_are_held_by_the_right_roles(): void
    {
        // Admin and Super Admin hold every permission already in the schema dump on a fresh install, so they are left
        // out of the lists and only required where the old check named them.
        $holders = static fn (string $permission): array => array_values(array_diff(array_column(Db::all('SELECT r.name FROM role_permissions rp
            JOIN roles r ON r.role_id = rp.role_id JOIN permissions p ON p.permission_id = rp.permission_id WHERE p.name = ? ORDER BY r.name',
            [$permission]), 'name'), ['Admin', 'Super Admin']));
        $superAdmin = array_column(Db::all("SELECT p.name FROM role_permissions rp JOIN roles r ON r.role_id = rp.role_id
            JOIN permissions p ON p.permission_id = rp.permission_id WHERE r.name = 'Super Admin'"), 'name');
        $admin = array_column(Db::all("SELECT p.name FROM role_permissions rp JOIN roles r ON r.role_id = rp.role_id
            JOIN permissions p ON p.permission_id = rp.permission_id WHERE r.name = 'Admin'"), 'name');

        $this->assertSame(['Accountant', 'Finance', 'Finance Manager', 'HR3 Admin', 'Payroll Officer'], $holders('security.2fa.required'), '2FA roles');
        $this->assertSame([], $holders('system.settings.manage'), 'session timeout');
        $this->assertSame([], $holders('report.password.manage'), 'PDF password');
        $this->assertSame(['HR3 Admin'], $holders('separation.clearance.hr3'));
        $this->assertSame(['Payroll Officer'], $holders('separation.clearance.payroll'));
        $this->assertSame(['Finance'], $holders('separation.clearance.finance'));
        foreach (['security.2fa.required', 'system.settings.manage', 'report.password.manage', 'audit.view'] as $permission) {
            $this->assertContains($permission, $superAdmin);
        }
        foreach (['security.2fa.required', 'report.password.manage', 'audit.view'] as $permission) {
            $this->assertContains($permission, $admin);
        }
    }
}
