<?php

namespace App\Shared\Rbac;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB as Query;
use Illuminate\Support\Str;

/**
 * Roles and permissions (legacy app/Shared/Rbac/RbacService.php): creating, renaming, describing and deleting roles,
 * the permission matrix (each role's scope per permission: own, department or all), and which users hold which
 * roles. Super Admin always has every permission; rbac.manage stays with Super Admin; nobody changes their own
 * roles; at least one Super Admin remains.
 */
final class RbacService
{
    public const BUILT_IN = ['Super Admin', 'Admin', 'Manager', 'Employee', 'Recruiter', 'Interviewer', 'Training Officer', 'HR3 Admin', 'Payroll Officer', 'Finance'];

    /** Roles only a Super Admin (rbac.manage) may grant or remove. */
    public const PROTECTED = ['Admin', 'Super Admin'];

    public const SCOPES = ['own', 'department', 'all'];

    private const MATRIX_ORDER = ['Employee', 'Manager', 'Interviewer', 'Recruiter', 'Training Officer', 'HR3 Admin', 'Payroll Officer', 'Finance', 'Administrative Officer', 'Admin', 'Super Admin'];

    private const MODULE_ORDER = ['HR1', 'HR2', 'HR3', 'HR4', 'ADM', 'CORE1', 'CORE2', 'LOG1', 'LOG2', 'FIN', 'SYS'];

    public function __construct(private AuditTrail $audit) {}

    /**
     * Creates a role with no permissions; returns [role id, name].
     *
     * @return array{string, string}
     */
    public function createRole(string $name, string $description): array
    {
        $name = $this->cleanName($name);
        $id = (string) Str::uuid();
        try {
            Query::table('roles')->insert(['role_id' => $id, 'name' => $name, 'description' => $description ?: null, 'created_at' => now()->format('Y-m-d H:i:s')]);
        } catch (UniqueConstraintViolationException) {
            throw new RuleViolation(__('A role with that name already exists.'));
        }
        $this->audit->log('rbac.role.create', ['name' => $name]);

        return [$id, $name];
    }

    /**
     * Renames a custom role (built-in names are checked by the code, so they stay). Returns [old name, new name].
     *
     * @return array{mixed, string}
     */
    public function renameRole(string $roleId, string $name): array
    {
        $role = Db::one('SELECT name FROM roles WHERE role_id = ?', [$roleId]) ?? throw new RuleViolation(__('Role not found.'));
        if (in_array($role['name'], self::BUILT_IN, true)) {
            throw new RuleViolation(__('Built-in roles cannot be renamed.'));
        }
        $name = $this->cleanName($name);
        if (in_array($name, self::BUILT_IN, true)) {
            throw new RuleViolation(__('A role with that name already exists.'));
        }
        try {
            Db::exec('UPDATE roles SET name = ? WHERE role_id = ?', [$name, $roleId]);
        } catch (UniqueConstraintViolationException) {
            throw new RuleViolation(__('A role with that name already exists.'));
        }
        $this->audit->log('rbac.role.rename', ['from' => $role['name'], 'to' => $name]);

        return [$role['name'], $name];
    }

    public function describeRole(string $roleId, string $description): void
    {
        $role = Db::one('SELECT name FROM roles WHERE role_id = ?', [$roleId]) ?? throw new RuleViolation(__('Role not found.'));
        Db::exec('UPDATE roles SET description = ? WHERE role_id = ?', [mb_substr($description, 0, 255) ?: null, $roleId]);
        $this->audit->log('rbac.role.describe', ['name' => $role['name']]);
    }

    /** Deletes a role nobody holds (never a built-in one); returns its name. */
    public function deleteRole(string $roleId): string
    {
        $role = Db::one('SELECT * FROM roles WHERE role_id = ?', [$roleId]);
        if (! $role || in_array($role['name'], self::BUILT_IN, true)) {
            throw new RuleViolation(__('Built-in roles cannot be deleted.'));
        }
        $holders = (int) Db::val('SELECT COUNT(*) FROM user_roles WHERE role_id = ?', [$roleId]);
        if ($holders > 0) {
            throw new RuleViolation(__('":value1" still has :value2 user(s). Remove it from them in User roles first.', ['value1' => $role['name'], 'value2' => $holders]));
        }
        Query::transaction(function () use ($roleId): void {
            Db::exec('DELETE FROM role_permissions WHERE role_id = ?', [$roleId]);
            Db::exec('DELETE FROM roles WHERE role_id = ?', [$roleId]);
        });
        $this->audit->log('rbac.role.delete', ['name' => $role['name']]);

        return $role['name'];
    }

