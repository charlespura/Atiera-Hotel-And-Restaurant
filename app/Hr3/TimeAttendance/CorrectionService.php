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
use Illuminate\Support\Str;

final class CorrectionService
{
    public const STATUSES = ['Pending', 'Approved', 'Rejected', 'Cancelled'];

    public const SOURCES = ['Employee', 'HR entry'];

    public const REASONS = [
        'forgot' => 'Forgot to clock in or out',
        'kiosk_down' => 'Kiosk or face scanner was down',
        'field_work' => 'Field work, outside the office',
        'wrong_time' => 'Wrong time recorded',
        'other' => 'Other',
    ];

    public function __construct(
        private Access $access,
        private AuditTrail $audit,
        private Notifier $notifier,
        private Settings $settings,
    ) {}

    /** @return array<string, string> */
    public function employeesFor(User $user): array
    {
        $query = DB::table('employees as e')->leftJoin('departments as d', 'd.department_id', '=', 'e.department_id')
            ->where('e.status', 1)->whereNotNull('e.user_id')->where('e.employee_id', '<>', $this->employeeId($user));
        $this->applyScope($query, $user, 'attendance.correction.approve', 'e');

        return $query->orderBy('e.first_name')->get(['e.employee_id', 'e.first_name', 'e.last_name', 'e.employee_code', 'd.name as department_name'])
            ->mapWithKeys(static fn ($row): array => [
                (string) $row->employee_id => trim(trim($row->first_name.' '.$row->last_name).(($extra = trim(($row->employee_code ?? '').' · '.($row->department_name ?? ''), ' ·')) !== '' ? ' ('.$extra.')' : '')) ?: (string) $row->employee_id,
            ])->all();
    }

    /** @return list<array{date: string, label: string, shift: string, in: string, out: string, recorded: string, pending: bool}> */
    public function days(string $employeeId, bool $forOther): array
    {
        $to = now()->toDateString();
        $daysBack = $forOther ? 62 : max(0, (int) $this->settings->get('attendance_correction_days', 7));
        $from = CarbonImmutable::parse($to)->subDays($daysBack)->toDateString();
        $schedules = DB::table('employee_schedules as es')->leftJoin('shifts as s', 's.shift_id', '=', 'es.shift_id')
            ->where('es.employee_id', $employeeId)->whereBetween('es.work_date', [$from, $to])
            ->where('es.status', 'scheduled')->whereNotNull('es.shift_id')
            ->orderByDesc('es.work_date')
            ->get(['es.schedule_id', 'es.work_date', 's.name as shift_name', 's.start_time', 's.end_time', 's.is_overnight']);
        $result = [];
        foreach ($schedules as $schedule) {
            $date = (string) $schedule->work_date;
            if ($this->locked($date)) {
                continue;
            }
            $attendance = DB::table('attendance')->where('schedule_id', $schedule->schedule_id)->first(['clock_in', 'clock_out']);
            [$start, $end] = $this->shiftWindow($date, (string) $schedule->start_time, (string) $schedule->end_time, (bool) $schedule->is_overnight);
            $pending = DB::table('attendance_corrections')->where('employee_id', $employeeId)->where('work_date', $date)->where('status', 'Pending')->exists();
            $result[] = [
                'date' => $date,
                'label' => CarbonImmutable::parse($date)->format('D, M j'),
                'shift' => trim(($schedule->shift_name ?: 'Shift').' '.$start->format('g:i A').'–'.$end->format('g:i A')),
                'in' => $attendance?->clock_in ? CarbonImmutable::parse($attendance->clock_in)->format('H:i') : $start->format('H:i'),
                'out' => $attendance?->clock_out ? CarbonImmutable::parse($attendance->clock_out)->format('H:i') : $end->format('H:i'),
                'recorded' => ($attendance?->clock_in ? 'In '.CarbonImmutable::parse($attendance->clock_in)->format('g:i A') : 'No clock-in').' · '.($attendance?->clock_out ? 'Out '.CarbonImmutable::parse($attendance->clock_out)->format('M j g:i A') : 'no clock-out'),
                'pending' => $pending,
            ];
        }

        return $result;
    }

