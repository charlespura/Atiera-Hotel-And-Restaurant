<?php

namespace App\Shared\Executive;

use App\Shared\Rbac\AuditTrailService;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Live Office (legacy app/Shared/Executive/live-office.php): the 3D floor where every employee is a small person acting
 * out what they really do. Who is in comes from today's attendance and approved leave; what they do from new audit
 * rows (each turned into a scene); where they are looking from user_presence (Presence). Speech bubbles are built from
 * the action name and module only, never from the audit description, so no guest names or amounts appear.
 */
final class LiveOffice
{
    /** Zones on the floor: key => [label, short tag, shirt color]. The layout itself is in resources/js/lib/live-office.js. */
    public const ZONES = [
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

    /** Audit module => zone where that work happens. */
    public const MODULE_ZONES = [
        'hotel' => 'core1', 'core1' => 'core1', 'booking' => 'core1',
        'restaurant' => 'core2', 'core2' => 'core2',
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

    /** @var list<array<string, mixed>>|null */
    private ?array $presence = null;

    public function __construct(private Presence $pages, private FloorBoard $board) {}

    /** lo_department_zone(): the zone a department sits in, from its name or code (Logistics 2 before Logistics 1). */
    public static function departmentZone(?string $name, ?string $code = null): string
    {
        $text = strtolower(trim((string) $name).' '.trim((string) $code));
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

    /** lo_ignored_action(): background calls and security noise never show. */
    public static function ignored(string $action): bool
    {
        return (bool) preg_match('~keepalive|heartbeat|csrf|\.failed$|login\.failed|passkey\.challenge|notification\.(read|seen)|session_check|^(booking|careers)\.account\.~i', $action);
    }

    /** app_audit_humanize(): "leaveType" / "save_schedule" => "Leave type" / "Save schedule". */
    public static function humanize(string $value): string
    {
        $value = (string) preg_replace('/([a-z0-9])([A-Z])/', '$1 $2', $value);
        $value = trim((string) preg_replace('/[\s_.\-]+/', ' ', $value));

        return $value === '' ? '' : ucfirst(strtolower($value));
    }

    /** lo_action_text(): "shift.save_schedule.save" => "Save schedule", "leave.request.approve" => "Approve request". */
    public static function actionText(string $action): string
    {
        $parts = explode('.', $action);
        $verb = strtolower(self::humanize((string) end($parts)));
        $subject = count($parts) > 2 ? strtolower(self::humanize((string) $parts[count($parts) - 2])) : '';
        $words = explode(' ', $verb);
        if (count($words) === 1 && $subject !== '') {
            $words = array_merge($words, explode(' ', $subject));
        }
        $text = implode(' ', array_values(array_unique(array_filter($words, static fn (string $value): bool => $value !== ''))));

        return ucfirst($text !== '' ? $text : 'Update');
    }

    /**
     * lo_scene(): one audit row => one scene (kind arrive | leave | work, zone, spot, anim, text, handoff, item), or null.
     *
     * @param array<string, mixed> $row
     * @return array<string, string|null>|null
     */
    public static function scene(array $row, string $homeZone): ?array
    {
        $action = (string) ($row['action'] ?? '');
        $module = (string) ($row['module'] ?? '');
        if ($action === '' || self::ignored($action) || ($row['status'] ?? 'success') === 'failed') {
            return null;
        }
        $group = (string) ($row['action_group'] ?? '') ?: AuditTrail::group($action);
        $text = self::actionText($action).' · '.AuditTrailService::moduleLabel($module);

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

        $zone = self::MODULE_ZONES[$module] ?? $homeZone;
        $scene = ['kind' => 'work', 'zone' => $zone, 'spot' => 'desk', 'anim' => 'type', 'text' => $text, 'handoff' => null, 'item' => null];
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
                $scene = ['zone' => $placeZone ?? $zone, 'spot' => $spot, 'anim' => $anim, 'item' => $item] + $scene;
                break;
            }
        }
        if ($scene['spot'] === 'desk') {
            $scene['anim'] = ['approve' => 'stamp', 'reject' => 'stamp', 'delete' => 'type', 'create' => 'type', 'update' => 'type'][$group] ?? 'type';
        }
        // Requests travel: the person carries a folder to whoever decides next.
        if ($group === 'create' && preg_match('~request|requisition|voucher|payable|purchase|leave|claim|overtime|loan|separation~i', $action)) {
            $next = ['log1' => 'fin', 'fin' => 'gm', 'hr1' => 'gm', 'hr4' => 'fin', 'hr3' => 'hr3', 'log2' => 'log2', 'adm' => 'adm'];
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

        return ['kind' => $scene['kind'], 'zone' => $scene['zone'], 'spot' => $scene['spot'], 'anim' => $scene['anim'], 'text' => $scene['text'], 'handoff' => $scene['handoff'], 'item' => $scene['item']];
    }

    /**
     * lo_staff(): everyone active, with their zone and today's status (in, break, out, leave, online, none).
     *
     * @return list<array<string, mixed>>
     */
    public function staff(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $today = $now->format('Y-m-d');
        $rows = Db::all('SELECT e.employee_id, e.user_id, e.first_name, e.preferred_name, e.last_name, e.gender,
                d.name AS department, d.code AS department_code, p.title AS position, COALESCE(p.is_managerial, 0) AS is_manager
            FROM employees e
            LEFT JOIN departments d ON d.department_id = e.department_id
            LEFT JOIN positions p ON p.position_id = e.position_id
            WHERE e.status IN (1, 2)
            ORDER BY d.name, p.is_managerial DESC, e.last_name');
        $attendance = [];
        foreach (Db::all('SELECT user_id, clock_in, clock_out, break_in, break_out FROM attendance WHERE DATE(clock_in) = ? ORDER BY clock_in', [$today]) as $row) {
            $attendance[$row['user_id']] = $row; // the latest clock-in of the day wins
        }
        $onLeave = array_flip(array_column(Db::all("SELECT DISTINCT employee_id FROM leave_requests WHERE status = 'Approved' AND ? BETWEEN start_date AND end_date", [$today]), 'employee_id'));
        $online = $this->onlineUsers($now);

        $staff = [];
        foreach ($rows as $row) {
            $status = 'none';
            if (isset($onLeave[$row['employee_id']])) {
                $status = 'leave';
            } elseif ($row['user_id'] && isset($attendance[$row['user_id']])) {
                $a = $attendance[$row['user_id']];
                $status = $a['clock_out'] ? 'out' : (($a['break_in'] && ! $a['break_out']) ? 'break' : 'in');
            }
            if (in_array($status, ['none', 'out'], true) && $row['user_id'] && isset($online[$row['user_id']])) {
                $status = 'online';
            }
            $position = (string) ($row['position'] ?? '');
            $first = trim((string) (($row['preferred_name'] ?? '') ?: ($row['first_name'] ?? '')));
            $staff[] = [
                'id' => $row['employee_id'],
                'user' => $row['user_id'],
                'name' => trim($first.' '.(string) ($row['last_name'] ?? '')) ?: 'Staff',
                'role' => $position !== '' ? $position : 'Staff',
                'department' => trim((string) $row['department']) ?: 'No department',
                'zone' => preg_match('~general manager|owner~i', $position) ? 'gm' : self::departmentZone($row['department'], $row['department_code']),
                'manager' => (bool) $row['is_manager'],
                'female' => preg_match('~^f~i', (string) $row['gender']) === 1,
                'status' => $status,
            ];
        }

        return $staff;
    }

    /**
     * lo_online_users(): accounts using the system now: a page opened in the last 15 minutes, or an audit row in the last
     * 15 minutes and no sign-out after their latest action. user_id => true.
     *
     * @return array<array-key, bool>
     */
    public function onlineUsers(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $rows = Db::all(
            "SELECT actor_user_id FROM user_audit_logs
            WHERE created_at >= ? AND actor_user_id IS NOT NULL
            GROUP BY actor_user_id
            HAVING MAX(CASE WHEN COALESCE(action_group, '') = 'logout' THEN created_at END) IS NULL
                OR MAX(CASE WHEN COALESCE(action_group, '') <> 'logout' THEN created_at END) > MAX(CASE WHEN COALESCE(action_group, '') = 'logout' THEN created_at END)",
            [$now->subSeconds(900)->format('Y-m-d H:i:s')]
        );
        $online = array_fill_keys(array_column($rows, 'actor_user_id'), true);
        foreach ($this->presenceRows() as $row) {
            $online[$row['user_id']] = true;
        }

        return $online;
    }

    /**
     * lo_presence_rows(): pages open now (seen in the last 15 minutes), with how long they have been open (age, seconds).
     *
     * @return list<array<string, mixed>>
     */
    public function presenceRows(): array
    {
        if ($this->presence === null) {
            try {
                $this->presence = $this->pages->open();
            } catch (Throwable $error) {
                Log::warning('Live Office presence could not be read: '.$error->getMessage());
                $this->presence = [];
            }
        }

        return $this->presence;
    }

    /**
     * lo_page_zone(): the room a page belongs to, or null when the page is everyone's own (dashboard, approvals,
     * announcements, self-service, own profile and settings, "my" pages, the executive pages).
     */
    public static function pageZone(string $page, string $module): ?string
    {
        $own = '~^(?:(?:hr[1-4]|shared)/)?(timesheet/(dashboard2?|employee[_-]dashboard)\.php|approvals/|announcements/|ess/|executive/|include/'
            .'|user/(change-password|changePassword|profile|quick[_-]signin|security|setting|pdf-report-password|pdfReportPassword)\.php'
            .'|settings/(notification-preferences|notificationPreferences|view-notification|viewNotification)\.php)|/my(-|[A-Z])~';
        if (preg_match($own, $page)) {
            return null;
        }

        return ['hr4/payroll/remittances.php' => 'fin'][$page] ?? (self::MODULE_ZONES[$module] ?? null);
    }

    /** lo_page_title(): the page's title from the page list, or "Tables · CORE2 Restaurant". */
    public static function pageTitle(string $page, string $module): string
    {
        return Presence::titles()[$page] ?? (self::humanize(basename($page, '.php')).' · '.AuditTrailService::moduleLabel($module));
    }

    /**
     * lo_viewing(): employee_id => ['zone' => room or null (at their own desk), 'text', 'age'] for people seen in the last 15 minutes.
     *
     * @param list<array<string, mixed>> $staff
     * @return array<array-key, array<string, int|string|null>>
     */
    public function viewing(array $staff): array
    {
        $byUser = [];
        foreach ($staff as $person) {
            if ($person['user']) {
                $byUser[$person['user']] = $person;
            }
        }
        $viewing = [];
        foreach ($this->presenceRows() as $row) {
            $person = $byUser[$row['user_id']] ?? null;
            if ($person === null) {
                continue;
            }
            $zone = self::pageZone((string) $row['page'], (string) $row['module']);
            $away = $zone !== null && $zone !== $person['zone'];
            $viewing[$person['id']] = [
                'zone' => $away ? $zone : null,
                'text' => $away ? self::pageTitle((string) $row['page'], (string) $row['module']) : null,
                'age' => max(0, (int) $row['age']),
            ];
        }

        return $viewing;
    }

    /** lo_cursor_now(): "created_at|audit_id" of the newest audit row. */
    public function cursorNow(): string
    {
        $row = Db::one('SELECT created_at, audit_id FROM user_audit_logs ORDER BY created_at DESC, audit_id DESC LIMIT 1');

        return $row ? $row['created_at'].'|'.$row['audit_id'] : CarbonImmutable::now()->format('Y-m-d H:i:s').'|';
    }

    /**
     * lo_events(): audit rows after the cursor as scenes; $past = true returns today's latest rows before now for the
     * activity list on first load. Returns [events, last cursor].
     *
     * @param array<array-key, array<string, mixed>> $staffByUser
     * @return array{0: list<array<string, mixed>>, 1: string}
     */
    public function events(string $cursor, array $staffByUser, int $limit = 40, bool $past = false, ?CarbonImmutable $now = null): array
    {
        $lastCursor = $cursor;
        if ($past) {
            $rows = array_reverse(Db::all('SELECT audit_id, actor_user_id, actor_name, actor_role, action, action_group, module, status, created_at
                FROM user_audit_logs WHERE created_at >= ? ORDER BY created_at DESC, audit_id DESC LIMIT '.$limit, [($now ?? CarbonImmutable::now())->format('Y-m-d 00:00:00')]));
        } else {
            [$at, $id] = array_pad(explode('|', $cursor, 2), 2, '');
            if (! preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $at)) {
                return [[], $lastCursor];
            }
            $rows = Db::all('SELECT audit_id, actor_user_id, actor_name, actor_role, action, action_group, module, status, created_at
                FROM user_audit_logs WHERE created_at > ? OR (created_at = ? AND audit_id > ?)
                ORDER BY created_at, audit_id LIMIT '.$limit, [$at, $at, $id]);
        }

        $events = [];
        foreach ($rows as $row) {
            $lastCursor = $row['created_at'].'|'.$row['audit_id'];
            $person = $row['actor_user_id'] ? ($staffByUser[$row['actor_user_id']] ?? null) : null;
            if (! $row['actor_user_id'] && ! in_array($row['module'], ['booking', 'careers'], true)) {
                continue;
            }
            $home = $person['zone'] ?? 'adm';
            $scene = self::scene($row, $home);
            if ($scene === null) {
                continue;
            }
            // Guests and applicants on the public website have no desk: staff of that zone pick it up.
            $online = $person === null && in_array($row['module'], ['booking', 'careers'], true);
            if ($online) {
                $scene['text'] = 'Online: '.$scene['text'];
            }
            $events[] = $scene + [
                'online' => $online,
                'id' => $row['audit_id'],
                'cursor' => $row['created_at'].'|'.$row['audit_id'],
                'at' => CarbonImmutable::parse((string) $row['created_at'])->format('g:i A'),
                'user' => $row['actor_user_id'],
                'employee' => $person['id'] ?? null,
                'name' => $person['name'] ?? ($online ? 'Website' : ((string) $row['actor_name'] ?: 'Someone')),
                'role' => $person['role'] ?? ((string) $row['actor_role'] ?: ''),
                'home' => $home,
            ];
        }

        return [$events, $lastCursor];
    }

    /**
     * lo_today_counts(): live actions per employee today, for the person card.
     *
     * @return array<array-key, int>
     */
    public function todayCounts(?CarbonImmutable $now = null): array
    {
        $counts = [];
        foreach (Db::all("SELECT e.employee_id, COUNT(*) AS n FROM user_audit_logs l JOIN employees e ON e.user_id = l.actor_user_id
            WHERE l.created_at >= ? AND l.module NOT IN ('auth', 'security') AND l.action NOT LIKE '%keepalive%' GROUP BY e.employee_id",
            [($now ?? CarbonImmutable::now())->format('Y-m-d 00:00:00')]) as $row) {
            $counts[$row['employee_id']] = (int) $row['n'];
        }

        return $counts;
    }

    /**
     * The whole feed answer: first load (no cursor) or the scenes after a cursor. The state of rooms, tables, vehicles
     * and stock (`floor`) comes with the first load and whenever the page asks for it.
     *
     * @return array<string, mixed>
     */
    public function feed(string $cursor, bool $withBoard = false): array
    {
        $staff = $this->staff();
        $byUser = [];
        foreach ($staff as $person) {
            if ($person['user']) {
                $byUser[$person['user']] = $person;
            }
        }
        if ($cursor === '') {
            return ['ok' => true, 'cursor' => $this->cursorNow(), 'staff' => $staff, 'recent' => $this->events('', $byUser, 25, true)[0],
                'counts' => $this->todayCounts(), 'viewing' => $this->viewing($staff), 'floor' => $this->board->now()];
        }
        [$events, $next] = $this->events($cursor, $byUser, 40);

        $answer = ['ok' => true, 'cursor' => $next, 'events' => $events, 'status' => array_column($staff, 'status', 'id'), 'viewing' => $this->viewing($staff)];

        return $withBoard ? $answer + ['floor' => $this->board->now()] : $answer;
    }
}
