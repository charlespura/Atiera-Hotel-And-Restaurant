<?php

namespace App\Hr3\Shift;

use App\Models\User;
use App\Shared\Notifications\EmailDelivery;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Lookups;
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
        $day = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', $date), null, false);

        return ($day && $day->format('Y-m-d') === $date ? $day : CarbonImmutable::today())->startOfWeek()->toDateString();
    }

    /** @return array<string, array<mixed>> */
    public function week(string $department, string $position, string $monday): array
    {
        $days = array_map(static fn (int $offset): string => CarbonImmutable::parse($monday)->addDays($offset)->toDateString(), range(0, 6));
        $out = ['days' => $days, 'employees' => [], 'cells' => [], 'notes' => [], 'restWork' => [], 'leave' => [], 'holidays' => []];
        if (! Lookups::positionMatches($department, $position)) {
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

    /** @param array<mixed> $week */
    public static function locked(array $week, string $employeeId, string $date): bool
    {
        $holiday = $week['holidays'][$date] ?? null;

        return ! empty($week['leave'][$employeeId][$date]) || ($holiday && ! (int) $holiday['is_paid']);
    }

    /** @return array<string, mixed>|null */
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

    /** @return list<array<string, mixed>> */
    public function activeShifts(): array
    {
        return Db::all('SELECT shift_id, shift_code, name, start_time, end_time FROM shifts WHERE is_active = 1 ORDER BY start_time');
    }

    /** @return array<array-key, array<string, mixed>> */
    public function allShifts(): array
    {
        return array_column(Db::all('SELECT shift_id, shift_code, name, start_time, end_time FROM shifts'), null, 'shift_id');
    }

    /** @return list<array<string, mixed>> */
    public function departments(bool $ownDepartment, string $userDepartment): array
    {
        return $ownDepartment
            ? Db::all('SELECT department_id, name FROM departments WHERE department_id = ?', [$userDepartment])
            : Db::all('SELECT department_id, name FROM departments ORDER BY name');
    }

    /** @return list<array<string, mixed>> */
    public function positionsIn(string $department): array
    {
        return $department === '' ? [] : Db::all(
            'SELECT DISTINCT p.position_id, p.title FROM positions p JOIN employees e ON e.position_id = p.position_id AND e.department_id = p.department_id
              WHERE e.department_id = ? ORDER BY p.title',
            [$department],
        );
    }

    /** @return array<string, int> */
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

    /** @return array<string, mixed>|null */
    public function discordOf(string $employeeId): ?array
    {
        return $employeeId !== '' ? Db::one('SELECT discord_id FROM employee_discord WHERE employee_id = ?', [$employeeId]) : null;
    }

    /**
     * @param array<mixed> $wanted
     * @param array<mixed> $week
     * @return array<string, mixed>
     */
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
                if ($rawValue !== null && ! is_string($rawValue) && ! is_numeric($rawValue)) {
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

    /**
     * Assign a free employee from the staffing planner through the same schedule checks and persistence
     * used by the roster.
     *
     * @return array{saved: bool, errors: list<string>, warnings: list<string>, rest_day_work: int}
     */
    public function assignStaffingShift(User $user, string $employeeId, string $date, string $shiftId, string $note): array
    {
        $person = Db::one(
            "SELECT employee_id, department_id, CONCAT(first_name, ' ', last_name) AS fullname
               FROM employees WHERE employee_id = ? AND status IN (1, 2)",
            [$employeeId],
        );
        if (! $person || ! $this->access->can($user, 'schedule.manage', $person)) {
            return ['saved' => false, 'errors' => ['This employee is outside your schedule scope or is no longer active.'], 'warnings' => [], 'rest_day_work' => 0];
        }

        if (! in_array($shiftId, array_column($this->activeShifts(), 'shift_id'), true)) {
            return ['saved' => false, 'errors' => ['Choose an active shift.'], 'warnings' => [], 'rest_day_work' => 0];
        }
        if (Db::val(
            'SELECT 1 FROM employee_schedules WHERE employee_id = ? AND work_date = ? AND shift_id IS NOT NULL LIMIT 1',
            [$employeeId, $date],
        )) {
            return ['saved' => false, 'errors' => [(string) $person['fullname'].' is already scheduled that day.'], 'warnings' => [], 'rest_day_work' => 0];
        }

        $week = ['holidays' => $this->holidaysBetween($date, $date), 'leave' => []];
        if (self::locked($week, $employeeId, $date)) {
            return ['saved' => false, 'errors' => ['An unpaid holiday locks this schedule.'], 'warnings' => [], 'rest_day_work' => 0];
        }

        $check = $this->checkSchedule($user, $employeeId, $date, $shiftId);
        if ($check['errors'] !== []) {
            return ['saved' => false, 'errors' => $check['errors'], 'warnings' => $check['warnings'], 'rest_day_work' => 0];
        }

        $this->persistSchedule($user, $employeeId, $date, $shiftId, (int) $check['rest_day_work']);
        LaravelDB::table('employee_schedules')
            ->where('employee_id', $employeeId)
            ->where('work_date', $date)
            ->where(fn ($query) => $query->whereNull('notes')->orWhere('notes', ''))
            ->update(['notes' => mb_substr(trim($note), 0, 500), 'updated_at' => now()]);
        $this->audit->log('shift.schedule.save', [
            'employee_id' => $employeeId,
            'work_date' => $date,
            'shift_id' => $shiftId,
            'rest_day_work' => $check['rest_day_work'],
            'warnings' => $check['warnings'],
        ], ['description' => 'Staffing planner assigned a shift on '.$date]);

        $monday = self::monday($date);
        if ($this->isPublished((string) $person['department_id'], $monday)) {
            $this->notifyScheduleWeek($employeeId, $monday, (string) $user->user_id, false);
        }

        return [
            'saved' => true,
            'errors' => [],
            'warnings' => $check['warnings'],
            'rest_day_work' => (int) $check['rest_day_work'],
        ];
    }

    /**
     * @param array<mixed> $notes
     * @param array<mixed> $week
     */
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

    /**
     * @param  list<array{0: string, 1: string, 2: string|null}>  $changes
     * @return array{errors: list<string>, warnings: list<string>}
     */
    public function requestScheduleChanges(User $user, array $changes, bool $swap = false, bool $apply = false): array
    {
        $validated = [];
        $errors = [];
        $warnings = [];
        foreach ($changes as [$employeeId, $date, $value]) {
            $employee = Db::one('SELECT employee_id, department_id FROM employees WHERE employee_id = ?', [$employeeId]);
            $requester = $this->access->for($user);
            $requesterDepartment = $requester['department_id'] ?? null;
            $sameDepartmentSwap = $swap
                && $this->access->scope($user, 'schedule.request') !== null
                && $requesterDepartment !== null
                && $employee
                && (string) $employee['department_id'] === (string) $requesterDepartment;
            if (
                ! $employee
                || (
                    ! $this->access->can($user, 'schedule.manage', $employee)
                    && ! $this->access->can($user, 'schedule.request', $employee)
                    && ! $sameDepartmentSwap
                )
            ) {
                $errors[] = 'You cannot change this employee\'s schedule.';

                continue;
            }

            $check = $this->checkSchedule($user, $employeeId, $date, $value, $swap);
            if ($check['errors'] !== []) {
                $errors = [...$errors, ...$check['errors']];

                continue;
            }
            $validated[] = [$employeeId, $date, $value, (int) $check['rest_day_work']];
            $warnings = [...$warnings, ...$check['warnings']];
        }
        $errors = array_values(array_unique($errors));
        $warnings = array_values(array_unique($warnings));
        if ($errors !== [] || ! $apply) {
            return ['errors' => $errors, 'warnings' => $warnings];
        }

        $changed = [];
        foreach ($validated as [$employeeId, $date, $value, $restDayWork]) {
            $this->persistSchedule($user, $employeeId, $date, $value ?? '', $restDayWork);
            if ($value === null || $value === 'rest') {
                LaravelDB::table('absences')
                    ->where('employee_id', $employeeId)
                    ->where('absence_date', $date)
                    ->whereNull('payroll_period_id')
                    ->delete();
            }

            $this->audit->log('shift.schedule.save', [
                'employee_id' => $employeeId,
                'work_date' => $date,
                'shift_id' => $value === 'rest' ? null : $value,
                'rest_day_work' => $restDayWork,
                'warnings' => $warnings,
            ], [
                'description' => 'Schedule of '.$date.': '.($value === null ? 'removed' : ($value === 'rest' ? 'rest day' : 'shift')),
            ]);
            $changed[$employeeId][self::monday($date)] = true;
        }

        foreach ($changed as $employeeId => $weeks) {
            $departmentId = (string) (Db::val('SELECT department_id FROM employees WHERE employee_id = ?', [$employeeId]) ?? '');
            foreach (array_keys($weeks) as $monday) {
                if ($this->isPublished($departmentId, $monday)) {
                    $this->notifyScheduleWeek((string) $employeeId, $monday, (string) $user->user_id, false);
                }
            }
        }

        return ['errors' => [], 'warnings' => $warnings];
    }

    /**
     * @param  list<array{employee_id: string, date: string, value: string}>  $changes
     * @return array{shift: int, rest: int, kept: int, skipped: int, reasons: array<string, true>, cells: list<array<string, mixed>>, changes: int, fingerprint: string, stale: bool, publishedWeeks: list<string>}
     */
    public function autoBalanceSchedule(User $user, array $changes, bool $replace, bool $preview = false, ?string $expected = null): array
    {
        $counts = ['shift' => 0, 'rest' => 0, 'kept' => 0, 'skipped' => 0];
        $reasons = [];
        $weeks = [];
        $people = [];
        $shifts = [];
        $planned = [];
        $cells = [];
        $pending = [];
        $changed = [];

        foreach ($changes as $change) {
            $employeeId = $change['employee_id'];
            $date = $change['date'];
            $value = $change['value'];
            if (! array_key_exists($employeeId, $people)) {
                $people[$employeeId] = Db::one('SELECT employee_id, department_id, position_id FROM employees WHERE employee_id = ?', [$employeeId]);
            }
            $employee = $people[$employeeId];
            $cell = ['employee_id' => $employeeId, 'date' => $date, 'current' => '', 'value' => $value, 'status' => 'skipped', 'reasons' => []];

            if (! $employee || ! $this->access->can($user, 'schedule.manage', $employee)) {
                $counts['skipped']++;
                $reason = 'You cannot change this employee\'s schedule.';
                $reasons[$reason] = true;
                $cell['reasons'][] = $reason;
                $cells[] = $cell;

                continue;
            }

            $departmentId = (string) $employee['department_id'];
            $positionId = (string) $employee['position_id'];
            $monday = self::monday($date);
            $weeks[$departmentId][$positionId][$monday] ??= $this->week($departmentId, $positionId, $monday);
            $week = &$weeks[$departmentId][$positionId][$monday];
            $current = (string) ($week['cells'][$employeeId][$date] ?? '');
            $cell['current'] = $current;

            if (! $replace && $current !== '') {
                $counts['kept']++;
                $cell['status'] = 'kept';
                $cell['value'] = $current;
                $cell['reasons'][] = 'Existing assignment kept.';
                $cells[] = $cell;
                unset($week);

                continue;
            }

            if (self::locked($week, $employeeId, $date)) {
                $counts['skipped']++;
                $reason = ! empty($week['leave'][$employeeId][$date]) ? 'Approved leave.' : 'Unpaid holiday.';
                $reasons[$reason] = true;
                $cell['reasons'][] = $reason;
                $cells[] = $cell;
                unset($week);

                continue;
            }

            if ($current === $value) {
                $counts[$value === 'rest' ? 'rest' : 'shift']++;
                $cell['status'] = 'unchanged';
                $cell['reasons'][] = 'Already matches the rotation.';
                $cells[] = $cell;
                unset($week);

                continue;
            }

            $check = $this->checkSchedule($user, $employeeId, $date, $value, planned: $planned[$employeeId] ?? []);
            if ($check['errors'] !== [] && $value !== 'rest' && array_filter(
                $check['errors'],
                static fn ($error): bool => is_string($error) && str_contains($error, 'of rest'),
            ) !== []) {
                $restCheck = $this->checkSchedule($user, $employeeId, $date, 'rest', planned: $planned[$employeeId] ?? []);
                if ($restCheck['errors'] === []) {
                    $cell['reasons'] = $check['errors'];
                    $value = 'rest';
                    $check = $restCheck;
                }
            }

            if ($check['errors'] !== []) {
                $counts['skipped']++;
                $reasons[(string) ($check['errors'][0] ?? 'Skipped')] = true;
                $cell['reasons'] = $check['errors'];
                $cells[] = $cell;
                unset($week);

                continue;
            }

            if ($current === $value) {
                $counts['rest']++;
                $cell['status'] = 'unchanged';
                $cell['value'] = $value;
                $cells[] = $cell;
                unset($week);

                continue;
            }

            $cell['status'] = $current === '' ? 'add' : 'replace';
            $cell['value'] = $value;
            $cell['reasons'] = [...$cell['reasons'], ...$check['warnings']];
            $cells[] = $cell;
            $pending[] = [$employeeId, $date, $value, (int) $check['rest_day_work'], $check['warnings']];
            if ($value !== 'rest') {
                $shifts[$value] ??= Db::one('SELECT shift_id, name AS shift_name, start_time, end_time, is_overnight FROM shifts WHERE shift_id = ?', [$value]) ?? [];
            }
            $planned[$employeeId][$date] = ['work_date' => $date, 'status' => $value === 'rest' ? 'rest_day' : 'scheduled']
                + ($shifts[$value] ?? []);
            $week['cells'][$employeeId][$date] = $value;
            $changed[$employeeId][$monday] = $departmentId;
            $counts[$value === 'rest' ? 'rest' : 'shift']++;
            unset($week);
        }

        $publications = [];
        $publishedWeeks = [];
        foreach ($changed as $employeeWeeks) {
            foreach ($employeeWeeks as $monday => $departmentId) {
                $publications[$departmentId][$monday] ??= $this->isPublished($departmentId, $monday);
                if ($publications[$departmentId][$monday]) {
                    $publishedWeeks[$monday] = true;
                }
            }
        }
        $fingerprint = hash('sha256', json_encode([$cells, $shifts, $publications], JSON_THROW_ON_ERROR));
        $stale = $expected !== null && ! hash_equals($fingerprint, $expected);
        $result = $counts + ['reasons' => $reasons, 'cells' => $cells, 'changes' => count($pending),
            'fingerprint' => $fingerprint, 'stale' => $stale, 'publishedWeeks' => array_keys($publishedWeeks)];
        if ($preview || $stale) {
            return $result;
        }

        Db::tx(function () use ($user, $pending): void {
            foreach ($pending as [$employeeId, $date, $value, $restDayWork, $warnings]) {
                $this->persistSchedule($user, $employeeId, $date, $value, $restDayWork);
                if ($value === 'rest') {
                    LaravelDB::table('absences')->where('employee_id', $employeeId)
                        ->where('absence_date', $date)->whereNull('payroll_period_id')->delete();
                }
                $this->audit->log('shift.schedule.save', [
                    'employee_id' => $employeeId,
                    'work_date' => $date,
                    'shift_id' => $value === 'rest' ? null : $value,
                    'rest_day_work' => $restDayWork,
                    'warnings' => $warnings,
                ], [
                    'description' => 'Schedule of '.$date.': '.($value === 'rest' ? 'rest day' : 'shift'),
                ]);
            }
        });

        foreach ($changed as $employeeId => $employeeWeeks) {
            foreach ($employeeWeeks as $monday => $departmentId) {
                if ($this->isPublished($departmentId, $monday)) {
                    $this->notifyScheduleWeek((string) $employeeId, $monday, (string) $user->user_id, false);
                }
            }
        }

        return $result;
    }

    /** @return array<array-key, array<string, mixed>> */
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

    /** @return array<array-key, bool> */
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

    /** @return array<array-key, array<string, mixed>> */
    public function holidaysBetween(string $from, string $to): array
    {
        return array_column(Db::all(
            "SELECT h.holiday_date, h.holiday_name, t.color_code, t.is_paid
               FROM holidays h JOIN holiday_types t ON t.holiday_type_id = h.holiday_type_id
              WHERE h.holiday_date BETWEEN ? AND ? AND h.status = 'Active'",
            [$from, $to],
        ), null, 'holiday_date');
    }

    /** @return list<string> */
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

    /**
     * @return array{
     *     dates: list<string>,
     *     department: string,
     *     departmentId: string,
     *     monday: string,
     *     needsPublishing: bool,
     *     publication: array<string, mixed>|null,
     *     publishFrom: string,
     *     sunday: string,
     *     weekIsOver: bool,
     *     upcoming: list<array{monday: string, published: bool, publication: array<string, mixed>|null}>,
     *     week: array{people: list<array<string, mixed>>, no_schedule: list<string>, shifts: int, rest_days: int, gaps: array<string, list<array{0: string, 1: int, 2: int}>>}
     * }
     */
    public function publicationOverview(User $user, string $departmentId, string $monday): array
    {
        abort_unless($this->access->can($user, 'schedule.manage', ['department_id' => $departmentId]), 403);
        abort_unless($this->departmentExists($departmentId), 404);

        $publishFrom = $this->publishFrom();
        $publication = $this->publicationRecord($departmentId, $monday);
        $upcoming = [];
        $currentMonday = CarbonImmutable::today()->startOfWeek();
        for ($offset = 0; $offset < 6; $offset++) {
            $weekStart = $currentMonday->addWeeks($offset)->toDateString();
            $weekPublication = $this->publicationRecord($departmentId, $weekStart);
            $upcoming[] = [
                'monday' => $weekStart,
                'published' => $weekStart < $publishFrom || $weekPublication !== null,
                'publication' => $weekPublication,
            ];
        }

        return [
            'dates' => array_map(
                static fn (int $offset): string => CarbonImmutable::parse($monday)->addDays($offset)->toDateString(),
                range(0, 6),
            ),
            'department' => (string) Db::val('SELECT name FROM departments WHERE department_id = ?', [$departmentId]),
            'departmentId' => $departmentId,
            'monday' => $monday,
            'needsPublishing' => $monday >= $publishFrom,
            'publication' => $publication,
            'publishFrom' => $publishFrom,
            'sunday' => CarbonImmutable::parse($monday)->addDays(6)->toDateString(),
            'weekIsOver' => CarbonImmutable::parse($monday)->addDays(6)->toDateString() < CarbonImmutable::today()->toDateString(),
            'upcoming' => $upcoming,
            'week' => $this->publicationWeek($departmentId, $monday),
        ];
    }

    /** @return array{ok: bool, message: string, notified: int} */
    public function publishWeek(User $user, string $departmentId, string $monday): array
    {
        $monday = self::monday($monday);
        if (! $this->departmentExists($departmentId)) {
            return ['ok' => false, 'message' => __('Choose a department.'), 'notified' => 0];
        }
        if (! $this->access->can($user, 'schedule.manage', ['department_id' => $departmentId])) {
            return ['ok' => false, 'message' => __('You can publish only your own department\'s roster.'), 'notified' => 0];
        }

        $sunday = CarbonImmutable::parse($monday)->addDays(6)->toDateString();
        if ($sunday < CarbonImmutable::today()->toDateString()) {
            return ['ok' => false, 'message' => __('That week is over.'), 'notified' => 0];
        }
        $publishFrom = $this->publishFrom();
        if ($monday < $publishFrom) {
            return [
                'ok' => false,
                'message' => 'Staff already see that week: rosters are published from the week of '.CarbonImmutable::parse($publishFrom)->format('M j, Y').'.',
                'notified' => 0,
            ];
        }
        if ($this->publicationRecord($departmentId, $monday) !== null) {
            return ['ok' => false, 'message' => __('That week is already published. Changes now tell each employee at once.'), 'notified' => 0];
        }

        $week = $this->publicationWeek($departmentId, $monday);
        if ($week['shifts'] === 0) {
            return ['ok' => false, 'message' => __('Nobody has a shift that week yet. Build the roster first.'), 'notified' => 0];
        }

        $result = LaravelDB::transaction(function () use ($user, $departmentId, $monday): array {
            $inserted = LaravelDB::table('schedule_publications')->insertOrIgnore([
                'publication_id' => (string) Str::uuid(),
                'department_id' => $departmentId,
                'week_start' => $monday,
                'published_by' => $user->user_id,
                'published_at' => now(),
                'people_notified' => 0,
            ]);
            if ($inserted !== 1) {
                return ['ok' => false, 'message' => __('That week was just published by someone else.'), 'notified' => 0];
            }

            $notified = 0;
            foreach ($this->publicationWeek($departmentId, $monday)['people'] as $person) {
                if ($person['days'] !== [] && $this->notifyScheduleWeek((string) $person['employee_id'], $monday, (string) $user->user_id, true)) {
                    $notified++;
                }
            }
            LaravelDB::table('schedule_publications')
                ->where('department_id', $departmentId)
                ->where('week_start', $monday)
                ->update(['people_notified' => $notified]);

            return ['ok' => true, 'message' => "Roster published. $notified employee(s) were sent their week.", 'notified' => $notified];
        });

        if ($result['ok']) {
            $this->audit->log('hr3.roster.publish', [
                'department_id' => $departmentId,
                'week_start' => $monday,
                'notified' => $result['notified'],
            ], [
                'description' => 'Published the roster of '.(string) Db::val('SELECT name FROM departments WHERE department_id = ?', [$departmentId]).' for the week of '.$monday,
            ]);
        }

        return $result;
    }

    /** @return array{people: list<array<string, mixed>>, no_schedule: list<string>, shifts: int, rest_days: int, gaps: array<string, list<array{0: string, 1: int, 2: int}>>} */
    private function publicationWeek(string $departmentId, string $monday): array
    {
        $sunday = CarbonImmutable::parse($monday)->addDays(6)->toDateString();
        $people = [];
        foreach (Db::all(
            "SELECT e.employee_id, CONCAT(e.first_name, ' ', e.last_name) AS name, p.title AS position
               FROM employees e LEFT JOIN positions p ON p.position_id = e.position_id
              WHERE e.department_id = ? AND e.status IN (1, 2)
                AND (e.hire_date IS NULL OR e.hire_date <= ?)
                AND (e.end_date IS NULL OR e.end_date >= ?)
              ORDER BY name",
            [$departmentId, $sunday, $monday],
        ) as $person) {
            $employeeId = (string) $person['employee_id'];
            $people[$employeeId] = $person + ['days' => [], 'shifts' => 0, 'leave_days' => 0];
        }

        $out = ['people' => [], 'no_schedule' => [], 'shifts' => 0, 'rest_days' => 0, 'gaps' => []];
        if ($people === []) {
            return $out;
        }

        $employeeIds = array_keys($people);
        $marks = implode(', ', array_fill(0, count($employeeIds), '?'));
        foreach (Db::all(
            "SELECT es.employee_id, es.work_date, es.status, es.shift_id, s.shift_code
               FROM employee_schedules es LEFT JOIN shifts s ON s.shift_id = es.shift_id
              WHERE es.work_date BETWEEN ? AND ? AND es.employee_id IN ($marks)",
            [$monday, $sunday, ...$employeeIds],
        ) as $schedule) {
            $employeeId = (string) $schedule['employee_id'];
            if ($schedule['status'] === 'scheduled' && $schedule['shift_id'] !== null) {
                $people[$employeeId]['days'][$schedule['work_date']] = (string) ($schedule['shift_code'] ?? '');
                $people[$employeeId]['shifts']++;
                $out['shifts']++;
            } elseif ($schedule['status'] === 'rest_day') {
                $people[$employeeId]['days'][$schedule['work_date']] = 'Rest';
                $out['rest_days']++;
            }
        }

        foreach (Db::all(
            "SELECT employee_id, start_date, end_date, half_day, counted_dates
               FROM leave_requests
              WHERE status = 'Approved' AND end_date >= ? AND start_date <= ? AND employee_id IN ($marks)",
            [$monday, $sunday, ...$employeeIds],
        ) as $leave) {
            if (! empty($leave['half_day'])) {
                continue;
            }
            $countedDates = json_decode((string) ($leave['counted_dates'] ?? ''), true);
            $leaveDates = is_array($countedDates)
                ? $countedDates
                : array_map(
                    static fn (int $offset): string => CarbonImmutable::parse($leave['start_date'])->addDays($offset)->toDateString(),
                    range(0, (int) CarbonImmutable::parse($leave['start_date'])->diffInDays(CarbonImmutable::parse($leave['end_date']))),
                );
            foreach ($leaveDates as $date) {
                if (is_string($date) && $date >= $monday && $date <= $sunday) {
                    $employeeId = (string) $leave['employee_id'];
                    $people[$employeeId]['days'][$date] = 'Leave';
                    $people[$employeeId]['leave_days']++;
                }
            }
        }

        foreach ($people as $person) {
            if ($person['days'] === []) {
                $out['no_schedule'][] = $person['name'];
            }
        }
        $out['people'] = array_values($people);
        $out['gaps'] = $this->staffingGaps($departmentId, $monday);

        return $out;
    }

    /** @return array<string, list<array{0: string, 1: int, 2: int}>> */
    private function staffingGaps(string $departmentId, string $monday): array
    {
        $settings = array_column(Db::all('SELECT setting_key, value FROM erp_settings'), 'value', 'setting_key');
        $areas = [
            'housekeeping' => ['Housekeeping', 'staffing_dept_housekeeping'],
            'frontoffice' => ['Front Office', 'staffing_dept_frontoffice'],
            'fnb' => ['Food & Beverage', 'staffing_dept_fnb'],
        ];
        $areas = array_filter($areas, static fn (array $area): bool => (string) ($settings[$area[1]] ?? '') === $departmentId);
        if ($areas === []) {
            return [];
        }

        $perAttendant = max(1, (int) ($settings['staffing_rooms_per_attendant'] ?? 14));
        $perAgent = max(1, (int) ($settings['staffing_arrivals_per_agent'] ?? 20));
        $perServer = max(1, (int) ($settings['staffing_guests_per_server'] ?? 15));
        $hasRooms = (bool) Db::val('SELECT 1 FROM hotel_rooms WHERE is_active = 1 LIMIT 1');
        $nextMonday = CarbonImmutable::parse($monday)->addDays(7)->toDateString();
        $stays = Db::all(
            "SELECT arrival, departure FROM hotel_reservations
              WHERE status IN ('Confirmed', 'Checked in', 'Checked out') AND departure >= ? AND arrival <= ?",
            [$monday, $nextMonday],
        );
        $out = [];
        for ($offset = 0; $offset < 7; $offset++) {
            $day = CarbonImmutable::parse($monday)->addDays($offset);
            $date = $day->toDateString();
            $previous = $day->subDay()->toDateString();
            $toClean = count(array_filter($stays, static fn (array $stay): bool => $stay['arrival'] <= $previous && $stay['departure'] > $previous));
            $arrivals = count(array_filter($stays, static fn (array $stay): bool => $stay['arrival'] === $date));
            $banquet = Db::one(
                "SELECT COUNT(*) AS n, COALESCE(SUM(pax), 0) AS pax FROM rest_events WHERE status = 'Confirmed' AND event_date = ?",
                [$date],
            ) ?? ['n' => 0, 'pax' => 0];
            $needs = [
                'housekeeping' => $hasRooms ? max($toClean > 0 ? 1 : 0, (int) ceil($toClean / $perAttendant)) : 0,
                'frontoffice' => $hasRooms ? (int) ($settings['staffing_frontoffice_base'] ?? 3) + (int) ceil($arrivals / $perAgent) : 0,
                'fnb' => (int) ($settings['staffing_fnb_base'] ?? 4) + (int) ceil((int) $banquet['pax'] / $perServer),
            ];
            foreach ($areas as $key => [$label]) {
                $scheduled = (int) (Db::val(
                    'SELECT COUNT(*) FROM employee_schedules es JOIN employees e ON e.employee_id = es.employee_id
                      WHERE es.work_date = ? AND es.shift_id IS NOT NULL AND e.department_id = ?',
                    [$date, $departmentId],
                ) ?? 0);
                $need = $needs[$key];
                if ($need > $scheduled) {
                    $out[$date][] = [$label, $need, $scheduled];
                }
            }
        }

        return $out;
    }

    /** @return array<string, mixed>|null */
    private function publicationRecord(string $departmentId, string $monday): ?array
    {
        return Db::one(
            'SELECT p.*, u.username AS published_by_name
               FROM schedule_publications p LEFT JOIN users u ON u.user_id = p.published_by
              WHERE p.department_id = ? AND p.week_start = ?',
            [$departmentId, $monday],
        );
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

    /**
     * @param array<string, array<string, mixed>> $planned Planned shifts keyed by work date.
     * @return array<string, mixed>
     */
    private function checkSchedule(User $user, string $employeeId, string $date, ?string $shiftId, bool $skipRestHours = false, array $planned = []): array
    {
        $out = ['errors' => [], 'warnings' => [], 'rest_day_work' => 0];
        $day = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', $date), null, false);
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
        $around = $planned + $around;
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
        foreach ($skipRestHours ? [] : [-1, 1] as $step) {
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

    /** @return array<array-key, array<string, mixed>> */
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

    /** @return array<string, mixed>|null */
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

    /** @return array{int, int} */
    private function shiftWindow(string $date, string $start, string $end, bool $overnight): array
    {
        $from = CarbonImmutable::parse($date.' '.$start)->getTimestamp();
        $to = CarbonImmutable::parse($date.' '.$end)->getTimestamp();
        if ($overnight || $to <= $from) {
            $to += 86400;
        }

        return [$from, $to];
    }

    /** @param array<string, mixed>|null $row */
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

    /** @param array<string, int|string|null> $values */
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

    public function publishFrom(): string
    {
        try {
            return (string) (Db::val("SELECT value FROM erp_settings WHERE setting_key = 'roster_publish_from'") ?? '9999-12-31');
        } catch (QueryException $exception) {
            Log::notice('Roster publishing settings unavailable; existing schedules are treated as published.', ['exception' => $exception]);

            return '9999-12-31';
        }
    }

    /** A schedule change made outside the roster (ATIERAbot): the same one-message-per-week notice. */
    public function notifyScheduleChanged(string $employeeId, string $monday, string $actor): bool
    {
        return $this->notifyScheduleWeek($employeeId, $monday, $actor, false);
    }

    private function notifyScheduleWeek(string $employeeId, string $monday, string $actor, bool $published): bool
    {
        try {
            $employee = Db::one('SELECT e.user_id, e.department_id FROM employees e WHERE e.employee_id = ?', [$employeeId]);
            if (! $employee || ! $employee['user_id'] || (string) $employee['user_id'] === $actor) {
                return false;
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
                // Still waiting in the email queue counts as not emailed: the queued email sends the merged message.
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('email_log as el')->whereColumn('el.notification_id', 'n.notification_id')
                    ->where(fn ($sent) => $sent->where('el.status', '<>', 'pending')->orWhereNull('el.error_message')->orWhere('el.error_message', '<>', EmailDelivery::QUEUED)))
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('discord_notification_log as dl')->whereColumn('dl.notification_id', 'n.notification_id'))
                ->orderByDesc('n.notification_id')
                ->first();

            if ($existing) {
                LaravelDB::table('notifications')->where('notification_id', $existing->notification_id)->update([
                    'title' => $title, 'message' => $message, 'created_at' => now(),
                ]);

                return true;
            }

            $notificationCount = fn (): int => LaravelDB::table('notifications')
                ->where('recipient_role', 'employee')
                ->where('recipient_id', (string) $employee['user_id'])
                ->where('source_table', 'employee_schedules')
                ->where('source_id', $sourceId)
                ->count();
            $existingCount = $notificationCount();
            $this->notifier->user(
                'employee',
                (string) $employee['user_id'],
                (string) $employee['department_id'],
                'employee_schedules',
                $sourceId,
                $title,
                $message,
                true,
                false,
            );

            return $notificationCount() > $existingCount;
        } catch (Throwable $exception) {
            Log::warning('HR3 schedule notification failed; the roster was saved.', ['exception' => $exception]);

            return false;
        }
    }

    /** @param array<array-key, string> $byDate */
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
