<?php

/**
 * The chatbot's view of the system RBAC (app/Support/rbac.php).
 *
 * Every chatbot lookup and action asks this class for the scope of one
 * permission, so the chatbot always matches the pages: a role sees the same
 * records in the chat as on the page that the permission protects.
 *
 *   'all'         every record
 *   'department'  the user's department (only when the department is known)
 *   'self'        the user's own records
 *
 * Identity comes from the server (database or session), never from the chat.
 * When RBAC could not be loaded, the old role-name rules are used instead.
 */
final class ChatbotAccess
{
    /** Old role names that meant "all departments" before RBAC. */
    private const LEGACY_ALL_ROLES = ['super admin', 'admin', 'hr admin', 'hr3 admin'];
    /** HR3 permissions that decide the overall scope label and shortcut buttons. */
    private const HR3_VIEW = ['attendance.view', 'schedule.view', 'leave.view', 'timesheet.view', 'claims.view', 'employee.view'];
    /** Permissions the old role-name rules applied to (legacy mode only). */
    private const LEGACY_HR3 = ['attendance.view', 'schedule.view', 'leave.view', 'timesheet.view', 'claims.view', 'employee.view',
        'leave.approve', 'schedule.manage', 'attendance.correction.approve'];

    /** permission => 'own'|'department'|'all', or null for legacy (role-name) mode. */
    private ?array $permissions;
    private string $legacyScope;
    /** Legacy mode only: the exact Admin / Super Admin role, as the old code required. */
    private bool $legacyAdmin;
    private bool $hasDepartment;
    private array $roles;

    private function __construct(?array $permissions, array $roles, bool $hasDepartment)
    {
        $this->roles = array_values(array_filter(array_map(static fn($role) => trim((string) $role), $roles), 'strlen'));
        $this->hasDepartment = $hasDepartment;
        $this->permissions = $permissions === null ? null : array_filter($permissions,
            static fn($scope, $name) => is_string($name) && in_array($scope, ['own', 'department', 'all'], true), ARRAY_FILTER_USE_BOTH);
        $lower = array_map('strtolower', $this->roles);
        $this->legacyScope = array_intersect($lower, self::LEGACY_ALL_ROLES) ? 'all'
            : (in_array('manager', $lower, true) && $hasDepartment ? 'department' : 'self');
        $this->legacyAdmin = (bool) array_intersect($lower, ['admin', 'super admin']);
    }

    /** From the identity the chatbot endpoint builds (roles + permissions + department). */
    public static function fromIdentity(array $identity): self
    {
        $roles = $identity['roles'] ?? [$identity['role'] ?? 'Employee'];
        $permissions = is_array($identity['permissions'] ?? null) ? $identity['permissions'] : null;
        return new self($permissions, (array) $roles, !empty($identity['department_id']));
    }

    /** From the session that bootstrap/app.php refreshes on every page. */
    public static function fromSession(array $session): self
    {
        $roles = $session['role_list'] ?? [];
        if (!$roles) {
            foreach ((array) ($session['roles'] ?? 'Employee') as $value) {
                $roles = array_merge($roles, explode(',', (string) $value));
            }
        }
        $permissions = !empty($session['rbac_loaded']) && is_array($session['permissions'] ?? null) ? $session['permissions'] : null;
        return new self($permissions, $roles, !empty($session['department_id']));
    }

    public function usesRbac(): bool
    {
        return $this->permissions !== null;
    }

    public function roles(): array
    {
        return $this->roles;
    }

    /** Does any of the user's roles grant this permission (at any scope)? */
    public function has(string $permission): bool
    {
        return $this->granted($permission) !== null;
    }

    /**
     * Widest scope granted by any of the permissions, or null when none is granted.
     * 'own' becomes 'self'; 'department' without a known department becomes 'self'.
     */
    public function granted(string ...$permissions): ?string
    {
        $rank = ['self' => 1, 'department' => 2, 'all' => 3];
        $best = null;
        foreach ($permissions as $permission) {
            if ($this->permissions === null) {
                // Legacy mode: the old role rules covered HR3 records only.
                // Anything else (other modules, account totals) only for Admin / Super Admin.
                if (!in_array($permission, self::LEGACY_HR3, true)) {
                    if (!$this->legacyAdmin) continue;
                    $scope = 'all';
                } else {
                    $scope = $this->legacyScope;
                }
            } else {
                $raw = $this->permissions[$permission] ?? null;
                if ($raw === null) continue;
                $scope = $raw === 'own' ? 'self' : $raw;
            }
            if ($scope === 'department' && !$this->hasDepartment) $scope = 'self';
            if ($best === null || $rank[$scope] > $rank[$best]) $best = $scope;
        }
        return $best;
    }

    /** Scope for reading HR3 records: everyone can at least read their own records. */
    public function scope(string ...$permissions): string
    {
        return $this->granted(...$permissions) ?? 'self';
    }

    /** Widest HR3 view scope: used for the header label, shortcuts and page links. */
    public function overall(): string
    {
        return $this->scope(...self::HR3_VIEW);
    }

    /**
     * Authority for the existing HR3 chat actions (approve leave, assign shifts,
     * review corrections, create checklists, holidays and shift types):
     * 'admin' needs all-department approval and scheduling, 'manager' department scope.
     */
    public function authority(): string
    {
        $leave = $this->granted('leave.approve');
        $schedule = $this->granted('schedule.manage');
        if ($leave === 'all' && $schedule === 'all') return 'admin';
        foreach ([$leave, $schedule, $this->granted('attendance.correction.approve')] as $scope) {
            if (in_array($scope, ['department', 'all'], true) && $this->hasDepartment) return 'manager';
        }
        return 'employee';
    }

    /** Short label for the chat header, e.g. "Super Admin · all departments". */
    public function label(string $displayRole): string
    {
        $where = ['all' => 'all departments', 'department' => 'your department', 'self' => 'your own records'][$this->overall()];
        return $displayRole . ' · ' . $where;
    }
}