    /**
     * Roles with their number of users and permissions: Employee, Manager, Admin, Super Admin, then the rest (as legacy).
     *
     * @return list<array<string, mixed>>
     */
    public function rolesWithCounts(): array
    {
        return Db::all('SELECT r.role_id, r.name, r.description,
                               (SELECT COUNT(*) FROM user_roles ur WHERE ur.role_id = r.role_id) AS users,
                               (SELECT COUNT(*) FROM role_permissions rp JOIN permissions p ON p.permission_id = rp.permission_id
                                 WHERE rp.role_id = r.role_id AND p.name LIKE \'%.%\') AS perms
                          FROM roles r
                         ORDER BY '.$this->orderBy('r.name', ['Super Admin', 'Admin', 'Manager', 'Employee']).' DESC, r.name');
    }

    /**
     * Roles in the matrix's column order (least to most access).
     *
     * @return list<array<string, mixed>>
     */
    public function matrixRoles(): array
    {
        return Db::all('SELECT role_id, name FROM roles ORDER BY '.$this->orderBy('name', self::MATRIX_ORDER).', name');
    }

    /**
     * Permissions by module.
     *
     * @return list<array<string, mixed>>
     */
    public function permissions(): array
    {
        return Db::all("SELECT permission_id, name, module, description FROM permissions WHERE name LIKE '%.%' ORDER BY ".$this->orderBy('module', self::MODULE_ORDER).', name');
    }

    /**
     * role id => permission id => scope.
     *
     * @return array<array-key, array<mixed>>
     */
    public function grants(): array
    {
        $grants = [];
        foreach (Db::all('SELECT role_id, permission_id, scope FROM role_permissions') as $row) {
            $grants[$row['role_id']][$row['permission_id']] = $row['scope'];
        }

        return $grants;
    }

    /**
     * The role whose permissions may be changed (any but Super Admin).
     *
     * @return array<string, mixed>
     */
    public function editableRole(string $roleId): array
    {
        $role = $roleId === '' ? null : Db::one('SELECT role_id, name FROM roles WHERE role_id = ?', [$roleId]);
        if (! $role || $role['name'] === 'Super Admin') {
            throw new RuleViolation(($role ? __('Super Admin always has every permission.') : __('Choose a role.')));
        }

        return $role;
    }

    /**
     * Sets the role's scope per permission ($scopes keyed by permission id; anything else removes it); returns the number of changes.
     *
     * @param array<string, mixed> $role
     * @param array<mixed> $scopes
     */
    public function savePermissions(array $role, array $scopes): int
    {
        $roleId = $role['role_id'];
        $current = $this->grants()[$roleId] ?? [];
        $changes = 0;
        Query::transaction(function () use ($roleId, $scopes, $current, &$changes): void {
            foreach ($this->permissions() as $perm) {
                $id = $perm['permission_id'];
                $scope = is_string($s = $scopes[$id] ?? '') ? $s : '';
                if ($perm['name'] === 'rbac.manage') {
                    $scope = ''; // managing roles stays with Super Admin only
                }
                $before = $current[$id] ?? null;
                if (in_array($scope, self::SCOPES, true)) {
                    if ($before !== $scope) {
                        Query::table('role_permissions')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $id], ['scope' => $scope]);
                        $changes++;
                    }
                } elseif ($before !== null) {
                    Db::exec('DELETE FROM role_permissions WHERE role_id = ? AND permission_id = ?', [$roleId, $id]);
                    $changes++;
                }
            }
        });
        $this->audit->log('rbac.matrix.update', ['role' => $role['name'], 'changes' => $changes]);

        return $changes;
    }

