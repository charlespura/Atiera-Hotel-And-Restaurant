<?php

namespace App\Shared\Rbac;

use App\Support\Db;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The audit trail page, read-only (legacy app/Shared/Rbac/AuditTrailService.php and the labels in app/System/audit.php):
 * the filters as a WHERE condition on user_audit_logs l, a page of entries, the entries for export, one entry with
 * the names behind its ids, the totals, and the user and module filter lists.
 */
final class AuditTrailService
{
    public const COLUMNS = 'l.audit_id, l.created_at, l.actor_user_id, l.target_user_id, l.action, l.action_group, l.module, l.description, l.status,
            l.actor_type, l.actor_name, l.actor_role, l.method, l.page, l.ip_address, l.user_agent';

    /** app_audit_groups(): group => label. */
    public const GROUPS = ['login' => 'Login', 'logout' => 'Logout', 'reject' => 'Reject / cancel', 'approve' => 'Approve', 'delete' => 'Delete', 'create' => 'Create', 'update' => 'Update'];

    /** app_audit_module_labels() */
    public const MODULES = [
        'auth' => 'Login & account', 'security' => 'Security', 'user' => 'User management', 'rbac' => 'Roles & permissions',
        'employee' => 'Employees', 'leave' => 'Leave', 'claims' => 'Claims', 'shift' => 'Shift & schedule',
        'timesheet' => 'Timesheet', 'time-attendance' => 'Time & attendance', 'time-check' => 'Clock in / out', 'timeAndattendance' => 'Time & attendance', 'timeCheck' => 'Clock in / out',
        'overtime' => 'Overtime & OB', 'recruitment' => 'Recruitment', 'applicants' => 'Applicants',
        'careers' => 'Careers portal', 'onboarding' => 'Onboarding', 'performance' => 'Performance',
        'recognition' => 'Recognition', 'competency' => 'Competencies', 'learning' => 'Learning',
        'training' => 'Training', 'succession' => 'Succession', 'ess' => 'Self-service', 'payroll' => 'Payroll',
        'compensation' => 'Compensation', 'benefits' => 'Benefits', 'diagnostics' => 'Diagnostic scheduling', 'separation' => 'Separation',
        'analytics' => 'HR analytics', 'announcements' => 'Announcements', 'administrative' => 'Administrative',
        'logistics' => 'LOG1 Logistics', 'financials' => 'FIN Financials', 'log1' => 'LOG1 Logistics', 'fin' => 'FIN Financials',
        'hotel' => 'CORE1 Hotel', 'core1' => 'CORE1 Hotel', 'restaurant' => 'CORE2 Restaurant', 'core2' => 'CORE2 Restaurant', 'fleet' => 'LOG2 Fleet', 'log2' => 'LOG2 Fleet', 'booking' => 'Booking page', 'staffing' => 'Staffing planner',
        'settings' => 'Settings', 'system' => 'System', 'api' => 'External API', 'mobileAppApi' => 'Mobile app',
        'chatbot' => 'Chatbot', 'export' => 'Exports (PDF / Excel)', 'syncOnlineToLocal' => 'Data sync', 'verify' => 'Document verification',
    ];

    public static function moduleLabel(?string $module): string
    {
        $module = (string) $module;

        return self::MODULES[$module] ?? ($module === '' ? 'Other' : ucfirst($module));
    }

    public static function groupLabel(?string $group): string
    {
        return self::GROUPS[(string) $group] ?? 'Other';
    }

    /** Has the audit table been upgraded (action groups)? */
    public function ready(): bool
    {
        return Schema::hasColumn('user_audit_logs', 'action_group');
    }

    /**
     * Channel => label; "Mobile app" only once the mobile app has been used.
     *
     * @return array<string, string>
     */
    public function channels(): array
    {
        try {
            $mobile = (bool) Db::val("SELECT 1 FROM user_audit_logs WHERE actor_type = 'mobile' LIMIT 1");
        } catch (Throwable) {
            $mobile = false;
        }

        return ['user' => 'Web'] + ($mobile ? ['mobile' => 'Mobile app'] : []) + ['external' => 'Outside system', 'system' => 'System', 'guest' => 'Not signed in', 'applicant' => 'Applicant'];
    }

    /**
     * The filters (q, actor, module, group, status, channel, from, to) as [WHERE sql, params].
     *
     * @param array<string, string> $filters
     * @return array{string, list<mixed>}
     */
    public function where(array $filters): array
    {
        $where = ['l.created_at >= ?', 'l.created_at < ?'];
        $params = [$filters['from'].' 00:00:00', CarbonImmutable::parse($filters['to'])->addDay()->format('Y-m-d').' 00:00:00'];
        if ($filters['q'] !== '') {
            $like = '%'.$filters['q'].'%';
            $where[] = '(l.description LIKE ? OR l.action LIKE ? OR l.actor_name LIKE ? OR l.page LIKE ? OR l.ip_address LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like);
        }
        if ($filters['actor'] !== '') {
            // What this person did, plus sign-in attempts on their account.
            $where[] = "(l.actor_user_id = ? OR (l.target_user_id = ? AND l.module = 'auth'))";
            array_push($params, $filters['actor'], $filters['actor']);
        }
        if ($filters['module'] !== '') {
            $where[] = 'l.module = ?';
            $params[] = $filters['module'];
        }
        if ($filters['group'] !== '' && (isset(self::GROUPS[$filters['group']]) || $filters['group'] === 'other')) {
            $where[] = 'l.action_group = ?';
            $params[] = $filters['group'];
        }
        if ($filters['status'] !== '') {
            $where[] = 'l.status = ?';
            $params[] = $filters['status'];
        }
        if ($filters['channel'] !== '') {
            $where[] = 'l.actor_type = ?';
            $params[] = $filters['channel'];
        }

        return [implode(' AND ', $where), $params];
    }

