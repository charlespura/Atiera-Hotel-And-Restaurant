<?php

namespace Atiera\Shared\Rbac;

use RuntimeException;

/**
 * Roles and permissions: creating, describing and deleting roles, the permission matrix (each role's scope
 * per permission: own, department or all), and which users hold which roles. Super Admin always has every
 * permission; managing roles (rbac.manage) stays with Super Admin; nobody changes their own roles; at least
 * one Super Admin remains.
 */
final class RbacService
{
    public const BUILT_IN = ['Super Admin', 'Admin', 'Manager', 'Employee', 'Recruiter', 'Interviewer', 'Training Officer', 'HR3 Admin', 'Payroll Officer', 'Finance'];
    /** Roles only a Super Admin (rbac.manage) may grant or remove. */
    public const PROTECTED = ['Admin', 'Super Admin'];

    /** Creates a role with no permissions; returns [role id, name]. A duplicate name throws mysqli_sql_exception. */
    public function createRole(string $name, string $description): array
    {
        $name = trim(preg_replace('/\s+/', ' ', $name));
        if ($name === '' || strlen($name) > 64) {
            throw new RuntimeException('Enter a role name (up to 64 characters).');
        }
        $newId = hr_uuid();
        hr_exec("INSERT INTO roles (role_id, name, description) VALUES (?, ?, ?)", [$newId, $name, $description ?: null]);
        hr_audit('rbac.role.create', ['name' => $name]);
        return [$newId, $name];
    }

    public function describeRole(string $roleId, string $description): void
    {
        $role = hr_one("SELECT name FROM roles WHERE role_id = ?", [$roleId]);
        if (!$role) {
            throw new RuntimeException('Role not found.');
        }
        hr_exec("UPDATE roles SET description = ? WHERE role_id = ?", [$description ?: null, $roleId]);
        hr_audit('rbac.role.describe', ['name' => $role['name']]);
    }

    /** Deletes a role nobody holds (never a built-in one); returns its name. */
    public function deleteRole(string $roleId): string
    {
        $role = hr_one("SELECT * FROM roles WHERE role_id = ?", [$roleId]);
        if (!$role || in_array($role['name'], self::BUILT_IN, true)) {
            throw new RuntimeException('Built-in roles cannot be deleted.');
        }
        $holders = (int) hr_val("SELECT COUNT(*) FROM user_roles WHERE role_id = ?", [$role['role_id']]);
        if ($holders > 0) {
            throw new RuntimeException("\"{$role['name']}\" still has $holders user(s). Remove it from them in User roles first.");
        }
        hr_exec("DELETE FROM roles WHERE role_id = ?", [$role['role_id']]);
        hr_audit('rbac.role.delete', ['name' => $role['name']]);
        return $role['name'];
    }

