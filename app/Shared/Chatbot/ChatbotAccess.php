<?php

namespace App\Shared\Chatbot;

/**
 * The chatbot's view of the system RBAC (app/System/rbac.php).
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
 * Only permissions decide: when they could not be loaded, the user reaches only their own records.
 * Role names are kept for the header label, never for access.
 */
final class ChatbotAccess
{
    /** HR3 permissions that decide the overall scope label and shortcut buttons. */
    private const HR3_VIEW = ['attendance.view', 'schedule.view', 'leave.view', 'timesheet.view', 'claims.view', 'employee.view'];

    /** @var array<string, string> permission => 'own'|'department'|'all' (empty when permissions could not be loaded) */
    private array $permissions;

    private bool $loaded;

    private bool $hasDepartment;

    /** @var list<string> */
    private array $roles;

    /**
     * @param array<mixed>|null $permissions
     * @param array<mixed> $roles
     */
    private function __construct(?array $permissions, array $roles, bool $hasDepartment)
    {
        $this->roles = array_values(array_filter(array_map(static fn ($role) => trim((string) $role), $roles), static fn (string $value): bool => $value !== ''));
        $this->hasDepartment = $hasDepartment;
        $this->loaded = $permissions !== null;
        $this->permissions = array_filter(
            $permissions ?? [],
            static fn ($scope, $name) => is_string($name) && in_array($scope, ['own', 'department', 'all'], true),
            ARRAY_FILTER_USE_BOTH
        );
    }

    /**
     * From the identity the chatbot endpoint builds (roles + permissions + department).
     *
     * @param array<mixed> $identity
     */
    public static function fromIdentity(array $identity): self
    {
        $roles = $identity['roles'] ?? [$identity['role'] ?? 'Employee'];
        $permissions = is_array($identity['permissions'] ?? null) ? $identity['permissions'] : null;

        return new self($permissions, (array) $roles, ! empty($identity['department_id']));
    }

    /**
     * From the session that bootstrap/app.php refreshes on every page.
     *
     * @param array<mixed> $session
     */
    public static function fromSession(array $session): self
    {
        $roles = $session['role_list'] ?? [];
        $permissions = ! empty($session['rbac_loaded']) && is_array($session['permissions'] ?? null) ? $session['permissions'] : null;

        return new self($permissions, $roles, ! empty($session['department_id']));
    }

    public function usesRbac(): bool
    {
        return $this->loaded;
    }

    /** @return array<mixed> */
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
            $raw = $this->permissions[$permission] ?? null;
            if ($raw === null) {
                continue;
            }
            $scope = $raw === 'own' ? 'self' : $raw;
            if ($scope === 'department' && ! $this->hasDepartment) {
                $scope = 'self';
            }
            if ($best === null || $rank[$scope] > $rank[$best]) {
                $best = $scope;
            }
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
        if ($leave === 'all' && $schedule === 'all') {
            return 'admin';
        }
        foreach ([$leave, $schedule, $this->granted('attendance.correction.approve')] as $scope) {
            if (in_array($scope, ['department', 'all'], true) && $this->hasDepartment) {
                return 'manager';
            }
        }

        return 'employee';
    }

    /** Short label for the chat header, e.g. "Super Admin · all departments". */
    public function label(string $displayRole): string
    {
        $where = ['all' => 'all departments', 'department' => 'your department', 'self' => 'your own records'][$this->overall()];

        return $displayRole.' · '.$where;
    }
}
