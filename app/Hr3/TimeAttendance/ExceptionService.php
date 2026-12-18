<?php

namespace App\Hr3\TimeAttendance;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Notifications\Notifier;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

final class ExceptionService
{
    public const STATUSES = ['Open', 'Explained', 'Resolved', 'Dismissed'];

    public const STATUS_TONES = ['Open' => 'warning', 'Explained' => 'info', 'Resolved' => 'success', 'Dismissed' => 'neutral'];

    public const SEVERITY_TONES = ['serious' => 'danger', 'action' => 'warning', 'info' => 'neutral'];

    public const SEVERITY_LABELS = ['serious' => 'Serious', 'action' => 'Needs action', 'info' => 'For information'];

    public const OWNER_LABELS = ['employee' => 'the employee', 'manager' => 'the manager', 'hr' => 'HR'];

    public const TYPES = [
        'absent' => ['Absent', 'user-x'],
        'missing_clock_out' => ['Missing clock-out', 'log-out'],
        'early_out' => ['Left early', 'clock-3'],
        'unapproved_overtime' => ['Overtime not approved', 'timer'],
        'worked_on_leave' => ['Worked on leave', 'plane'],
        'weak_face_match' => ['Weak face match', 'scan-face'],
        'late_pattern' => ['Late pattern', 'alarm-clock'],
        'absence_pattern' => ['Absence pattern', 'calendar-x'],
    ];

    public function __construct(
        private Access $access,
        private AuditTrail $audit,
        private Notifier $notifier,
        private Settings $settings,
        private AbsenceService $absences,
    ) {}

    /** @param array{status: string, type: string, from: string, to: string, department: string, q: string} $filters
     * @return array<int, array<string, mixed>>
     */
    public function rows(array $filters, User $user): array
    {
        $query = DB::table('attendance_exceptions as x')
            ->join('employees as e', 'e.employee_id', '=', 'x.employee_id')
            ->leftJoin('departments as d', 'd.department_id', '=', 'e.department_id')
            ->leftJoin('users as u', 'u.user_id', '=', 'x.resolved_by')
            ->leftJoin('attendance as a', 'a.schedule_id', '=', 'x.schedule_id');
        $this->applyScope($query, $user, 'attendance.view', 'e');
        $query->whereBetween('x.work_date', [$filters['from'], $filters['to']]);
        if ($filters['status'] === 'open') {
            $query->whereIn('x.status', ['Open', 'Explained']);
        } elseif ($filters['status'] === 'closed') {
            $query->whereIn('x.status', ['Resolved', 'Dismissed']);
        }
        if ($filters['type'] !== '') {
            $query->where('x.type', $filters['type']);
        }
        if ($filters['department'] !== '' && $this->access->scope($user, 'attendance.view') === 'all') {
            $query->where('e.department_id', $filters['department']);
        }
        if ($filters['q'] !== '') {
            $search = '%'.$filters['q'].'%';
            $query->where(function (Builder $where) use ($search): void {
                $where->where('e.first_name', 'like', $search)->orWhere('e.last_name', 'like', $search)
                    ->orWhere('e.employee_code', 'like', $search);
            });
        }

        return $query->orderByRaw("CASE x.status WHEN 'Explained' THEN 0 WHEN 'Open' THEN 1 WHEN 'Resolved' THEN 2 ELSE 3 END")
            ->orderByRaw("CASE x.severity WHEN 'serious' THEN 0 WHEN 'action' THEN 1 ELSE 2 END")
            ->orderByDesc('x.work_date')->orderBy('e.last_name')->limit(300)
            ->get(['x.*', 'e.first_name', 'e.last_name', 'e.employee_code', 'e.department_id', 'e.user_id', 'd.name as department_name', 'u.username as resolved_by_name', 'a.attendance_id'])
            ->map(static function ($row): array {
                $item = (array) $row;
                $item['name'] = trim($row->first_name.' '.$row->last_name);

                return $item;
            })->values()->all();
    }

    /** @return array<string, string> */
    public function departments(User $user): array
    {
        abort_unless($this->access->scope($user, 'attendance.view') === 'all', 403);

        return DB::table('departments')->orderBy('name')->pluck('name', 'department_id')->all();
    }