    /** Roles with their number of users and permissions, the main ones first. */
    public function rolesWithCounts(): array
    {
        return hr_all("SELECT r.*, (SELECT COUNT(*) FROM user_roles ur WHERE ur.role_id = r.role_id) AS users,
                        (SELECT COUNT(*) FROM role_permissions rp JOIN permissions p ON p.permission_id = rp.permission_id WHERE rp.role_id = r.role_id AND p.name LIKE '%.%') AS perms
                   FROM roles r ORDER BY FIELD(r.name, 'Super Admin', 'Admin', 'Manager', 'Employee') DESC, r.name");
    }

    /** Roles in the matrix's column order (least to most access). */
    public function matrixRoles(): array
    {
        return hr_all("SELECT role_id, name FROM roles ORDER BY FIELD(name, 'Employee', 'Manager', 'Interviewer', 'Recruiter', 'Training Officer', 'HR3 Admin', 'Payroll Officer', 'Finance', 'Administrative Officer', 'Admin', 'Super Admin'), name");
    }

    /** Permissions by module. */
    public function permissions(): array
    {
        return hr_all("SELECT permission_id, name, module, description FROM permissions WHERE name LIKE '%.%' ORDER BY FIELD(module, 'HR1', 'HR2', 'HR3', 'HR4', 'ADM', 'CORE1', 'CORE2', 'LOG1', 'LOG2', 'FIN', 'SYS'), name");
    }

    /** role id => permission id => scope. */
    public function grants(): array
    {
        $grants = [];
        foreach (hr_all("SELECT role_id, permission_id, scope FROM role_permissions") as $row) {
            $grants[$row['role_id']][$row['permission_id']] = $row['scope'];
        }
        return $grants;
    }

    /** The role from $roles whose permissions may be changed (any but Super Admin). */
    public function editableRole(array $roles, string $roleId): array
    {
        $role = null;
        foreach ($roles as $r) {
            if ($r['role_id'] === $roleId) {
                $role = $r;
            }
        }
        if (!$role || $role['name'] === 'Super Admin') {
            throw new RuntimeException($role ? 'Super Admin always has every permission.' : 'Choose a role.');
        }
        return $role;
    }

    /** Sets the role's scope per permission ($scopes keyed by permission id; anything else removes it); returns the number of changes. */
    public function savePermissions(array $role, array $permissions, mixed $scopes): int
    {
        $roleId = $role['role_id'];
        $changes = 0;
        hr_tx(function () use ($permissions, $roleId, $scopes, &$changes) {
            foreach ($permissions as $perm) {
                $scope = $scopes[$perm['permission_id']] ?? '';
                if ($perm['name'] === 'rbac.manage') {
                    $scope = ''; // managing roles stays with Super Admin only
                }
                if (in_array($scope, ['own', 'department', 'all'], true)) {
                    $changes += hr_exec("INSERT INTO role_permissions (role_id, permission_id, scope) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE scope = VALUES(scope)", [$roleId, $perm['permission_id'], $scope]) > 0 ? 1 : 0;
                } else {
                    $changes += hr_exec("DELETE FROM role_permissions WHERE role_id = ? AND permission_id = ?", [$roleId, $perm['permission_id']]);
                }
            }
        });
        hr_audit('rbac.matrix.update', ['role' => $role['name'], 'changes' => $changes]);
        return $changes;
    }

    /**
     * Adds a role to a user or removes it ($action 'add' or 'remove'). $stepUp() asks for the password again
     * first; $canManage is rbac.manage (needed for Admin and Super Admin). Returns [role name, username].
     */
    public function assign(string $userId, string $roleId, string $action, array $roleNames, array $me, bool $canManage, callable $stepUp): array
    {
        $roleName = $roleNames[$roleId] ?? null;
        $user = hr_one("SELECT user_id, username FROM users WHERE user_id = ?", [$userId]);
        if (!$user || !$roleName || !in_array($action, ['add', 'remove'], true)) {
            throw new RuntimeException('Choose a user and a role.');
        }
        $stepUp();
        if (in_array($roleName, self::PROTECTED, true) && !$canManage) {
            throw new RuntimeException("Only a Super Admin can grant or remove $roleName.");
        }
        if ($userId === $me['user_id']) {
            throw new RuntimeException('You cannot change your own roles. Ask another administrator.');
        }
        if ($action === 'remove' && $roleName === 'Super Admin' && (int) hr_val("SELECT COUNT(*) FROM user_roles WHERE role_id = ?", [$roleId]) <= 1) {
            throw new RuntimeException('At least one Super Admin must remain.');
        }
        if ($action === 'add') {
            hr_exec("INSERT IGNORE INTO user_roles (user_id, role_id, assigned_by) VALUES (?, ?, ?)", [$userId, $roleId, $me['user_id']]);
        } else {
            hr_exec("DELETE FROM user_roles WHERE user_id = ? AND role_id = ?", [$userId, $roleId]);
        }
        hr_audit('rbac.role.' . $action, ['role' => $roleName, 'username' => $user['username']], $userId);
        return [$roleName, $user['username']];
    }

    public function rolesByName(): array
    {
        return hr_all("SELECT role_id, name FROM roles ORDER BY name");
    }

    /** Users with their role ids, filtered by search text and a role ('' for any). */
    public function users(string $search, string $roleFilter): array
    {
        $where = ['1 = 1'];
        $params = [];
        if ($search !== '') {
            $where[] = "(u.username LIKE ? OR u.email LIKE ? OR CONCAT(e.first_name, ' ', e.last_name) LIKE ?)";
            array_push($params, "%$search%", "%$search%", "%$search%");
        }
        if ($roleFilter !== '') {
            $where[] = "EXISTS (SELECT 1 FROM user_roles x WHERE x.user_id = u.user_id AND x.role_id = ?)";
            $params[] = $roleFilter;
        }
        return hr_all(
            "SELECT u.user_id, u.username, u.email, u.is_active, CONCAT(e.first_name, ' ', e.last_name) AS name, d.name AS department_name,
                    (SELECT GROUP_CONCAT(r.role_id ORDER BY r.name) FROM user_roles ur JOIN roles r ON r.role_id = ur.role_id WHERE ur.user_id = u.user_id) AS role_ids
               FROM users u LEFT JOIN employees e ON e.user_id = u.user_id LEFT JOIN departments d ON d.department_id = e.department_id
              WHERE " . implode(' AND ', $where) . ' ORDER BY u.username',
            $params
        );
    }
}
