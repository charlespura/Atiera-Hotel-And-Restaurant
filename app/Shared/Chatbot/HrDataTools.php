<?php

namespace App\Shared\Chatbot;

use App\Support\Db;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * A deliberately small, read-only interface between the chatbot and HR records.
 * Identity comes from the authenticated PHP session, never from tool arguments.
 */
class HrDataTools
{
    /** Unused: kept so the constructor matches the legacy one (every table is in one database). */
    private mixed $mainConn;

    private mixed $empConn;

    /** @var array<string, mixed> */
    private array $identity;

    private string $basePath;

    /** Scope of the tool being run; set per tool from its RBAC permission. */
    private string $scope;

    private ChatbotAccess $access;

    private ?HrModuleDataTools $modules = null;

    /** The RBAC permission whose scope limits each records tool (same as its page). */
    private const TOOL_PERMISSIONS = [
        'get_attendance' => 'attendance.view', 'get_attendance_anomalies' => 'attendance.view', 'get_absences' => 'attendance.view',
        'get_schedules' => 'schedule.view', 'get_employees_without_shifts' => 'schedule.view', 'get_shift_requests' => 'schedule.view',
        'get_leave_balances' => 'leave.view', 'get_leave_requests' => 'leave.view',
        'get_claims' => 'claims.view', 'get_timesheets' => 'timesheet.view',
        'get_employee_directory' => 'employee.view', 'get_departments' => 'employee.view', 'get_positions' => 'employee.view',
        'get_user_statistics' => 'employee.view', 'get_login_activity' => 'employee.view',
    ];

    /** @param array<string, mixed> $identity */
    public function __construct(mixed $mainConn, mixed $empConn, array $identity, string $basePath)
    {
        if (empty($identity['user_id']) || empty($identity['employee_id'])) {
            throw new InvalidArgumentException('An authenticated employee is required.');
        }
        $this->mainConn = $mainConn;
        $this->empConn = $empConn;
        $this->identity = $identity;
        $this->basePath = rtrim($basePath, '/');
        $this->access = ChatbotAccess::fromIdentity($identity);
        $this->scope = $this->access->overall();

        $this->modules = new HrModuleDataTools($identity, $this->access);
    }

