<?php

declare(strict_types=1);

namespace App\Shared\Navigation;

use App\Models\User;
use App\Support\Access;
use Illuminate\Routing\Router;

/**
 * Permission questions the sidebar and module tabs ask, worded like main's app/System/rbac.php helpers
 * (hr_can, hr_scope, hr_scope_at_least, hr_view_scope, hr_admin_menu_scope), plus app_page_exists().
 */
final class NavAccess
{
    private const RANK = ['own' => 1, 'department' => 2, 'all' => 3];

    /** main's HR_APPROVAL_PERMISSIONS: holding any of them shows "My Approvals". */
    public const APPROVAL_PERMISSIONS = [
        'leave.approve', 'overtime.approve', 'ob.approve', 'claims.approve', 'timesheet.approve', 'schedule.manage',
        'attendance.correction.approve', 'recruitment.requisition.approve', 'recruitment.offer.approve',
        'probation.review.approve', 'performance.review', 'performance.manage', 'ess.request.approve', 'document.manage',
        'compensation.approve', 'benefits.manage', 'separation.approve', 'diagnostic.approve', 'loan.approve',
        'payroll.approve', 'facility.manage', 'purchase.approve', 'budget.check', 'purchase.po.approve',
        'inventory.manage', 'disbursement.approve', 'disbursement.release', 'ledger.approve', 'reservation.manage',
        'table.manage', 'trip.dispatch', 'onboarding.document.verify', 'supplier.manage', 'banquet.manage',
        'lostfound.dispose',
    ];

    /** @var array<string, string> permission => own|department|all */
    private array $permissions;

    private ?string $departmentId;

    /** @var array<string, true>|null GET route addresses, built once */
    private static ?array $routes = null;

    public function __construct(User $user, Access $access, private readonly Router $router)
    {
        $me = $access->for($user);
        $this->permissions = $me['permissions'];
        $this->departmentId = $me['department_id'] !== null && $me['department_id'] !== '' ? (string) $me['department_id'] : null;
    }

    /** hr_scope(): null = no access. */
    public function scope(string $permission): ?string
    {
        return $this->permissions[$permission] ?? null;
    }

    /** hr_can() without a target: has the permission at any scope. */
    public function can(string $permission): bool
    {
        return $this->scope($permission) !== null;
    }

    /** Has ANY of these permissions. */
    public function any(string ...$permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->can($permission)) {
                return true;
            }
        }

        return false;
    }

    public function atLeast(string $permission, string $minimum): bool
    {
        $scope = $this->scope($permission);

        return $scope !== null && self::RANK[$scope] >= self::RANK[$minimum];
    }

    /** Staff-side modules: department or all scope, not only "my own records". */
    public function manages(string $permission): bool
    {
        return in_array($this->scope($permission), ['department', 'all'], true);
    }

    /** hr_view_scope(): department scope without a known department counts as own. */
    public function viewScope(string $permission): string
    {
        $scope = $this->scope($permission);
        if ($scope === 'department' && $this->departmentId === null) {
            return 'own';
        }

        return $scope ?? 'own';
    }

    /** hr_admin_menu_scope(): user accounts and settings menus. */
    public function adminScope(): string
    {
        if ($this->atLeast('user.manage', 'all')) {
            return 'all';
        }
        $leave = $this->viewScope('leave.approve');
        $schedule = $this->viewScope('schedule.manage');

        return in_array($leave, ['department', 'all'], true) || in_array($schedule, ['department', 'all'], true)
            ? 'department' : 'own';
    }

    public function approves(): bool
    {
        return array_intersect_key($this->permissions, array_flip(self::APPROVAL_PERMISSIONS)) !== [];
    }

    /** app_page_exists(): the link's page is a GET route here ("/a/b?x=1" checks "a/b"). */
    public function pageExists(string $link): bool
    {
        if (self::$routes === null) {
            self::$routes = [];
            foreach ($this->router->getRoutes()->getRoutes() as $route) {
                if (in_array('GET', $route->methods(), true)) {
                    self::$routes[trim($route->uri(), '/')] = true;
                }
            }
        }
        $path = trim((string) parse_url($link, PHP_URL_PATH), '/');

        return isset(self::$routes[$path === '' ? '/' : $path]);
    }
}
