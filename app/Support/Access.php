<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class Access
{
    private const RANK = ['own' => 1, 'department' => 2, 'all' => 3];

    /** @var array<string, array{permissions: array<string, string>, employee_id: ?string, department_id: ?string}> */
    private array $loaded = [];

    public function for(User $user): array
    {
        return $this->loaded[$user->user_id] ??= $this->load($user->user_id);
    }

    public function scope(User $user, string $permission): ?string
    {
        return $this->for($user)['permissions'][$permission] ?? null;
    }

    public function can(User $user, string $permission, ?array $target = null): bool
    {
        $scope = $this->scope($user, $permission);
        if ($scope === null) {
            return false;
        }

        if ($target === null || $scope === 'all') {
            return true;
        }

        $me = $this->for($user);
        if (
            $scope === 'department'
            && $me['department_id'] !== null
            && ($target['department_id'] ?? null) === $me['department_id']
        ) {
            return true;
        }

        return $me['employee_id'] !== null && (
            ($target['employee_id'] ?? null) === $me['employee_id']
            || in_array($me['employee_id'], $target['assigned_employee_ids'] ?? [], true)
        );
    }

    /** @return array{0: string, 1: array<int, string>} */
    public function scopeWhere(User $user, string $permission, string $alias): array
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $alias)) {
            throw new InvalidArgumentException('Invalid SQL table alias.');
        }

        $me = $this->for($user);

        return match ($this->scope($user, $permission)) {
            'all' => ['1 = 1', []],
            'department' => [
                "({$alias}.department_id = ? OR {$alias}.employee_id = ?)",
                [$me['department_id'] ?? '', $me['employee_id'] ?? ''],
            ],
            'own' => ["{$alias}.employee_id = ?", [$me['employee_id'] ?? '']],
            default => ['1 = 0', []],
        };
    }

    private function load(string $userId): array
    {
        $permissions = [];
        $rows = DB::select(
            'SELECT p.name AS permission, rp.scope
               FROM user_roles ur
               JOIN role_permissions rp ON rp.role_id = ur.role_id
               JOIN permissions p ON p.permission_id = rp.permission_id
              WHERE ur.user_id = ?',
            [$userId],
        );

        foreach ($rows as $row) {
            if (!isset(self::RANK[$row->scope])) {
                continue;
            }

            $current = $permissions[$row->permission] ?? null;
            if ($current === null || self::RANK[$row->scope] > self::RANK[$current]) {
                $permissions[$row->permission] = $row->scope;
            }
        }

        $employee = DB::selectOne(
            'SELECT employee_id, department_id FROM employees WHERE user_id = ? LIMIT 1',
            [$userId],
        );

        return [
            'permissions' => $permissions,
            'employee_id' => $employee?->employee_id,
            'department_id' => $employee?->department_id,
        ];
    }
}