    /** @return list<array<string, mixed>> */
    public function definitions(): array
    {
        $employee = [
            'employee_name' => ['type' => 'string', 'description' => 'Optional employee full name or name fragment. Access remains restricted by the signed-in user.'],
            'self_only' => ['type' => 'boolean', 'description' => 'Set true for questions about me, my, or myself, including when the signed-in user is an administrator.'],
        ];
        $paging = [
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 25, 'description' => 'Maximum records to return; defaults to 10.'],
            'offset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 1000, 'description' => 'Skip records already returned; defaults to 0.'],
        ];
        $dates = [
            'start_date' => ['type' => 'string', 'description' => 'Inclusive start, YYYY-MM-DD. Resolve relative dates using the current Asia/Manila date supplied in the system message.'],
            'end_date' => ['type' => 'string', 'description' => 'Inclusive end, YYYY-MM-DD. Preserve both endpoints in date-range questions.'],
        ];
        $status = ['status' => ['type' => 'string', 'description' => 'Optional exact status, such as Pending, Approved, Rejected, Submitted, Paid, Cancelled, or Initiated.']];
        $tools = [];
        $add = static function (string $name, string $description, array $properties) use (&$tools): void {
            $tools[] = ['type' => 'function', 'function' => [
                'name' => $name,
                'description' => $description,
                'parameters' => ['type' => 'object', 'properties' => $properties ?: (object) [], 'additionalProperties' => false],
            ]];
        };
        $add('get_my_profile', 'Get the signed-in employee name, role, department, and position. Private contact, birth, and salary details are excluded.', []);
        $add('get_attendance', 'Read clock-in/out and hours worked with accurate record/employee counts. Defaults to today when dates are omitted.', array_merge($employee, $dates, $paging));
        $add('get_schedules', 'Read assigned schedules and off days, shift times, and counts. Defaults to today when dates are omitted.', array_merge($employee, $dates, $paging));
        $add('get_employees_without_shifts', 'Find employees who have NO assigned shift anywhere in the entire inclusive date range. Defaults to today. This does not mean missing at least one day. Use its verified report_url when present; the no-shift report is not the Shift Requests page.', array_merge($employee, $dates, $paging));
        $add('get_leave_balances', 'Read allocated, used, and remaining leave days. Set self_only true for my leave balance.', array_merge($employee, $paging));
        $add('get_leave_requests', 'Read leave requests and exact status counts, optionally overlapping an inclusive date range. Reasons and attachments are excluded.', array_merge($employee, $dates, $status, $paging));
        $add('get_shift_requests', 'Read shift change requests, optionally by status and date range, with exact counts.', array_merge($employee, $dates, $status, $paging));
        $add('get_claims', 'Read reimbursement claim statuses, reference numbers, and creation dates with exact counts. Monetary amounts and attachments require the Claims page and are unavailable to the chatbot.', array_merge($employee, $dates, $status, $paging));
        $add('get_timesheets', 'Read timesheet periods, hours and statuses with exact counts, optionally overlapping a date range.', array_merge($employee, $dates, $status, $paging));
        $add('get_employee_directory', 'Find or count accessible employees by name. Returns only name, department and position; employees see themselves and managers see their department.', array_merge($employee, ['department' => ['type' => 'string', 'description' => 'Optional department code or name, e.g. HR3.']], $paging));
        $add('get_departments', 'List/count departments visible within the signed-in employee access scope.', $paging);
        $add('get_positions', 'List/count positions visible within the signed-in employee access scope.', $paging);
        $add('get_attendance_anomalies', 'Read recorded attendance anomaly categories and dates. Excludes private explanations. Date filters are optional.', array_merge($employee, $dates, $paging));
        $add('get_absences', 'Find individual scheduled workdays without a recorded clock-in. Excludes off days, future days, cancelled schedules and approved leave. These are review candidates, not confirmed absences; today is still pending.', array_merge($employee, $dates, $paging));
        $add('get_holidays', 'Read the shared active holiday calendar. Defaults to upcoming holidays; explicit dates search the inclusive range.', array_merge($dates, $paging));
        $add('get_user_statistics', 'Read counts of accessible employee-linked user accounts, active/verified accounts and Discord connections. Only Admin can additionally see global account totals. No account identifiers or contact details are returned.', $employee);
        $add('get_login_activity', 'Read accessible employees last login times or top successful login counts. Excludes IP addresses, email, usernames, device details and session information.', array_merge($employee, $dates, $paging, [
            'mode' => ['type' => 'string', 'enum' => ['recent', 'top'], 'description' => 'recent returns last-login times; top ranks employees by successful login events. Defaults to recent.'],
        ]));
        $add('get_navigation_link', 'Get a verified internal page link. Links do not submit forms, modify records, or bypass the page access checks.', [
            // ChatbotEvaluation builds this class without its constructor, so $access may be missing.
            // @phpstan-ignore isset.initializedProperty
            'page' => ['type' => 'string', 'enum' => array_keys((new ChatbotNavigation($this->basePath))->links(isset($this->access) ? $this->access->overall() : $this->scope))],
        ]);
        // HR1, HR2, HR4 and Administrative records, limited to the datasets this user's roles allow.
        if ($this->modules !== null && ($module = $this->modules->definition()) !== null) {
            $tools[] = $module;
        }

