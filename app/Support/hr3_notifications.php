<?php
/**
 * HR3 notifications, sent from PHP at the moment something happens. They used to come from database
 * triggers, which were not saved in this project, wrote one notification per database row, could not tell
 * who acted (so admins were told about their own changes) and sent everything to every admin.
 *
 * Rules (docs/hr3-notifications.md):
 *   - The employee hears about decisions and changes that concern them.
 *   - Approvers hear about work waiting for them: users whose HR3 permission covers the employee's
 *     department (scope "all", or "department" in that department), like hr_notify_permission().
 *   - Nobody is told about their own action ($actor).
 *   - One message per action. Schedule changes are merged into one message per employee per week.
 *   - 'alerts' => false keeps a notification in the bell only (no email, Discord or mobile alert).
 *
 * Self-contained on purpose: old HR3 pages, mobile APIs and the Discord bot include it, so it opens its own
 * database connections and does not load hr.php (which would change their time zone and helpers).
 * A failing notification is logged and never breaks the action that caused it.
 */
require_once dirname(__DIR__, 2) . '/bootstrap/paths.php';

/** Connection to the 'main' (HR3) or 'employee' database, from config/database/*.php. */
function hr3n_db(string $which = 'main'): mysqli
{
    static $connections = [];
    if (!isset($connections[$which])) {
        $hr3DbConfigOnly = true;
        $config = require HR3_ROOT . '/config/database/' . ($which === 'employee' ? 'employee' : 'main') . '.php';
        $connections[$which] = new mysqli($config['host'], $config['user'], $config['pass'], $config['db']);
        $connections[$which]->set_charset('utf8mb4');
    }
    return $connections[$which];
}

/** Quoted database name, for queries that join both databases. */
function hr3n_db_name(string $which): string
{
    static $names = [];
    if (!isset($names[$which])) {
        $hr3DbConfigOnly = true;
        $config = require HR3_ROOT . '/config/database/' . ($which === 'employee' ? 'employee' : 'main') . '.php';
        $names[$which] = '`' . preg_replace('/[^A-Za-z0-9_]/', '', (string) $config['db']) . '`';
    }
    return $names[$which];
}

/** Rows of a prepared query on a connection (all parameters as strings). */
function hr3n_rows(mysqli $db, string $sql, array $params = []): array
{
    $stmt = $db->prepare($sql);
    if ($params) {
        $stmt->bind_param(str_repeat('s', count($params)), ...array_map(static fn ($p) => $p === null ? null : (string) $p, $params));
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $rows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    $stmt->close();
    return $rows;
}

/** The signed-in web user, if any. Mobile APIs and the Discord bot pass their user explicitly. */
function hr3_actor(): ?string
{
    return session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['user_id']) ? (string) $_SESSION['user_id'] : null;
}