    /** @return array<int, array<string, mixed>> */
    public function mine(string $employeeId): array
    {
        return DB::table('attendance_corrections')->where('employee_id', $employeeId)->orderByDesc('created_at')->limit(100)->get()->map(static fn ($row): array => (array) $row)->all();
    }

    /** @return array<int, array<string, mixed>> */
    public function queue(User $user): array
    {
        $query = DB::table('attendance_corrections as c')->join('employees as e', 'e.employee_id', '=', 'c.employee_id')
            ->leftJoin('departments as d', 'd.department_id', '=', 'e.department_id')
            ->leftJoin('employee_schedules as es', 'es.schedule_id', '=', 'c.schedule_id')
            ->leftJoin('shifts as s', 's.shift_id', '=', 'es.shift_id')
            ->where('c.status', 'Pending')->where('c.employee_id', '<>', $this->employeeId($user))->where('c.requested_by', '<>', $user->user_id);
        $this->applyScope($query, $user, 'attendance.correction.approve', 'e');

        return $query->orderBy('c.work_date')->orderBy('c.created_at')->get([
            'c.*', 'e.first_name', 'e.last_name', 'e.user_id', 'e.department_id', 'd.name as department_name',
            's.name as shift_name', 's.start_time', 's.end_time',
        ])->map(static function ($row): array {
            $record = (array) $row;
            $record['name'] = trim($row->first_name.' '.$row->last_name);

            return $record;
        })->all();
    }

    /**
     * @param  array{from: string, to: string, q: string, status: string, source: string}  $filters
     * @return array<int, array<string, mixed>>
     */
    public function history(array $filters, User $user): array
    {
        $query = DB::table('attendance_corrections as c')->join('employees as e', 'e.employee_id', '=', 'c.employee_id')
            ->leftJoin('users as fu', 'fu.user_id', '=', 'c.filed_by')->leftJoin('users as ru', 'ru.user_id', '=', 'c.reviewed_by')
            ->whereBetween('c.work_date', [$filters['from'], $filters['to']]);
        $this->applyScope($query, $user, 'attendance.correction.approve', 'e');
        if ($filters['q'] !== '') {
            $query->where(function (Builder $where) use ($filters): void {
                $like = '%'.$filters['q'].'%';
                $where->where('e.first_name', 'like', $like)->orWhere('e.last_name', 'like', $like)->orWhere('e.employee_code', 'like', $like);
            });
        }
        foreach (['status', 'source'] as $key) {
            if ($filters[$key] !== '') {
                $query->where('c.'.$key, $filters[$key]);
            }
        }

        return $query->orderByDesc('c.work_date')->orderByDesc('c.created_at')->limit(500)
            ->get(['c.*', 'e.first_name', 'e.last_name', 'e.employee_code', 'fu.username as filed_by_name', 'ru.username as reviewed_by_name'])
            ->map(static function ($row): array {
                $record = (array) $row;
                $record['name'] = trim($row->first_name.' '.$row->last_name);

                return $record;
            })->all();
    }

