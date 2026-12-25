<?php

namespace App\Shared\Navigation;

use App\Models\User;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Which pages a person may open (legacy app/System/page-access.php and hr_notification_page_allowed() in
 * app/Shared/Notifications/notification-scope.php). Paths are the old addresses ("/hr3/leave/assign-leave.php"):
 * every one of them still opens, either the legacy page or a 308 to its Laravel page.
 *
 * Only permissions decide; role names are never checked.
 */
final class PageAccess
{
    private const RANK = ['own' => 1, 'department' => 2, 'all' => 3];

    public function __construct(private Access $access) {}

    /**
     * app_page_exists(): a page this app answers, a Laravel page or an old address that redirects to one. The old
     * check read legacy/app/Http/routes.php and the files in legacy/public; every page there is a Laravel route now.
     */
    public function exists(string $path): bool
    {
        $path = ltrim((string) parse_url($path, PHP_URL_PATH), '/');
        if ($path === '') {
            return false;
        }
        try {
            app(Router::class)->getRoutes()->match(Request::create('/'.$path));
        } catch (MethodNotAllowedHttpException) {
            return true; // a form endpoint: the page is there, just not for GET
        } catch (NotFoundHttpException) {
            return false;
        }

        return true;
    }

    /** hr_notification_page_allowed(): who may open the page, from the page list (resources/data/pages.php). */
    public function allowed(User $user, string $path): bool
    {
        $access = PageList::find($path)[2] ?? 'signed-in';
        if (is_array($access) && isset($access['any'])) {
            foreach ((array) $access['any'] as $permission) {
                if ($this->access->scope($user, (string) $permission) !== null) {
                    return true;
                }
            }

            return false;
        }
        if (is_array($access) && isset($access['rule'])) {
            return $this->ruleAllows($user, (array) $access['rule']);
        }

        return true;
    }

    /** dash_link(): $path when the page exists and this person may open it, otherwise null. */
    public function link(User $user, string $path): ?string
    {
        if (! $this->exists($path)) {
            return null;
        }
        if ($this->access->for($user)['permissions'] !== [] && ! $this->allowed($user, (string) strtok($path, '?'))) {
            return null;
        }

        return $path;
    }

    /**
     * hr_page_rule_allows().
     *
     * @param array<mixed> $rule
     */
    public function ruleAllows(User $user, array $rule): bool
    {
        if (! empty($rule['admin_menu'])) {
            return $this->adminMenuScope($user) !== 'own';
        }
        foreach ($rule['any'] ?? [$rule] as [$permission, $minimum]) {
            if ($this->atLeast($user, $permission, $minimum)) {
                return true;
            }
        }

        return false;
    }

    /** hr_admin_menu_scope(): 'all' manages user accounts company-wide, 'department' approves for a department. */
    public function adminMenuScope(User $user): string
    {
        if ($this->atLeast($user, 'user.manage', 'all')) {
            return 'all';
        }

        return $this->hr3Scope($user) === 'department' ? 'department' : 'own';
    }

    /** hr_hr3_scope(): 'all' approves leave AND manages schedules company-wide, 'department' either one for a department, else 'own'. */
    public function hr3Scope(User $user): string
    {
        $leave = $this->viewScope($user, 'leave.approve');
        $schedule = $this->viewScope($user, 'schedule.manage');

        return $leave === 'all' && $schedule === 'all' ? 'all' : ($leave !== 'own' || $schedule !== 'own' ? 'department' : 'own');
    }

    /** hr_scope_at_least(). */
    public function atLeast(User $user, string $permission, string $minimum): bool
    {
        $scope = $this->access->scope($user, $permission);

        return $scope !== null && self::RANK[$scope] >= self::RANK[$minimum];
    }

    /** hr_view_scope(): department scope without a department sees only their own. */
    private function viewScope(User $user, string $permission): string
    {
        $scope = $this->access->scope($user, $permission);
        if ($scope === 'department' && (string) ($this->access->for($user)['department_id'] ?? '') === '') {
            return 'own';
        }

        return $scope ?? 'own';
    }
}
