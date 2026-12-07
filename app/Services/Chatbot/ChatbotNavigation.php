<?php

require_once dirname(__DIR__, 2) . '/Support/hr_pages.php';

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
            'dashboard' => ['Dashboard', '/timesheet/dashboard.php'],
            'claims' => ['Claims', $staff ? '/claims/claims.php' : '/claims/employee_claims_list.php'],
            'timesheet' => ['Timesheet Report', '/timesheet/timesheetReport.php'],
            'leave' => ['Leave Requests', '/leave/leave.php'],
            'assign_leave' => [$staff ? 'Assign Leave' : 'Request Leave', '/leave/assignLeave.php'],
            'leave_balance' => [$staff ? 'Employee Leave Balance' : 'My Leave Balance', $staff ? '/leave/employeeLeaveBalance.php' : '/leave/leaveBalance.php'],
            'schedule' => ['Shift Schedule Report', '/shift/shiftSchedulereport.php'],
            'shift_requests' => ['Shift Requests', '/shift/reqShift.php'],
            'profile' => ['My Profile', '/user/userProfile.php'],
            'employees' => ['Employees', '/employee/employee.php'],
            'departments' => ['Departments', '/employee/departmentType.php'],
            'positions' => ['Positions', '/employee/positionType.php'],
            'attendance' => ['Attendance', '/timeAndattendance/time.php'],
            'anomalies' => ['Attendance Exceptions', '/timeAndattendance/exceptions.php'],
            'absence' => ['Absence Management', '/timeAndattendance/absenceManagement.php'],
            'holidays' => ['Holidays', '/shift/holiday.php'],
            'help' => ['System Help', '/include/systemHelp.php'],
        ];
        // Match the existing shift navigation: this report is for HR/management.
        if ($staff) {
            $pages['no_shifts'] = ['No Shift Employees', '/shift/noShift.php'];
            $pages['shift_calendar'] = ['View Shift', '/shift/viewShift.php'];
        }
        // HR1 / HR2 / HR4 pages: offered only to people whose role grants the page's permission.
        foreach (hr_module_pages() as $page => [$title, , $path, $permission]) {
            if (self::permitted($permission)) {
                $pages[$page] = [$title, $path];
            }
        }
        // The public careers portal is open to everyone (applicants apply there).
        $pages['careers'] = ['Careers portal (open jobs)', '/careers/index.php'];

        $links = [];
        foreach ($pages as $page => [$title, $path]) {
            $file = realpath($this->root . $path);
            // A registered route must resolve to that actual file, never a symlink
            // outside the installation or an invented route from model output.
            if ($file !== false && $file === $this->root . $path && is_file($file)) {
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
