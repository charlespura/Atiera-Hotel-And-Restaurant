<?php

namespace App\Hr3\Shift;

use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Notifications\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class RosterService
{
    public function __construct(
        private Access $access,
        private AuditTrail $audit,
        private Notifier $notifier,
    ) {}

    public static function monday(string $date): string
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date);

        return ($day && $day->format('Y-m-d') === $date ? $day : CarbonImmutable::today())->startOfWeek()->toDateString();
    }

    public function week(string $department, string $position, string $monday): array
    {
        $days = array_map(static fn (int $offset): string => CarbonImmutable::parse($monday)->addDays($offset)->toDateString(), range(0, 6));
        $out = ['days' => $days, 'employees' => [], 'cells' => [], 'notes' => [], 'restWork' => [], 'leave' => [], 'holidays' => []];
        if ($department === '' || $position === '') {
            return $out;
        }

        $out['employees'] = Db::all(
            "SELECT employee_id, employee_code, department_id, CONCAT(first_name, ' ', last_name) AS fullname
               FROM employees WHERE department_id = ? AND position_id = ? ORDER BY first_name",
            [$department, $position],
        );
        $ids = array_map('strval', array_column($out['employees'], 'employee_id'));
        if ($ids === []) {
            return $out;
        }

        foreach (LaravelDB::table('employee_schedules')->whereIn('employee_id', $ids)->whereBetween('work_date', [$days[0], $days[6]])->get() as $row) {
            $employeeId = (string) $row->employee_id;
            $date = (string) $row->work_date;
            $out['cells'][$employeeId][$date] = $row->status === 'rest_day' ? 'rest' : ($row->status === 'scheduled' ? (string) $row->shift_id : '');
            $out['notes'][$employeeId][$date] = (string) ($row->notes ?? '');
            if ((int) $row->rest_day_work === 1) {
                $out['restWork'][$employeeId][$date] = true;
            }
        }

        foreach (Db::all(
            "SELECT employee_id, start_date, end_date FROM leave_requests
              WHERE status = 'Approved' AND half_day IS NULL AND employee_id IN (".implode(',', array_fill(0, count($ids), '?')).')
                AND start_date <= ? AND end_date >= ?',
            [...$ids, $days[6], $days[0]],
        ) as $row) {
            foreach ($days as $date) {
                if ($date >= $row['start_date'] && $date <= $row['end_date']) {
                    $out['leave'][(string) $row['employee_id']][$date] = true;
                }
            }
        }

        foreach ($this->holidaysBetween($days[0], $days[6]) as $date => $holiday) {
            $out['holidays'][$date] = $holiday;
        }

        return $out;
    }

    public static function locked(array $week, string $employeeId, string $date): bool
    {
        $holiday = $week['holidays'][$date] ?? null;

        return ! empty($week['leave'][$employeeId][$date]) || ($holiday && ! (int) $holiday['is_paid']);
    }

    public function scheduleFor(string $id): ?array
    {
        return Db::one(
            'SELECT es.employee_id, es.work_date, e.department_id, e.position_id
               FROM employee_schedules es JOIN employees e ON e.employee_id = es.employee_id
              WHERE es.schedule_id = ? OR es.employee_id = ?
              ORDER BY (es.schedule_id = ?) DESC, es.work_date DESC LIMIT 1',
            [$id, $id, $id],
        );
    }

    public function departmentExists(string $department): bool
    {
        return (bool) Db::val('SELECT 1 FROM departments WHERE department_id = ?', [$department]);
    }

    public function activeShifts(): array
    {
        return Db::all('SELECT shift_id, shift_code, name, start_time, end_time FROM shifts WHERE is_active = 1 ORDER BY start_time');
    }

    public function allShifts(): array
    {
        return array_column(Db::all('SELECT shift_id, shift_code, name, start_time, end_time FROM shifts'), null, 'shift_id');
    }

    public function departments(bool $ownDepartment, string $userDepartment): array
    {
        return $ownDepartment
            ? Db::all('SELECT department_id, name FROM departments WHERE department_id = ?', [$userDepartment])
            : Db::all('SELECT department_id, name FROM departments ORDER BY name');
    }

    public function positionsIn(string $department): array
    {
        return $department === '' ? [] : Db::all(
            'SELECT DISTINCT p.position_id, p.title FROM positions p JOIN employees e ON e.position_id = p.position_id
              WHERE e.department_id = ? ORDER BY p.title',
            [$department],
        );
    }

    public function stats(User $user): array
    {
        [$scopeSql, $params] = $this->access->scopeWhere($user, 'schedule.manage', 'e');
        $today = CarbonImmutable::today();
        $monday = $today->startOfWeek()->toDateString();
        $sunday = $today->endOfWeek()->toDateString();

        $stats = Db::one(
            "SELECT COUNT(*) AS employees,
                    COALESCE(SUM(EXISTS (SELECT 1 FROM employee_schedules es WHERE es.employee_id = e.employee_id AND es.work_date = ?)), 0) AS today,
                    COALESCE(SUM(EXISTS (SELECT 1 FROM employee_schedules es WHERE es.employee_id = e.employee_id AND es.work_date BETWEEN ? AND ?)), 0) AS week
               FROM employees e WHERE $scopeSql",
            [$today->toDateString(), $monday, $sunday, ...$params],
        ) ?? ['employees' => 0, 'today' => 0, 'week' => 0];

        return array_map('intval', $stats);
    }

    public function discordOf(string $employeeId): ?array
    {
        return $employeeId !== '' ? Db::one('SELECT discord_id FROM employee_discord WHERE employee_id = ?', [$employeeId]) : null;
    }

    public function saveCells(User $user, array $week, array $wanted, string $monday): array
    {
        $people = array_column($week['employees'], null, 'employee_id');
        $validShifts = array_fill_keys(array_map('strval', array_column($this->activeShifts(), 'shift_id')), true);
        $saved = 0;
        $errors = [];
        $warnings = [];
        $changed = [];

        foreach ($wanted as $employeeId => $dates) {
            $employeeId = (string) $employeeId;
            $person = $people[$employeeId] ?? null;
            if (! $person || ! is_array($dates) || ! $this->access->can($user, 'schedule.manage', $person)) {
                continue;
            }

            foreach ((array) $dates as $date => $rawValue) {
                $date = (string) $date;
                if (! is_string($rawValue) && ! is_numeric($rawValue)) {
                    continue;
                }
                $value = (string) $rawValue;
                if (
                    ! in_array($date, $week['days'], true)
                    || ($value !== '' && $value !== 'rest' && ! isset($validShifts[$value]))
                    || self::locked($week, $employeeId, $date)
                    || $value === (string) ($week['cells'][$employeeId][$date] ?? '')
                ) {
                    continue;
                }

                $result = $this->checkSchedule($user, $employeeId, $date, $value === '' ? null : $value);
                if ($result['errors'] !== []) {
                    $errors[] = $person['fullname'].' '.CarbonImmutable::parse($date)->format('D M j').': '.implode(' ', $result['errors']);

                    continue;
                }

                $this->persistSchedule($user, $employeeId, $date, $value, (int) $result['rest_day_work']);
                if ($value === '' || $value === 'rest') {
                    LaravelDB::table('absences')->where('employee_id', $employeeId)->where('absence_date', $date)->whereNull('payroll_period_id')->delete();
                }

                $this->audit->log('shift.schedule.save', ['employee_id' => $employeeId, 'work_date' => $date, 'shift_id' => $value === '' ? null : $value,
                    'rest_day_work' => $result['rest_day_work'], 'warnings' => $result['warnings']], [
                        'description' => 'Schedule of '.$date.': '.($value === '' ? 'removed' : ($value === 'rest' ? 'rest day' : 'shift')),
                    ]);
                foreach ($result['warnings'] as $warning) {
                    $warnings[$warning] = true;
                }
                $changed[$employeeId] = (string) $person['department_id'];
                $saved++;
            }
        }

        foreach ($changed as $employeeId => $departmentId) {
            if ($this->isPublished($departmentId, $monday)) {
                $this->notifyScheduleWeek($employeeId, $monday, (string) $user->user_id, false);
            }
        }

        return ['saved' => $saved, 'errors' => $errors, 'warnings' => $warnings];
    }

    public function saveNotes(User $user, array $week, array $notes): int
    {
        $people = array_column($week['employees'], null, 'employee_id');
        $saved = 0;
        foreach ($notes as $employeeId => $dates) {
            $employeeId = (string) $employeeId;
            $person = $people[$employeeId] ?? null;
            if (! $person || ! is_array($dates) || ! $this->access->can($user, 'schedule.manage', $person)) {
                continue;
            }
            foreach ((array) $dates as $date => $note) {
                if (! is_string($note) && ! is_numeric($note)) {
                    continue;
                }
                $date = (string) $date;
                $note = mb_substr(trim((string) $note), 0, 500);
                if (! in_array($date, $week['days'], true) || $note === (string) ($week['notes'][$employeeId][$date] ?? '')) {
                    continue;
                }

                $this->upsertNote($employeeId, $date, $note, (string) $user->user_id);
                $saved++;
            }
        }

        return $saved;
    }

    public function mySchedule(string $employeeId, string $monthStart, string $monthEnd): array
    {
        if ($employeeId === '') {
            return [];
        }

        $department = (string) (Db::val('SELECT department_id FROM employees WHERE employee_id = ?', [$employeeId]) ?? '');
        $mine = [];
        foreach (Db::all(
            'SELECT es.work_date, es.shift_id, es.status, es.notes, es.rest_day_work FROM employee_schedules es
              WHERE es.employee_id = ? AND es.work_date BETWEEN ? AND ?',
            [$employeeId, $monthStart, $monthEnd],
        ) as $row) {
            $monday = self::monday((string) $row['work_date']);
            if ($this->isPublished($department, $monday)) {
                $mine[$row['work_date']] = $row;
            }
        }

        return $mine;
    }

    public function myLeave(string $employeeId, string $monthStart, string $monthEnd): array
    {
        $leave = [];
        if ($employeeId === '') {
            return $leave;
        }
        foreach (Db::all(
            "SELECT start_date, end_date FROM leave_requests
              WHERE employee_id = ? AND status = 'Approved' AND start_date <= ? AND end_date >= ?",
            [$employeeId, $monthEnd, $monthStart],
        ) as $row) {
            for ($date = max($row['start_date'], $monthStart); $date <= min($row['end_date'], $monthEnd); $date = CarbonImmutable::parse($date)->addDay()->toDateString()) {
                $leave[$date] = true;
            }
        }

        return $leave;
    }

    public function holidaysBetween(string $from, string $to): array
    {
        return array_column(Db::all(
            "SELECT h.holiday_date, h.holiday_name, t.color_code, t.is_paid
               FROM holidays h JOIN holiday_types t ON t.holiday_type_id = h.holiday_type_id
              WHERE h.holiday_date BETWEEN ? AND ? AND h.status = 'Active'",
            [$from, $to],
        ), null, 'holiday_date');
    }

    public function draftWeeks(string $employeeId, string $from, string $to): array
    {
        $department = (string) (Db::val('SELECT department_id FROM employees WHERE employee_id = ?', [$employeeId]) ?? '');
        $weeks = [];
        for ($monday = self::monday($from); $monday <= $to; $monday = CarbonImmutable::parse($monday)->addWeek()->toDateString()) {
            if (! $this->isPublished($department, $monday)) {
                $weeks[] = $monday;
            }
        }

        return $weeks;
    }

    public function isPublished(?string $department, string $monday): bool
    {
        if (($department ?? '') === '' || $monday < $this->publishFrom()) {
            return true;
        }

        return (bool) Db::val('SELECT 1 FROM schedule_publications WHERE department_id = ? AND week_start = ?', [$department, $monday]);
    }

    public function calendarFeedUrl(string $employeeId, bool $reset = false): ?string
    {
        if ($employeeId === '' || ! LaravelDB::getSchemaBuilder()->hasTable('calendar_feed_tokens')) {
            return null;
        }

        $token = $reset ? null : Db::val('SELECT token FROM calendar_feed_tokens WHERE employee_id = ?', [$employeeId]);
        if ($token === null) {
            $token = bin2hex(random_bytes(24));
            LaravelDB::table('calendar_feed_tokens')->updateOrInsert(
                ['employee_id' => $employeeId],
                ['token' => $token, 'created_at' => now(), 'last_used_at' => null],
            );
        }

        return url('/hr3/shift/calendar-feed.php?t='.rawurlencode((string) $token));
    }

    private function checkSchedule(User $user, string $employeeId, string $date, ?string $shiftId): array
    {
        $out = ['errors' => [], 'warnings' => [], 'rest_day_work' => 0];
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date);
        if (! $day || $day->format('Y-m-d') !== $date) {
            $out['errors'][] = 'The date is not valid.';

            return $out;
        }
        if ($this->payrollLocked($date)) {
            $out['errors'][] = 'The payroll for '.$day->format('M j, Y').' is approved: the schedule is final.';

            return $out;
        }
        if ($date < CarbonImmutable::today()->toDateString() && $this->access->scope($user, 'schedule.manage') !== 'all') {
            $out['errors'][] = 'Past schedules can only be changed by HR (it would change attendance and absences).';

            return $out;
        }

        $from = $day->subDays(6)->toDateString();
        $to = $day->addDays(6)->toDateString();
        $around = $this->scheduleRows($employeeId, $from, $to);
        $current = $around[$date] ?? null;
        if ($current && Db::val('SELECT 1 FROM attendance WHERE schedule_id = ? AND clock_in IS NOT NULL LIMIT 1', [$current['schedule_id']])) {
            $out['errors'][] = 'There is already a clock-in on '.$day->format('M j, Y').'. Correct the attendance instead of changing the schedule.';

            return $out;
        }
        if ($shiftId === null || $shiftId === 'rest') {
            return $out;
        }

        $shift = Db::one('SELECT shift_id, shift_code, name, start_time, end_time, break_minutes, is_overnight FROM shifts WHERE shift_id = ?', [$shiftId]);
        if (! $shift) {
            $out['errors'][] = 'Choose a shift.';

            return $out;
        }
        $leave = $this->leaveOn($employeeId, $date);
        if ($leave && ! $leave['half_day']) {
            $out['errors'][] = 'Approved '.$leave['leave_name'].' on '.$day->format('M j, Y').'. Cancel the leave first.';

            return $out;
        }
        if ($leave) {
            $out['warnings'][] = 'Half-day leave ('.$leave['half_day'].') on '.$day->format('M j, Y').'.';
        }

        $window = $this->shiftWindow($date, $shift['start_time'], $shift['end_time'], (bool) $shift['is_overnight']);
        $minRest = $this->minRestHours();
        foreach ([-1, 1] as $step) {
            $otherDate = $day->addDays($step)->toDateString();
            $other = $around[$otherDate] ?? null;
            if ($this->dayKind($other) !== 'work') {
                continue;
            }
            $otherWindow = $this->shiftWindow($other['work_date'], $other['start_time'], $other['end_time'], (bool) $other['is_overnight']);
            $rest = round(($step < 0 ? $window[0] - $otherWindow[1] : $otherWindow[0] - $window[1]) / 3600, 2);
            if ($rest < $minRest) {
                $out['errors'][] = sprintf(
                    'Only %s h of rest between this shift and the %s on %s (at least %s h).',
                    $this->hours(max(0, $rest)),
                    $other['shift_name'],
                    CarbonImmutable::parse($other['work_date'])->format('M j, Y'),
                    $this->hours($minRest),
                );
            }
        }
        if ($out['errors'] !== []) {
            return $out;
        }

        if ($current && $current['status'] === 'rest_day') {
            $out['rest_day_work'] = 1;
            $out['warnings'][] = $day->format('M j, Y').' is a rest day: this is rest-day work (+30% in payroll).';
        } else {
            $run = 0;
            for ($offset = 1; $offset <= 6 && $this->dayKind($around[$day->subDays($offset)->toDateString()] ?? null) === 'work'; $offset++) {
                $run++;
            }
            if ($run >= 6) {
                $out['rest_day_work'] = 1;
                $out['warnings'][] = 'This is the 7th work day in a row: give a rest day. It is paid as rest-day work.';
            }
        }

        return $out;
    }

    private function scheduleRows(string $employeeId, string $from, string $to): array
    {
        return array_column(Db::all(
            'SELECT es.schedule_id, es.work_date, es.status, es.shift_id, es.rest_day_work, s.shift_code,
                    s.name AS shift_name, s.start_time, s.end_time, s.break_minutes, s.is_overnight
               FROM employee_schedules es LEFT JOIN shifts s ON s.shift_id = es.shift_id
              WHERE es.employee_id = ? AND es.work_date BETWEEN ? AND ?',
            [$employeeId, $from, $to],
        ), null, 'work_date');
    }

    private function leaveOn(string $employeeId, string $date): ?array
    {
        $found = null;
        foreach (Db::all(
            "SELECT lr.leave_request_id, lr.half_day, lr.start_date, lr.end_date, lr.counted_dates, lt.leave_name
               FROM leave_requests lr JOIN leave_types lt ON lt.leave_type_id = lr.leave_type_id
              WHERE lr.employee_id = ? AND lr.status = 'Approved' AND ? BETWEEN lr.start_date AND lr.end_date",
            [$employeeId, $date],
        ) as $leave) {
            $savedDates = json_decode((string) ($leave['counted_dates'] ?? ''), true);
            $counted = ! is_array($savedDates) || in_array($date, array_values(array_filter($savedDates, 'is_string')), true);
            if ($counted && ($found === null || ($found['half_day'] && ! $leave['half_day']))) {
                $found = $leave;
            }
        }

        return $found;
    }

    private function payrollLocked(string $date): bool
    {
        if (Db::val("SELECT 1 FROM payroll_periods WHERE ? BETWEEN start_date AND end_date AND run_type = 'Regular' AND status IN ('Approved', 'Released') LIMIT 1", [$date])) {
            return true;
        }

        try {
            return (bool) Db::val("SELECT 1 FROM timesheet_cutoffs WHERE ? BETWEEN period_start AND period_end AND status = 'Closed' LIMIT 1", [$date]);
        } catch (QueryException $exception) {
            Log::notice('Timesheet cut-off table unavailable while checking a roster change.', ['exception' => $exception]);

            return false;
        }
    }

    private function minRestHours(): float
    {
        return (float) (Db::val("SELECT value FROM payroll_settings WHERE setting_key = 'min_rest_hours'") ?? 8);
    }

    private function shiftWindow(string $date, string $start, string $end, bool $overnight): array
    {
        $from = CarbonImmutable::parse($date.' '.$start)->getTimestamp();
        $to = CarbonImmutable::parse($date.' '.$end)->getTimestamp();
        if ($overnight || $to <= $from) {
            $to += 86400;
        }

        return [$from, $to];
    }

    private function dayKind(?array $row): string
    {
        if ($row && $row['status'] === 'scheduled' && ! empty($row['shift_id'])) {
            return 'work';
        }

        return $row && $row['status'] === 'rest_day' ? 'rest' : 'none';
    }

    private function persistSchedule(User $user, string $employeeId, string $date, string $value, int $restDayWork): void
    {
        if ($value === '') {
            $updated = LaravelDB::table('employee_schedules')->where('employee_id', $employeeId)->where('work_date', $date)
                ->whereNotNull('notes')->where('notes', '<>', '')
                ->update(['shift_id' => null, 'status' => 'unassigned', 'rest_day_work' => 0, 'assigned_by' => $user->user_id, 'updated_at' => now()]);
            if ($updated === 0) {
                LaravelDB::table('employee_schedules')->where('employee_id', $employeeId)->where('work_date', $date)
                    ->where(fn ($query) => $query->whereNull('notes')->orWhere('notes', ''))->delete();
            }

            return;
        }

        $this->upsertSchedule($employeeId, $date, [
            'shift_id' => $value === 'rest' ? null : $value,
            'status' => $value === 'rest' ? 'rest_day' : 'scheduled',
            'rest_day_work' => $value === 'rest' ? 0 : $restDayWork,
            'assigned_by' => $user->user_id,
        ]);
    }

    private function upsertSchedule(string $employeeId, string $date, array $values): void
    {
        $query = LaravelDB::table('employee_schedules')->where('employee_id', $employeeId)->where('work_date', $date);
        if ($query->exists()) {
            $query->update($values + ['updated_at' => now()]);

            return;
        }

        LaravelDB::table('employee_schedules')->insert($values + [
            'schedule_id' => (string) Str::uuid(),
            'employee_id' => $employeeId,
            'work_date' => $date,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function upsertNote(string $employeeId, string $date, string $note, string $actorUserId): void
    {
        $query = LaravelDB::table('employee_schedules')->where('employee_id', $employeeId)->where('work_date', $date);
        if ($query->exists()) {
            $query->update(['notes' => $note, 'updated_at' => now()]);

            return;
        }

        LaravelDB::table('employee_schedules')->insert([
            'schedule_id' => (string) Str::uuid(),
            'employee_id' => $employeeId,
            'work_date' => $date,
            'shift_id' => null,
            'status' => 'unassigned',
            'rest_day_work' => 0,
            'assigned_by' => $actorUserId,
            'notes' => $note,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function publishFrom(): string
    {
        try {
            return (string) (Db::val("SELECT value FROM erp_settings WHERE setting_key = 'roster_publish_from'") ?? '9999-12-31');
        } catch (QueryException $exception) {
            Log::notice('Roster publishing settings unavailable; existing schedules are treated as published.', ['exception' => $exception]);

            return '9999-12-31';
        }
    }

    private function notifyScheduleWeek(string $employeeId, string $monday, string $actor, bool $published): void
    {
        try {
            $employee = Db::one('SELECT e.user_id, e.department_id FROM employees e WHERE e.employee_id = ?', [$employeeId]);
            if (! $employee || ! $employee['user_id'] || (string) $employee['user_id'] === $actor) {
                return;
            }

            $sunday = CarbonImmutable::parse($monday)->addDays(6)->toDateString();
            $rows = Db::all(
                'SELECT es.work_date, es.status, s.name, s.start_time, s.end_time
                   FROM employee_schedules es LEFT JOIN shifts s ON s.shift_id = es.shift_id
                  WHERE es.employee_id = ? AND es.work_date BETWEEN ? AND ?',
                [$employeeId, $monday, $sunday],
            );
            $byDate = [];
            foreach ($rows as $row) {
                if ($row['name'] !== null) {
                    $byDate[$row['work_date']] = $this->shiftText($row['name'], $row['start_time'], $row['end_time'])
                        .($row['status'] === 'half_day' ? ', half day' : '');
                }
            }

            $message = $this->weekSummary($monday, $byDate);
            $start = CarbonImmutable::parse($monday);
            $end = CarbonImmutable::parse($sunday);
            $range = $start->format('M j').' - '.($start->format('M') === $end->format('M') ? $end->format('j') : $end->format('M j'));
            $title = $published ? "Your schedule for $range is out" : "Your schedule for $range changed";
            $sourceId = "week:$employeeId:$monday";
            $existing = LaravelDB::table('notifications as n')
                ->select('n.notification_id')
                ->where('n.recipient_role', 'employee')
                ->where('n.recipient_id', $employee['user_id'])
                ->where('n.source_table', 'employee_schedules')
                ->where('n.source_id', $sourceId)
                ->where('n.is_read', 0)
                ->where('n.created_at', '>=', now()->subMinutes(30))
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('email_log as el')->whereColumn('el.notification_id', 'n.notification_id'))
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('discord_notification_log as dl')->whereColumn('dl.notification_id', 'n.notification_id'))
                ->orderByDesc('n.notification_id')
                ->first();

            if ($existing) {
                LaravelDB::table('notifications')->where('notification_id', $existing->notification_id)->update([
                    'title' => $title, 'message' => $message, 'created_at' => now(),
                ]);

                return;
            }

            $this->notifier->user('employee', (string) $employee['user_id'], (string) $employee['department_id'],
                'employee_schedules', $sourceId, $title, $message, true, false);
        } catch (Throwable $exception) {
            Log::warning('HR3 schedule notification failed; the roster was saved.', ['exception' => $exception]);
        }
    }

    private function weekSummary(string $monday, array $byDate): string
    {
        $parts = [];
        $start = $end = $label = null;
        for ($offset = 0; $offset <= 7; $offset++) {
            $date = CarbonImmutable::parse($monday)->addDays($offset);
            $next = $offset < 7 ? ($byDate[$date->toDateString()] ?? 'off') : null;
            if ($next !== $label) {
                if ($label !== null) {
                    $parts[] = $start->format('D').($start->equalTo($end) ? '' : '-'.$end->format('D')).": $label";
                }
                $start = $date;
                $label = $next;
            }
            $end = $date;
        }

        return implode('. ', $parts).'.';
    }

    private function shiftText(string $name, string $start, string $end): string
    {
        return $name.' ('.CarbonImmutable::parse($start)->format('g:i A').' - '.CarbonImmutable::parse($end)->format('g:i A').')';
    }

    private function hours(float $hours): string
    {
        return rtrim(rtrim(number_format($hours, 1), '0'), '.');
    }
}
