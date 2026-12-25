<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

final class Access
{
    private const RANK = ['own' => 1, 'department' => 2, 'all' => 3];

    /** These permissions may be covered by an active approval delegation. */
    private const APPROVAL_PERMISSIONS = [
        'leave.approve', 'overtime.approve', 'ob.approve', 'claims.approve', 'timesheet.approve',
        'schedule.manage', 'attendance.correction.approve', 'recruitment.requisition.approve',
        'recruitment.offer.approve', 'probation.review.approve', 'performance.review', 'performance.manage',
        'ess.request.approve', 'document.manage', 'compensation.approve', 'benefits.manage',
        'separation.approve', 'diagnostic.approve', 'loan.approve', 'payroll.approve', 'facility.manage',
        'purchase.approve', 'budget.check', 'purchase.po.approve', 'inventory.manage',
        'disbursement.approve', 'disbursement.release', 'ledger.approve', 'reservation.manage',
        'table.manage', 'trip.dispatch', 'onboarding.document.verify', 'supplier.manage', 'banquet.manage',
        'lostfound.dispose',
    ];

    /** @var array<string, array{roles: list<string>, permissions: array<string, string>, employee_id: ?string, department_id: ?string, covering: list<array{0: string, 1: string}>}> */
    private array $loaded = [];

    /** @return array{roles: list<string>, permissions: array<string, string>, employee_id: ?string, department_id: ?string, covering: list<array{0: string, 1: string}>} */
    public function for(User $user): array
    {
        return $this->loaded[$user->user_id] ??= $this->load($user->user_id);
    }

    public function scope(User $user, string $permission): ?string
    {
        return $this->for($user)['permissions'][$permission] ?? null;
    }

    /** @param array<mixed> $target */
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

    /**
     * erp_department_for(): the department a new document belongs to. Company-wide holders of $permission may
     * pick one; everyone else gets their own. Null when there is none.
     */
    public function departmentFor(User $user, string $permission, ?string $requested = null): ?string
    {
        $departmentId = $this->scope($user, $permission) === 'all'
            ? trim((string) $requested)
            : (string) ($this->for($user)['department_id'] ?? '');
        if ($departmentId === '' || !DB::table('departments')->where('department_id', $departmentId)->exists()) {
            return null;
        }

        return $departmentId;
    }

    /**
     * @param literal-string $alias
     * @return array{0: literal-string, 1: list<string>}
     */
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

    /** @return array{roles: list<string>, permissions: array<string, string>, employee_id: ?string, department_id: ?string, covering: list<array{0: string, 1: string}>} */
    private function load(string $userId): array
    {
        $access = $this->roleAccess($userId);
        [$access['permissions'], $access['covering']] = $this->mergeDelegatedApprovals(
            $userId,
            $access['permissions'],
            $access['department_id'],
        );

        return $access;
    }

    /** @return array{roles: list<string>, permissions: array<string, string>, employee_id: ?string, department_id: ?string, covering: list<array{0: string, 1: string}>} */
    private function roleAccess(string $userId): array
    {
        $roles = [];
        $permissions = [];
        $rows = DB::select(
            'SELECT r.name AS role_name, p.name AS permission, rp.scope
               FROM user_roles ur
               JOIN roles r ON r.role_id = ur.role_id
               LEFT JOIN role_permissions rp ON rp.role_id = ur.role_id
               LEFT JOIN permissions p ON p.permission_id = rp.permission_id
              WHERE ur.user_id = ?',
            [$userId],
        );

        foreach ($rows as $row) {
            $roles[$row->role_name] = true;
            if ($row->permission === null || !isset(self::RANK[$row->scope])) {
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
            'roles' => array_keys($roles),
            'permissions' => $permissions,
            'employee_id' => $employee?->employee_id,
            'department_id' => $employee?->department_id,
            'covering' => [],
        ];
    }

    /**
     * @param array<string, string> $permissions @return array{0: array<string, string>, 1: list<array{0: string, 1: string}>}
     * @return array{array<string, string>, list<array{string, string}>}
     */
    private function mergeDelegatedApprovals(string $userId, array $permissions, ?string $departmentId): array
    {
        try {
            $approvers = DB::select(
                "SELECT d.approver_user_id, CONCAT(e.first_name, ' ', e.last_name) AS name, e.department_id,
                        COALESCE(
                            (SELECT MAX(lr.end_date)
                               FROM leave_requests lr
                              WHERE lr.employee_id = e.employee_id
                                AND lr.status = 'Approved'
                                AND CURDATE() BETWEEN lr.start_date AND lr.end_date),
                            IF(
                                d.starts_on IS NOT NULL
                                AND CURDATE() BETWEEN d.starts_on AND COALESCE(d.ends_on, d.starts_on),
                                COALESCE(d.ends_on, d.starts_on),
                                NULL
                            )
                        ) AS until
                   FROM approval_delegations d
                   JOIN users u ON u.user_id = d.approver_user_id AND u.is_active = 1
                   JOIN employees e ON e.user_id = d.approver_user_id
                  WHERE d.backup_user_id = ?",
                [$userId],
            );
        } catch (Throwable) {
            return [$permissions, []];
        }

        $covering = [];
        foreach ($approvers as $approver) {
            if ($approver->until === null) {
                continue;
            }

            $granted = $this->roleAccess((string) $approver->approver_user_id)['permissions'];
            foreach (array_intersect_key($granted, array_flip(self::APPROVAL_PERMISSIONS)) as $permission => $scope) {
                if ($scope === 'department' && (string) $approver->department_id !== (string) $departmentId) {
                    continue;
                }

                $current = $permissions[$permission] ?? null;
                if ($scope !== 'own' && ($current === null || self::RANK[$scope] > self::RANK[$current])) {
                    $permissions[$permission] = $scope;
                }
            }

            $covering[] = [(string) $approver->name, (string) $approver->until];
        }

        return [$permissions, $covering];
    }
}