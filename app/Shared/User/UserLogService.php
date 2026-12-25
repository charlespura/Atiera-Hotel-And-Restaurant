<?php

namespace App\Shared\User;

use App\Support\Db;
use Carbon\CarbonImmutable;

/**
 * User log (legacy shared/user/user-log.php and its controller): successful and failed sign-ins per day for the last
 * 30 days, and every sign-in (who, roles, time, address, browser, result), newest first, one page at a time.
 * The SQL is portable: dates are counted in PHP and the roles come from a second query instead of GROUP_CONCAT.
 */
final class UserLogService
{
    public const DAYS = 30;

    public const STATUSES = ['SUCCESS' => 'Success', 'FAILED' => 'Failed', 'NOT_VERIFIED' => 'Not verified'];

    /** Sortable columns => SQL (the legacy table's sortable columns; "User info" sorted by username). */
    public const SORTS = ['user' => 'u.username', 'login' => 'l.login_time', 'logout' => 'l.logout_time', 'ip' => 'l.ip_address', 'browser' => 'l.user_agent', 'status' => 'l.login_status'];

    /**
     * Per day, oldest first: date, successful and failed sign-ins, over the last DAYS days including today; with the
     * 30-day totals and rates (legacy: "100.00" success and "0.00" failure when nobody tried).
     *
     * @return array<string, mixed>
     */
    public function activity(?CarbonImmutable $today = null): array
    {
        $today = ($today ?? CarbonImmutable::now())->startOfDay();
        $first = $today->subDays(self::DAYS - 1);
        $days = [];
        for ($d = $first; $d <= $today; $d = $d->addDay()) {
            $days[$d->format('Y-m-d')] = ['date' => $d->format('Y-m-d'), 'success' => 0, 'failed' => 0];
        }
        // Legacy counted from CURDATE() - INTERVAL 30 DAY, but only drew the last 30 days (today and 29 before).
        $rows = Db::all(
            "SELECT login_time, login_status FROM user_logins WHERE login_time >= ? AND login_status IN ('SUCCESS', 'FAILED')",
            [$first->format('Y-m-d 00:00:00')]
        );
        foreach ($rows as $row) {
            $day = substr((string) $row['login_time'], 0, 10);
            if (isset($days[$day])) {
                $days[$day][$row['login_status'] === 'SUCCESS' ? 'success' : 'failed']++;
            }
        }
        $success = array_sum(array_column($days, 'success'));
        $failed = array_sum(array_column($days, 'failed'));
        $attempts = $success + $failed;

        return [
            'days' => array_values($days),
            'success' => $success,
            'failed' => $failed,
            'success_rate' => $attempts > 0 ? number_format($success / $attempts * 100, 2) : '100.00',
            'failure_rate' => $attempts > 0 ? number_format($failed / $attempts * 100, 2) : '0.00',
        ];
    }

    /**
     * One page of sign-ins. $q matches every word against the user ID, username, first or last name, role name,
     * IP address, browser or result (legacy searched the same columns); $status narrows to one result.
     *
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function page(string $q, string $status, string $sort, string $dir, int $limit, int $offset): array
    {
        $where = [];
        $params = [];
        foreach (array_slice(preg_split('/\s+/', trim($q), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 5) as $word) {
            $like = '%'.$word.'%';
            $where[] = '(l.user_id LIKE ? OR u.username LIKE ? OR p.first_name LIKE ? OR p.last_name LIKE ? OR l.ip_address LIKE ? OR l.user_agent LIKE ? OR l.login_status LIKE ?'
                .' OR EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.role_id = ur.role_id WHERE ur.user_id = l.user_id AND r.name LIKE ?))';
            array_push($params, $like, $like, $like, $like, $like, $like, $like, $like);
        }
        if (isset(self::STATUSES[$status])) {
            $where[] = 'l.login_status = ?';
            $params[] = $status;
        }
        $from = 'user_logins l LEFT JOIN users u ON u.user_id = l.user_id LEFT JOIN user_profiles p ON p.user_id = l.user_id';
        $whereSql = $where ? ' WHERE '.implode(' AND ', $where) : '';
        $order = (self::SORTS[$sort] ?? 'l.login_time').' '.($dir === 'asc' ? 'ASC' : 'DESC').', l.log_id '.($dir === 'asc' ? 'ASC' : 'DESC');

        $total = (int) Db::val("SELECT COUNT(*) FROM $from$whereSql", $params);
        $rows = Db::all(
            "SELECT l.log_id, l.user_id, u.username, p.first_name, p.last_name, l.login_time, l.logout_time, l.ip_address, l.user_agent, l.login_status
             FROM $from$whereSql ORDER BY $order LIMIT ".max(1, $limit).' OFFSET '.max(0, $offset),
            $params
        );
        $roles = $this->roles(array_values(array_unique(array_filter(array_column($rows, 'user_id')))));
        foreach ($rows as &$row) {
            $row['full_name'] = trim(($row['first_name'] ?? '').' '.($row['last_name'] ?? ''));
            $row['roles'] = $roles[$row['user_id']] ?? '';
            unset($row['first_name'], $row['last_name']);
        }

        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * user_id => role names, alphabetical, joined with ", " (legacy GROUP_CONCAT ORDER BY r.name).
     *
     * @param list<mixed> $userIds
     * @return array<array-key, string>
     */
    private function roles(array $userIds): array
    {
        if (! $userIds) {
            return [];
        }
        $names = [];
        $marks = implode(', ', array_fill(0, count($userIds), '?'));
        foreach (Db::all("SELECT ur.user_id, r.name FROM user_roles ur JOIN roles r ON r.role_id = ur.role_id WHERE ur.user_id IN ($marks) ORDER BY r.name", $userIds) as $r) {
            $names[$r['user_id']][] = $r['name'];
        }

        return array_map(static fn (array $list): string => implode(', ', $list), $names);
    }
}
