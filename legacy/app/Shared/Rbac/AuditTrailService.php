<?php

namespace Atiera\Shared\Rbac;

/**
 * Audit trail (read-only): the filters as a WHERE condition on user_audit_logs l, the entries for export,
 * one entry with the names behind its ids, the totals, and the user and module filter lists.
 */
final class AuditTrailService
{
    public const COLUMNS = 'l.audit_id, l.created_at, l.actor_user_id, l.target_user_id, l.action, l.action_group, l.module, l.description, l.status,
            l.actor_type, l.actor_name, l.actor_role, l.method, l.page, l.ip_address, l.user_agent';

    /** Has the audit table been upgraded (action groups)? */
    public function ready(): bool
    {
        return (bool) hr_one("SHOW COLUMNS FROM user_audit_logs LIKE 'action_group'");
    }

    /** Channel => label; "Mobile app" only once the mobile app has been used. */
    public function channels(): array
    {
        $mobileChannelUsed = false;
        try {
            $mobileChannelUsed = (bool) hr_val("SELECT 1 FROM user_audit_logs WHERE actor_type = 'mobile' LIMIT 1");
        } catch (\Throwable $error) {
            $mobileChannelUsed = false;
        }
        $channels = ['user' => 'Web'];
        if ($mobileChannelUsed) {
            $channels['mobile'] = 'Mobile app';
        }
        return $channels + ['external' => 'Outside system', 'system' => 'System', 'guest' => 'Not signed in', 'applicant' => 'Applicant'];
    }

    /** The filters (q, actor, module, group, status, channel, from, to) as [WHERE sql, params]. */
    public function where(array $filters, array $groups): array
    {
        $where = ['l.created_at >= ?', 'l.created_at < (? + INTERVAL 1 DAY)'];
        $params = [$filters['from'] . ' 00:00:00', $filters['to']];
        if ($filters['q'] !== '') {
            $like = '%' . $filters['q'] . '%';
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
        if ($filters['group'] !== '' && (isset($groups[$filters['group']]) || $filters['group'] === 'other')) {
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

    /** Entries matching the filters, newest first, at most $limit. */
    public function entries(string $whereSql, array $params, int $limit): array
    {
        return hr_all('SELECT ' . self::COLUMNS . " FROM user_audit_logs l WHERE $whereSql ORDER BY l.created_at DESC, l.audit_id DESC LIMIT $limit", $params);
    }

    /** One entry with its details decoded, and the names of the employees and users it mentions: [entry, names]. */
    public function entry(string $id): array
    {
        $names = ['employee' => [], 'user' => []];
        $entry = hr_one('SELECT ' . self::COLUMNS . ', l.details FROM user_audit_logs l WHERE l.audit_id = ?', [$id]);
        if (!$entry) {
            return [null, $names];
        }
        $entry['details'] = json_decode((string) $entry['details'], true) ?: [];
        // Show names next to the IDs in the entry.
        $employeeIds = [];
        array_walk_recursive($entry['details'], static function ($value, $key) use (&$employeeIds) {
            if ($key === 'employee_id' && is_scalar($value) && $value !== '') {
                $employeeIds[(string) $value] = true;
            }
        });
        if ($employeeIds) {
            $ids = array_slice(array_keys($employeeIds), 0, 50);
            foreach (hr_all("SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name FROM employees WHERE employee_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $row) {
                $names['employee'][$row['employee_id']] = $row['name'];
            }
        }
        $userIds = array_values(array_filter(array_unique([$entry['actor_user_id'], $entry['target_user_id']])));
        if ($userIds) {
            foreach (hr_all("SELECT u.user_id, u.username, TRIM(CONCAT(IFNULL(e.first_name, ''), ' ', IFNULL(e.last_name, ''))) AS name
                               FROM users u LEFT JOIN employees e ON e.user_id = u.user_id
                              WHERE u.user_id IN (" . implode(',', array_fill(0, count($userIds), '?')) . ')', $userIds) as $row) {
                $names['user'][$row['user_id']] = ($row['name'] !== '' ? $row['name'] : $row['username']) . ' (@' . $row['username'] . ')';
            }
        }
        return [$entry, $names];
    }

    /** Totals for the filters: entries, successful sign-ins, approvals and rejections, failures. */
    public function stats(string $whereSql, array $params, array $default): array
    {
        return hr_one("SELECT COUNT(*) AS total,
                            COALESCE(SUM(l.action_group = 'login' AND l.status = 'success'), 0) AS logins,
                            COALESCE(SUM(l.action_group IN ('approve', 'reject')), 0) AS decisions,
                            COALESCE(SUM(l.status = 'failed'), 0) AS failed
                       FROM user_audit_logs l WHERE $whereSql", $params) ?: $default;
    }

    /** user id => "Name · @username" for the user filter. */
    public function users(): array
    {
        $users = [];
        foreach (hr_all("SELECT u.user_id, u.username, TRIM(CONCAT(IFNULL(e.first_name, ''), ' ', IFNULL(e.last_name, ''))) AS name
                           FROM users u LEFT JOIN employees e ON e.user_id = u.user_id ORDER BY name, u.username") as $u) {
            $users[$u['user_id']] = ($u['name'] !== '' ? $u['name'] . ' · ' : '') . '@' . $u['username'];
        }
        return $users;
    }

    /** module => label for the module filter, including modules seen only in the log. */
    public function modules(): array
    {
        $modules = app_audit_module_labels();
        foreach (hr_all("SELECT DISTINCT module FROM user_audit_logs WHERE module IS NOT NULL AND module <> ''") as $m) {
            $modules[$m['module']] = $modules[$m['module']] ?? app_audit_module_label($m['module']);
        }
        asort($modules);
        return $modules;
    }
}
