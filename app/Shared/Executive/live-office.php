<?php

/**
 * Live Office: the 3D floor on /shared/executive/live-office.php, where every employee is a small
 * person who acts out what they really do in the system.
 *
 * Where the movement comes from:
 *  - Who is in the office: today's attendance (HR3 clock in / break / clock out) and approved leave.
 *  - What they do: new rows in the audit trail (user_audit_logs, app/Support/system/audit.php). Each action
 *    is turned into a short scene with lo_scene(): which zone the person walks to, which spot there,
 *    the animation, the words in the speech bubble and, for hand-offs, the zone the folder goes to.
 *  - Where they are looking: the page each person has open now (user_presence, app/Shared/Executive/presence.php).
 *    After 12 seconds on another department's page the person walks to that room (VIEWING, not logged).
 *  - Demo mode (in public/assets/js/live-office.js) plays sample workflows of every department when
 *    there is little real activity. The page always marks scenes as LIVE, VIEWING or DEMO.
 *
 * Privacy: speech bubbles are built from the action name and module only, never from the audit
 * description, so guest names, amounts and other details never appear on the floor.
 */
require_once dirname(__DIR__, 3) . '/bootstrap/paths.php';
require_once APP_ROOT . '/app/Support/system/audit.php';

/** Zones on the floor: key => [label, short tag, shirt color]. The layout itself is in the JS file. */
function lo_zones(): array
{
    return [
        'core1' => ['CORE1 · Hotel', 'CORE1', '#2f7dd1'],
        'core2' => ['CORE2 · Restaurant', 'CORE2', '#d9572b'],
        'hr1' => ['HR1 · Talent Acquisition', 'HR1', '#8e5bd6'],
        'hr2' => ['HR2 · Talent Development', 'HR2', '#c2469a'],
        'hr3' => ['HR3 · Workforce', 'HR3', '#1f9e8a'],
        'hr4' => ['HR4 · Compensation and HCM', 'HR4', '#5a6fd8'],
        'fin' => ['FIN · Financials', 'FIN', '#2c9e4b'],
        'log1' => ['LOG1 · Logistics 1', 'LOG1', '#c98a17'],
        'log2' => ['LOG2 · Fleet', 'LOG2', '#7a7f87'],
        'adm' => ['ADM · Administrative', 'ADM', '#b0413e'],
        'gm' => ['GM office', 'GM', '#262b33'],
    ];
}

/** The zone a department sits in, from its name or code. Logistics 2 is checked before Logistics 1. */
function lo_department_zone(?string $name, ?string $code = null): string
{
    $text = strtolower(trim((string) $name) . ' ' . trim((string) $code));
    $rules = [
        'hr1' => '~\bhr[\s_-]*1\b|recruit~', 'hr2' => '~\bhr[\s_-]*2\b|training|development~', 'hr4' => '~\bhr[\s_-]*4\b|payroll|compensation~',
        'hr3' => '~\bhr[\s_-]*3\b|human resources|\bhr\b~', 'fin' => '~\bfin\b|financ|accounting|\bfina\b~',
        'log2' => '~logistics[\s_-]*2|\blogi?2\b|fleet|transport~', 'log1' => '~\blogi?1\b|logistic|warehouse|purchas~',
        'core2' => '~\bcore[\s_-]*2\b|food|beverage|kitchen|restaurant|f&b~', 'core1' => '~\bcore[\s_-]*1\b|front|housekeep|hotel|rooms~',
        'gm' => '~executive|general manager|owner~', 'adm' => '~\badm\b|admin~',
    ];
    foreach ($rules as $zone => $pattern) {
        if (preg_match($pattern, $text)) {
            return $zone;
        }
    }
    return 'adm';
}