/** [user_id, department_id, name] of an employee, or null. */
function hr3_employee_info(?string $employeeId): ?array
{
    if (!$employeeId) {
        return null;
    }
    static $cache = [];
    if (!array_key_exists($employeeId, $cache)) {
        $row = hr3n_rows(hr3n_db('employee'), "SELECT user_id, department_id, TRIM(CONCAT_WS(' ', first_name, last_name)) AS name
                                                 FROM employees WHERE employee_id = ? LIMIT 1", [$employeeId])[0] ?? null;
        $cache[$employeeId] = $row ? [$row['user_id'] ?: null, $row['department_id'] ?: null, $row['name'] ?: 'An employee'] : null;
    }
    return $cache[$employeeId];
}

/**
 * One personal notification. Options: actor (skipped as recipient), alerts (default true; false = bell only),
 * department. Returns false when nothing was written.
 */
function hr3_notify(?string $userId, string $source, string $sourceId, string $title, string $message, array $options = []): bool
{
    if (!$userId || $userId === ($options['actor'] ?? null)) {
        return false;
    }
    try {
        $stmt = hr3n_db('main')->prepare('INSERT INTO notifications (recipient_role, recipient_id, department_id, source_table, source_id, title, message, is_enabled)
                                           VALUES (\'employee\', ?, ?, ?, ?, ?, ?, ?)');
        $alerts = ($options['alerts'] ?? true) ? 1 : 0;
        $department = $options['department'] ?? null;
        $source = substr($source, 0, 50);
        $sourceId = substr($sourceId, 0, 100);
        $title = mb_substr($title, 0, 255);
        $stmt->bind_param('ssssssi', $userId, $department, $source, $sourceId, $title, $message, $alerts);
        $stmt->execute();
        $stmt->close();
        return true;
    } catch (Throwable $error) {
        error_log('HR3 notification failed: ' . $error->getMessage());
        return false;
    }
}

/** Notify the user account of an employee. */
function hr3_notify_employee(?string $employeeId, string $source, string $sourceId, string $title, string $message, array $options = []): bool
{
    try {
        $info = hr3_employee_info($employeeId);
    } catch (Throwable $error) {
        error_log('HR3 notification failed: ' . $error->getMessage());
        return false;
    }
    return $info ? hr3_notify($info[0], $source, $sourceId, $title, $message, $options + ['department' => $info[1]]) : false;
}

/**
 * Notify everyone who can act on something: active users whose $permission has scope "all", or scope
 * "department" in $departmentId. The actor is skipped. Returns how many people were notified.
 */
function hr3_notify_approvers(string $permission, ?string $departmentId, string $source, string $sourceId, string $title, string $message, array $options = []): int
{
    try {
        $main = hr3n_db_name('main');
        $employees = hr3n_db_name('employee');
        $rows = hr3n_rows(hr3n_db('main'), "SELECT ur.user_id, rp.scope, e.department_id
              FROM $main.user_roles ur
              JOIN $main.role_permissions rp ON rp.role_id = ur.role_id
              JOIN $main.permissions p ON p.permission_id = rp.permission_id AND p.name = ?
              JOIN $main.users u ON u.user_id = ur.user_id AND u.is_active = 1
              LEFT JOIN $employees.employees e ON e.user_id = ur.user_id", [$permission]);
    } catch (Throwable $error) {
        error_log('HR3 approver lookup failed: ' . $error->getMessage());
        return 0;
    }
    $recipients = [];
    foreach ($rows as $row) {
        if ($row['scope'] === 'all' || ($row['scope'] === 'department' && $departmentId !== null && $row['department_id'] === $departmentId)) {
            $recipients[$row['user_id']] = true;
        }
    }
    $sent = 0;
    foreach (array_slice(array_keys($recipients), 0, 200) as $userId) {
        $sent += hr3_notify((string) $userId, $source, $sourceId, $title, $message, $options + ['department' => $departmentId]) ? 1 : 0;
    }
    return $sent;
}

/* ======================================================================
 * Wording helpers
 * ==================================================================== */

/** "Wed, Nov 26" */
function hr3n_day(string $date): string
{
    $time = strtotime($date);
    return $time ? date('D, M j', $time) : $date;
}

/** "Morning (8:00 AM – 5:00 PM)" */
function hr3n_shift(?string $name, ?string $start, ?string $end): string
{
    $clock = static fn (?string $t): string => $t ? date('g:i A', strtotime('2000-01-01 ' . $t)) : '';
    $times = $start && $end ? ' (' . $clock($start) . ' – ' . $clock($end) . ')' : '';
    return ($name ?: 'Shift') . $times;
}

/* ======================================================================
 * Shift & Schedule
 * ==================================================================== */

/**
 * Record that an employee's schedule changed on a date. All changes made in this request are sent at the
 * end as one message per employee and week (a roster save, quick assign or auto balance may touch many days).
 */
function hr3_schedule_changed(?string $employeeId, ?string $workDate, ?string $actor = null): void
{
    static $registered = false;
    if (!$employeeId || !$workDate || !strtotime($workDate)) {
        return;
    }
    $monday = date('Y-m-d', strtotime('monday this week', strtotime($workDate)));
    $GLOBALS['hr3_schedule_changes'][$employeeId . '|' . $monday] = [$employeeId, $monday, $actor ?? hr3_actor()];
    if (!$registered) {
        $registered = true;
        register_shutdown_function('hr3_flush_schedule_changes');
    }
}

/** Send the recorded schedule changes (runs once, after the page or API has answered). */
function hr3_flush_schedule_changes(): void
{
    $changes = $GLOBALS['hr3_schedule_changes'] ?? [];
    $GLOBALS['hr3_schedule_changes'] = [];
    foreach ($changes as [$employeeId, $monday, $actor]) {
        hr3_notify_schedule_week($employeeId, $monday, $actor);
    }
}

/**
 * The week in one line, days with the same shift grouped: "Mon–Fri: Morning (8:00 AM – 5:00 PM). Sat–Sun: off."
 * $byDate: 'Y-m-d' => shift text, for the days that have a shift.
 */
function hr3n_week_summary(string $monday, array $byDate): string
{
    $parts = [];
    $runStart = $runEnd = $runLabel = null;
    for ($i = 0; $i <= 7; $i++) {
        $date = date('Y-m-d', strtotime("$monday +$i days"));
        $label = $i < 7 ? ($byDate[$date] ?? 'off') : null;
        if ($label !== $runLabel) {
            if ($runLabel !== null) {
                $parts[] = date('D', strtotime($runStart)) . ($runStart === $runEnd ? '' : '–' . date('D', strtotime($runEnd))) . ": $runLabel";
            }
            $runStart = $date;
            $runLabel = $label;
        }
        $runEnd = $date;
    }
    return implode('. ', $parts) . '.';
}

/**
 * "Your schedule for Nov 24 – 30 changed" with the whole week, e.g. "Mon–Fri: Morning (8:00 AM – 5:00 PM).
 * Sat–Sun: off." If the employee already has an unread message for that week from the last 30 minutes that
 * no email or Discord job has sent yet, it is updated instead of adding another one.
 */
function hr3_notify_schedule_week(string $employeeId, string $monday, ?string $actor = null): bool
{
    try {
        $info = hr3_employee_info($employeeId);
        if (!$info || !$info[0] || $info[0] === $actor) {
            return false;
        }
        $sunday = date('Y-m-d', strtotime($monday . ' +6 days'));
        $byDate = [];
        foreach (hr3n_rows(hr3n_db('main'), 'SELECT es.work_date, es.status, s.name, s.start_time, s.end_time
                                                 FROM employee_schedules es LEFT JOIN shifts s ON s.shift_id = es.shift_id
                                                WHERE es.employee_id = ? AND es.work_date BETWEEN ? AND ?', [$employeeId, $monday, $sunday]) as $row) {
            if ($row['name'] !== null) {
                $byDate[$row['work_date']] = hr3n_shift($row['name'], $row['start_time'], $row['end_time'])
                    . ($row['status'] === 'half_day' ? ', half day' : '');
            }
        }
        $message = hr3n_week_summary($monday, $byDate);
        $range = date('M j', strtotime($monday)) . ' – ' . (date('M', strtotime($monday)) === date('M', strtotime($sunday)) ? date('j', strtotime($sunday)) : date('M j', strtotime($sunday)));
        $title = "Your schedule for $range changed";
        $sourceId = "week:$employeeId:$monday";

        $db = hr3n_db('main');
        $open = hr3n_rows($db, "SELECT n.notification_id FROM notifications n
            WHERE n.recipient_role = 'employee' AND n.recipient_id = ? AND n.source_table = 'employee_schedules' AND n.source_id = ?
              AND n.is_read = 0 AND n.created_at >= NOW() - INTERVAL 30 MINUTE
              AND NOT EXISTS (SELECT 1 FROM email_log el WHERE el.notification_id = n.notification_id)
              AND NOT EXISTS (SELECT 1 FROM discord_notification_log dl WHERE dl.notification_id = n.notification_id)
            ORDER BY n.notification_id DESC LIMIT 1", [$info[0], $sourceId])[0] ?? null;
        if ($open) {
            $stmt = $db->prepare('UPDATE notifications SET title = ?, message = ?, created_at = NOW() WHERE notification_id = ?');
            $id = (int) $open['notification_id'];
            $stmt->bind_param('ssi', $title, $message, $id);
            $stmt->execute();
            $stmt->close();
            return true;
        }
        return hr3_notify($info[0], 'employee_schedules', $sourceId, $title, $message, ['actor' => $actor, 'department' => $info[1]]);
    } catch (Throwable $error) {
        error_log('HR3 schedule notification failed: ' . $error->getMessage());
        return false;
    }
}

/** A shift request with its employee, type, status and shift, or null. */
function hr3_shift_request(string $requestId): ?array
{
    return hr3n_rows(hr3n_db('main'), 'SELECT r.request_id, r.employee_id, r.request_date, r.notes, rt.type_name, rs.status_name,
                                              s.name AS shift_name, s.start_time, s.end_time
                                         FROM employee_shift_requests r
                                         LEFT JOIN request_types rt ON rt.type_id = r.request_type_id
                                         LEFT JOIN request_statuses rs ON rs.status_id = r.status_id
                                         LEFT JOIN shifts s ON s.shift_id = r.shift_id
                                        WHERE r.request_id = ? LIMIT 1', [$requestId])[0] ?? null;
}

/** "an extra shift on Wed, Nov 26: Evening (4:00 PM – 1:00 AM)" */
function hr3n_shift_request_text(array $request): string
{
    $type = str_replace(' ', '_', strtolower(trim((string) $request['type_name']))); // "half day" or "half_day"
    $what = ['extra_shift' => 'an extra shift', 'day_off' => 'a day off', 'half_day' => 'a half day', 'swap' => 'a shift swap'][$type]
        ?? 'a ' . str_replace('_', ' ', $type ?: 'shift change');
    $shift = $request['shift_name'] && $type !== 'day_off' ? ': ' . hr3n_shift($request['shift_name'], $request['start_time'], $request['end_time']) : '';
    return $what . ' on ' . hr3n_day($request['request_date']) . $shift;
}

/** A new shift request: tell the people who manage schedules in the employee's department. */
function hr3_notify_shift_request_submitted(?string $requestId, ?string $actor = null): int
{
    try {
        $request = $requestId ? hr3_shift_request($requestId) : null;
        $info = $request ? hr3_employee_info($request['employee_id']) : null;
        if (!$request || !$info) {
            return 0;
        }
        $note = trim((string) $request['notes']) !== '' ? ' Note: ' . mb_strimwidth(trim($request['notes']), 0, 160, '…') : '';
        return hr3_notify_approvers('schedule.manage', $info[1], 'employee_shift_requests', $request['request_id'],
            'Shift request from ' . $info[2], $info[2] . ' asked for ' . hr3n_shift_request_text($request) . '.' . $note,
            ['actor' => $actor ?? hr3_actor() ?? $info[0]]);
    } catch (Throwable $error) {
        error_log('HR3 shift request notification failed: ' . $error->getMessage());
        return 0;
    }
}

/** A decided shift request: tell the employee (this replaces a separate "schedule changed" message). */
function hr3_notify_shift_request_decided(?string $requestId, bool $approved, ?string $actor = null): bool
{
    try {
        $request = $requestId ? hr3_shift_request($requestId) : null;
        if (!$request) {
            return false;
        }
        $text = hr3n_shift_request_text($request);
        return hr3_notify_employee($request['employee_id'], 'employee_shift_requests', $request['request_id'],
            $approved ? 'Shift request approved' : 'Shift request not approved',
            $approved ? 'Your request for ' . $text . ' was approved. Your schedule is updated.' : 'Your request for ' . $text . ' was not approved.',
            ['actor' => $actor ?? hr3_actor()]);
    } catch (Throwable $error) {
        error_log('HR3 shift request notification failed: ' . $error->getMessage());
        return false;
    }
}