    /** @param array<string, mixed> $input */
    public function file(array $input, User $actor): string
    {
        $myEmployee = $this->employeeId($actor);
        $targetId = trim((string) ($input['employee_id'] ?? '')) ?: $myEmployee;
        $forOther = $targetId !== $myEmployee;
        $person = DB::table('employees')->where('employee_id', $targetId)->first();
        if (! $person || ! $person->user_id) {
            throw new RuleViolation((! $person ? __('Choose an employee with a linked account.') : __('This employee has no linked account, so attendance cannot be corrected.')));
        }
        if ($forOther && ($this->access->scope($actor, 'attendance.correction.approve') !== 'all' || $person->user_id === $actor->user_id)) {
            throw new RuleViolation(__('Only HR can file a correction for another employee, and HR cannot file one for themselves.'));
        }
        if (! $forOther && ! $this->access->scope($actor, 'attendance.correction.request')) {
            throw new RuleViolation(__('You cannot file attendance corrections.'));
        }
        $date = (string) ($input['work_date'] ?? '');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) || ! CarbonImmutable::canBeCreatedFromFormat($date, '!Y-m-d') || $date > now()->toDateString()) {
            throw new RuleViolation(__('Choose a valid work day that is not in the future.'));
        }
        $daysBack = $forOther ? 62 : max(0, (int) $this->settings->get('attendance_correction_days', 7));
        if ($date < now()->subDays($daysBack)->toDateString()) {
            throw new RuleViolation(($forOther ? __('Corrections can be entered up to :value1 days back.', ['value1' => $daysBack]) : __('Corrections can be filed up to :value1 days after the work day. Talk to your manager.', ['value1' => $daysBack])));
        }
        $schedule = DB::table('employee_schedules as es')->join('shifts as s', 's.shift_id', '=', 'es.shift_id')
            ->where('es.employee_id', $targetId)->where('es.work_date', $date)->where('es.status', 'scheduled')
            ->first(['es.schedule_id', 'es.work_date', 's.start_time', 's.end_time', 's.is_overnight']);
        if (! $schedule) {
            throw new RuleViolation(__('There is no scheduled shift on that work day.'));
        }
        if ($this->locked($date)) {
            throw new RuleViolation(__('The cut-off for :value1 is closed: its attendance is final.', ['value1' => $date]));
        }
        if (DB::table('attendance_corrections')->where('employee_id', $targetId)->where('work_date', $date)->where('status', 'Pending')->exists()) {
            throw new RuleViolation(($forOther ? __('This employee already has a pending correction for that date.') : __('You already have a pending correction for that date.')));
        }
        $reasonType = (string) ($input['reason_type'] ?? '');
        if (! isset(self::REASONS[$reasonType])) {
            throw new RuleViolation(__('Choose the reason.'));
        }
        $reason = mb_substr(trim((string) ($input['reason'] ?? '')), 0, 500);
        if ($reasonType === 'other' && $reason === '') {
            throw new RuleViolation(__('Write what happened.'));
        }
        $current = DB::table('attendance')->where('schedule_id', $schedule->schedule_id)->first(['attendance_id', 'clock_in', 'clock_out']);
        [$clockIn, $clockOut] = $this->convertTimes($schedule, (string) ($input['clock_in'] ?? ''), (string) ($input['clock_out'] ?? ''), $current?->clock_in ? (string) $current->clock_in : null);
        $same = static fn (?string $value, mixed $existing): bool => $value !== null && $existing !== null && substr($value, 0, 16) === substr((string) $existing, 0, 16);
        if ($same($clockIn, $current?->clock_in)) {
            $clockIn = null;
        }
        if ($same($clockOut, $current?->clock_out)) {
            $clockOut = null;
        }
        if (! $clockIn && ! $clockOut) {
            throw new RuleViolation(__('Enter the clock-in, the clock-out, or both; these are already the recorded times.'));
        }
        $effectiveIn = $clockIn ?? ($current?->clock_in ? (string) $current->clock_in : null);
        $effectiveOut = $clockOut ?? ($current?->clock_out ? (string) $current->clock_out : null);
        $this->checkTimes($schedule, $effectiveIn, $effectiveOut);
        $exceptionId = (string) ($input['exception_id'] ?? '');
        if ($exceptionId !== '' && ! DB::table('attendance_exceptions')->where('exception_id', $exceptionId)->where('employee_id', $targetId)->exists()) {
            $exceptionId = '';
        }
        $id = (string) Str::uuid();
        DB::transaction(function () use ($id, $targetId, $date, $schedule, $clockIn, $clockOut, $current, $reason, $reasonType, $forOther, $actor, $exceptionId): void {
            DB::table('attendance_corrections')->insert([
                'correction_id' => $id,
                'employee_id' => $targetId,
                'schedule_id' => $schedule->schedule_id,
                'work_date' => $date,
                'clock_in' => $clockIn,
                'clock_out' => $clockOut,
                'old_clock_in' => $current?->clock_in,
                'old_clock_out' => $current?->clock_out,
                'reason' => $reason !== '' ? $reason : self::REASONS[$reasonType],
                'reason_type' => $reasonType,
                'source' => $forOther ? 'HR entry' : 'Employee',
                'exception_id' => $exceptionId ?: null,
                'requested_by' => $actor->user_id,
                'filed_by' => $actor->user_id,
                'status' => 'Pending',
                'created_at' => now(),
            ]);
            if ($forOther) {
                $this->decide($id, 'approve', '', $actor);
            } elseif ($exceptionId !== '') {
                DB::table('attendance_exceptions')->where('exception_id', $exceptionId)->where('status', 'Open')->update([
                    'status' => 'Explained', 'employee_note' => 'Correction filed: '.$reason, 'explained_at' => now(),
                ]);
            }
        });
        $this->audit->log('attendance.correction.file', ['correction_id' => $id, 'employee_id' => $targetId, 'work_date' => $date, 'source' => $forOther ? 'HR entry' : 'Employee']);
        if (! $forOther) {
            $this->notifier->permission('attendance.correction.approve', (string) $person->department_id, 'attendance_corrections', $id, 'Attendance correction to approve', 'A correction was filed for '.$date.'.', ['action' => true]);
        }

        return $forOther ? "The employee's attendance on $date was corrected. They were told." : 'Correction sent to your approver. Your timesheet changes once it is approved.';
    }

    public function decide(string $id, string $action, string $note, User $actor): string
    {
        $correction = DB::table('attendance_corrections as c')->join('employees as e', 'e.employee_id', '=', 'c.employee_id')
            ->where('c.correction_id', $id)->first(['c.*', 'e.user_id', 'e.department_id', 'e.first_name', 'e.last_name']);
        if (! $correction || $correction->status !== 'Pending') {
            throw new RuleViolation(__('This correction is no longer pending.'));
        }
        if ($correction->employee_id === $this->employeeId($actor) || $correction->user_id === $actor->user_id) {
            throw new RuleViolation(__("You can't approve your own correction: it goes to your approver."));
        }
        $scope = $this->access->scope($actor, 'attendance.correction.approve');
        if (! $scope || ! $this->access->can($actor, 'attendance.correction.approve', [
            'employee_id' => $correction->employee_id,
            'department_id' => $correction->department_id,
        ])) {
            throw new RuleViolation(__("Only the attendance approver of this employee's department can decide this."));
        }
        if ($correction->source !== 'HR entry' && $correction->requested_by === $actor->user_id) {
            throw new RuleViolation(__('You filed this correction; another approver must decide it.'));
        }
        if ($this->locked((string) $correction->work_date)) {
            throw new RuleViolation(__('The cut-off closed after this correction was filed: its attendance is final.'));
        }
        if ($action === 'reject') {
            $note = mb_substr(trim($note), 0, 500);
            if ($note === '') {
                throw new RuleViolation(__('Add a short note so the employee knows why.'));
            }
            DB::transaction(function () use ($correction, $id, $note, $actor): void {
                DB::table('attendance_corrections')->where('correction_id', $id)->where('status', 'Pending')->update([
                    'status' => 'Rejected', 'reviewed_by' => $actor->user_id, 'reviewed_at' => now(), 'review_note' => $note, 'rejected_note' => $note,
                ]);
                if ($correction->exception_id) {
                    DB::table('attendance_exceptions')->where('exception_id', $correction->exception_id)->where('status', 'Explained')->update(['status' => 'Open']);
                }
            });
            $message = 'Your correction for '.$correction->work_date.' was rejected. Note: '.$note;
        } elseif ($action === 'approve') {
            $current = DB::table('attendance')->where('schedule_id', $correction->schedule_id)->first(['attendance_id', 'clock_in', 'clock_out']);
            if (($current->clock_in ?? null) !== $correction->old_clock_in || ($current->clock_out ?? null) !== $correction->old_clock_out) {
                throw new RuleViolation(__('Attendance changed after this correction was filed. Reject it and ask for a new correction.'));
            }
            $in = $correction->clock_in ?? $current->clock_in ?? null;
            $out = $correction->clock_out ?? $current->clock_out ?? null;
            $this->checkTimes((object) [
                'work_date' => $correction->work_date,
                'start_time' => DB::table('shifts')->join('employee_schedules', 'employee_schedules.shift_id', '=', 'shifts.shift_id')->where('employee_schedules.schedule_id', $correction->schedule_id)->value('start_time'),
                'end_time' => DB::table('shifts')->join('employee_schedules', 'employee_schedules.shift_id', '=', 'shifts.shift_id')->where('employee_schedules.schedule_id', $correction->schedule_id)->value('end_time'),
                'is_overnight' => (bool) DB::table('shifts')->join('employee_schedules', 'employee_schedules.shift_id', '=', 'shifts.shift_id')->where('employee_schedules.schedule_id', $correction->schedule_id)->value('is_overnight'),
            ], $in ? (string) $in : null, $out ? (string) $out : null);
            DB::transaction(function () use ($correction, $current, $in, $out, $id, $actor): void {
                $hours = $out ? round(max(0, strtotime((string) $out) - strtotime((string) $in)) / 3600, 2) : null;
                if ($current) {
                    DB::table('attendance')->where('attendance_id', $current->attendance_id)->update([
                        'clock_in' => $in, 'clock_out' => $out, 'hours_worked' => $hours,
                        'remarks' => mb_substr(($correction->source === 'HR entry' ? 'Entered by HR: ' : 'Correction approved: ').$correction->reason, 0, 1000),
                    ]);
                } else {
                    DB::table('attendance')->insert([
                        'attendance_id' => (string) Str::uuid(), 'schedule_id' => $correction->schedule_id,
                        'user_id' => $correction->user_id, 'employee_id' => $correction->employee_id,
                        'clock_in' => $in, 'clock_out' => $out, 'hours_worked' => $hours,
                        'remarks' => mb_substr('Correction approved: '.$correction->reason, 0, 1000),
                    ]);
                }
                DB::table('absences')->where('schedule_id', $correction->schedule_id)->whereNull('payroll_period_id')->delete();
                DB::table('timesheet')->where('user_id', $correction->user_id)->where('period_start', $correction->work_date)->whereNull('leave_request_id')->update([
                    'status' => 'Pending', 'reviewed_by' => null, 'reviewed_at' => null, 'calc_version' => 0,
                ]);
                DB::table('attendance_corrections')->where('correction_id', $id)->where('status', 'Pending')->update([
                    'status' => 'Approved', 'reviewed_by' => $actor->user_id, 'reviewed_at' => now(),
                ]);
                DB::table('attendance_exceptions')->where('employee_id', $correction->employee_id)->where('work_date', $correction->work_date)
                    ->where('status', 'Resolved')->where('resolution', 'fixed')->where('resolved_at', '>=', now()->subMinutes(5))
                    ->update(['resolution' => 'corrected', 'resolution_note' => 'Attendance correction approved', 'resolved_by' => $actor->user_id]);
            });
            $message = 'Your attendance correction for '.$correction->work_date.' was approved; your timesheet will be recalculated.';
        } else {
            throw new RuleViolation(__('Choose approve or reject.'));
        }
        $this->audit->log('attendance.correction.'.$action, ['correction_id' => $id, 'employee_id' => $correction->employee_id, 'work_date' => $correction->work_date]);
        $this->notifier->user('employee', (string) $correction->user_id, $correction->department_id, 'attendance_corrections', $id,
            $action === 'approve' ? 'Attendance corrected' : 'Attendance correction rejected', $message);

        return trim($correction->first_name.' '.$correction->last_name)."'s correction ".($action === 'approve' ? 'approved.' : 'rejected.');
    }

    public function cancel(string $id, User $actor): string
    {
        $employeeId = $this->employeeId($actor);
        $correction = DB::table('attendance_corrections')->where('correction_id', $id)->where('employee_id', $employeeId)
            ->where('status', 'Pending')->first();
        if (! $correction) {
            throw new RuleViolation(__('Only your own pending corrections can be cancelled.'));
        }
        DB::transaction(function () use ($correction, $id): void {
            DB::table('attendance_corrections')->where('correction_id', $id)->where('status', 'Pending')->update(['status' => 'Cancelled']);
            if ($correction->exception_id) {
                DB::table('attendance_exceptions')->where('exception_id', $correction->exception_id)->where('status', 'Explained')->update(['status' => 'Open']);
            }
        });
        $person = DB::table('employees')->where('employee_id', $correction->employee_id)->first(['first_name', 'last_name', 'department_id']);
        if ($person) {
            $this->notifier->cancelled(
                'attendance.correction.approve',
                (string) $person->department_id,
                'attendance_corrections',
                $id,
                'Attendance correction cancelled',
                trim($person->first_name.' '.$person->last_name).' cancelled their attendance correction for '.CarbonImmutable::parse((string) $correction->work_date)->format('M j, Y').'.',
            );
        }

        return 'Correction cancelled.';
    }

    private function employeeId(User $user): string
    {
        return (string) ($this->access->for($user)['employee_id'] ?? '');
    }

    private function applyScope(Builder $query, User $user, string $permission, string $alias): void
    {
        $scope = $this->access->scope($user, $permission);
        if ($scope === 'all') {
            return;
        }
        $me = $this->access->for($user);
        if ($scope === 'department') {
            $query->where(function (Builder $query) use ($me, $alias): void {
                $query->where($alias.'.department_id', $me['department_id'] ?? '')->orWhere($alias.'.employee_id', $me['employee_id'] ?? '');
            });

            return;
        }
        if ($scope === 'own') {
            $query->where($alias.'.employee_id', $me['employee_id'] ?? '');

            return;
        }
        $query->whereRaw('1 = 0');
    }

    private function locked(string $date): bool
    {
        return DB::table('payroll_periods')->where('run_type', 'Regular')->whereIn('status', ['Approved', 'Released'])
            ->where('start_date', '<=', $date)->where('end_date', '>=', $date)->exists()
            || DB::table('timesheet_cutoffs')->where('status', 'Closed')->where('period_start', '<=', $date)->where('period_end', '>=', $date)->exists();
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    private function shiftWindow(string $date, string $start, string $end, bool $overnight): array
    {
        $from = CarbonImmutable::parse($date.' '.$start);
        $to = CarbonImmutable::parse($date.' '.$end);
        if ($overnight || $to->lessThanOrEqualTo($from)) {
            $to = $to->addDay();
        }

        return [$from, $to];
    }

    /** @return array{?string, ?string} */
    private function convertTimes(\stdClass $schedule, string $clockIn, string $clockOut, ?string $recordedIn): array
    {
        [$from, $to] = $this->shiftWindow((string) $schedule->work_date, (string) $schedule->start_time, (string) $schedule->end_time, (bool) $schedule->is_overnight);
        $place = static function (string $value, CarbonImmutable $anchor): ?string {
            $value = trim($value);
            if ($value === '') {
                return null;
            }
            if (! preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/D', $value, $match) && ! preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2})?$/D', $value)) {
                throw new RuleViolation(__('Enter valid times.'));
            }
            $base = CarbonImmutable::parse(strlen($value) <= 5 ? $anchor->toDateString().' '.$value : $value);
            $choices = [$base, $base->subDay(), $base->addDay()];
            usort($choices, static fn (CarbonImmutable $a, CarbonImmutable $b): int => abs($a->getTimestamp() - $anchor->getTimestamp()) <=> abs($b->getTimestamp() - $anchor->getTimestamp()));

            return $choices[0]->toDateTimeString();
        };
        $in = $place($clockIn, $from);
        $out = $place($clockOut, $to);
        $start = $in ?? ($recordedIn ? CarbonImmutable::parse($recordedIn)->toDateTimeString() : null);
        if ($out && $start && $out <= $start && strlen(trim($clockOut)) <= 5) {
            $out = CarbonImmutable::parse($out)->addDay()->toDateTimeString();
        }

        return [$in, $out];
    }

    private function checkTimes(\stdClass $schedule, ?string $clockIn, ?string $clockOut): void
    {
        if (! $clockIn) {
            throw new RuleViolation(__('There is no clock-in that day: enter the start time too.'));
        }
        [$start] = $this->shiftWindow((string) $schedule->work_date, (string) $schedule->start_time, (string) $schedule->end_time, (bool) $schedule->is_overnight);
        $in = CarbonImmutable::parse($clockIn);
        if (abs($in->getTimestamp() - $start->getTimestamp()) > 12 * 3600 || $in->isAfter(now()->addMinutes(5))) {
            throw new RuleViolation(__('The clock-in is more than 12 hours from the shift start or is in the future. Check the date.'));
        }
        if ($clockOut) {
            $out = CarbonImmutable::parse($clockOut);
            if (! $out->isAfter($in) || $out->diffInHours($in) > 20 || $out->isAfter(now()->addMinutes(5))) {
                throw new RuleViolation(__('The clock-out must be after the clock-in, within 20 hours, and not in the future.'));
            }
        }
    }
}
