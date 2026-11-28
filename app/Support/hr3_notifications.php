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
require_once __DIR__ . '/notification_writer.php';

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
        return app_notification_write(
            hr3n_db('main'),
            hr3n_db_name('main'),
            'employee',
            $userId,
            $options['department'] ?? null,
            $source,
            $sourceId,
            $title,
            $message,
            (bool) ($options['alerts'] ?? true)
        );
    } catch (Throwable $error) {
        error_log('Notification write failed: ' . $error->getMessage());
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

/** " Reason: No official receipt." (shortened to 160 characters, ends with a full stop); empty without text. */
function hr3n_note(string $label, ?string $text): string
{
    $text = trim(preg_replace('/\s+/', ' ', (string) $text));
    if ($text === '') {
        return '';
    }
    $text = mb_strimwidth($text, 0, 160, '…');
    return " $label: $text" . (preg_match('/[.!?…]$/u', $text) ? '' : '.');
}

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
        $note = hr3n_note('Note', $request['notes']);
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

/* ======================================================================
 * Leave
 * ==================================================================== */

/** A leave request with its type name and the days left in that balance, or null. */
function hr3_leave_request($leaveRequestId): ?array
{
    return hr3n_rows(hr3n_db('main'), 'SELECT lr.leave_request_id, lr.employee_id, lr.leave_type_id, lr.start_date, lr.end_date, lr.total_days,
                                              lr.status, lr.reason, lt.leave_name,
                                              (SELECT b.total_days - b.used_days FROM employee_leave_balance b
                                                WHERE b.employee_id = lr.employee_id AND b.leave_type_id = lr.leave_type_id ORDER BY b.id DESC LIMIT 1) AS days_left
                                         FROM leave_requests lr LEFT JOIN leave_types lt ON lt.leave_type_id = lr.leave_type_id
                                        WHERE lr.leave_request_id = ? LIMIT 1', [(string) $leaveRequestId])[0] ?? null;
}

/** "Vacation leave" (adds "leave" when the type name does not say it). */
function hr3n_leave_type(?string $name): string
{
    $name = trim((string) $name) ?: 'Leave';
    return stripos($name, 'leave') === false ? "$name leave" : $name;
}

/** "1 day", "2.5 days", "half a day" */
function hr3n_days($days): string
{
    $days = (float) $days;
    if ($days == 0.5) {
        return 'half a day';
    }
    $text = rtrim(rtrim(number_format($days, 1, '.', ''), '0'), '.');
    return $text . ($days == 1.0 ? ' day' : ' days');
}

/** "Vacation leave for Dec 1–3 (3 days)" */
function hr3n_leave_text(array $leave): string
{
    $start = strtotime($leave['start_date']);
    $end = strtotime($leave['end_date'] ?: $leave['start_date']);
    if (date('Y-m-d', $start) === date('Y-m-d', $end)) {
        $dates = date('M j', $start);
    } elseif (date('Y-m', $start) === date('Y-m', $end)) {
        $dates = date('M j', $start) . '–' . date('j', $end);
    } else {
        $dates = date('M j', $start) . ' – ' . date('M j', $end);
    }
    return hr3n_leave_type($leave['leave_name']) . ' for ' . $dates . ' (' . hr3n_days($leave['total_days']) . ')';
}

/** " You have 12 days of Vacation leave left." ("only" at 2 days or less, "no" at 0); empty without a balance. */
function hr3n_days_left(array $leave): string
{
    if ($leave['days_left'] === null) {
        return '';
    }
    $days = (float) $leave['days_left'];
    $type = hr3n_leave_type($leave['leave_name']);
    if ($days <= 0) {
        return " You have no $type left.";
    }
    return ' You have ' . ($days <= 2 ? 'only ' : '') . hr3n_days($days) . " of $type left.";
}

/**
 * A new leave request. Pending: tell the users with leave.approve for the employee's department.
 * Already approved (filed by an Admin or Manager): tell the employee instead.
 */
function hr3_notify_leave_requested($leaveRequestId, ?string $actor = null): int
{
    try {
        $leave = $leaveRequestId ? hr3_leave_request($leaveRequestId) : null;
        if (!$leave) {
            return 0;
        }
        if ($leave['status'] !== 'Pending') {
            return hr3_notify_leave_decided($leaveRequestId, $actor) ? 1 : 0;
        }
        $info = hr3_employee_info($leave['employee_id']);
        if (!$info) {
            return 0;
        }
        $reason = hr3n_note('Reason', $leave['reason']);
        return hr3_notify_approvers('leave.approve', $info[1], 'leave_requests', (string) $leave['leave_request_id'],
            'Leave request from ' . $info[2], $info[2] . ' requested ' . hr3n_leave_text($leave) . '.' . $reason,
            ['actor' => $actor ?? hr3_actor() ?? $info[0]]);
    } catch (Throwable $error) {
        error_log('HR3 leave notification failed: ' . $error->getMessage());
        return 0;
    }
}

/** A decided leave request: tell the employee, with the days left when it was approved. */
function hr3_notify_leave_decided($leaveRequestId, ?string $actor = null): bool
{
    try {
        $leave = $leaveRequestId ? hr3_leave_request($leaveRequestId) : null;
        if (!$leave || !in_array($leave['status'], ['Approved', 'Rejected', 'Cancelled'], true)) {
            return false;
        }
        $text = hr3n_leave_text($leave);
        [$title, $message] = match ($leave['status']) {
            'Approved' => ['Leave approved', "Your $text was approved." . hr3n_days_left($leave)],
            'Rejected' => ['Leave not approved', "Your $text was not approved."],
            default => ['Leave cancelled', "Your $text was cancelled."],
        };
        return hr3_notify_employee($leave['employee_id'], 'leave_requests', (string) $leave['leave_request_id'], $title, $message,
            ['actor' => $actor ?? hr3_actor()]);
    } catch (Throwable $error) {
        error_log('HR3 leave notification failed: ' . $error->getMessage());
        return false;
    }
}

/**
 * A leave balance was given or changed by HR (not by an approval, whose message already says what is left).
 * Bell only. $oldTotal null = a new balance.
 */
function hr3_notify_leave_balance(?string $employeeId, $leaveTypeId, $oldTotal, $newTotal, ?string $actor = null): bool
{
    try {
        if ($oldTotal !== null && (float) $oldTotal == (float) $newTotal) {
            return false;
        }
        $type = hr3n_leave_type(hr3n_rows(hr3n_db('main'), 'SELECT leave_name FROM leave_types WHERE leave_type_id = ?', [(string) $leaveTypeId])[0]['leave_name'] ?? null);
        [$title, $message] = $oldTotal === null
            ? ['Leave balance added', 'You have ' . hr3n_days($newTotal) . " of $type."]
            : ['Leave balance changed', "Your $type balance was changed from " . hr3n_days($oldTotal) . ' to ' . hr3n_days($newTotal) . '.'];
        return hr3_notify_employee($employeeId, 'employee_leave_balance', $employeeId . ':' . $leaveTypeId, $title, $message,
            ['actor' => $actor ?? hr3_actor(), 'alerts' => false]);
    } catch (Throwable $error) {
        error_log('HR3 leave balance notification failed: ' . $error->getMessage());
        return false;
    }
}

/* ======================================================================
 * Claims
 * ==================================================================== */

/** A claim with its event type name, or null. */
function hr3_claim(?string $claimId): ?array
{
    return hr3n_rows(hr3n_db('main'), 'SELECT c.claim_id, c.employee_id, c.reference_id, c.status, c.currency_code, c.total_amount, c.remarks,
                                              c.cancelled_reason, t.event_name
                                         FROM claims c LEFT JOIN claim_event_types t ON t.event_type_id = c.event_type_id
                                        WHERE c.claim_id = ? LIMIT 1', [(string) $claimId])[0] ?? null;
}

/** "₱1,250.00", "USD 12.50" */
function hr3n_money($amount, ?string $currency): string
{
    $currency = strtoupper(trim((string) $currency)) ?: 'PHP';
    $amount = number_format((float) $amount, 2);
    return $currency === 'PHP' ? "₱$amount" : "$currency $amount";
}

/** "claim 20261128093012 for ₱1,250.00 (Transportation)" */
function hr3n_claim_text(array $claim): string
{
    $type = trim((string) ($claim['event_name'] ?? ''));
    return 'claim ' . $claim['reference_id'] . ' for ' . hr3n_money($claim['total_amount'], $claim['currency_code']) . ($type !== '' ? " ($type)" : '');
}

/** Peso claims are paid from a payment voucher in FIN → Payments (fin_sync_hr_vouchers()); other currencies are marked paid in Claims. */
function hr3n_claim_paid_in_fin(array $claim): bool
{
    return strtoupper(trim((string) $claim['currency_code']) ?: 'PHP') === 'PHP' && (float) $claim['total_amount'] > 0;
}

/** A submitted claim: tell the users with claims.approve for the employee's department. Drafts tell nobody. */
function hr3_notify_claim_submitted(?string $claimId, ?string $actor = null): int
{
    try {
        $claim = $claimId ? hr3_claim($claimId) : null;
        if (!$claim || $claim['status'] !== 'Submitted') {
            return 0;
        }
        $info = hr3_employee_info($claim['employee_id']);
        if (!$info) {
            return 0;
        }
        $purpose = hr3n_note('Purpose', $claim['remarks']);
        return hr3_notify_approvers('claims.approve', $info[1], 'claims', (string) $claim['claim_id'],
            'Claim from ' . $info[2], $info[2] . ' submitted ' . hr3n_claim_text($claim) . '.' . $purpose,
            ['actor' => $actor ?? hr3_actor() ?? $info[0]]);
    } catch (Throwable $error) {
        error_log('HR3 claim notification failed: ' . $error->getMessage());
        return 0;
    }
}

/**
 * An approved, rejected, paid or cancelled claim: tell the employee (with the reason when there is one).
 * An approved claim also goes to whoever pays it. FIN → Payments sends its own "Claim paid" message, so it
 * does not call this.
 */
function hr3_notify_claim_decided(?string $claimId, ?string $actor = null, ?string $reason = null): bool
{
    try {
        $claim = $claimId ? hr3_claim($claimId) : null;
        if (!$claim || !in_array($claim['status'], ['Approved', 'Rejected', 'Paid', 'Cancelled'], true)) {
            return false;
        }
        $actor = $actor ?? hr3_actor();
        $text = hr3n_claim_text($claim);
        $reason = hr3n_note('Reason', $reason ?? $claim['cancelled_reason']);
        $inFin = hr3n_claim_paid_in_fin($claim);
        [$title, $message] = match ($claim['status']) {
            'Approved' => ['Claim approved', "Your $text was approved." . ($inFin ? ' Finance will release the payment.' : '')],
            'Rejected' => ['Claim not approved', "Your $text was not approved.$reason"],
            'Paid' => ['Claim paid', "Your $text was paid."],
            default => ['Claim cancelled', "Your $text was cancelled.$reason"],
        };
        $sent = hr3_notify_employee($claim['employee_id'], 'claims', (string) $claim['claim_id'], $title, $message, ['actor' => $actor]);

        if ($claim['status'] === 'Approved') {
            $info = hr3_employee_info($claim['employee_id']);
            $about = ($info[2] ?? 'An employee') . "'s $text was approved.";
            if ($inFin) {
                // Like approved payroll: the voucher appears in FIN → Payments, where disbursement.release pays it.
                hr3_notify_approvers('disbursement.release', null, 'fin_vouchers', (string) $claim['claim_id'],
                    'Claim approved: ready to pay', "$about Pay it in FIN → Payments.", ['actor' => $actor]);
            } else {
                hr3_notify_approvers('claims.pay', $info[1] ?? null, 'claims', (string) $claim['claim_id'],
                    'Claim approved: ready to pay', "$about Mark it paid in Claims after paying it.", ['actor' => $actor]);
            }
        }
        return $sent;
    } catch (Throwable $error) {
        error_log('HR3 claim notification failed: ' . $error->getMessage());
        return false;
    }
}

/* ======================================================================
 * Sent at the end of the request: after transactions commit and balances are updated, so messages show the
 * final state, and a change that was rolled back sends nothing (the helpers re-read the saved status).
 * ==================================================================== */

function hr3_later(string $notify, array $args): void
{
    static $registered = false;
    $GLOBALS['hr3_later'][] = [$notify, $args];
    if (!$registered) {
        $registered = true;
        register_shutdown_function(static function (): void {
            $queue = $GLOBALS['hr3_later'] ?? [];
            $GLOBALS['hr3_later'] = [];
            foreach ($queue as [$notify, $args]) {
                $notify(...$args);
            }
        });
    }
}

/** A leave request was filed (pending, or approved at once by an Admin or Manager). */
function hr3_leave_requested($leaveRequestId, ?string $actor = null): void
{
    hr3_later('hr3_notify_leave_requested', [$leaveRequestId, $actor ?? hr3_actor()]);
}

/** A leave request was approved, rejected or cancelled. */
function hr3_leave_decided($leaveRequestId, ?string $actor = null): void
{
    hr3_later('hr3_notify_leave_decided', [$leaveRequestId, $actor ?? hr3_actor()]);
}

/** A claim was submitted for approval. */
function hr3_claim_submitted(?string $claimId, ?string $actor = null): void
{
    hr3_later('hr3_notify_claim_submitted', [$claimId, $actor ?? hr3_actor()]);
}

/** A claim was approved, rejected, paid or cancelled ($reason when it is not saved in cancelled_reason). */
function hr3_claim_decided(?string $claimId, ?string $actor = null, ?string $reason = null): void
{
    hr3_later('hr3_notify_claim_decided', [$claimId, $actor ?? hr3_actor(), $reason]);
}