    /** @return array<string, string> */
    public function leaveTypes(): array
    {
        return DB::table('leave_types')->orderBy('leave_name')->pluck('leave_name', 'leave_type_id')->all();
    }

    public function recheck(?string $from, ?string $to, User $actor): string
    {
        if (! in_array($this->access->scope($actor, 'attendance.correction.approve'), ['department', 'all'], true)) {
            throw new RuleViolation(__('Only attendance approvers run the check.'));
        }

        return $this->checkRange($from, $to, $actor);
    }

    public function recheckScheduled(string $from, string $to): string
    {
        return $this->checkRange($from, $to, null);
    }

    /**
     * hr3_exceptions_scan($from, $to, $employeeId): one employee's days, as the clock-in kiosk runs it after a
     * clock-out (left early, overtime, weak face match). No absence detection and no audit entry, as before.
     */
    public function scanEmployee(string $from, string $to, string $employeeId): void
    {
        $this->checkRange($from, $to, null, $employeeId);
    }

    private function checkRange(?string $from, ?string $to, ?User $actor, ?string $employeeId = null): string
    {
        $today = now()->toDateString();
        $to = min($to ?? $today, $today);
        $from ??= now()->subDays(14)->toDateString();
        if ($from > $to) {
            throw new RuleViolation(__('The start date must be on or before the end date.'));
        }
        if ((strtotime($to) - strtotime($from)) / 86400 > 62) {
            $from = CarbonImmutable::parse($to)->subDays(62)->toDateString();
        }
        $scanFrom = CarbonImmutable::parse($from)->day <= 15
            ? CarbonImmutable::parse($from)->startOfMonth()->toDateString()
            : CarbonImmutable::parse($from)->day(16)->toDateString();
        $scanTo = CarbonImmutable::parse($to)->day <= 15
            ? CarbonImmutable::parse($to)->startOfMonth()->day(15)->toDateString()
            : CarbonImmutable::parse($to)->endOfMonth()->toDateString();
        $scanTo = min($scanTo, $today);
        $absenceResult = $employeeId === null ? $this->absences->detect($actor, $from, $to) : ['count' => 0];
        $rules = [
            'grace' => (int) $this->settings->get('attendance_grace_minutes', 5),
            'clock_out_hours' => (int) $this->settings->get('attendance_clock_out_hours', 6),
            'ot_min' => (int) $this->settings->get('overtime_min_minutes', 30),
            'face_below' => (float) $this->settings->get('attendance_face_review_below', 50),
            'ot_needs_approval' => (bool) $this->settings->get('overtime_requires_approval', 0),
        ];
        $query = DB::table('employee_schedules as es')->join('employees as e', 'e.employee_id', '=', 'es.employee_id')
            ->join('shifts as s', 's.shift_id', '=', 'es.shift_id')
            ->leftJoin('attendance as a', 'a.schedule_id', '=', 'es.schedule_id')
            ->whereBetween('es.work_date', [$scanFrom, $scanTo])->where('es.status', 'scheduled')
            ->where(function (Builder $where): void {
                $where->whereNull('e.hire_date')->orWhereColumn('e.hire_date', '<=', 'es.work_date');
            })->where(function (Builder $where): void {
                $where->whereNull('e.end_date')->orWhereColumn('e.end_date', '>=', 'es.work_date');
            });
        if ($actor) {
            $this->applyScope($query, $actor, 'attendance.correction.approve', 'e');
        }
        if ($employeeId !== null) {
            $query->where('es.employee_id', $employeeId);
        }
        $rows = $query->get([
            'es.schedule_id', 'es.employee_id', 'es.work_date', 'e.department_id', 'e.user_id',
            'e.first_name', 'e.last_name',
            's.name as shift_name', 's.start_time', 's.end_time', 's.is_overnight',
            'a.clock_in', 'a.clock_out', 'a.clock_in_match', 'a.clock_out_match',
        ]);
        $found = [];
        $periods = [];
        foreach ($rows as $row) {
            if ($this->locked((string) $row->work_date)) {
                continue;
            }
            $window = $this->window((string) $row->work_date, (string) $row->start_time, (string) $row->end_time, (bool) $row->is_overnight);
            $absence = DB::table('absences')->where('schedule_id', $row->schedule_id)->first(['absence_type', 'status', 'days', 'reviewed_at', 'payroll_period_id']);
            $periodStart = CarbonImmutable::parse((string) $row->work_date)->day <= 15
                ? CarbonImmutable::parse((string) $row->work_date)->startOfMonth()->toDateString()
                : CarbonImmutable::parse((string) $row->work_date)->day(16)->toDateString();
            if (! $this->locked($periodStart)) {
                $late = 0;
                if ($row->clock_in) {
                    $in = CarbonImmutable::parse((string) $row->clock_in);
                    $start = $window[0];
                    if ($in->gt($start->addMinutes($rules['grace']))) {
                        $late = (int) ceil(($in->getTimestamp() - $start->getTimestamp()) / 60);
                    }
                }
                $previous = CarbonImmutable::parse((string) $row->work_date)->subDay()->toDateString();
                $next = CarbonImmutable::parse((string) $row->work_date)->addDay()->toDateString();
                $periodKey = $row->employee_id.'|'.$periodStart;
                $periods[$periodKey]['department_id'] = $row->department_id;
                $periods[$periodKey]['first_name'] = $row->first_name;
                $periods[$periodKey]['last_name'] = $row->last_name;
                $periods[$periodKey]['days'][(string) $row->work_date] = [
                    'late' => $late,
                    'absent' => $absence && $absence->absence_type === 'Unexcused' && $absence->status === 'Recorded',
                    'next_to_off' => $this->offDay((string) $row->employee_id, $previous) || $this->offDay((string) $row->employee_id, $next),
                ];
                $periods[$periodKey]['end'] = CarbonImmutable::parse((string) $row->work_date)->day <= 15
                    ? CarbonImmutable::parse((string) $row->work_date)->startOfMonth()->day(15)->toDateString()
                    : CarbonImmutable::parse((string) $row->work_date)->endOfMonth()->toDateString();
            }
            if ($row->work_date >= $from && $row->work_date <= $to) {
                foreach ($this->dayFindings($row, $absence, $window, $rules) as $type => $detail) {
                    $found[$row->employee_id.'|'.$row->work_date.'|'.$type] = [$row, $type, ...$detail];
                }
            }
        }
        foreach ($periods as $key => $period) {
            [$employeeId, $periodStart] = explode('|', $key, 2);
            $lateDays = array_filter($period['days'], static fn (array $day): bool => $day['late'] > 0);
            $lateThreshold = max(0, (int) $this->settings->get('attendance_late_pattern', 3));
            if ($lateThreshold > 0 && count($lateDays) >= $lateThreshold) {
                $minutes = array_sum(array_column($lateDays, 'late'));
                $row = (object) [
                    'employee_id' => $employeeId, 'work_date' => $periodStart, 'schedule_id' => null,
                    'department_id' => $period['department_id'], 'first_name' => $period['first_name'], 'last_name' => $period['last_name'],
                ];
                $found[$employeeId.'|'.$periodStart.'|late_pattern'] = [
                    $row, 'late_pattern', 'action', 'manager',
                    'Late '.count($lateDays).' times in '.$this->periodLabel($periodStart, $period['end']).' ('.$minutes.' min in all)', $minutes,
                ];
            }
            $bridging = array_filter($period['days'], static fn (array $day): bool => $day['absent'] && $day['next_to_off']);
            $absenceThreshold = max(0, (int) $this->settings->get('attendance_absence_pattern', 2));
            if ($absenceThreshold > 0 && count($bridging) >= $absenceThreshold) {
                $row = (object) [
                    'employee_id' => $employeeId, 'work_date' => $periodStart, 'schedule_id' => null,
                    'department_id' => $period['department_id'], 'first_name' => $period['first_name'], 'last_name' => $period['last_name'],
                ];
                $dates = implode(', ', array_map(static fn (string $date): string => CarbonImmutable::parse($date)->format('M j'), array_keys($bridging)));
                $found[$employeeId.'|'.$periodStart.'|absence_pattern'] = [
                    $row, 'absence_pattern', 'serious', 'hr',
                    count($bridging).' unexcused absences next to a rest day or holiday in '.$this->periodLabel($periodStart, $period['end']).' ('.$dates.')', null,
                ];
            }
        }
        $existingQuery = DB::table('attendance_exceptions as x')->join('employees as e', 'e.employee_id', '=', 'x.employee_id')
            ->whereBetween('x.work_date', [$scanFrom, $scanTo]);
        if ($actor) {
            $this->applyScope($existingQuery, $actor, 'attendance.correction.approve', 'e');
        }
        if ($employeeId !== null) {
            $existingQuery->where('x.employee_id', $employeeId);
        }
        $existing = $existingQuery->get(['x.*'])->keyBy(
            static fn ($row): string => $row->employee_id.'|'.$row->work_date.'|'.$row->type,
        );
        $counts = ['new' => 0, 'updated' => 0, 'fixed' => 0];
        foreach ($found as $key => [$row, $type, $severity, $owner, $summary, $minutes]) {
            $old = $existing->get($key);
            if (! $old) {
                $id = (string) Str::uuid();
                $inserted = DB::table('attendance_exceptions')->insertOrIgnore([
                    'exception_id' => $id, 'employee_id' => $row->employee_id, 'work_date' => $row->work_date,
                    'type' => $type, 'severity' => $severity, 'owner' => $owner, 'summary' => $summary,
                    'minutes' => $minutes, 'schedule_id' => $row->schedule_id,
                ]);
                if (! $inserted) {
                    continue;
                }
                $counts['new']++;
                $isFresh = in_array($type, ['late_pattern', 'absence_pattern'], true)
                    ? $row->work_date === (CarbonImmutable::today()->day <= 15 ? CarbonImmutable::today()->startOfMonth()->toDateString() : CarbonImmutable::today()->day(16)->toDateString())
                    : $row->work_date >= CarbonImmutable::today()->subDays(3)->toDateString();
                if ($isFresh) {
                    $this->notifier->permission('attendance.correction.approve', $row->department_id, 'attendance_exceptions', $id,
                        self::TYPES[$type][0] ?? $type, $row->first_name.' '.$row->last_name.': '.$summary,
                        $owner === 'hr' ? ['scope' => 'all', 'action' => true] : ['action' => true]);
                }
            } elseif (in_array($old->status, ['Open', 'Explained'], true)) {
                $counts['updated'] += DB::table('attendance_exceptions')->where('exception_id', $old->exception_id)
                    ->where(function ($query) use ($severity, $summary, $minutes): void {
                        $query->where('severity', '<>', $severity)->orWhere('summary', '<>', $summary)->orWhere('minutes', '<>', $minutes);
                    })->update(['severity' => $severity, 'owner' => $owner, 'summary' => $summary, 'minutes' => $minutes]);
            } elseif ($old->resolution === 'fixed') {
                DB::table('attendance_exceptions')->where('exception_id', $old->exception_id)->update([
                    'status' => 'Open', 'resolution' => null, 'resolution_note' => null, 'resolved_by' => null, 'resolved_at' => null,
                    'severity' => $severity, 'owner' => $owner, 'summary' => $summary, 'minutes' => $minutes,
                ]);
                $counts['new']++;
            }
        }
        foreach ($existing as $key => $old) {
            $isPattern = in_array($old->type, ['late_pattern', 'absence_pattern'], true);
            $checked = $isPattern
                ? isset($periods[$old->employee_id.'|'.$old->work_date])
                : $old->work_date >= $from && $old->work_date <= $to;
            if ($checked && ! isset($found[$key]) && ! $this->locked((string) $old->work_date) && in_array($old->status, ['Open', 'Explained'], true)) {
                $counts['fixed'] += DB::table('attendance_exceptions')->where('exception_id', $old->exception_id)
                    ->whereIn('status', ['Open', 'Explained'])->update([
                        'status' => 'Resolved', 'resolution' => 'fixed',
                        'resolution_note' => 'The record no longer shows the problem.', 'resolved_by' => null, 'resolved_at' => now(),
                    ]);
            }
        }
        if ($employeeId === null) {
            $this->audit->log('attendance.exception.check', ['from' => $from, 'to' => $to] + $counts);
        }

        return sprintf('Checked %s to %s: %d new, %d updated, %d closed because the record is now right%s.',
            CarbonImmutable::parse($from)->format('M j'), CarbonImmutable::parse($to)->format('M j'),
            $counts['new'], $counts['updated'], $counts['fixed'],
            $absenceResult['count'] ? ', '.$absenceResult['count'].' new absence(s)' : '');
    }