/** Audit module => zone where that work happens. */
function lo_module_zones(): array
{
    return [
        'hotel' => 'core1', 'core1' => 'core1', 'booking' => 'core1',
        'restaurant' => 'core2', 'core2' => 'core2',
        // Same groups as the sidebar (resources/views/layouts/navigation.php): Performance and Recognition are HR1.
        'recruitment' => 'hr1', 'applicants' => 'hr1', 'careers' => 'hr1', 'onboarding' => 'hr1', 'performance' => 'hr1', 'recognition' => 'hr1',
        'competency' => 'hr2', 'learning' => 'hr2', 'training' => 'hr2', 'succession' => 'hr2',
        'leave' => 'hr3', 'claims' => 'hr3', 'shift' => 'hr3', 'timesheet' => 'hr3', 'time-attendance' => 'hr3', 'time-check' => 'hr3', 'timeAndattendance' => 'hr3', 'timeCheck' => 'hr3',
        'overtime' => 'hr3', 'staffing' => 'hr3',
        'payroll' => 'hr4', 'compensation' => 'hr4', 'benefits' => 'hr4', 'loans' => 'hr4', 'diagnostics' => 'hr4', 'separation' => 'hr4',
        'analytics' => 'hr4', 'ess' => 'hr4',
        'financials' => 'fin', 'fin' => 'fin',
        'logistics' => 'log1', 'log1' => 'log1',
        'fleet' => 'log2', 'log2' => 'log2',
        'administrative' => 'adm', 'employee' => 'adm', 'announcements' => 'adm', 'rbac' => 'adm', 'settings' => 'adm', 'user' => 'adm',
        'executive' => 'gm', 'approvals' => 'gm',
    ];
}

/** Actions that never show on the floor (background calls, security noise). */
function lo_ignored_action(string $action): bool
{
    return (bool) preg_match('~keepalive|heartbeat|csrf|\.failed$|login\.failed|passkey\.challenge|notification\.(read|seen)|session_check|^(booking|careers)\.account\.~i', $action);
}

/**
 * One audit row => one scene, or null when it should not show.
 * Scene keys: kind (arrive | leave | work), zone, spot, anim, text, handoff (zone or null), item.
 * spot is a named place in the zone (desk, counter, rooms, stove, tables, shelves, dock, cars, board,
 * whiteboard, cabinet, kiosk, printer); the JS falls back to the person's desk.
 */
function lo_scene(array $row, string $homeZone): ?array
{
    $action = (string) ($row['action'] ?? '');
    $module = (string) ($row['module'] ?? '');
    if ($action === '' || lo_ignored_action($action) || ($row['status'] ?? 'success') === 'failed') {
        return null;
    }
    $group = (string) ($row['action_group'] ?? '') ?: app_audit_group($action);
    $label = app_audit_module_label($module);
    $text = lo_action_text($action) . ' · ' . $label;

    if ($module === 'auth' && $group === 'login') {
        return ['kind' => 'arrive', 'zone' => $homeZone, 'spot' => 'desk', 'anim' => 'type', 'text' => 'Signed in', 'handoff' => null, 'item' => null];
    }
    if ($module === 'auth' && $group === 'logout') {
        return ['kind' => 'leave', 'zone' => $homeZone, 'spot' => 'exit', 'anim' => 'wave', 'text' => 'Signed out', 'handoff' => null, 'item' => null];
    }
    if (preg_match('~clock_?in|time_?in~i', $action)) {
        return ['kind' => 'arrive', 'zone' => 'hr3', 'spot' => 'kiosk', 'anim' => 'scan', 'text' => 'Clocked in', 'handoff' => null, 'item' => null];
    }
    if (preg_match('~clock_?out|time_?out~i', $action)) {
        return ['kind' => 'leave', 'zone' => 'hr3', 'spot' => 'kiosk', 'anim' => 'scan', 'text' => 'Clocked out', 'handoff' => null, 'item' => null];
    }

    $zone = lo_module_zones()[$module] ?? $homeZone;
    $scene = ['kind' => 'work', 'zone' => $zone, 'spot' => 'desk', 'anim' => 'type', 'text' => $text, 'handoff' => null, 'item' => null];

    // Where in the zone, and how it looks.
    $places = [
        ['~check_?in|check_?out|frontdesk|folio|walk_?in~i', 'core1', 'counter', 'handover', 'card'],
        ['~housekeep|room\.(clean|status|inspect)~i', 'core1', 'rooms', 'clean', null],
        ['~kitchen|ticket|cook|prep~i', 'core2', 'stove', 'cook', null],
        ['~\bpos\b|order|bill|payment\.restaurant|serve~i', 'core2', 'tables', 'serve', 'tray'],
        ['~banquet|event~i', 'core2', 'hall', 'talk', null],
        ['~receiv|receipt|inventory|stock|issue~i', 'log1', 'shelves', 'carry', 'box'],
        ['~trip|dispatch|vehicle|fuel~i', 'log2', 'cars', 'inspect', null],
        ['~posting|job\.|careers~i', 'hr1', 'board', 'pin', 'paper'],
        ['~interview~i', 'meeting', 'table', 'talk', null],
        ['~session|course|training~i', 'hr2', 'whiteboard', 'present', null],
        ['~record|document|file~i', null, 'cabinet', 'file', 'folder'],
        ['~export|print|report~i', null, 'printer', 'print', 'paper'],
        ['~visitor~i', 'adm', 'counter', 'handover', 'card'],
    ];
    foreach ($places as [$pattern, $placeZone, $spot, $anim, $item]) {
        if (preg_match($pattern, $action)) {
            $scene['zone'] = $placeZone ?? $zone;
            $scene['spot'] = $spot;
            $scene['anim'] = $anim;
            $scene['item'] = $item;
            break;
        }
    }
    if ($scene['spot'] === 'desk') {
        $scene['anim'] = ['approve' => 'stamp', 'reject' => 'stamp', 'delete' => 'type', 'create' => 'type', 'update' => 'type'][$group] ?? 'type';
    }

    // Requests travel: the person carries a folder to whoever decides next.
    if ($group === 'create' && preg_match('~request|requisition|voucher|payable|purchase|leave|claim|overtime|loan|separation~i', $action)) {
        $next = [
            'log1' => 'fin', 'fin' => 'gm', 'hr1' => 'gm', 'hr4' => 'fin', 'hr3' => 'hr3', 'log2' => 'log2', 'adm' => 'adm',
        ];
        $target = preg_match('~leave|claim|overtime~i', $action) ? 'hr3' : ($next[$zone] ?? null);
        if ($target !== null) {
            $scene['handoff'] = $target;
            $scene['item'] = 'folder';
        }
    }
    if ($group === 'approve' && in_array($zone, ['fin', 'hr4', 'log1'], true) && preg_match('~payroll|voucher|payable|purchase|order~i', $action)) {
        $scene['handoff'] = $zone === 'fin' ? 'gm' : 'fin';
        $scene['item'] = 'folder';
    }
    return $scene;
}

