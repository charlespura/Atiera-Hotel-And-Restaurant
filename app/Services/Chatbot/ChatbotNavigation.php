<?php

require_once dirname(__DIR__, 2) . '/Support/system/hr-pages.php';

/** Fixed, existing UI destinations that may be offered by the chatbot. */
final class ChatbotNavigation
{
    private string $basePath;
    private string $root;

    public function __construct(string $basePath = '', ?string $root = null)
    {
        $basePath = rtrim($basePath, '/');
        if ($basePath !== '' && !preg_match('~^/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+$~D', $basePath)) {
            throw new InvalidArgumentException('Invalid chatbot installation path.');
        }
        $resolved = realpath($root ?? dirname(__DIR__, 3));
        if ($resolved !== false && is_dir($resolved . '/public')) {
            $resolved = realpath($resolved . '/public');
        }
        if ($resolved === false || !is_dir($resolved)) {
            throw new InvalidArgumentException('The chatbot installation is unavailable.');
        }
        $this->basePath = $basePath;
        $this->root = rtrim($resolved, DIRECTORY_SEPARATOR);
    }

    /** @return array<string, array{title: string, url: string}> */
    public function links(string $scope = 'self'): array
    {
        $staff = in_array($scope, ['all', 'department'], true);
        $pages = [
            'dashboard' => ['Dashboard', '/hr3/timesheet/dashboard.php'],
            'claims' => ['Claims', $staff ? '/hr3/claims/claims.php' : '/hr3/claims/employee-claims-list.php'],
            'timesheet' => ['Timesheet Report', '/hr3/timesheet/timesheet-report.php'],
            'leave' => ['Leave Requests', '/hr3/leave/leave.php'],
            'assign_leave' => [$staff ? 'Assign Leave' : 'Request Leave', '/hr3/leave/assign-leave.php'],
            'leave_balance' => [$staff ? 'Employee Leave Balance' : 'My Leave Balance', $staff ? '/hr3/leave/employee-leave-balance.php' : '/hr3/leave/leave-balance.php'],
            'schedule' => ['Shift Schedule Report', '/hr3/shift/shift-schedulereport.php'],
            'shift_requests' => ['Shift Requests', '/hr3/shift/req-shift.php'],
            'profile' => ['My Profile', '/shared/user/user-profile.php'],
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
        foreach (hr_module_pages() as $page => [$title, , $path, $permission]) {
            if (self::permitted($permission)) {
                $pages[$page] = [$title, $path];
            }
        }
        // The public careers portal is open to everyone (applicants apply there).
        $pages['careers'] = ['Careers portal (open jobs)', '/careers/index.php'];

        // Pages drawn by public/router.php have no file: they are listed in this installation's app/Http/routes.php.
        $routesFile = dirname($this->root) . '/app/Http/routes.php';
        $routes = is_file($routesFile) ? (array) require $routesFile : [];
        $links = [];
        foreach ($pages as $page => [$title, $path]) {
            $file = realpath($this->root . $path);
            // A registered route must be a routed page or resolve to that actual file, never a symlink
            // outside the installation or an invented route from model output.
            if (isset($routes[ltrim($path, '/')]) || ($file !== false && $file === $this->root . $path && is_file($file))) {
                $links[$page] = ['title' => $title, 'url' => $this->basePath . $path];
            }
        }
        return $links;
    }

    /**
     * Same RBAC check as the sidebar and the page itself. Without a loaded RBAC
     * session (CLI, tests, an old session) no module page is offered.
     */
    private static function permitted(string $permission): bool
    {
        return !empty($_SESSION['rbac_loaded']) && is_array($_SESSION['permissions'] ?? null)
            && isset($_SESSION['permissions'][$permission]);
    }

    public function resolve(string $page, string $scope = 'self'): array
    {
        $links = $this->links($scope);
        if (!isset($links[$page])) {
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
        if ($parts === false || !isset($parts['path']) || array_diff(array_keys($parts), ['path', 'query', 'fragment'])) {
            return false;
        }
        if (isset($parts['fragment']) && !preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,79}$/D', $parts['fragment'])) {
            return false;
        }
        foreach ($this->links($scope) as $page => $link) {
            if ($parts['path'] !== $link['url']) {
                continue;
            }
            if (!isset($parts['query'])) {
                return true;
            }
            if ($page !== 'no_shifts') {
                return false;
            }
            $dates = [];
            foreach (explode('&', $parts['query']) as $filter) {
                if (!preg_match('/^(start_date|end_date)=(\d{4}-\d{2}-\d{2})$/D', $filter, $match) || isset($dates[$match[1]])) {
                    return false;
                }
                $value = $match[2];
                if (!checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))) {
                    return false;
                }
                $dates[$match[1]] = $value;
            }
            return count($dates) === 2 && $dates['start_date'] <= $dates['end_date'];
        }
        return false;
    }
}