        return $tools;
    }

    /**
     * @param array<mixed> $arguments
     * @return array<string, mixed>
     */
    public function execute(string $name, array $arguments): array
    {
        try {
            $definitions = $this->definitions();
            $definition = null;
            foreach ($definitions as $candidate) {
                if ($candidate['function']['name'] === $name) {
                    $definition = $candidate['function'];
                    break;
                }
            }
            if ($definition === null) {
                throw new InvalidArgumentException('Unknown HR tool.');
            }
            $allowed = (array) $definition['parameters']['properties'];
            if (array_diff(array_keys($arguments), array_keys($allowed))) {
                throw new InvalidArgumentException('Unsupported tool arguments. Identity and access scope cannot be supplied.');
            }
            $this->validateArguments($arguments);
            if ($name === HrModuleDataTools::NAME) {
                return $this->modules->execute($arguments);
            }
            // Each tool reads only what its RBAC permission allows (own, department or all).
            $this->scope = isset(self::TOOL_PERMISSIONS[$name]) ? $this->access->scope(self::TOOL_PERMISSIONS[$name]) : $this->access->overall();
            switch ($name) {
                case 'get_my_profile': return $this->profile();
                case 'get_navigation_link': return $this->navigation($arguments);
                case 'get_departments': return $this->directoryGroups('departments', $arguments);
                case 'get_positions': return $this->directoryGroups('positions', $arguments);
                case 'get_employee_directory': return $this->directory($arguments);
                case 'get_employees_without_shifts': return $this->withoutShifts($arguments);
                case 'get_holidays': return $this->holidays($arguments);
                case 'get_user_statistics': return $this->userStatistics($arguments);
                case 'get_login_activity': return $this->loginActivity($arguments);
                default: return $this->records($name, $arguments);
            }
        } catch (InvalidArgumentException $error) {
            return ['success' => false, 'error' => $error->getMessage()];
        } catch (Throwable $error) {
            // Database errors must not expose SQL, connection details, or HR data.
            error_log('Chatbot HR tool failed: '.$name.' ('.get_class($error).')');

            return ['success' => false, 'error' => 'HR records are temporarily unavailable. Please use the relevant system page or try again.'];
        }
    }

    /** @param array<mixed> $arguments */
    private function validateArguments(array $arguments): void
    {
        foreach (['employee_name', 'department', 'status', 'page', 'start_date', 'end_date', 'mode'] as $key) {
            if (array_key_exists($key, $arguments) && (! is_string($arguments[$key]) || strlen($arguments[$key]) > 160)) {
                throw new InvalidArgumentException('Invalid '.$key.'.');
            }
        }
        if (array_key_exists('self_only', $arguments) && ! is_bool($arguments['self_only'])) {
            throw new InvalidArgumentException('self_only must be true or false.');
        }
        foreach (['limit' => [1, 25], 'offset' => [0, 1000]] as $key => $bounds) {
            if (array_key_exists($key, $arguments) && (! is_int($arguments[$key]) || $arguments[$key] < $bounds[0] || $arguments[$key] > $bounds[1])) {
                throw new InvalidArgumentException('Invalid '.$key.'.');
            }
        }
        foreach (['start_date', 'end_date'] as $key) {
            if (array_key_exists($key, $arguments)) {
                $this->date($arguments[$key]);
            }
        }
        if (isset($arguments['start_date'], $arguments['end_date']) && $arguments['start_date'] > $arguments['end_date']) {
            throw new InvalidArgumentException('start_date must be on or before end_date. Ask the user to clarify the date range.');
        }
    }

    private function date(mixed $value): string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
            throw new InvalidArgumentException('Dates must use YYYY-MM-DD.');
        }
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('Asia/Manila'));
        if (! $parsed || $parsed->format('Y-m-d') !== $value || ! checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))) {
            throw new InvalidArgumentException('The date does not exist. Ask the user for a valid date.');
        }

        return $value;
    }

    /**
     * @param array<mixed> $arguments
     * @return array<string, mixed>|null
     */
    private function dateRange(array $arguments, bool $defaultToday): ?array
    {
        $start = $arguments['start_date'] ?? $arguments['end_date'] ?? null;
        $end = $arguments['end_date'] ?? $arguments['start_date'] ?? null;
        if ($start === null && $defaultToday) {
            $start = $end = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
        }

        return $start === null ? null : ['start_date' => $start, 'end_date' => $end];
    }

    /**
     * Both sides of every HR join share this same server-selected scope.
     *
     * @param array<mixed> $arguments
     * @return array{list<string>, list<string>}
     */
    private function access(array $arguments): array
    {
        $conditions = [];
        $params = [];
        if ($this->scope === 'self' || ($arguments['self_only'] ?? false)) {
            $conditions[] = 'e.employee_id = ?';
            $params[] = (string) $this->identity['employee_id'];
        } elseif ($this->scope === 'department') {
            $conditions[] = 'e.department_id = ?';
            $params[] = (string) $this->identity['department_id'];
        }
        $name = trim($arguments['employee_name'] ?? '');
        if ($name !== '') {
            // A name fragment, or an exact employee code such as EMP-010.
            $conditions[] = "(LOCATE(LOWER(?), LOWER(CONCAT(e.first_name, ' ', e.last_name))) > 0 OR LOWER(e.employee_code) = LOWER(?))";
            $params[] = $name;
            $params[] = $name;
        }
        $department = trim((string) ($arguments['department'] ?? ''));
        if ($department !== '') {
            $conditions[] = 'EXISTS (SELECT 1 FROM departments dd WHERE dd.department_id = e.department_id AND (LOWER(dd.code) = LOWER(?) OR LOWER(TRIM(dd.name)) = LOWER(?)))';
            $params[] = $department;
            $params[] = $department;
        }

        return [$conditions ?: ['1 = 1'], $params];
    }

    /** @return array<string, mixed> */
    private function profile(): array
    {
        $rows = $this->rows(
            $this->empConn,
            "SELECT CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
            d.name AS department, p.title AS position FROM employees e
            LEFT JOIN departments d ON d.department_id = e.department_id
            LEFT JOIN positions p ON p.position_id = e.position_id WHERE e.employee_id = ? AND e.user_id = ? LIMIT 1",
            [(string) $this->identity['employee_id'], (string) $this->identity['user_id']]
        );

        return ['success' => true, 'scope' => 'self', 'profile' => $rows ? array_merge($rows[0], ['role' => (string) ($this->identity['role'] ?? 'Employee')]) : null];
    }

    /**
     * @param array<mixed> $arguments
     * @return array<string, bool|string>
     */
    private function navigation(array $arguments): array
    {
        return (new ChatbotNavigation($this->basePath))->resolve($arguments['page'] ?? '', $this->scope);
    }

    /**
     * @param array<mixed> $arguments
     * @return array<string, mixed>
     */
    private function directory(array $arguments): array
    {
        [$conditions, $params] = $this->access($arguments);
        $from = 'FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id LEFT JOIN positions p ON p.position_id = e.position_id';

        return $this->listing($this->empConn, "CONCAT(e.first_name, ' ', e.last_name) AS employee_name, d.name AS department, p.title AS position", $from, $conditions, $params, 'e.first_name, e.last_name, e.employee_id', $arguments);
    }

    /**
     * @param array<mixed> $arguments
     * @return array<string, mixed>
     */
    private function directoryGroups(string $kind, array $arguments): array
    {
        [$conditions, $params] = $this->access([]);
        $isDepartment = $kind === 'departments';
        $table = $isDepartment ? 'departments' : 'positions';
        $id = $isDepartment ? 'department_id' : 'position_id';
        $label = $isDepartment ? 'name' : 'title';
        // For restricted roles, show only groups containing accessible employees.
        $where = $this->scope === 'all' ? ['1 = 1'] : ['EXISTS (SELECT 1 FROM employees e WHERE e.'.$id.' = g.'.$id.' AND '.implode(' AND ', $conditions).')'];
        $result = $this->listing($this->empConn, 'g.code, g.'.$label.' AS name', 'FROM '.$table.' g', $where, $params, 'g.'.$label.', g.'.$id, $arguments);
        $result['category'] = $kind;

        return $result;
    }

    /**
     * @param array<mixed> $arguments
     * @return array<string, mixed>
     */
    private function holidays(array $arguments): array
    {
        $range = $this->dateRange($arguments, false);
        $conditions = ["(h.status = 'Active' OR h.status IS NULL)"];
        $params = [];
        if ($range === null) {
            $conditions[] = 'h.holiday_date >= ?';
            $params[] = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
        } else {
            $conditions[] = 'h.holiday_date BETWEEN ? AND ?';
            $params = [$range['start_date'], $range['end_date']];
        }
        $result = $this->listing(
            $this->mainConn,
            'h.holiday_name, h.holiday_date, ht.type_name AS holiday_type, ht.is_paid',
            'FROM holidays h JOIN holiday_types ht ON ht.holiday_type_id = h.holiday_type_id',
            $conditions,
            $params,
            'h.holiday_date, h.holiday_id',
            $arguments
        );
        $result['scope'] = 'shared_calendar';
        if ($range !== null) {
            $result['date_range'] = $range;
        }

        return $result;
    }

    /**
     * @param array<mixed> $arguments
     * @return array<string, mixed>
     */
    private function userStatistics(array $arguments): array
    {
        [$conditions, $params] = $this->access($arguments);
        $where = ' WHERE '.implode(' AND ', $conditions);
        $employee = 'employees e';
        $counts = $this->rows($this->mainConn, 'SELECT COUNT(*) AS employee_linked_accounts, COALESCE(SUM(u.is_active = 1), 0) AS active_linked_accounts, COALESCE(SUM(u.is_verified = 1), 0) AS verified_linked_accounts FROM users u JOIN '.$employee.' ON e.user_id = u.user_id'.$where, $params)[0];
        $discord = $this->rows($this->mainConn, 'SELECT COUNT(DISTINCT e.employee_id) AS total FROM employee_discord ed JOIN '.$employee.' ON e.employee_id = ed.employee_id'.$where, $params)[0];
        $counts['discord_connected_employees'] = $discord['total'];
        foreach ($counts as $key => $value) {
            $counts[$key] = (int) $value;
        }
        $result = ['success' => true, 'scope' => ($arguments['self_only'] ?? false) ? 'self' : $this->scope, 'statistics' => $counts];
        // Unlinked accounts are outside employee/department scope. Only users who
        // manage user accounts for the whole system may see these aggregate totals.
        if ($this->access->granted('user.manage') === 'all' && ! ($arguments['self_only'] ?? false) && trim($arguments['employee_name'] ?? '') === '') {
            $global = $this->rows($this->mainConn, 'SELECT COUNT(*) AS total_users, COALESCE(SUM(is_active = 1), 0) AS active_users, COALESCE(SUM(is_verified = 1), 0) AS verified_users FROM users')[0];
            foreach ($global as $key => $value) {
                $global[$key] = (int) $value;
            }
            $result['global_account_totals'] = $global;
        }

        return $result;
    }

    /**
     * @param array<mixed> $arguments
     * @return array<string, mixed>
     */
    private function loginActivity(array $arguments): array
    {
        $mode = $arguments['mode'] ?? 'recent';
        if (! in_array($mode, ['recent', 'top'], true)) {
            throw new InvalidArgumentException('Choose recent or top login activity.');
        }
        [$conditions, $params] = $this->access($arguments);
        $range = $this->dateRange($arguments, false);
        $employee = 'employees e';
        $dateColumn = $mode === 'top' ? 'l.login_time' : 'u.last_login';
        if ($range !== null) {
            $conditions[] = 'DATE('.$dateColumn.') BETWEEN ? AND ?';
            $params[] = $range['start_date'];
            $params[] = $range['end_date'];
        }
        if ($mode === 'recent') {
            $conditions[] = 'u.last_login IS NOT NULL';
            $result = $this->listing(
                $this->mainConn,
                "CONCAT(e.first_name, ' ', e.last_name) AS employee_name, u.last_login",
                'FROM users u JOIN '.$employee.' ON e.user_id = u.user_id',
                $conditions,
                $params,
                'u.last_login DESC, e.employee_id',
                $arguments
            );
        } else {
            $conditions[] = "l.login_status = 'SUCCESS'";
            $from = 'FROM user_logins l JOIN '.$employee.' ON e.user_id = l.user_id';
            $where = ' WHERE '.implode(' AND ', $conditions);
            $counts = $this->rows($this->mainConn, 'SELECT COUNT(DISTINCT l.user_id) AS total, COUNT(*) AS successful_login_events '.$from.$where, $params)[0];
            $limit = $arguments['limit'] ?? 10;
            $offset = $arguments['offset'] ?? 0;
            $records = $this->rows($this->mainConn, "SELECT CONCAT(e.first_name, ' ', e.last_name) AS employee_name, COUNT(*) AS successful_logins, MAX(l.login_time) AS last_login ".$from.$where.' GROUP BY l.user_id, e.employee_id, e.first_name, e.last_name ORDER BY successful_logins DESC, e.first_name, e.last_name, e.employee_id LIMIT ? OFFSET ?', array_merge($params, [$limit, $offset]));
            foreach ($records as &$record) {
                $record['successful_logins'] = (int) $record['successful_logins'];
            }
            unset($record);
            $total = (int) $counts['total'];
            $result = ['success' => true, 'scope' => ($arguments['self_only'] ?? false) ? 'self' : $this->scope,
                'total' => $total, 'returned' => count($records), 'offset' => $offset,
                'truncated' => $total > $offset + count($records), 'records' => $records,
                'successful_login_events' => (int) $counts['successful_login_events']];
        }
        $result['mode'] = $mode;
        if ($range !== null) {
            $result['date_range'] = $range;
        }

        return $result;
    }

    /**
     * @param array<mixed> $arguments
     * @return array<string, mixed>
     */
    private function withoutShifts(array $arguments): array
    {
        [$conditions, $params] = $this->access($arguments);
        $range = $this->dateRange($arguments, true);
        $conditions[] = 'NOT EXISTS (SELECT 1 FROM employee_schedules es WHERE es.employee_id = e.employee_id AND es.shift_id IS NOT NULL AND es.work_date BETWEEN ? AND ?)';
        $params[] = $range['start_date'];
        $params[] = $range['end_date'];
        $result = $this->listing($this->mainConn, "CONCAT(e.first_name, ' ', e.last_name) AS employee_name", 'FROM '.'employees e', $conditions, $params, 'e.first_name, e.last_name, e.employee_id', $arguments);
        $result['date_range'] = $range;
        $result['meaning'] = 'Employees with zero assigned shifts in the entire inclusive date range.';
        $navigation = new ChatbotNavigation($this->basePath);
        $report = $navigation->resolve('no_shifts', $this->scope);
        if ($report['success']) {
            $url = $report['url'].'?'.http_build_query($range, '', '&', PHP_QUERY_RFC3986);
            if ($navigation->allows($url, $this->scope)) {
                $result['report_url'] = $url;
                $result['report_title'] = $report['title'];
                $result['report_meaning'] = 'Related report: employees with missing schedule records on at least one selected day. Its rules can differ from this zero-assigned-shifts result; employee name filters are not applied automatically.';
            }
        }

        return $result;
    }

    /**
     * @param array<mixed> $arguments
     * @return array<string, mixed>
     */
    private function records(string $name, array $arguments): array
    {
        [$conditions, $params] = $this->access($arguments);
        $range = $this->dateRange($arguments, in_array($name, ['get_attendance', 'get_schedules', 'get_absences'], true));
        $employee = 'employees e';
        $fields = "CONCAT(e.first_name, ' ', e.last_name) AS employee_name, ";
        $statusColumn = null;
        $summaryFields = null;
        switch ($name) {
            case 'get_attendance':
                $from = 'FROM attendance a JOIN '.$employee.' ON e.user_id = a.user_id';
                $fields .= 'a.clock_in, a.clock_out, a.hours_worked, a.break_violation';
                $order = 'a.clock_in DESC, a.attendance_id';
                $dateStart = $dateEnd = 'DATE(a.clock_in)';
                $summaryFields = 'COUNT(DISTINCT a.user_id) AS employees_clocked_in, COALESCE(SUM(a.hours_worked), 0) AS total_hours';
                break;
            case 'get_schedules':
                $from = 'FROM employee_schedules r JOIN '.$employee.' ON e.employee_id = r.employee_id LEFT JOIN shifts s ON s.shift_id = r.shift_id';
                if ($this->scope === 'self') {
                    $conditions[] = ChatbotHr3::rosterPublishedSql('r'); // staff see a week once the manager publishes it
                }
                $fields .= 'r.work_date, r.status, s.shift_code, s.name AS shift_name, s.start_time, s.end_time';
                $order = 'r.work_date DESC, e.first_name, e.last_name, r.schedule_id';
                $dateStart = $dateEnd = 'r.work_date';
                $summaryFields = 'SUM(CASE WHEN r.shift_id IS NOT NULL THEN 1 ELSE 0 END) AS assigned_shifts, SUM(CASE WHEN r.shift_id IS NULL THEN 1 ELSE 0 END) AS off_days';
                break;
            case 'get_leave_balances':
                $from = 'FROM employee_leave_balance r JOIN '.$employee.' ON e.employee_id = r.employee_id JOIN leave_types lt ON lt.leave_type_id = r.leave_type_id';
                $fields .= 'lt.leave_name, r.total_days, r.used_days, (r.total_days - r.used_days) AS remaining_days';
                $conditions[] = "(lt.gender = 'Both' OR lt.gender = e.gender)";
                $conditions[] = 'r.year = YEAR(CURDATE())'; // one balance per year: this year's
                $order = 'e.first_name, e.last_name, lt.leave_name, r.id';
                $dateStart = $dateEnd = null;
                break;
            case 'get_leave_requests':
                $from = 'FROM leave_requests r JOIN '.$employee.' ON e.employee_id = r.employee_id JOIN leave_types lt ON lt.leave_type_id = r.leave_type_id';
                $fields .= 'lt.leave_name, r.start_date, r.end_date, r.total_days, r.status';
                $order = 'r.created_at DESC, r.leave_request_id';
                $dateStart = 'r.start_date';
                $dateEnd = 'r.end_date';
                $statusColumn = 'r.status';
                break;
            case 'get_shift_requests':
                $from = 'FROM employee_shift_requests r JOIN '.$employee.' ON e.employee_id = r.employee_id LEFT JOIN request_statuses rs ON rs.status_id = r.status_id LEFT JOIN request_types rt ON rt.type_id = r.request_type_id LEFT JOIN shifts s ON s.shift_id = r.shift_id';
                $fields .= 'r.request_date, rt.type_name AS request_type, rs.status_name AS status, s.shift_code';
                $order = 'r.created_at DESC, r.request_id';
                $dateStart = $dateEnd = 'r.request_date';
                $statusColumn = 'rs.status_name';
                break;
            case 'get_claims':
                $from = 'FROM claims r JOIN '.$employee.' ON e.employee_id = r.employee_id LEFT JOIN claim_event_types ct ON ct.event_type_id = r.event_type_id';
                $fields .= 'r.reference_id, ct.event_name AS claim_type, r.status, r.created_at';
                $order = 'r.created_at DESC, r.claim_id';
                $dateStart = $dateEnd = 'DATE(r.created_at)';
                $statusColumn = 'r.status';
                break;
            case 'get_timesheets':
                $from = 'FROM timesheet r JOIN '.$employee.' ON e.user_id = r.user_id';
                $fields .= 'r.period_start, r.period_end, r.total_hours, r.break_hours, r.overtime_hours, r.undertime_hours, r.late_minutes, r.status';
                $order = 'r.period_start DESC, r.timesheet_id';
                $dateStart = 'r.period_start';
                $dateEnd = 'r.period_end';
                $statusColumn = 'r.status';
                break;
            case 'get_attendance_anomalies':
                // Attendance exceptions (app/Hr3/TimeAttendance/exceptions.php); employee notes and decision notes stay private.
                $from = 'FROM attendance_exceptions r JOIN '.$employee.' ON e.employee_id = r.employee_id';
                $fields .= 'r.work_date, r.type, r.summary AS anomalies, r.status';
                $order = 'r.work_date DESC, r.exception_id';
                $dateStart = $dateEnd = 'r.work_date';
                $statusColumn = 'r.status';
                break;
            case 'get_absences':
                $from = 'FROM employee_schedules r JOIN '.$employee.' ON e.employee_id = r.employee_id LEFT JOIN shifts s ON s.shift_id = r.shift_id';
                $fields .= 'r.work_date, s.shift_code, s.start_time, s.end_time';
                $conditions[] = "r.status = 'scheduled' AND r.shift_id IS NOT NULL";
                $conditions[] = 'r.work_date <= ?';
                $params[] = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
                $conditions[] = 'NOT EXISTS (SELECT 1 FROM attendance a WHERE a.schedule_id = r.schedule_id AND a.clock_in IS NOT NULL)';
                $conditions[] = "NOT EXISTS (SELECT 1 FROM leave_requests lr WHERE lr.employee_id = e.employee_id AND lr.status = 'Approved' AND r.work_date BETWEEN lr.start_date AND lr.end_date)";
                $order = 'r.work_date DESC, e.first_name, e.last_name, r.schedule_id';
                $dateStart = $dateEnd = 'r.work_date';
                break;
            default:
                throw new InvalidArgumentException('Unknown HR record tool.');
        }
        if ($range !== null && $dateStart !== null) {
            $conditions[] = $dateStart.' <= ? AND '.$dateEnd.' >= ?';
            $params[] = $range['end_date'];
            $params[] = $range['start_date'];
        }
        $status = trim($arguments['status'] ?? '');
        if ($status !== '' && $statusColumn !== null) {
            $allowed = ['pending', 'approved', 'rejected', 'cancelled', 'initiated', 'submitted', 'paid'];
            if (! in_array(strtolower($status), $allowed, true)) {
                throw new InvalidArgumentException('Unsupported status.');
            }
            $conditions[] = 'LOWER('.$statusColumn.') = LOWER(?)';
            $params[] = $status;
        }
        $result = $this->listing($this->mainConn, $fields, $from, $conditions, $params, $order, $arguments);
        if ($range !== null) {
            $result['date_range'] = $range;
        }
        if ($statusColumn !== null) {
            $counts = $this->rows($this->mainConn, 'SELECT '.$statusColumn.' AS status, COUNT(*) AS total '.$from.' WHERE '.implode(' AND ', $conditions).' GROUP BY '.$statusColumn, $params);
            $result['status_counts'] = [];
            foreach ($counts as $row) {
                $result['status_counts'][(string) ($row['status'] ?? 'Unknown')] = (int) $row['total'];
            }
        }
        if ($summaryFields !== null) {
            $summary = $this->rows($this->mainConn, 'SELECT '.$summaryFields.' '.$from.' WHERE '.implode(' AND ', $conditions), $params)[0];
            foreach ($summary as $key => $value) {
                $summary[$key] = $key === 'total_hours' ? (float) $value : (int) $value;
            }
            $result['summary'] = $summary;
        }
        if ($name === 'get_claims') {
            $result['amounts_available'] = false;
            $result['amounts_note'] = 'Open the Claims page and complete its normal amount verification to view monetary values.';
        }
        if ($name === 'get_attendance_anomalies') {
            foreach ($result['records'] as &$record) {
                $types = json_decode($record['anomalies'] ?? '[]', true);
                $record['anomaly_types'] = is_array($types) ? array_slice(array_values(array_filter($types, 'is_string')), 0, 16) : [];
                foreach ($record['anomaly_types'] as &$type) {
                    $type = substr($type, 0, 160);
                }
                unset($type, $record['anomalies']);
            }
            unset($record);
        }
        if ($name === 'get_absences') {
            $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
            foreach ($result['records'] as &$record) {
                $record['review_status'] = $record['work_date'] === $today ? 'Pending: today has not finished' : 'Missing clock-in: review required';
                $record['confirmed_absence'] = false;
            }
            unset($record);
            $result['meaning'] = 'Scheduled workdays with no recorded clock-in, excluding off/future days, cancelled schedules, and approved leave. These are review candidates, not final absence decisions.';
        }

        return $result;
    }

    /**
     * @param list<string> $conditions
     * @param list<mixed> $params
     * @param array<mixed> $arguments
     * @return array<string, mixed>
     */
    private function listing(mixed $connection, string $fields, string $from, array $conditions, array $params, string $order, array $arguments): array
    {
        $where = ' WHERE '.implode(' AND ', $conditions);
        $count = $this->rows($connection, 'SELECT COUNT(*) AS total '.$from.$where, $params);
        $total = (int) ($count[0]['total'] ?? 0);
        $limit = $arguments['limit'] ?? 10;
        $offset = $arguments['offset'] ?? 0;
        $records = $this->rows($connection, 'SELECT '.$fields.' '.$from.$where.' ORDER BY '.$order.' LIMIT ? OFFSET ?', array_merge($params, [$limit, $offset]));

        return ['success' => true, 'scope' => ($arguments['self_only'] ?? false) ? 'self' : $this->scope,
            'total' => $total, 'returned' => count($records), 'offset' => $offset,
            'truncated' => $total > $offset + count($records), 'records' => $records];
    }

    /**
     * @param list<mixed> $params
     * @return list<array<string, mixed>>
     */
    private function rows(mixed $connection, string $sql, array $params = []): array
    {
        try {
            return Db::all($sql, $params);
        } catch (Throwable $error) {
            throw new RuntimeException('Unable to read HR records.', 0, $error);
        }
    }
}