/**
 * "shift.save_schedule.save" -> "Save schedule", "leave.request.approve" -> "Approve request".
 * Actions are module.page.verb: a one-word verb takes the page as its object, repeated words are dropped.
 */
function lo_action_text(string $action): string
{
    $parts = explode('.', $action);
    $verb = strtolower(app_audit_humanize((string) end($parts)));
    $subject = count($parts) > 2 ? strtolower(app_audit_humanize((string) $parts[count($parts) - 2])) : '';
    $words = explode(' ', $verb);
    if (count($words) === 1 && $subject !== '') {
        $words = array_merge($words, explode(' ', $subject));
    }
    $text = implode(' ', array_values(array_unique(array_filter($words, 'strlen'))));
    return ucfirst($text !== '' ? $text : 'Update');
}

/** A person's display name: preferred or first name plus last name. */
function lo_name(array $row): string
{
    $first = trim((string) (($row['preferred_name'] ?? '') ?: ($row['first_name'] ?? '')));
    return trim($first . ' ' . (string) ($row['last_name'] ?? '')) ?: 'Staff';
}

/** Everyone active, with their zone and today's status (in, break, out, leave, none). */
function lo_staff(): array
{
    $today = date('Y-m-d');
    $rows = hr_all("SELECT e.employee_id, e.user_id, e.first_name, e.preferred_name, e.last_name, e.gender,
            d.name AS department, d.code AS department_code, p.title AS position, COALESCE(p.is_managerial, 0) AS is_manager
        FROM employees e
        LEFT JOIN departments d ON d.department_id = e.department_id
        LEFT JOIN positions p ON p.position_id = e.position_id
        WHERE e.status IN (1, 2)
        ORDER BY d.name, p.is_managerial DESC, e.last_name");

    $attendance = [];
    foreach (hr_all('SELECT user_id, clock_in, clock_out, break_in, break_out FROM attendance WHERE DATE(clock_in) = ? ORDER BY clock_in', [$today]) as $row) {
        $attendance[$row['user_id']] = $row; // the latest clock-in of the day wins
    }
    $onLeave = array_flip(array_column(hr_all("SELECT DISTINCT employee_id FROM leave_requests WHERE status = 'Approved' AND ? BETWEEN start_date AND end_date", [$today]), 'employee_id'));
    $online = lo_online_users();

    $staff = [];
    foreach ($rows as $row) {
        $status = 'none';
        if (isset($onLeave[$row['employee_id']])) {
            $status = 'leave';
        } elseif ($row['user_id'] && isset($attendance[$row['user_id']])) {
            $a = $attendance[$row['user_id']];
            $status = $a['clock_out'] ? 'out' : (($a['break_in'] && !$a['break_out']) ? 'break' : 'in');
        }
        if (in_array($status, ['none', 'out'], true) && $row['user_id'] && isset($online[$row['user_id']])) {
            $status = 'online';
        }
        $position = (string) ($row['position'] ?? '');
        $zone = preg_match('~general manager|owner~i', $position) ? 'gm' : lo_department_zone($row['department'], $row['department_code']);
        $staff[] = [
            'id' => $row['employee_id'],
            'user' => $row['user_id'],
            'name' => lo_name($row),
            'role' => $position !== '' ? $position : 'Staff',
            'department' => trim((string) $row['department']) ?: 'No department',
            'zone' => $zone,
            'manager' => (bool) $row['is_manager'],
            'female' => preg_match('~^f~i', (string) $row['gender']) === 1,
            'status' => $status,
        ];
    }
    return $staff;
}

/**
 * Accounts using the system right now: a page opened in the last 15 minutes (user_presence), or any audit row in
 * the last 15 minutes (the session timeout in bootstrap/app.php) and no sign-out after their latest action.
 * user_id => true.
 */
function lo_online_users(): array
{
    $rows = hr_all(
        "SELECT actor_user_id FROM user_audit_logs
        WHERE created_at >= ? AND actor_user_id IS NOT NULL
        GROUP BY actor_user_id
        HAVING MAX(CASE WHEN COALESCE(action_group, '') = 'logout' THEN created_at END) IS NULL
            OR MAX(CASE WHEN COALESCE(action_group, '') <> 'logout' THEN created_at END) > MAX(CASE WHEN COALESCE(action_group, '') = 'logout' THEN created_at END)",
        [date('Y-m-d H:i:s', time() - 900)]
    );
    $online = array_fill_keys(array_column($rows, 'actor_user_id'), true);
    foreach (lo_presence_rows() as $row) {
        $online[$row['user_id']] = true;
    }
    return $online;
}

/**
 * Pages people have open now: user_presence rows seen in the last 15 minutes, with how long the page has been
 * open (age, seconds). Empty when the table is not there yet (migration 20261215 not imported).
 */
function lo_presence_rows(bool $reload = false): array
{
    static $rows = null;
    if ($rows === null || $reload) {
        try {
            $rows = hr_all('SELECT user_id, page, module, TIMESTAMPDIFF(SECOND, opened_at, UTC_TIMESTAMP()) AS age
                FROM user_presence WHERE seen_at >= UTC_TIMESTAMP() - INTERVAL 15 MINUTE');
        } catch (Throwable $error) {
            error_log('Live Office presence could not be read: ' . $error->getMessage());
            $rows = [];
        }
    }
    return $rows;
}

/**
 * The room a page belongs to, or null when the page is everyone's own (dashboard, My approvals, announcements,
 * self-service, own profile and settings, "my" pages, the executive pages): the person then stays at their desk.
 */
function lo_page_zone(string $page, string $module): ?string
{
    // Pages sit in their department's folder (hr3/timesheet/...); rows saved before that have no folder.
    $own = '~^(?:(?:hr[1-4]|shared)/)?(timesheet/(dashboard2?|employee[_-]dashboard)\.php|approvals/|announcements/|ess/|executive/|include/'
        . '|user/(change-password|changePassword|profile|quick[_-]signin|security|setting|pdf-report-password|pdfReportPassword)\.php'
        . '|settings/(notification-preferences|notificationPreferences|view-notification|viewNotification)\.php)|/my(-|[A-Z])~';
    if (preg_match($own, $page)) {
        return null;
    }
    $pages = ['hr4/payroll/remittances.php' => 'fin']; // listed under FIN in the sidebar
    return $pages[$page] ?? (lo_module_zones()[$module] ?? null);
}

/** "Recognition wall", or "Tables · CORE2 Restaurant" for pages without a title in app/Support/system/hr-pages.php. */
function lo_page_title(string $page, string $module): string
{
    static $titles = null;
    if ($titles === null) {
        require_once APP_ROOT . '/app/Support/system/hr-pages.php';
        $titles = [];
        foreach (hr_module_pages() as [$title, , $path]) {
            $titles[ltrim((string) $path, '/')] = (string) $title;
        }
    }
    return $titles[$page] ?? (app_audit_humanize(basename($page, '.php')) . ' · ' . app_audit_module_label($module));
}

/**
 * What each person is looking at: employee_id => ['zone' => room or null (at their own desk), 'text', 'age'].
 * The Live Office walks a person to the room only after the page has been open 12 seconds (age), so clicking
 * through the menu does not send anyone back and forth. Only people seen in the last 15 minutes are listed.
 */
function lo_viewing(array $staff): array
{
    $byUser = [];
    foreach ($staff as $person) {
        if ($person['user']) {
            $byUser[$person['user']] = $person;
        }
    }
    $viewing = [];
    foreach (lo_presence_rows() as $row) {
        $person = $byUser[$row['user_id']] ?? null;
        if ($person === null) {
            continue;
        }
        $zone = lo_page_zone((string) $row['page'], (string) $row['module']);
        $away = $zone !== null && $zone !== $person['zone'];
        $viewing[$person['id']] = [
            'zone' => $away ? $zone : null,
            'text' => $away ? lo_page_title((string) $row['page'], (string) $row['module']) : null,
            'age' => max(0, (int) $row['age']),
        ];
    }
    return $viewing;
}

/** Cursor for the audit trail: "created_at|audit_id" of the newest row. */
function lo_cursor_now(): string
{
    $row = hr_one('SELECT created_at, audit_id FROM user_audit_logs ORDER BY created_at DESC, audit_id DESC LIMIT 1');
    return $row ? $row['created_at'] . '|' . $row['audit_id'] : date('Y-m-d H:i:s') . '|';
}

/**
 * Audit rows after the cursor, turned into scenes. $past = true returns the latest rows before now
 * for the activity list on first load (they are listed, not acted out).
 */
function lo_events(string $cursor, array $staffByUser, int $limit = 40, bool $past = false, ?string &$lastCursor = null): array
{
    $lastCursor = $cursor;
    if ($past) {
        $rows = array_reverse(hr_all(
            'SELECT audit_id, actor_user_id, actor_name, actor_role, action, action_group, module, status, created_at
            FROM user_audit_logs WHERE created_at >= ? ORDER BY created_at DESC, audit_id DESC LIMIT ' . $limit,
            [date('Y-m-d 00:00:00')]
        ));
    } else {
        [$at, $id] = array_pad(explode('|', $cursor, 2), 2, '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $at)) {
            return [];
        }
        $rows = hr_all('SELECT audit_id, actor_user_id, actor_name, actor_role, action, action_group, module, status, created_at
            FROM user_audit_logs WHERE created_at > ? OR (created_at = ? AND audit_id > ?)
            ORDER BY created_at, audit_id LIMIT ' . $limit, [$at, $at, $id]);
    }

    $events = [];
    foreach ($rows as $row) {
        $lastCursor = $row['created_at'] . '|' . $row['audit_id'];
        $person = $row['actor_user_id'] ? ($staffByUser[$row['actor_user_id']] ?? null) : null;
        // Nobody signed in (a sign-out after the session had already ended, the sign-in page's QR code):
        // noise on the floor. Guests and applicants on the public website are the exception, below.
        if (!$row['actor_user_id'] && !in_array($row['module'], ['booking', 'careers'], true)) {
            continue;
        }
        $home = $person['zone'] ?? 'adm';
        $scene = lo_scene($row, $home);
        if ($scene === null) {
            continue;
        }
        // Guests and applicants on the public website have no desk: staff of that zone pick it up.
        $online = $person === null && in_array($row['module'], ['booking', 'careers'], true);
        if ($online) {
            $scene['text'] = 'Online: ' . $scene['text'];
        }
        $events[] = $scene + [
            'online' => $online,
            'id' => $row['audit_id'],
            'cursor' => $row['created_at'] . '|' . $row['audit_id'],
            'at' => date('g:i A', strtotime($row['created_at'])),
            'user' => $row['actor_user_id'],
            'employee' => $person['id'] ?? null,
            'name' => $person['name'] ?? ($online ? 'Website' : ((string) $row['actor_name'] ?: 'Someone')),
            'role' => $person['role'] ?? ((string) $row['actor_role'] ?: ''),
            'home' => $home,
        ];
    }
    return $events;
}

/** Live (real) actions per employee today, for the person card. */
function lo_today_counts(): array
{
    $counts = [];
    foreach (hr_all(
        "SELECT e.employee_id, COUNT(*) AS n FROM user_audit_logs l JOIN employees e ON e.user_id = l.actor_user_id
        WHERE l.created_at >= ? AND l.module NOT IN ('auth', 'security') AND l.action NOT LIKE '%keepalive%' GROUP BY e.employee_id",
        [date('Y-m-d 00:00:00')]
    ) as $row) {
        $counts[$row['employee_id']] = (int) $row['n'];
    }
    return $counts;
}