    public function refreshIfStale(User $actor, int $minutes = 10): void
    {
        $scope = $this->access->scope($actor, 'attendance.correction.approve');
        $departmentId = (string) ($this->access->for($actor)['department_id'] ?? '');
        $settingKey = $scope === 'all' ? 'attendance_exceptions_checked_at' : 'attendance_exceptions_checked_at_department_'.$departmentId;
        $last = DB::table('erp_settings')->where('setting_key', $settingKey)->value('value');
        if ($last && CarbonImmutable::parse((string) $last)->gt(now()->subMinutes($minutes))) {
            return;
        }
        DB::table('erp_settings')->updateOrInsert(
            ['setting_key' => $settingKey],
            ['value' => now()->toDateTimeString(), 'description' => 'HR3: last attendance exception check'],
        );
        $today = now()->toDateString();
        $start = CarbonImmutable::parse($today)->day <= 15
            ? CarbonImmutable::parse($today)->subMonthNoOverflow()->day(16)->toDateString()
            : CarbonImmutable::parse($today)->day(1)->toDateString();
        $this->recheck($start, $today, $actor);
    }

    /**
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $window
     * @param  array{grace: int, clock_out_hours: int, ot_min: int, face_below: float, ot_needs_approval: bool}  $rules
     * @return array<string, array{0: string, 1: string, 2: string, 3: ?int}>
     */
    private function dayFindings(\stdClass $row, ?\stdClass $absence, array $window, array $rules): array
    {
        [$start, $end] = $window;
        $shift = ($row->shift_name ?: 'Shift').' '.$start->format('g:i A').'–'.$end->format('g:i A');
        $findings = [];
        if ($absence && $absence->status === 'Recorded' && $absence->absence_type === 'Unexcused' && ! $absence->reviewed_at && ! $absence->payroll_period_id) {
            $findings['absent'] = ['action', 'hr', ((float) $absence->days <= 0.5 ? 'Absent half a day' : 'Absent').': no clock-in for '.$shift, null];
        }
        if (! $row->clock_in) {
            return $findings;
        }
        $in = CarbonImmutable::parse((string) $row->clock_in);
        $out = $row->clock_out ? CarbonImmutable::parse((string) $row->clock_out) : null;
        $matches = [];
        foreach (['clock-in' => $row->clock_in_match, 'clock-out' => $row->clock_out_match] as $when => $match) {
            if ($match !== null && $match !== '') {
                $matches[$when] = (float) $match;
            }
        }
        if ($matches && $rules['face_below'] > 0 && min($matches) < $rules['face_below']) {
            $weakMatch = min($matches);
            $when = array_search($weakMatch, $matches, true);
            $matchText = rtrim(rtrim(number_format($weakMatch, 1), '0'), '.');
            $thresholdText = rtrim(rtrim(number_format($rules['face_below'], 1), '0'), '.');
            $findings['weak_face_match'] = ['serious', 'hr', "Face match $matchText% at $when (under $thresholdText%): check the photo", null];
        }
        if (! $out) {
            if (now()->gt($end->addHours($rules['clock_out_hours']))) {
                $findings['missing_clock_out'] = ['action', 'employee', 'Clocked in at '.$in->format('g:i A').' for '.$shift.', no clock-out', null];
            }

            return $findings;
        }
        $leave = DB::table('leave_requests')->where('employee_id', $row->employee_id)->where('status', 'Approved')
            ->where('start_date', '<=', $row->work_date)->where('end_date', '>=', $row->work_date)->first(['half_day', 'counted_dates']);
        $countedDates = $leave && $leave->counted_dates !== null ? json_decode((string) $leave->counted_dates, true) : null;
        $leaveCoversDate = $leave && (! is_array($countedDates) || in_array((string) $row->work_date, $countedDates, true));
        if ($leaveCoversDate && ! $leave->half_day) {
            $findings['worked_on_leave'] = ['action', 'manager', 'Clocked in at '.$in->format('g:i A').' on a day of approved leave', null];
        }
        $obHours = Schema::hasTable('ob_requests')
            ? (float) DB::table('ob_requests')->where('employee_id', $row->employee_id)->where('work_date', $row->work_date)->where('status', 'Approved')->sum('hours')
            : 0.0;
        $early = $out->lt($end) ? (int) floor(($end->getTimestamp() - max($out->getTimestamp(), $start->getTimestamp())) / 60) : 0;
        if ($early >= 1 && $obHours <= 0 && ! ($leaveCoversDate && $leave->half_day)) {
            $findings['early_out'] = [$early >= 30 ? 'action' : 'info', 'manager', 'Left at '.$out->format('g:i A').', '.$early.' min before the end of '.$shift, $early];
        }
        if ($rules['ot_needs_approval'] && Schema::hasTable('overtime_requests') && $out->gt($end->addMinutes($rules['ot_min']))) {
            $approved = (float) DB::table('overtime_requests')->where('employee_id', $row->employee_id)->where('work_date', $row->work_date)->whereIn('status', ['Approved', 'Pending'])->sum('hours');
            $minutes = (int) floor(($out->getTimestamp() - $end->getTimestamp()) / 60);
            if ((int) round($approved * 60) + 1 < $minutes) {
                $findings['unapproved_overtime'] = ['action', 'manager', 'Worked '.$minutes.' min after '.$shift, $minutes];
            }
        }

        return $findings;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function window(string $date, string $start, string $end, bool $overnight): array
    {
        $from = CarbonImmutable::parse($date.' '.$start);
        $to = CarbonImmutable::parse($date.' '.$end);
        if ($overnight || $to->lessThanOrEqualTo($from)) {
            $to = $to->addDay();
        }

        return [$from, $to];
    }

    private function offDay(string $employeeId, string $date): bool
    {
        return DB::table('employee_schedules')->where('employee_id', $employeeId)->where('work_date', $date)->where('status', 'rest_day')->exists()
            || DB::table('holidays as h')->join('holiday_types as t', 't.holiday_type_id', '=', 'h.holiday_type_id')
                ->where('h.holiday_date', $date)->where('h.status', 'Active')->whereIn('t.pay_rule', ['regular', 'special'])->exists();
    }

    private function periodLabel(string $start, string $end): string
    {
        return CarbonImmutable::parse($start)->format('M j').'–'.(
            substr($start, 0, 7) === substr($end, 0, 7)
                ? CarbonImmutable::parse($end)->format('j')
                : CarbonImmutable::parse($end)->format('M j')
        );
    }

    public function explain(string $id, string $note, User $actor): string
    {
        $exception = $this->find($id);
        $actorEmployeeId = (string) ($this->access->for($actor)['employee_id'] ?? '');
        if ($exception->employee_id !== $actorEmployeeId) {
            throw new RuleViolation(__('You can explain only your own attendance.'));
        }
        if ($exception->status !== 'Open') {
            throw new RuleViolation(__('This exception is already :value1.', ['value1' => strtolower($exception->status)]));
        }
        $note = mb_substr(trim($note), 0, 500);
        if ($note === '') {
            throw new RuleViolation(__('Write what happened.'));
        }
        DB::table('attendance_exceptions')->where('exception_id', $id)->where('status', 'Open')->update([
            'status' => 'Explained', 'employee_note' => $note, 'explained_at' => now(),
        ]);
        if ($exception->owner === 'hr') {
            $this->notifier->permission('attendance.correction.approve', $exception->department_id, 'attendance_exceptions', $id,
                'Attendance explained: '.strtolower(self::TYPES[$exception->type][0] ?? $exception->type),
                $exception->name.' explained an attendance exception. '.$note, ['scope' => 'all']);
        } else {
            $this->notifier->permission('attendance.correction.approve', $exception->department_id, 'attendance_exceptions', $id,
                'Attendance explained: '.strtolower(self::TYPES[$exception->type][0] ?? $exception->type),
                $exception->name.' explained an attendance exception. '.$note, ['scope' => 'department']);
        }

        return 'Thank you. Your explanation was sent to your approver.';
    }

    public function resolve(string $id, string $resolution, string $note, int $leaveTypeId, User $actor): string
    {
        $exception = $this->find($id);
        if (! in_array($exception->status, ['Open', 'Explained'], true)) {
            throw new RuleViolation(__('This exception was already :value1.', ['value1' => strtolower($exception->status)]));
        }
        $scope = $this->access->scope($actor, 'attendance.correction.approve');
        if (! in_array($scope, ['department', 'all'], true) || ! $this->access->can($actor, 'attendance.correction.approve', [
            'employee_id' => $exception->employee_id, 'department_id' => $exception->department_id,
        ]) || ($exception->owner === 'hr' && $scope !== 'all')) {
            throw new RuleViolation((($exception->owner === 'hr' ? __('HR decides this one.') : __('Only the attendance approver of this employee\'s department can decide this.'))));
        }
        if ($exception->employee_id === (string) ($this->access->for($actor)['employee_id'] ?? '')) {
            throw new RuleViolation(__('Your own attendance goes to your manager.'));
        }
        if ($this->locked((string) $exception->work_date)) {
            throw new RuleViolation(__('The cut-off or payroll for :value1 is closed: it is final.', ['value1' => $exception->work_date]));
        }
        $allowed = $this->resolutions((string) $exception->type);
        if (! isset($allowed[$resolution])) {
            throw new RuleViolation(__('Choose what to do with this exception.'));
        }
        $note = mb_substr(trim($note), 0, 500);
        if (in_array($resolution, ['excused', 'dismissed', 'not_them'], true) && $note === '') {
            throw new RuleViolation(__('Add a short note explaining this decision.'));
        }
        if ($exception->type === 'absent') {
            $absence = DB::table('absences')->where('schedule_id', $exception->schedule_id)->first(['absence_id']);
            if (! $absence) {
                throw new RuleViolation(__('The absence is no longer recorded.'));
            }
            if ($resolution !== 'dismissed') {
                $decision = ['unexcused' => 'unexcused', 'excused' => 'excused', 'covered_by_leave' => 'leave'][$resolution];
                $absenceMessage = $this->absences->decide((string) $absence->absence_id, $decision, $note, $leaveTypeId, $actor);
                if ($decision === 'leave' && str_starts_with($absenceMessage, 'Leave filed;')) {
                    return $absenceMessage;
                }
            }
        } elseif ($resolution === 'overtime_approved') {
            $this->approveOvertime($exception, $note, $actor);
        }
        DB::transaction(function () use ($id, $resolution, $note, $actor): void {
            DB::table('attendance_exceptions')->where('exception_id', $id)->whereIn('status', ['Open', 'Explained'])->update([
                'status' => $resolution === 'dismissed' ? 'Dismissed' : 'Resolved',
                'resolution' => $resolution,
                'resolution_note' => $note !== '' ? $note : null,
                'resolved_by' => $actor->user_id,
                'resolved_at' => now(),
            ]);
        });
        $label = self::TYPES[$exception->type][0] ?? $exception->type;
        $this->audit->log('attendance.exception.'.$resolution, ['exception_id' => $id, 'employee_id' => $exception->employee_id, 'type' => $exception->type, 'note' => $note]);
        $this->notifier->user('employee', (string) $exception->user_id, $exception->department_id, 'attendance_exceptions', $id,
            $label.' closed', 'Your '.strtolower($label).' on '.$exception->work_date.' was closed: '.str_replace('_', ' ', $resolution).($note !== '' ? '. '.$note : ''),
            true, in_array($resolution, ['unexcused', 'not_paid', 'notice_to_explain'], true));

        return $exception->name.': '.strtolower($label).' — '.str_replace('_', ' ', $resolution).'.';
    }

    private function find(string $id): \stdClass
    {
        $exception = DB::table('attendance_exceptions as x')->join('employees as e', 'e.employee_id', '=', 'x.employee_id')
            ->where('x.exception_id', $id)->first(['x.*', 'e.user_id', 'e.department_id', 'e.first_name', 'e.last_name']);
        if (! $exception) {
            throw new RuleViolation(__('Exception not found.'));
        }
        $exception->name = trim($exception->first_name.' '.$exception->last_name);

        return $exception;
    }

    /** @return array<string, string> */
    private function resolutions(string $type): array
    {
        $choices = match ($type) {
            'absent' => ['unexcused' => 'Unexcused (deduct)', 'excused' => 'Excused', 'covered_by_leave' => 'Cover with leave'],
            'missing_clock_out' => ['confirmed' => 'Keep with no clock-out'],
            'early_out' => ['confirmed' => 'Confirm (it is deducted)'],
            'unapproved_overtime' => ['overtime_approved' => 'Approve overtime', 'not_paid' => 'Not paid'],
            'worked_on_leave' => ['confirmed' => 'Checked'],
            'weak_face_match' => ['confirmed' => 'It is them', 'not_them' => 'Not them: follow up'],
            'late_pattern', 'absence_pattern' => ['coached' => 'Talked with them', 'notice_to_explain' => 'Notice to Explain sent'],
            default => [],
        };

        return $type === 'absent' ? $choices : $choices + ['dismissed' => 'Dismiss (false alarm)'];
    }

    private function locked(string $date): bool
    {
        return DB::table('payroll_periods')->where('run_type', 'Regular')->whereIn('status', ['Approved', 'Released'])
            ->where('start_date', '<=', $date)->where('end_date', '>=', $date)->exists()
            || DB::table('timesheet_cutoffs')->where('status', 'Closed')->where('period_start', '<=', $date)->where('period_end', '>=', $date)->exists();
    }

    private function approveOvertime(\stdClass $exception, string $note, User $actor): void
    {
        if (! $this->access->can($actor, 'overtime.approve', [
            'employee_id' => $exception->employee_id,
            'department_id' => $exception->department_id,
        ])) {
            throw new RuleViolation(__('You do not approve overtime for this employee.'));
        }
        if (! Schema::hasTable('overtime_requests') || DB::table('overtime_requests')->where('employee_id', $exception->employee_id)
            ->where('work_date', $exception->work_date)->where('status', 'Pending')->exists()) {
            throw new RuleViolation(__('There is a pending overtime request for that day: decide it in Overtime & OB first.'));
        }
        $day = DB::table('attendance as a')->join('employee_schedules as es', 'es.schedule_id', '=', 'a.schedule_id')
            ->join('shifts as s', 's.shift_id', '=', 'es.shift_id')->where('a.schedule_id', $exception->schedule_id)
            ->whereNotNull('a.clock_out')->first(['a.clock_out', 's.start_time', 's.end_time', 's.is_overnight']);
        if (! $day) {
            throw new RuleViolation(__('There is no clock-out for that day.'));
        }
        [, $end] = $this->window((string) $exception->work_date, (string) $day->start_time, (string) $day->end_time, (bool) $day->is_overnight);
        $approved = (float) DB::table('overtime_requests')->where('employee_id', $exception->employee_id)
            ->where('work_date', $exception->work_date)->where('status', 'Approved')->sum('hours');
        $start = $end->addSeconds((int) round($approved * 3600));
        $finish = CarbonImmutable::parse((string) $day->clock_out);
        $hours = round(($finish->getTimestamp() - $start->getTimestamp()) / 3600, 2);
        if ($hours < 0.25) {
            throw new RuleViolation(__('The overtime is already approved.'));
        }
        $id = (string) Str::uuid();
        DB::table('overtime_requests')->insert([
            'request_id' => $id,
            'employee_id' => $exception->employee_id,
            'work_date' => $exception->work_date,
            'start_at' => $start->toDateTimeString(),
            'end_at' => $finish->toDateTimeString(),
            'hours' => $hours,
            'reason' => $note !== '' ? $note : 'Overtime approved after the attendance check',
            'filed_late' => 1,
            'status' => 'Approved',
            'requested_by' => $actor->user_id,
            'reviewed_by' => $actor->user_id,
            'reviewed_at' => now(),
            'review_note' => 'Approved from Attendance exceptions',
        ]);
        $this->audit->log('hr3.overtime.approve', ['request_id' => $id, 'employee_id' => $exception->employee_id, 'work_date' => $exception->work_date, 'hours' => $hours]);
    }

    private function applyScope(Builder $query, User $user, string $permission, string $alias): void
    {
        $scope = $this->access->scope($user, $permission);
        if ($scope === 'all') {
            return;
        }
        $me = $this->access->for($user);
        if ($scope === 'department') {
            $query->where(function (Builder $where) use ($me, $alias): void {
                $where->where($alias.'.department_id', $me['department_id'] ?? '')
                    ->orWhere($alias.'.employee_id', $me['employee_id'] ?? '');
            });

            return;
        }
        $query->where($alias.'.employee_id', $me['employee_id'] ?? '');
    }
}