    /**
     * Entries matching the filters, newest first, at most $limit after skipping $offset.
     *
     * @param list<mixed> $params
     * @return list<array<string, mixed>>
     */
    public function entries(string $whereSql, array $params, int $limit, int $offset = 0): array
    {
        return Db::all('SELECT '.self::COLUMNS." FROM user_audit_logs l WHERE $whereSql ORDER BY l.created_at DESC, l.audit_id DESC LIMIT ".max(1, $limit).' OFFSET '.max(0, $offset), $params);
    }

    /**
     * One entry with its details decoded, and the names of the employees and users it mentions: [entry, names].
     *
     * @return array{array<string, mixed>|null, array<string, array<mixed>>}
     */
    public function entry(string $id): array
    {
        $names = ['employee' => [], 'user' => []];
        $entry = $id === '' ? null : Db::one('SELECT '.self::COLUMNS.', l.details FROM user_audit_logs l WHERE l.audit_id = ?', [$id]);
        if (! $entry) {
            return [null, $names];
        }
        $entry['details'] = json_decode((string) $entry['details'], true) ?: [];
        $employeeIds = [];
        array_walk_recursive($entry['details'], static function ($value, $key) use (&$employeeIds): void {
            if ($key === 'employee_id' && is_scalar($value) && $value !== '') {
                $employeeIds[(string) $value] = true;
            }
        });
        if ($employeeIds) {
            $ids = array_slice(array_keys($employeeIds), 0, 50);
            foreach (Db::all("SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name FROM employees WHERE employee_id IN (".implode(',', array_fill(0, count($ids), '?')).')', $ids) as $row) {
                $names['employee'][$row['employee_id']] = $row['name'];
            }
        }
        $userIds = array_values(array_filter(array_unique([$entry['actor_user_id'], $entry['target_user_id']])));
        if ($userIds) {
            foreach ($this->people($userIds) as $row) {
                $names['user'][$row['user_id']] = ($row['name'] !== '' ? $row['name'] : $row['username']).' (@'.$row['username'].')';
            }
        }

        return [$entry, $names];
    }

    /**
     * Totals for the filters: entries, successful sign-ins, approvals and rejections, failures.
     *
     * @param list<mixed> $params
     * @return array<string, int>
     */
    public function stats(string $whereSql, array $params): array
    {
        $row = Db::one("SELECT COUNT(*) AS total,
                               COALESCE(SUM(CASE WHEN l.action_group = 'login' AND l.status = 'success' THEN 1 ELSE 0 END), 0) AS logins,
                               COALESCE(SUM(CASE WHEN l.action_group IN ('approve', 'reject') THEN 1 ELSE 0 END), 0) AS decisions,
                               COALESCE(SUM(CASE WHEN l.status = 'failed' THEN 1 ELSE 0 END), 0) AS failed
                          FROM user_audit_logs l WHERE $whereSql", $params) ?? [];

        return array_map('intval', $row + ['total' => 0, 'logins' => 0, 'decisions' => 0, 'failed' => 0]);
    }

    /**
     * user id => "Name · @username" for the user filter.
     *
     * @return array<array-key, string>
     */
    public function users(): array
    {
        $users = [];
        foreach ($this->people() as $u) {
            $users[$u['user_id']] = ($u['name'] !== '' ? $u['name'].' · ' : '').'@'.$u['username'];
        }

        return $users;
    }

    /**
     * module => label for the module filter, including modules seen only in the log.
     *
     * @return array<array-key, string>
     */
    public function modules(): array
    {
        $modules = self::MODULES;
        foreach (Db::all("SELECT DISTINCT module FROM user_audit_logs WHERE module IS NOT NULL AND module <> ''") as $m) {
            $modules[$m['module']] ??= self::moduleLabel($m['module']);
        }
        asort($modules);

        return $modules;
    }

    /**
     * Users with their employee name ('' without one), by name then username; only $ids when given.
     *
     * @param list<mixed> $ids
     * @return list<array<string, mixed>>
     */
    private function people(?array $ids = null): array
    {
        return Db::all("SELECT u.user_id, u.username, TRIM(CONCAT(COALESCE(e.first_name, ''), ' ', COALESCE(e.last_name, ''))) AS name
                          FROM users u LEFT JOIN employees e ON e.user_id = u.user_id"
            .($ids ? ' WHERE u.user_id IN ('.implode(',', array_fill(0, count($ids), '?')).')' : '')
            .' ORDER BY name, u.username', $ids ?? []);
    }
}
