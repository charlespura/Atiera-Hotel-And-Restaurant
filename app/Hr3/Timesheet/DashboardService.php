<?php

namespace App\Hr3\Timesheet;

use App\Models\User;
use App\Shared\Navigation\PageAccess;
use App\Support\Access;
use App\Support\Db;
use App\Support\Format;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Workforce and personal attendance data for the shared home dashboard:
 *  - myDay():     today's shift, clock-in, leave and holiday for the signed-in person (dash_my_day()).
 *  - workforce(): attendance, leave and claims for a team (department scope) or the company (all scope) (dash_workforce()).
 *  - personal():  the person's own month, last 14 days, leave balances, shifts and requests (dash_personal()).
 *
 * Late means the first clock-in is more than the attendance grace minutes (Attendance Rules → attendance_grace_minutes)
 * after the shift starts. "Today" comes from PHP (Asia/Manila), not the database clock, like the legacy page.
 */
final class DashboardService
{
    public const PERIODS = [7, 30, 90];

    /** hr3_roster_published_sql('es'): staff see only published roster weeks. */
    private const PUBLISHED_ROSTER = "(es.work_date < COALESCE((SELECT rp_s.value FROM erp_settings rp_s WHERE rp_s.setting_key = 'roster_publish_from'), '9999-12-31')
        OR EXISTS (SELECT 1 FROM employees rp_e JOIN schedule_publications rp ON rp.department_id = rp_e.department_id
            WHERE rp_e.employee_id = es.employee_id AND rp.week_start = DATE_SUB(es.work_date, INTERVAL WEEKDAY(es.work_date) DAY))
        OR EXISTS (SELECT 1 FROM employees rp_n WHERE rp_n.employee_id = es.employee_id AND (rp_n.department_id IS NULL OR rp_n.department_id = '')))";

    private ?int $grace = null;

    public function __construct(
        private Access $access,
        private PageAccess $pages,
        private TimeRules $rules,
    ) {}

    /** @return list<array<string, mixed>> */
    public function departments(): array
    {
        return Db::all('SELECT department_id, name FROM departments ORDER BY name');
    }

    /**
     * The signed-in person's first and preferred name and department, for the greeting.
     *
     * @return array<string, mixed>|null
     */
    public function employee(string $employeeId): ?array
    {
        return Db::one(
            'SELECT e.first_name, e.preferred_name, d.name department FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id WHERE e.employee_id = ?',
            [$employeeId]
        );
    }

    /** How far this person sees attendance: 'all', 'department' or 'own' (permission attendance.view). */
    public function scope(User $user): string
    {
        return $this->access->scope($user, 'attendance.view') ?? 'own';
    }

    /** Salaries are sensitive: only for people who may see them beyond their own. */
    public function canSeePay(User $user): bool
    {
        return $this->pages->atLeast($user, 'employee.sensitive.view', 'department');
    }

    /** Grace minutes before a clock-in is late. */
    public function grace(): int
    {
        return $this->grace ??= (int) $this->rules->rules()['grace'];
    }

    /**
     * [sql, params] limiting employees (alias $alias) to the scope. Department scope also keeps the person's own
     * record, like hr_scope_filter(). $department narrows an 'all' scope to one department (the dashboard's filter).
     *
     * @return array{string, list<string>}
     */
    public function where(User $user, string $scope, string $department = '', string $alias = 'e'): array
    {
        $me = $this->access->for($user);
        $employee = (string) ($me['employee_id'] ?? '');
        [$sql, $params] = match ($scope) {
            'all' => ['1 = 1', []],
            'department' => ["({$alias}.department_id = ? OR {$alias}.employee_id = ?)", [(string) ($me['department_id'] ?? ''), $employee]],
            default => ["{$alias}.employee_id = ?", [$employee]],
        };
        if ($scope === 'all' && $department !== '') {
            $sql .= " AND {$alias}.department_id = ?";
            $params[] = $department;
        }

        return [$sql, $params];
    }

    /**
     * State of one scheduled day: on_time, late, leave, upcoming (not started yet), not_in (started today, no clock-in)
     * or absent (an earlier day with no clock-in and no approved leave). With no shift start a clock-in is on time,
     * and today stays "upcoming" because there is no start to be late for.
     */
    public static function shiftState(string $workDate, ?string $starts, ?string $firstIn, bool $onLeave, int $now, int $graceMinutes): string
    {
        $today = date('Y-m-d', $now);
        $grace = $graceMinutes * 60;
        if ($firstIn) {
            return $starts && strtotime($firstIn) > strtotime($starts) + $grace ? 'late' : 'on_time';
        }
        if ($onLeave) {
            return 'leave';
        }
        if ($workDate > $today || ($workDate === $today && (! $starts || strtotime($starts) + $grace > $now))) {
            return 'upcoming';
        }

        return $workDate === $today ? 'not_in' : 'absent';
    }

    public static function minutesLate(?string $starts, ?string $firstIn): int
    {
        return $starts && $firstIn ? max(0, (int) floor((strtotime($firstIn) - strtotime($starts)) / 60)) : 0;
    }

    public static function time(?string $value): string
    {
        return $value ? date('g:i A', (int) strtotime($value)) : '—';
    }

    public static function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim((string) preg_replace('/\(.*?\)/', '', $name))) ?: [];
        $first = $parts[0] ?? '';
        $last = count($parts) > 1 ? end($parts) : '';

        return strtoupper(mb_substr($first, 0, 1).mb_substr((string) $last, 0, 1)) ?: '?';
    }

    /** "just now", "5 min ago", "3 h ago", "Yesterday, 4:10 PM", "Nov 21". */
    public static function ago(?string $value, ?int $now = null): string
    {
        if (! $value) {
            return '—';
        }
        $now ??= time();
        $time = (int) strtotime($value);
        $diff = $now - $time;
        if ($diff < 0) {
            return Format::date($value, 'M j');
        }
        if ($diff < 60) {
            return 'just now';
        }
        if ($diff < 3600) {
            return floor($diff / 60).' min ago';
        }
        if ($diff < 86400 && date('Y-m-d', $time) === date('Y-m-d', $now)) {
            return floor($diff / 3600).' h ago';
        }
        if (date('Y-m-d', $time) === date('Y-m-d', strtotime('-1 day', $now))) {
            return 'Yesterday, '.date('g:i A', $time);
        }

        return date(date('Y', $time) === date('Y', $now) ? 'M j' : 'M j, Y', $time);
    }

    /**
     * Today's shift, clock-in, approved leave and holiday for the signed-in person, or null without an employee record.
     * state: in, out, late, leave, holiday, upcoming, missing, off. tone: success, warning, danger, info, neutral.
     *
     * @return array<string, mixed>|null
     */
    public function myDay(User $user, ?int $now = null): ?array
    {
        $empId = (string) ($this->access->for($user)['employee_id'] ?? '');
        $userId = (string) $user->user_id;
        if ($empId === '') {
            return null;
        }
        $now ??= time();
        $today = date('Y-m-d', $now);
        $grace = $this->grace() * 60;
        // A schedule may have no shift (no times): it still means "working today".
        $shift = Db::one('SELECT s.name, TIMESTAMP(es.work_date, s.start_time) starts, TIMESTAMP(DATE_ADD(es.work_date, INTERVAL s.is_overnight DAY), s.end_time) ends
                           FROM employee_schedules es LEFT JOIN shifts s ON s.shift_id = es.shift_id WHERE es.employee_id = ? AND es.work_date = ? LIMIT 1', [$empId, $today]);
        $clock = Db::one('SELECT MIN(clock_in) first_in, MAX(clock_out) last_out, COALESCE(SUM(hours_worked), 0) hours FROM attendance
                          WHERE user_id = ? AND clock_in >= ? AND clock_in < ?', [$userId, $today, date('Y-m-d', strtotime('+1 day', $now))]);
        $leave = Db::one("SELECT lt.leave_name, lr.end_date FROM leave_requests lr JOIN leave_types lt ON lt.leave_type_id = lr.leave_type_id
                          WHERE lr.employee_id = ? AND lr.status = 'Approved' AND ? BETWEEN lr.start_date AND lr.end_date LIMIT 1", [$empId, $today]);
        $holiday = null;
        try {
            $holiday = Db::val(
                "SELECT holiday_name FROM holidays WHERE status = 'Active' AND (holiday_date = ? OR (is_recurring_yearly = 1 AND month = ? AND day = ?)) LIMIT 1",
                [$today, (int) date('n', $now), (int) date('j', $now)]
            );
        } catch (Throwable $error) {
            $this->skip('holidays', $error);
        }
        $next = Db::one('SELECT es.work_date, s.start_time FROM employee_schedules es LEFT JOIN shifts s ON s.shift_id = es.shift_id
                         WHERE es.employee_id = ? AND es.work_date > ? AND '.self::PUBLISHED_ROSTER.' ORDER BY es.work_date LIMIT 1', [$empId, $today]);

        // Footer: today's shift, or the next one when there is none today.
        $nextText = $next ? 'Next shift '.Format::date($next['work_date'], 'D, M j').($next['start_time'] ? ' · '.self::time($next['work_date'].' '.$next['start_time']) : '') : __('No upcoming shift scheduled');
        $day = ['shift' => null, 'state' => 'off', 'tone' => 'neutral', 'text' => __('Day off'), 'detail' => __('No shift today'), 'holiday' => $holiday ? (string) $holiday : null, 'footer' => $nextText];
        if ($shift) {
            $day['shift'] = $shift['starts'] ? $shift['name'].' · '.self::time($shift['starts']).' – '.self::time($shift['ends']) : 'Scheduled today · no shift time set';
            $day['footer'] = $day['shift'];
        }

        if (! empty($clock['first_in'])) {
            $timed = $shift && $shift['starts'];
            $late = $timed ? self::minutesLate($shift['starts'], $clock['first_in']) : 0;
            $isLate = $timed && strtotime($clock['first_in']) > strtotime($shift['starts']) + $grace;
            if (! empty($clock['last_out']) && strtotime($clock['last_out']) >= strtotime($clock['first_in'])) {
                $day = array_merge($day, ['state' => 'out', 'tone' => 'success', 'text' => __('Clocked out :value1', ['value1' => self::time($clock['last_out'])]),
                    'detail' => __('In :value1 · :value2 h worked', ['value1' => self::time($clock['first_in']), 'value2' => self::num((float) $clock['hours'])])]);
            } else {
                $day = array_merge($day, ['state' => $isLate ? 'late' : 'in', 'tone' => $isLate ? 'warning' : 'success', 'text' => __('Clocked in :value1', ['value1' => self::time($clock['first_in'])]),
                    'detail' => $timed ? ($isLate ? __(':minutes min late', ['minutes' => $late]) : __('On time')) : ($shift ? __('Still on shift') : __('No shift scheduled today'))]);
            }
        } elseif ($leave) {
            $day = array_merge($day, ['state' => 'leave', 'tone' => 'info', 'text' => __('On :value1', ['value1' => $leave['leave_name']]),
                'detail' => ($leave['end_date'] > $today ? __('Until :value1', ['value1' => Format::date($leave['end_date'], 'D, M j')]) : __('Back tomorrow'))]);
        } elseif ($shift && ! $shift['starts']) {
            $day = array_merge($day, ['state' => 'upcoming', 'tone' => 'info', 'text' => __('Working today'), 'detail' => __('Not clocked in yet')]);
        } elseif ($shift) {
            $starts = (int) strtotime($shift['starts']);
            if ($now < $starts + $grace) {
                $day = array_merge($day, ['state' => 'upcoming', 'tone' => 'info', 'text' => __('Shift starts :value1', ['value1' => self::time($shift['starts'])]), 'detail' => __('Not clocked in yet')]);
            } elseif ($now < strtotime($shift['ends'])) {
                $day = array_merge($day, ['state' => 'missing', 'tone' => 'danger', 'text' => __('Not clocked in yet'), 'detail' => __('Shift started :value1', ['value1' => self::time($shift['starts'])])]);
            } else {
                $day = array_merge($day, ['state' => 'missing', 'tone' => 'danger', 'text' => __('No clock-in recorded'), 'detail' => __('Ask your supervisor to correct it')]);
            }
        } elseif ($holiday) {
            $day = array_merge($day, ['state' => 'holiday', 'tone' => 'info', 'text' => (string) $holiday, 'detail' => __('Holiday · no shift today')]);
        }

        return $day;
    }

    /**
     * Who is late or not in yet today, in the scope: people not in first, then the latest. The home dashboard's "Today"
     * needs only this, so it does not wait for the whole workforce view.
     *
     * @return list<array<string, mixed>>
     */
    public function lateToday(User $user, string $scope, ?int $now = null): array
    {
        [$w, $p] = $this->where($user, $scope);
        $now ??= time();
        $today = date('Y-m-d', $now);
        $late = [];
        foreach ($this->scheduledDays($w, $p, $today, $today) as $row) {
            $state = self::shiftState($row['work_date'], $row['starts'], $row['first_in'], (bool) $row['on_leave'], $now, $this->grace());
            if ($state === 'late' || $state === 'not_in') {
                $late[] = self::lateRow($row, $state, $now);
            }
        }

        return self::notInFirst($late);
    }

    /**
     * One row per scheduled day: first clock-in (attendance is tied to its schedule) and approved leave.
     * Schedules without a shift (no start time) still count; they just cannot be late.
     *
     * @param  list<mixed>  $p
     * @return array<array<string, mixed>>
     */
    private function scheduledDays(string $w, array $p, string $from, string $to): array
    {
        return Db::all("SELECT es.employee_id, es.work_date, TIMESTAMP(es.work_date, s.start_time) starts, COALESCE(s.name, 'Shift') shift,
                                CONCAT(e.first_name, ' ', e.last_name) name, d.name department, a.first_in,
                                EXISTS (SELECT 1 FROM leave_requests lr WHERE lr.employee_id = es.employee_id AND lr.status = 'Approved'
                                          AND es.work_date BETWEEN lr.start_date AND lr.end_date) on_leave
                           FROM employee_schedules es
                           LEFT JOIN shifts s ON s.shift_id = es.shift_id
                           JOIN employees e ON e.employee_id = es.employee_id
                           LEFT JOIN departments d ON d.department_id = e.department_id
                           LEFT JOIN (SELECT schedule_id, MIN(clock_in) first_in FROM attendance WHERE clock_in >= ? GROUP BY schedule_id) a ON a.schedule_id = es.schedule_id
                          WHERE es.work_date BETWEEN ? AND ? AND e.status IN (1, 2) AND $w
                          ORDER BY es.work_date, starts, name, es.employee_id", [date('Y-m-d', (int) strtotime("$from -1 day")), $from, $to, ...$p]);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function lateRow(array $row, string $state, int $now): array
    {
        return ['employee_id' => $row['employee_id'], 'name' => $row['name'], 'department' => $row['department'], 'shift' => $row['shift'],
            'starts' => $row['starts'], 'first_in' => $row['first_in'], 'state' => $state, 'minutes' => $state === 'late'
                ? self::minutesLate($row['starts'], $row['first_in']) : (int) floor(($now - strtotime($row['starts'])) / 60)];
    }

    /**
     * @param  list<array<string, mixed>>  $late
     * @return list<array<string, mixed>>
     */
    private static function notInFirst(array $late): array
    {
        usort($late, static fn ($a, $b) => [$a['state'] === 'late', -$a['minutes']] <=> [$b['state'] === 'late', -$b['minutes']]);

        return $late;
    }

    /**
     * Attendance, leave and claims for the scope, optionally one department ('all' scope only), over the last $days days.
     * Every figure is limited by where(), so a manager only sees their department.
     *
     * @return array<string, mixed>
     */
    public function workforce(User $user, string $scope, string $department, int $days, bool $withPay, ?int $now = null): array
    {
        [$w, $p] = $this->where($user, $scope, $department);
        $now ??= time();
        $grace = $this->grace();
        $today = date('Y-m-d', $now);
        $from = date('Y-m-d', (int) strtotime('-'.($days - 1).' days', $now));

        $people = Db::one("SELECT COALESCE(SUM(e.status = 1), 0) active, COALESCE(SUM(e.status = 2), 0) on_leave, COALESCE(SUM(e.status NOT IN (1, 2)), 0) inactive,
                                  COALESCE(SUM(e.status IN (1, 2) AND e.hire_date >= ?), 0) new_this_month,
                                  COALESCE(SUM(CASE WHEN e.status IN (1, 2) THEN e.salary_amount END), 0) payroll
                             FROM employees e WHERE $w", [date('Y-m-01', $now), ...$p]);

        $rows = $this->scheduledDays($w, $p, $from, $today);

        $trend = [];
        for ($t = (int) strtotime($from); $t <= (int) strtotime($today); $t = (int) strtotime('+1 day', $t)) {
            $trend[date('Y-m-d', $t)] = ['scheduled' => 0, 'present' => 0, 'late' => 0, 'absent' => 0, 'leave' => 0];
        }
        $todayState = ['scheduled' => 0, 'present' => 0, 'late' => 0, 'not_in' => 0, 'upcoming' => 0, 'leave' => 0];
        $todayList = [];
        $watch = [];
        $totals = ['expected' => 0, 'present' => 0, 'on_time' => 0];
        foreach ($rows as $row) {
            $state = self::shiftState($row['work_date'], $row['starts'], $row['first_in'], (bool) $row['on_leave'], $now, $grace);
            $date = $row['work_date'];
            if (! isset($trend[$date])) {
                continue;
            }
            if ($state !== 'upcoming') {
                $trend[$date]['scheduled']++;
            }
            match ($state) {
                'late' => [$trend[$date]['late']++, $trend[$date]['present']++], // a late arrival is also present
                'on_time' => $trend[$date]['present']++,
                'absent', 'not_in' => $trend[$date]['absent']++,
                'leave' => $trend[$date]['leave']++,
                default => null,
            };
            if (in_array($state, ['on_time', 'late', 'absent', 'not_in'], true)) {
                $totals['expected']++;
                $totals['present'] += $state === 'on_time' || $state === 'late' ? 1 : 0;
                $totals['on_time'] += $state === 'on_time' ? 1 : 0;
            }
            if ($row['work_date'] === $today) {
                $todayState['scheduled']++;
                $todayState[$state === 'on_time' || $state === 'late' ? 'present' : ($state === 'absent' ? 'not_in' : $state)]++;
                if ($state === 'late') {
                    $todayState['late']++;
                }
                if ($state === 'late' || $state === 'not_in') {
                    $todayList[] = self::lateRow($row, $state, $now);
                }
            }
            if (in_array($state, ['late', 'absent'], true)) {
                $watch[$row['employee_id']] ??= ['name' => $row['name'], 'department' => $row['department'], 'late' => 0, 'absent' => 0, 'late_minutes' => 0];
                $watch[$row['employee_id']][$state]++;
                if ($state === 'late') {
                    $watch[$row['employee_id']]['late_minutes'] += self::minutesLate($row['starts'], $row['first_in']);
                }
            }
        }
        $todayList = self::notInFirst($todayList);
        uasort($watch, static fn ($a, $b) => [$b['absent'] * 2 + $b['late'], $b['late_minutes']] <=> [$a['absent'] * 2 + $a['late'], $a['late_minutes']]);

        $onLeaveToday = (int) Db::val("SELECT COUNT(DISTINCT lr.employee_id) FROM leave_requests lr JOIN employees e ON e.employee_id = lr.employee_id
                                       WHERE lr.status = 'Approved' AND ? BETWEEN lr.start_date AND lr.end_date AND $w", [$today, ...$p]);
        $leaveSoon = Db::all("SELECT lr.employee_id, CONCAT(e.first_name, ' ', e.last_name) name, lt.leave_name, lr.start_date, lr.end_date, lr.total_days
                                FROM leave_requests lr JOIN employees e ON e.employee_id = lr.employee_id JOIN leave_types lt ON lt.leave_type_id = lr.leave_type_id
                               WHERE lr.status = 'Approved' AND lr.end_date >= ? AND lr.start_date <= ? AND $w
                               ORDER BY lr.start_date, e.first_name LIMIT 8", [$today, date('Y-m-d', strtotime('+14 days', $now)), ...$p]);

        // Leave days by the month they start: five months back to two months ahead (leave already booked).
        $months = [];
        for ($i = -5; $i <= 2; $i++) {
            $months[date('Y-m', strtotime("first day of $i month", $now))] = ['requests' => 0, 'days' => 0.0];
        }
        foreach (Db::all(
            "SELECT DATE_FORMAT(lr.start_date, '%Y-%m') m, COUNT(*) n, COALESCE(SUM(lr.total_days), 0) days
               FROM leave_requests lr JOIN employees e ON e.employee_id = lr.employee_id
              WHERE lr.status = 'Approved' AND lr.start_date BETWEEN ? AND ? AND $w GROUP BY m",
            [array_key_first($months).'-01', date('Y-m-t', (int) strtotime(array_key_last($months).'-01')), ...$p]
        ) as $row) {
            if (isset($months[$row['m']])) {
                $months[$row['m']] = ['requests' => (int) $row['n'], 'days' => (float) $row['days']];
            }
        }
        $pendingLeave = (int) Db::val("SELECT COUNT(*) FROM leave_requests lr JOIN employees e ON e.employee_id = lr.employee_id WHERE lr.status = 'Pending' AND $w", $p);

        // Claims filed in the period by status. Amounts are added up for peso claims only; other currencies are counted.
        $claims = [];
        foreach (Db::all("SELECT c.status, COUNT(*) n, COALESCE(SUM(CASE WHEN c.currency_code = 'PHP' OR c.currency_code IS NULL THEN c.total_amount END), 0) amount,
                                 COALESCE(SUM(c.currency_code IS NOT NULL AND c.currency_code <> 'PHP'), 0) foreign_n
                            FROM claims c JOIN employees e ON e.employee_id = c.employee_id WHERE c.created_at >= ? AND $w GROUP BY c.status", [$from, ...$p]) as $row) {
            $claims[$row['status']] = ['count' => (int) $row['n'], 'amount' => (float) $row['amount'], 'foreign' => (int) $row['foreign_n']];
        }
        $openClaims = Db::one("SELECT COUNT(*) n, COALESCE(SUM(CASE WHEN c.currency_code = 'PHP' OR c.currency_code IS NULL THEN c.total_amount END), 0) amount,
                                      COALESCE(SUM(c.currency_code IS NOT NULL AND c.currency_code <> 'PHP'), 0) foreign_n
                                 FROM claims c JOIN employees e ON e.employee_id = c.employee_id WHERE c.status IN ('Initiated', 'Submitted', 'Endorsed') AND $w", $p);
        // Open attendance exceptions: not "info"; serious = weak face match, absence pattern.
        try {
            $anomalies = Db::one("SELECT COUNT(*) n, COALESCE(SUM(x.severity = 'serious'), 0) critical FROM attendance_exceptions x JOIN employees e ON e.employee_id = x.employee_id
                                  WHERE x.work_date >= ? AND x.status IN ('Open', 'Explained') AND x.severity <> 'info' AND $w", [$from, ...$p]);
        } catch (Throwable) {
            $anomalies = ['n' => 0, 'critical' => 0]; // exceptions not installed yet
        }

        // Headcount: by department for the whole company, by position inside one department.
        if ($scope === 'all' && $department === '') {
            $headcount = Db::all("SELECT COALESCE(d.name, 'No department') label, COUNT(*) n FROM employees e
                                    LEFT JOIN departments d ON d.department_id = e.department_id
                                   WHERE e.status IN (1, 2) GROUP BY d.department_id, label ORDER BY n DESC, label");
            $headcountBy = 'department';
        } else {
            $headcount = Db::all("SELECT COALESCE(ps.title, 'No position') label, COUNT(*) n FROM employees e LEFT JOIN positions ps ON ps.position_id = e.position_id
                                   WHERE e.status IN (1, 2) AND $w GROUP BY label ORDER BY n DESC, label LIMIT 12", $p);
            $headcountBy = 'position';
        }

        $hired = Db::all("SELECT e.employee_id, e.employee_code, CONCAT(e.first_name, ' ', e.last_name) name, e.hire_date, e.salary_amount, d.name department, ps.title position
                            FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id LEFT JOIN positions ps ON ps.position_id = e.position_id
                           WHERE e.status IN (1, 2) AND $w ORDER BY e.hire_date DESC, e.created_at DESC LIMIT 5", $p);
        if (! $withPay) {
            $hired = array_map(static function (array $row): array {
                unset($row['salary_amount']);

                return $row;
            }, $hired);
        }

        return [
            'from' => $from, 'today' => $today, 'days' => $days,
            'people' => ['active' => (int) $people['active'], 'on_leave' => (int) $people['on_leave'], 'inactive' => (int) $people['inactive'],
                'new_this_month' => (int) $people['new_this_month'], 'payroll' => $withPay ? (float) $people['payroll'] : null],
            'today_state' => $todayState + ['on_leave' => $onLeaveToday],
            'today_list' => array_slice($todayList, 0, 8),
            'today_list_total' => count($todayList),
            'rate' => $totals['expected'] ? round($totals['present'] / $totals['expected'] * 100, 1) : null,
            'on_time_rate' => $totals['present'] ? round($totals['on_time'] / $totals['present'] * 100, 1) : null,
            'trend' => $trend,
            'watch' => array_slice(array_values($watch), 0, 6),
            'leave_soon' => $leaveSoon,
            'leave_months' => $months,
            'pending_leave' => $pendingLeave,
            'claims' => $claims,
            'open_claims' => ['count' => (int) $openClaims['n'], 'amount' => (float) $openClaims['amount'], 'foreign' => (int) $openClaims['foreign_n']],
            'anomalies' => ['count' => (int) $anomalies['n'], 'critical' => (int) $anomalies['critical']],
            'headcount' => $headcount, 'headcount_by' => $headcountBy,
            'hired' => $hired,
            'activity' => $this->activity($w, $p, $grace),
        ];
    }

    /**
     * Latest clock-ins, leave requests and claims in the scope, newest first (dash_activity()).
     *
     * @param list<string> $params
     * @return list<array<string, mixed>>
     */
    public function activity(string $where, array $params, ?int $grace = null): array
    {
        $grace = ($grace ?? $this->grace()) * 60;
        $items = [];
        foreach (Db::all("SELECT a.clock_in at, CONCAT(e.first_name, ' ', e.last_name) who, TIMESTAMP(es.work_date, s.start_time) starts
                            FROM attendance a JOIN employees e ON e.user_id = a.user_id
                            LEFT JOIN employee_schedules es ON es.schedule_id = a.schedule_id LEFT JOIN shifts s ON s.shift_id = es.shift_id
                           WHERE $where ORDER BY a.clock_in DESC LIMIT 8", $params) as $row) {
            $late = $row['starts'] && strtotime($row['at']) > strtotime($row['starts']) + $grace;
            $items[] = ['type' => 'attendance', 'at' => $row['at'], 'who' => $row['who'], 'what' => 'Clocked in at '.self::time($row['at']),
                'status' => $late ? 'Late' : 'On time', 'tone' => $late ? 'warning' : 'success'];
        }
        foreach (Db::all("SELECT lr.created_at at, CONCAT(e.first_name, ' ', e.last_name) who, lt.leave_name, lr.total_days, lr.start_date, lr.status
                            FROM leave_requests lr JOIN employees e ON e.employee_id = lr.employee_id JOIN leave_types lt ON lt.leave_type_id = lr.leave_type_id
                           WHERE $where ORDER BY lr.created_at DESC LIMIT 8", $params) as $row) {
            $items[] = ['type' => 'leave', 'at' => $row['at'], 'who' => $row['who'],
                'what' => 'Filed '.self::num((float) $row['total_days']).' day(s) '.$row['leave_name'].' from '.Format::date($row['start_date'], 'M j'),
                'status' => $row['status'], 'tone' => null];
        }
        foreach (Db::all("SELECT c.created_at at, CONCAT(e.first_name, ' ', e.last_name) who, c.reference_id, c.currency_code, c.total_amount, c.status
                            FROM claims c JOIN employees e ON e.employee_id = c.employee_id WHERE $where ORDER BY c.created_at DESC LIMIT 8", $params) as $row) {
            $items[] = ['type' => 'claim', 'at' => $row['at'], 'who' => $row['who'], 'what' => 'Claim '.($row['reference_id'] ?: '').' · '.self::amount($row),
                'status' => $row['status'], 'tone' => null];
        }
        usort($items, static fn ($a, $b) => strcmp((string) $b['at'], (string) $a['at']));

        return array_slice($items, 0, 12);
    }

    /**
     * The signed-in person's month so far, last 14 days, leave balances, shifts and requests.
     *
     * @return array<string, mixed>
     */
    public function personal(User $user, ?int $now = null): array
    {
        $empId = (string) ($this->access->for($user)['employee_id'] ?? '');
        $userId = (string) $user->user_id;
        $now ??= time();
        $grace = $this->grace();
        $today = date('Y-m-d', $now);
        $stripFrom = date('Y-m-d', strtotime('-13 days', $now));
        $monthFrom = date('Y-m-01', $now);
        $from = min($stripFrom, $monthFrom);

        $rows = Db::all("SELECT es.work_date, TIMESTAMP(es.work_date, s.start_time) starts, COALESCE(s.name, 'Shift') shift, a.first_in,
                                EXISTS (SELECT 1 FROM leave_requests lr WHERE lr.employee_id = es.employee_id AND lr.status = 'Approved'
                                          AND es.work_date BETWEEN lr.start_date AND lr.end_date) on_leave
                           FROM employee_schedules es LEFT JOIN shifts s ON s.shift_id = es.shift_id
                           LEFT JOIN (SELECT schedule_id, MIN(clock_in) first_in FROM attendance WHERE user_id = ? AND clock_in >= ? GROUP BY schedule_id) a ON a.schedule_id = es.schedule_id
                          WHERE es.employee_id = ? AND es.work_date BETWEEN ? AND ?", [$userId, date('Y-m-d', (int) strtotime("$from -1 day")), $empId, $from, $today]);
        $byDate = [];
        $month = ['scheduled' => 0, 'present' => 0, 'late' => 0, 'absent' => 0, 'leave' => 0, 'late_minutes' => 0];
        foreach ($rows as $row) {
            $state = self::shiftState($row['work_date'], $row['starts'], $row['first_in'], (bool) $row['on_leave'], $now, $grace);
            $byDate[$row['work_date']] = ['state' => $state, 'shift' => $row['shift'], 'first_in' => $row['first_in'], 'starts' => $row['starts']];
            if ($row['work_date'] >= $monthFrom && $state !== 'upcoming') {
                $month['scheduled']++;
                match ($state) {
                    'late' => [$month['late']++, $month['late_minutes'] += self::minutesLate($row['starts'], $row['first_in']), $month['present']++],
                    'on_time' => $month['present']++,
                    'absent', 'not_in' => $month['absent']++,
                    'leave' => $month['leave']++,
                    default => null,
                };
            }
        }
        // Days without a shift: approved leave, a holiday, or a day off.
        $leaveDays = [];
        foreach (Db::all("SELECT start_date, end_date FROM leave_requests WHERE employee_id = ? AND status = 'Approved' AND end_date >= ? AND start_date <= ?", [$empId, $stripFrom, $today]) as $row) {
            for ($t = (int) strtotime(max($row['start_date'], $stripFrom)); $t <= (int) strtotime(min($row['end_date'], $today)); $t = (int) strtotime('+1 day', $t)) {
                $leaveDays[date('Y-m-d', $t)] = true;
            }
        }
        $holidays = [];
        try {
            foreach (Db::all("SELECT holiday_date, holiday_name FROM holidays WHERE status = 'Active' AND holiday_date BETWEEN ? AND ?", [$stripFrom, $today]) as $row) {
                $holidays[$row['holiday_date']] = $row['holiday_name'];
            }
        } catch (Throwable $error) {
            $this->skip('holidays', $error);
        }
        $strip = [];
        for ($t = (int) strtotime($stripFrom); $t <= (int) strtotime($today); $t = (int) strtotime('+1 day', $t)) {
            $date = date('Y-m-d', $t);
            $entry = $byDate[$date] ?? null;
            $state = $entry['state'] ?? (isset($leaveDays[$date]) ? 'leave' : (isset($holidays[$date]) ? 'holiday' : 'off'));
            $strip[] = ['date' => $date, 'state' => $state, 'shift' => $entry['shift'] ?? null, 'first_in' => $entry['first_in'] ?? null,
                'minutes' => $entry && $state === 'late' ? self::minutesLate($entry['starts'], $entry['first_in']) : 0, 'holiday' => $holidays[$date] ?? null];
        }

        $balances = Db::all('SELECT lt.leave_name, b.total_days, b.used_days FROM employee_leave_balance b JOIN leave_types lt ON lt.leave_type_id = b.leave_type_id
                             WHERE b.employee_id = ? AND b.year = YEAR(CURDATE()) AND b.total_days > 0 ORDER BY lt.leave_type_id', [$empId]);
        $shifts = Db::all(
            "SELECT es.work_date, COALESCE(s.name, 'Shift') name, s.start_time, s.end_time FROM employee_schedules es LEFT JOIN shifts s ON s.shift_id = es.shift_id
              WHERE es.employee_id = ? AND es.work_date BETWEEN ? AND ? AND ".self::PUBLISHED_ROSTER.' ORDER BY es.work_date LIMIT 7',
            [$empId, $today, date('Y-m-d', strtotime('+6 days', $now))]
        );

        $requests = [];
        foreach (Db::all('SELECT lr.created_at at, lt.leave_name, lr.start_date, lr.end_date, lr.total_days, lr.status FROM leave_requests lr
                          JOIN leave_types lt ON lt.leave_type_id = lr.leave_type_id WHERE lr.employee_id = ? ORDER BY lr.created_at DESC LIMIT 5', [$empId]) as $row) {
            $requests[] = ['type' => 'leave', 'at' => $row['at'], 'title' => $row['leave_name'], 'status' => $row['status'], 'href' => '/hr3/leave/assign-leave.php',
                'detail' => __(':value1:value2 · :value3 day(s)', ['value1' => Format::date($row['start_date'], 'M j'), 'value2' => $row['end_date'] !== $row['start_date'] ? ' – '.Format::date($row['end_date'], 'M j') : '', 'value3' => self::num((float) $row['total_days'])])];
        }
        foreach (Db::all('SELECT created_at at, reference_id, currency_code, total_amount, status FROM claims WHERE employee_id = ? ORDER BY created_at DESC LIMIT 5', [$empId]) as $row) {
            $requests[] = ['type' => 'claim', 'at' => $row['at'], 'title' => 'Claim '.($row['reference_id'] ?: ''), 'status' => $row['status'], 'href' => '/hr3/claims/view-assign-claim.php', 'detail' => self::amount($row)];
        }
        try {
            foreach (Db::all('SELECT created_at at, work_date, hours, status FROM overtime_requests WHERE employee_id = ? ORDER BY created_at DESC LIMIT 5', [$empId]) as $row) {
                $requests[] = ['type' => 'overtime', 'at' => $row['at'], 'title' => __('Overtime'), 'status' => $row['status'], 'href' => '/hr3/overtime/requests.php',
                    'detail' => __(':value1 · :value2 h', ['value1' => Format::date($row['work_date'], 'M j'), 'value2' => rtrim(rtrim(number_format((float) $row['hours'], 2), '0'), '.')])];
            }
        } catch (Throwable $error) {
            $this->skip('overtime', $error);
        }
        // Attendance corrections, and open attendance exceptions the employee should fix or explain.
        $attendanceTodo = [];
        try {
            foreach (Db::all('SELECT created_at at, work_date, clock_in, clock_out, status FROM attendance_corrections WHERE employee_id = ? ORDER BY created_at DESC LIMIT 5', [$empId]) as $row) {
                $requests[] = ['type' => 'correction', 'at' => $row['at'], 'title' => 'Attendance correction', 'status' => $row['status'], 'href' => '/hr3/time-attendance/corrections.php',
                    'detail' => Format::date($row['work_date'], 'M j')];
            }
            $attendanceTodo = Db::all("SELECT work_date, type, summary FROM attendance_exceptions WHERE employee_id = ? AND status = 'Open' AND severity <> 'info'
                                       ORDER BY owner = 'employee' DESC, work_date DESC LIMIT 3", [$empId]);
        } catch (Throwable $error) {
            $this->skip('attendance exceptions', $error);
        }
        usort($requests, static fn ($a, $b) => strcmp((string) $b['at'], (string) $a['at']));
        $pending = count(array_filter($requests, static fn ($r) => in_array($r['status'], ['Pending', 'Initiated', 'Submitted'], true)));

        $payslip = null;
        try {
            $payslip = Db::one("SELECT ps.net_pay, pp.name, pp.pay_date FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
                                WHERE ps.employee_id = ? AND pp.status = 'Released' ORDER BY pp.end_date DESC LIMIT 1", [$empId]);
        } catch (Throwable $error) {
            $this->skip('payslip', $error);
        }

        // Headline balance: vacation leave (sick leave in the note). Special leave (maternity, solo parent…) only in the list.
        $find = static function (string $word) use ($balances): ?array {
            foreach ($balances as $b) {
                if (stripos($b['leave_name'], $word) !== false) {
                    return ['name' => $b['leave_name'], 'left' => max(0, (float) $b['total_days'] - (float) $b['used_days']), 'total' => (float) $b['total_days']];
                }
            }

            return null;
        };
        $main = $find('Vacation') ?? $find('Service Incentive') ?? ($balances ? $find($balances[0]['leave_name']) : null);

        return [
            'month' => $month,
            'strip' => $strip,
            'balances' => $balances,
            'leave_main' => $main,
            'leave_sick' => $find('Sick'),
            'shifts' => $shifts,
            'requests' => array_slice($requests, 0, 8),
            'pending' => $pending,
            'payslip' => $payslip,
            'attendance_todo' => $attendanceTodo,
        ];
    }

    /** One decimal without trailing zeros: 1.5, 2. */
    public static function num(float $value): string
    {
        return rtrim(rtrim(number_format($value, 1), '0'), '.');
    }

    /** @param array<string, mixed> $row */
    private static function amount(array $row): string
    {
        return ($row['currency_code'] ?: 'PHP') === 'PHP' ? Format::money($row['total_amount']) : $row['currency_code'].' '.number_format((float) $row['total_amount'], 2);
    }

    private function skip(string $block, Throwable $error): void
    {
        Log::warning("Dashboard: $block skipped: ".$error->getMessage());
    }
}
