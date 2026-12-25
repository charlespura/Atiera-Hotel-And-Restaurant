<?php

namespace App\Shared\Chatbot;

use App\Models\User;
use App\Support\Access;
use App\Shared\Navigation\Shell;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Throwable;

/** Fixed, existing UI destinations that may be offered by the chatbot. */
final class ChatbotNavigation
{
    private string $basePath;

    public function __construct(string $basePath = '')
    {
        $basePath = rtrim($basePath, '/');
        if ($basePath !== '' && ! preg_match('~^/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+$~D', $basePath)) {
            throw new InvalidArgumentException('Invalid chatbot installation path.');
        }
        $this->basePath = $basePath;
    }

    /** @return array<string, array{title: string, url: string}> */
    public function links(string $scope = 'self'): array
    {
        $staff = in_array($scope, ['all', 'department'], true);
        $pages = [
            'dashboard' => ['Dashboard', Shell::DASHBOARD],
            'claims' => ['Claims', $staff ? '/hr3/claims/claims.php' : '/hr3/claims/employee-claims-list.php'],
            'timesheet' => ['Timesheet Report', '/hr3/timesheet/timesheet-report.php'],
            'leave' => ['Leave Requests', '/hr3/leave/leave.php'],
            'assign_leave' => [$staff ? 'Assign Leave' : 'Request Leave', '/hr3/leave/assign-leave.php'],
            'leave_balance' => [$staff ? 'Employee Leave Balance' : 'My Leave Balance', $staff ? '/hr3/leave/employee-leave-balance.php' : '/hr3/leave/leave-balance.php'],
            'schedule' => ['Shift Schedule Report', '/hr3/shift/shift-schedulereport.php'],
            'shift_requests' => ['Shift Requests', '/hr3/shift/req-shift.php'],
            'profile' => ['My Profile', '/shared/user/profile'],
            // Signed-in password change: no need to sign out and use "Forgot password?".
            'change_password' => ['Change Password', '/shared/user/change-password'],
            'security' => ['Sign-in & security', '/shared/user/security'],
            'employees' => ['Employees', '/shared/employee/employee.php'],
            'departments' => ['Departments', '/shared/employee/department-type.php'],
            'positions' => ['Positions', '/shared/employee/position-type.php'],
            'attendance' => ['Attendance', '/hr3/time-attendance/time.php'],
            'anomalies' => ['Attendance Exceptions', '/hr3/time-attendance/exceptions.php'],
            'absence' => ['Absence Management', '/hr3/time-attendance/absence-management.php'],
            'holidays' => ['Holidays', '/hr3/shift/holiday.php'],
            'help' => ['System Help', '/include/system-help.php'],
        ];
        // Match the existing shift navigation: this report is for HR/management.
        if ($staff) {
            $pages['no_shifts'] = ['No Shift Employees', '/hr3/shift/no-shift.php'];
            $pages['shift_calendar'] = ['View Shift', '/hr3/shift/view-shift.php'];
        }
        // HR1 / HR2 / HR4 pages: offered only to people whose role grants the page's permission.
        foreach ((require resource_path('data/hr-module-pages.php')) as $page => [$title, , $path, $permission]) {
            if (self::permitted($permission)) {
                $pages[$page] = [$title, $path];
            }
        }
        // The public careers portal is open to everyone (applicants apply there).
        $pages['careers'] = ['Careers portal (open jobs)', '/careers/index.php'];

        // Only pages this installation answers (a Laravel route), never an invented address from model output. A page
        // whose old .php address is not a Laravel route is linked at its Laravel address (the same path without .php).
        $links = [];
        foreach ($pages as $page => [$title, $path]) {
            $url = self::routed($path) ? $path : (str_ends_with($path, '.php') && self::routed(substr($path, 0, -4)) ? substr($path, 0, -4) : null);
            if ($url !== null) {
                $links[$page] = ['title' => $title, 'url' => $this->basePath.$url];
            }
        }

        return $links;
    }

    private static function routed(string $path): bool
    {
        try {
            // An old address that only redirects (LegacyAddressController) is not a page of its own.
            return ! str_contains((string) app('router')->getRoutes()->match(Request::create($path))->getActionName(), 'LegacyAddressController');
        } catch (Throwable) {
            return false;
        }
    }

    /** Same RBAC check as the sidebar and the page itself, read fresh for the signed-in user. */
    private static function permitted(string $permission): bool
    {
        $user = Auth::user();

        return $user instanceof User && app(Access::class)->scope($user, $permission) !== null;
    }

    /** @return array<string, bool|string> */
    public function resolve(string $page, string $scope = 'self'): array
    {
        $links = $this->links($scope);
        if (! isset($links[$page])) {
            return ['success' => false, 'error' => 'That system page is unavailable for your access scope.'];
        }

        return ['success' => true, 'page' => $page] + $links[$page];
    }

    /** Allow only catalog destinations and explicitly supported display filters. */
    public function allows(string $path, string $scope = 'self'): bool
    {
        if ($path === '' || strlen($path) > 1024 || preg_match('/[\x00-\x20\x7f\\\\%]/', $path)) {
            return false;
        }
        $parts = parse_url($path);
        if ($parts === false || ! isset($parts['path']) || array_diff(array_keys($parts), ['path', 'query', 'fragment'])) {
            return false;
        }
        if (isset($parts['fragment']) && ! preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,79}$/D', $parts['fragment'])) {
            return false;
        }
        foreach ($this->links($scope) as $page => $link) {
            if ($parts['path'] !== $link['url']) {
                continue;
            }
            if (! isset($parts['query'])) {
                return true;
            }
            if ($page !== 'no_shifts') {
                return false;
            }
            $dates = [];
            foreach (explode('&', $parts['query']) as $filter) {
                if (! preg_match('/^(start_date|end_date)=(\d{4}-\d{2}-\d{2})$/D', $filter, $match) || isset($dates[$match[1]])) {
                    return false;
                }
                $value = $match[2];
                if (! checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))) {
                    return false;
                }
                $dates[$match[1]] = $value;
            }

            return isset($dates['start_date'], $dates['end_date']) && $dates['start_date'] <= $dates['end_date'];
        }

        return false;
    }
}