    /**
     * Adds a role to a user or removes it ($action 'add' or 'remove'); $canManage is rbac.manage (needed for Admin
     * and Super Admin). Returns [role name, username].
     *
     * @return array{mixed, mixed}
     */
    public function assign(string $userId, string $roleId, string $action, string $myUserId, bool $canManage): array
    {
        $roleName = $roleId === '' ? null : Db::val('SELECT name FROM roles WHERE role_id = ?', [$roleId]);
        $user = $userId === '' ? null : Db::one('SELECT user_id, username FROM users WHERE user_id = ?', [$userId]);
        if (! $user || ! $roleName || ! in_array($action, ['add', 'remove'], true)) {
            throw new RuleViolation(__('Choose a user and a role.'));
        }
        if (in_array($roleName, self::PROTECTED, true) && ! $canManage) {
            throw new RuleViolation(__('Only a Super Admin can grant or remove :value1.', ['value1' => $roleName]));
        }
        if ($userId === $myUserId) {
            throw new RuleViolation(__('You cannot change your own roles. Ask another administrator.'));
        }
        if ($action === 'remove' && $roleName === 'Super Admin' && (int) Db::val('SELECT COUNT(*) FROM user_roles WHERE role_id = ?', [$roleId]) <= 1) {
            throw new RuleViolation(__('At least one Super Admin must remain.'));
        }
        if ($action === 'add') {
            Query::table('user_roles')->insertOrIgnore(['user_id' => $userId, 'role_id' => $roleId, 'assigned_by' => $myUserId]);
        } else {
            Db::exec('DELETE FROM user_roles WHERE user_id = ? AND role_id = ?', [$userId, $roleId]);
        }
        $this->audit->log('rbac.role.'.$action, ['role' => $roleName, 'username' => $user['username']], ['target_user_id' => $userId]);

        return [$roleName, $user['username']];
    }

    /** @return list<array<string, mixed>> */
    public function rolesByName(): array
    {
        return Db::all('SELECT role_id, name FROM roles ORDER BY name');
    }

    /**
     * Users with their role ids (by role name), filtered by search text and a role ('' for any).
     *
     * @return list<array<string, mixed>>
     */
    public function users(string $search, string $roleFilter): array
    {
        $where = ['1 = 1'];
        $params = [];
        if ($search !== '') {
            $where[] = "(u.username LIKE ? OR u.email LIKE ? OR CONCAT(e.first_name, ' ', e.last_name) LIKE ?)";
            array_push($params, "%$search%", "%$search%", "%$search%");
        }
        if ($roleFilter !== '') {
            $where[] = 'EXISTS (SELECT 1 FROM user_roles x WHERE x.user_id = u.user_id AND x.role_id = ?)';
            $params[] = $roleFilter;
        }
        $users = Db::all(
            "SELECT u.user_id, u.username, u.email, u.is_active, CONCAT(e.first_name, ' ', e.last_name) AS name, d.name AS department_name
               FROM users u LEFT JOIN employees e ON e.user_id = u.user_id LEFT JOIN departments d ON d.department_id = e.department_id
              WHERE ".implode(' AND ', $where).' ORDER BY u.username',
            $params
        );
        $roles = [];
        foreach (Db::all('SELECT ur.user_id, ur.role_id FROM user_roles ur JOIN roles r ON r.role_id = ur.role_id ORDER BY r.name') as $row) {
            $roles[$row['user_id']][] = $row['role_id'];
        }

        return array_map(static fn (array $u): array => $u + ['role_ids' => $roles[$u['user_id']] ?? []], $users);
    }

    private function cleanName(string $name): string
    {
        $name = trim((string) preg_replace('/\s+/', ' ', $name));
        if ($name === '' || mb_strlen($name) > 64) {
            throw new RuleViolation(__('Enter a role name (up to 64 characters).'));
        }

        return $name;
    }

    /**
     * ORDER BY like MySQL FIELD(): listed values in order, everything else first.
     *
     * @param list<string> $values
     */
    private function orderBy(string $column, array $values): string
    {
        $cases = '';
        foreach ($values as $i => $value) {
            $cases .= ' WHEN '.Query::getPdo()->quote($value).' THEN '.($i + 1);
        }

        return "CASE $column$cases ELSE 0 END";
    }
}
