<?php

namespace App\Hr3\TimeAttendance;

use App\Exceptions\RuleViolation;
use App\Hr3\Leave\LeaveRequestService;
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

final class AbsenceService
{
    public const FILTERS = ['employee_id', 'date_from', 'date_to', 'status', 'absence_type', 'auto_detected'];

    public const STATUSES = ['Recorded', 'Reviewed', 'Approved', 'Rejected', 'Excused'];

    public const TYPES = [
        'Unexcused' => 'Unexcused',
        'Excused' => 'Excused',
        'Sick-w-Cert' => 'Sick (With Cert)',
        'Sick-No-Cert' => 'Sick (No Cert)',
        'Emergency' => 'Emergency',
        'Bereavement' => 'Bereavement',
        'Approved Leave' => 'Approved Leave',
        'Official Business' => 'Official Business',
        'Unpaid Leave' => 'Unpaid Leave',
    ];

    public function __construct(
        private Access $access,
        private AuditTrail $audit,
        private LeaveRequestService $leaves,
        private Settings $settings,
        private Notifier $notifier,
    ) {}

    /** @param array<string, string> $filters
     * @return list<array<string, mixed>>
     */
    public function records(array $filters, User $user): array
    {
        $query = DB::table('absences as a')
            ->leftJoin('employees as e', 'e.employee_id', '=', 'a.employee_id')
            ->leftJoin('departments as d', 'd.department_id', '=', 'e.department_id')
            ->leftJoin('positions as p', 'p.position_id', '=', 'e.position_id')
            ->leftJoin('employee_schedules as es', 'es.schedule_id', '=', 'a.schedule_id')
            ->leftJoin('leave_requests as lr', 'lr.leave_request_id', '=', 'a.leave_request_id');
        $this->applyScope($query, $user, 'attendance.view', 'e');

        if ($filters['employee_id'] !== '') {
            $search = '%'.$filters['employee_id'].'%';
            $query->where(function ($where) use ($search) {
                $where->where('a.employee_id', 'like', $search)
                    ->orWhere('e.employee_code', 'like', $search)
                    ->orWhere('e.first_name', 'like', $search)
                    ->orWhere('e.last_name', 'like', $search);
            });
        }
        if ($filters['date_from'] !== '') {
            $query->where('a.absence_date', '>=', $filters['date_from']);
        }
        if ($filters['date_to'] !== '') {
            $query->where('a.absence_date', '<=', $filters['date_to']);
        }
        if ($filters['status'] !== '') {
            $query->where('a.status', $filters['status']);
        }
        if ($filters['absence_type'] !== '') {
            $query->where('a.absence_type', $filters['absence_type']);
        }
        if ($filters['auto_detected'] !== '') {
            $query->where('a.auto_detected', (int) $filters['auto_detected']);
        }

        $records = $query->orderByDesc('a.absence_date')->orderByDesc('a.created_at')->limit(500)
            ->get([
                'a.*', 'e.first_name', 'e.last_name', 'e.employee_code', 'e.department_id',
                'd.name as department_name', 'p.title as position_title', 'es.work_date as scheduled_date',
                'lr.leave_request_id as related_leave_request_id', 'lr.status as leave_status', 'lr.reason as leave_reason',
            ])->map(static function ($row): array {
                $record = (array) $row;
                $record['employee_name'] = trim((string) ($row->first_name ?? '').' '.(string) ($row->last_name ?? ''));
                $record['employee_code'] = $row->employee_code ?: $row->employee_id;

                return $record;
            })->all();

        return array_values($records);
    }

    /** @return array{employees: int, scheduled: int, attendance: int, minutes: int} */
    public function today(User $user): array
    {
        $today = now()->toDateString();
        $employeeQuery = DB::table('employees as e')->where('e.status', 1);
        $this->applyScope($employeeQuery, $user, 'attendance.view', 'e');
        $employees = $employeeQuery->count();
        $scheduled = DB::table('employee_schedules as es')->join('employees as e', 'e.employee_id', '=', 'es.employee_id')
            ->where('es.work_date', $today)->where('es.status', 'scheduled');
        $this->applyScope($scheduled, $user, 'attendance.view', 'e');
        $scheduledCount = $scheduled->count();
        $attendanceQuery = DB::table('attendance as a')->join('employee_schedules as es', 'es.schedule_id', '=', 'a.schedule_id')
            ->join('employees as e', 'e.employee_id', '=', 'es.employee_id')->whereDate('a.clock_in', $today);
        $this->applyScope($attendanceQuery, $user, 'attendance.view', 'e');
        $attendanceRows = $attendanceQuery->get(['a.clock_in', 'a.clock_out']);
        $minutes = $attendanceRows->sum(static fn ($row): int => $row->clock_out
            ? (int) CarbonImmutable::parse($row->clock_in)->diffInMinutes(CarbonImmutable::parse($row->clock_out))
            : 0);

        return [
            'employees' => (int) $employees,
            'scheduled' => (int) $scheduledCount,
            'attendance' => $attendanceRows->count(),
            'minutes' => (int) $minutes,
        ];
    }

    public function record(string $employeeId, string $date, string $reason, User $actor): void
    {
        $schedule = DB::transaction(function () use ($employeeId, $date, $reason, $actor) {
            $schedule = DB::table('employee_schedules as es')
                ->join('employees as e', 'e.employee_id', '=', 'es.employee_id')
                ->where('es.employee_id', $employeeId)
                ->where('es.work_date', $date)
                ->where('es.status', 'scheduled')
                ->whereNotNull('es.shift_id')
                ->lockForUpdate()
                ->first(['es.schedule_id', 'e.user_id']);
            if (! $schedule) {
                throw new RuleViolation(__('There is no scheduled shift on that date: an absence needs a work day.'));
            }
            if (DB::table('attendance')->where('schedule_id', $schedule->schedule_id)->whereNotNull('clock_in')->exists()) {
                throw new RuleViolation(__('The employee clocked in that day: correct the attendance instead.'));
            }
            if (DB::table('absences')->where('schedule_id', $schedule->schedule_id)->exists()) {
                throw new RuleViolation(__('That absence is already recorded.'));
            }
            if ($this->locked($date)) {
                throw new RuleViolation(__('The payroll for that date is approved.'));
            }

            DB::table('absences')->insert([
                'absence_id' => (string) Str::uuid(),
                'schedule_id' => $schedule->schedule_id,
                'employee_id' => $employeeId,
                'absence_date' => $date,
                'absence_type' => 'Unexcused',
                'days' => 1,
                'reason' => trim($reason) ?: 'Recorded by HR',
                'auto_detected' => 0,
                'status' => 'Recorded',
                'reviewed_by' => $actor->user_id,
                'reviewed_at' => now(),
            ]);

            return $schedule;
        });
        $this->audit->log('attendance.absence.record', ['employee_id' => $employeeId, 'absence_date' => $date], [
            'description' => 'Recorded manual absence on '.$date,
            'target_user_id' => $schedule->user_id,
        ]);
    }

    /**
     * Run the scheduled-shift absence detector. Department approvers are limited to their own department.
     *
     * @return array{count: int, from: string, to: string}
     */
    public function detect(?User $user, string $start, string $end): array
    {
        if ($end < $start) {
            [$start, $end] = [$end, $start];
        }
        $end = min($end, now()->toDateString());
        if ($start > $end) {
            return ['count' => 0, 'from' => $start, 'to' => $end];
        }
        if ((strtotime($end) - strtotime($start)) / 86400 > 91) {
            $start = CarbonImmutable::parse($end)->subDays(91)->toDateString();
        }

        $candidates = DB::table('employee_schedules as es')
            ->join('shifts as s', 's.shift_id', '=', 'es.shift_id')
            ->join('employees as e', 'e.employee_id', '=', 'es.employee_id')
            ->whereBetween('es.work_date', [$start, $end])
            ->where('es.status', 'scheduled')
            ->where(function ($query) {
                $query->whereNull('e.hire_date')->orWhereColumn('e.hire_date', '<=', 'es.work_date');
            })
            ->where(function ($query) {
                $query->whereNull('e.end_date')->orWhereColumn('e.end_date', '>=', 'es.work_date');
            })
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('attendance as a')
                ->whereColumn('a.schedule_id', 'es.schedule_id')->whereNotNull('a.clock_in'))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('absences as ab')
                ->whereColumn('ab.schedule_id', 'es.schedule_id'));
        if ($user) {
            $this->applyScope($candidates, $user, 'attendance.correction.approve', 'e');
        }
        $candidates = $candidates
            ->get([
                'es.schedule_id', 'es.employee_id', 'es.work_date', 's.start_time', 's.end_time', 's.is_overnight',
            ]);

        $employeeIds = $candidates->pluck('employee_id')->unique()->all();
        $leaves = $employeeIds === [] ? collect() : DB::table('leave_requests as lr')
            ->join('leave_types as lt', 'lt.leave_type_id', '=', 'lr.leave_type_id')
            ->whereIn('lr.employee_id', $employeeIds)->where('lr.status', 'Approved')
            ->where('lr.start_date', '<=', $end)->where('lr.end_date', '>=', $start)
            ->get(['lr.leave_request_id', 'lr.employee_id', 'lr.half_day', 'lr.start_date', 'lr.end_date', 'lr.counted_dates', 'lt.leave_name'])
            ->map(static fn ($row): array => [
                'leave_request_id' => (string) $row->leave_request_id,
                'employee_id' => (string) $row->employee_id,
                'half_day' => $row->half_day === null ? null : (string) $row->half_day,
                'start_date' => (string) $row->start_date,
                'end_date' => (string) $row->end_date,
                'counted_dates' => $row->counted_dates === null ? null : (string) $row->counted_dates,
                'leave_name' => (string) $row->leave_name,
            ])->groupBy('employee_id');
        $holidays = DB::table('holidays as h')->join('holiday_types as t', 't.holiday_type_id', '=', 'h.holiday_type_id')
            ->where('h.status', 'Active')->whereBetween('h.holiday_date', [$start, $end])
            ->orderByRaw("CASE WHEN t.pay_rule = 'regular' THEN 0 ELSE 1 END")
            ->get(['h.holiday_date', 'h.holiday_name', 't.pay_rule'])->keyBy('holiday_date');
        $obRequests = collect();
        if ($employeeIds !== [] && Schema::hasTable('ob_requests')) {
            $obRequests = DB::table('ob_requests')->whereIn('employee_id', $employeeIds)->whereBetween('work_date', [$start, $end])
                ->where('status', 'Approved')->get(['employee_id', 'work_date', 'whole_day', 'hours', 'destination'])
                ->map(static fn ($row): array => [
                    'employee_id' => (string) $row->employee_id,
                    'work_date' => (string) $row->work_date,
                    'whole_day' => (int) $row->whole_day,
                    'hours' => (float) $row->hours,
                    'destination' => (string) $row->destination,
                ])
                ->groupBy(fn (array $row) => $row['employee_id'].':'.$row['work_date']);
        }
        $locks = $this->lockRanges($start, $end);
        $now = CarbonImmutable::now();
        $created = 0;
        foreach ($candidates as $candidate) {
            $workDate = (string) $candidate->work_date;
            $shiftEnd = CarbonImmutable::parse($workDate.' '.$candidate->end_time);
            if ((int) $candidate->is_overnight === 1 || (string) $candidate->end_time <= (string) $candidate->start_time) {
                $shiftEnd = $shiftEnd->addDay();
            }
            if ($now->lessThanOrEqualTo($shiftEnd) || $this->dateLocked($workDate, $locks)) {
                continue;
            }

            $ob = $obRequests->get($candidate->employee_id.':'.$workDate, collect());
            if ($ob->contains(fn (array $row) => $row['whole_day'] === 1)) {
                continue;
            }
            $leave = $this->leaveOn($leaves->get($candidate->employee_id, collect()), $workDate);
            $holiday = $holidays->get($workDate);
            if ($leave && ! $leave['half_day']) {
                $type = 'Approved Leave';
                $status = 'Excused';
                $days = 1.0;
                $reason = 'Covered by approved '.$leave['leave_name'];
                $leaveId = $leave['leave_request_id'];
            } elseif ($holiday) {
                $type = 'Excused';
                $status = 'Excused';
                $days = 1.0;
                $reason = 'Holiday: '.$holiday->holiday_name.' (no deduction)';
                $leaveId = null;
            } elseif ($leave) {
                $type = 'Unexcused';
                $status = 'Recorded';
                $days = 0.5;
                $reason = 'Half-day leave ('.$leave['half_day'].') only: the other half has no clock-in';
                $leaveId = $leave['leave_request_id'];
            } else {
                $type = 'Unexcused';
                $status = 'Recorded';
                $days = 1.0;
                $reason = 'No clock-in record found';
                $leaveId = null;
            }
            DB::transaction(function () use ($candidate, $workDate, $type, $status, $days, $reason, $leaveId, $ob, &$created): void {
                DB::table('employee_schedules')->where('schedule_id', $candidate->schedule_id)->lockForUpdate()->first();
                if (DB::table('absences')->where('schedule_id', $candidate->schedule_id)->exists()
                    || DB::table('attendance')->where('schedule_id', $candidate->schedule_id)->whereNotNull('clock_in')->exists()
                    || $this->locked($workDate)) {
                    return;
                }
                $absenceId = (string) Str::uuid();
                DB::table('absences')->insert([
                    'absence_id' => $absenceId,
                    'schedule_id' => $candidate->schedule_id,
                    'employee_id' => $candidate->employee_id,
                    'absence_date' => $workDate,
                    'absence_type' => $type,
                    'days' => $days,
                    'leave_request_id' => $leaveId,
                    'reason' => $reason,
                    'auto_detected' => 1,
                    'status' => $status,
                ]);
                $created++;
                if ($type === 'Unexcused') {
                    $this->coverWithOfficialBusiness($absenceId, $ob, $days, $leaveId);
                }
            });
        }
        $this->audit->log('attendance.absence.detect', [
            'start' => $start,
            'end' => $end,
            'detected' => $created,
        ], ['description' => "Detected absences from $start to $end ($created found)"]);

        return ['count' => $created, 'from' => $start, 'to' => $end];
    }

    public function coverApprovedOfficialBusiness(string $requestId): int
    {
        $request = DB::table('ob_requests')->where('request_id', $requestId)->first(['employee_id', 'work_date']);
        if (! $request) {
            return 0;
        }
        $rows = DB::table('absences as a')->join('ob_requests as o', function ($join): void {
            $join->on('o.employee_id', '=', 'a.employee_id')
                ->on('o.work_date', '=', 'a.absence_date')
                ->where('o.status', 'Approved');
        })->where('a.employee_id', $request->employee_id)->where('a.absence_date', $request->work_date)
            ->where('a.status', 'Recorded')->where('a.absence_type', 'Unexcused')
            ->whereNull('a.reviewed_at')->whereNull('a.payroll_period_id')->where('a.days', '>', 0)
            ->groupBy('a.absence_id', 'a.absence_date', 'a.days', 'a.leave_request_id', 'a.schedule_id')
            ->get([
                'a.absence_id', 'a.absence_date', 'a.days', 'a.leave_request_id', 'a.schedule_id',
                DB::raw('MAX(o.whole_day) AS whole_day'),
                DB::raw('SUM(o.hours) AS hours'),
                DB::raw('MIN(o.destination) AS destination'),
            ]);
        $halfDayHours = max(0.5, (float) $this->settings->get('hours_per_day', 8) / 2);
        $changed = 0;
        $excusedAbsences = [];
        foreach ($rows as $row) {
            $date = (string) $row->absence_date;
            if ($this->locked($date)) {
                continue;
            }
            $covered = (int) $row->whole_day === 1
                ? 99.0
                : floor(round((float) $row->hours / $halfDayHours, 2)) * 0.5;
            $left = max(0.0, ($row->leave_request_id !== null ? 0.5 : 1.0) - $covered);
            if ($left <= 0) {
                $updated = DB::table('absences')->where('absence_id', $row->absence_id)->where('status', 'Recorded')
                    ->update([
                        'absence_type' => 'Official Business',
                        'status' => 'Excused',
                        'reason' => mb_substr('Covered by approved official business: '.$row->destination, 0, 500),
                    ]);
                if ($updated > 0) {
                    $changed += $updated;
                    $excusedAbsences[] = (string) $row->absence_id;
                }
            } elseif ($left < (float) $row->days) {
                $changed += DB::table('absences')->where('absence_id', $row->absence_id)->where('status', 'Recorded')
                    ->update([
                        'days' => $left,
                        'reason' => 'Half a day not covered by the approved official business ('.rtrim(rtrim(number_format((float) $row->hours, 2), '0'), '.').' h)',
                    ]);
            }
        }
        if ($excusedAbsences !== [] && Schema::hasTable('attendance_exceptions')) {
            $scheduleIds = DB::table('absences')->whereIn('absence_id', $excusedAbsences)->pluck('schedule_id')->filter()->all();
            if ($scheduleIds !== []) {
                DB::table('attendance_exceptions')->where('type', 'absent')->whereIn('status', ['Open', 'Explained'])
                    ->whereIn('schedule_id', $scheduleIds)->update([
                        'status' => 'Resolved',
                        'resolution' => 'excused',
                        'resolution_note' => 'Covered by approved official business',
                        'resolved_at' => now(),
                    ]);
            }
        }

        return $changed;
    }

    public function decide(string $absenceId, string $decision, string $reason, int $leaveTypeId, User $actor): string
    {
        $absence = DB::table('absences as a')->join('employees as e', 'e.employee_id', '=', 'a.employee_id')
            ->where('a.absence_id', $absenceId)->first(['a.*', 'e.department_id', 'e.user_id']);
        if (! $absence) {
            throw new RuleViolation(__('Absence not found.'));
        }
        $actorEmployeeId = (string) ($this->access->for($actor)['employee_id'] ?? '');
        if ($this->access->scope($actor, 'attendance.correction.approve') !== 'all' || $absence->employee_id === $actorEmployeeId) {
            throw new RuleViolation(__('Absences are decided by HR, never by the employee.'));
        }
        if ($absence->payroll_period_id || $this->locked((string) $absence->absence_date)) {
            throw new RuleViolation(__('This absence is in a closed cut-off or an approved payroll and can no longer change.'));
        }
        $reason = trim($reason);
        if ($decision === 'unexcused') {
            DB::table('absences')->where('absence_id', $absenceId)->update([
                'status' => 'Recorded',
                'absence_type' => 'Unexcused',
                'reason' => $reason !== '' ? $reason : $absence->reason,
                'reviewed_by' => $actor->user_id,
                'reviewed_at' => now(),
            ]);
            $message = 'Marked unexcused: it is deducted in the next payroll.';
        } elseif ($decision === 'excused') {
            if ($reason === '') {
                throw new RuleViolation(__('Give the reason the absence is excused.'));
            }
            DB::table('absences')->where('absence_id', $absenceId)->update([
                'status' => 'Excused',
                'absence_type' => 'Excused',
                'reason' => $reason,
                'reviewed_by' => $actor->user_id,
                'reviewed_at' => now(),
            ]);
            $message = 'Excused: no deduction.';
        } elseif ($decision === 'leave') {
            $leaveId = $this->leaves->file([
                'employee_id' => $absence->employee_id,
                'leave_type_id' => $leaveTypeId,
                'start_date' => $absence->absence_date,
                'end_date' => $absence->absence_date,
                'half_day' => (float) $absence->days === 0.5 ? 'AM' : null,
                'reason' => $reason !== '' ? $reason : 'Filed for an absence',
            ], (string) $actor->user_id, $actorEmployeeId, true);
            $leave = $this->leaves->find($leaveId);
            if (! $leave || $leave['status'] !== 'Approved') {
                return 'Leave filed; it covers the absence once the employee’s approver approves it.';
            }
            DB::table('attendance_exceptions')->where('type', 'absent')->where('schedule_id', $absence->schedule_id)
                ->whereIn('status', ['Open', 'Explained'])->update([
                    'status' => 'Resolved',
                    'resolution' => 'covered_by_leave',
                    'resolution_note' => $reason !== '' ? mb_substr($reason, 0, 500) : null,
                    'resolved_by' => $actor->user_id,
                    'resolved_at' => now(),
                ]);

            return 'Covered by leave ('.$leave['total_days'].' day from the balance).';
        } else {
            throw new RuleViolation(__('Choose what to do with the absence.'));
        }

        DB::table('attendance_exceptions')->where('type', 'absent')->where('schedule_id', $absence->schedule_id)
            ->whereIn('status', ['Open', 'Explained'])->update([
                'status' => 'Resolved',
                'resolution' => $decision,
                'resolution_note' => $reason !== '' ? mb_substr($reason, 0, 500) : null,
                'resolved_by' => $actor->user_id,
                'resolved_at' => now(),
            ]);
        $this->audit->log('attendance.absence.'.$decision, [
            'absence_id' => $absenceId,
            'employee_id' => $absence->employee_id,
            'reason' => $reason,
        ], [
            'description' => ucfirst($decision).' absence on '.$absence->absence_date,
            'target_user_id' => $absence->user_id,
        ]);
        if ($absence->user_id) {
            $day = CarbonImmutable::parse((string) $absence->absence_date)->format('M j, Y');
            $this->notifier->user('employee', (string) $absence->user_id, $absence->department_id, 'attendance_exceptions', $absenceId,
                $decision === 'excused' ? 'Absence excused' : 'Absence marked unexcused',
                $decision === 'excused' ? "HR excused your absence on $day. Nothing is deducted." : "HR marked your absence on $day unexcused. It is deducted in the next payroll.");
        }

        return $message;
    }

    /** @return array<string, mixed>|null */
    public function forDecision(string $absenceId, User $user): ?array
    {
        [$scopeSql, $scopeParams] = $this->access->scopeWhere($user, 'attendance.view', 'e');
        $query = DB::table('absences as a')->leftJoin('employees as e', 'e.employee_id', '=', 'a.employee_id')
            ->where('a.absence_id', $absenceId);
        $this->applyScope($query, $user, 'attendance.view', 'e');
        $row = $query
            ->first(['a.*', 'e.first_name', 'e.last_name']);
        if (! $row) {
            return null;
        }

        $result = (array) $row;
        $result['employee_name'] = trim((string) $row->first_name.' '.(string) $row->last_name);

        return $result;
    }

    /** @return array<string, string> */
    public function employeeOptions(): array
    {
        $options = [];
        foreach (DB::table('employees')->where('status', 1)->orderBy('first_name')->get(['employee_id', 'first_name', 'last_name', 'employee_code']) as $row) {
            $options[(string) $row->employee_id] = trim($row->first_name.' '.$row->last_name).' ('.($row->employee_code ?: $row->employee_id).')';
        }

        return $options;
    }

    /** @return array<int, string> */
    public function leaveTypes(): array
    {
        return DB::table('leave_types')->orderBy('leave_name')->pluck('leave_name', 'leave_type_id')->all();
    }

    private function locked(string $date): bool
    {
        if (DB::table('payroll_periods')->where('run_type', 'Regular')->whereIn('status', ['Approved', 'Released'])
            ->where('start_date', '<=', $date)->where('end_date', '>=', $date)->exists()) {
            return true;
        }

        return DB::table('timesheet_cutoffs')->where('status', 'Closed')
            ->where('period_start', '<=', $date)->where('period_end', '>=', $date)->exists();
    }

    /** @return array{payroll: list<array{start_date: string, end_date: string}>, cutoff: list<array{start_date: string, end_date: string}>} */
    private function lockRanges(string $start, string $end): array
    {
        $payroll = array_values(DB::table('payroll_periods')->where('run_type', 'Regular')->whereIn('status', ['Approved', 'Released'])
            ->where('start_date', '<=', $end)->where('end_date', '>=', $start)->get(['start_date', 'end_date'])
            ->map(static fn ($row): array => ['start_date' => (string) $row->start_date, 'end_date' => (string) $row->end_date])->all());
        $cutoffs = array_values(DB::table('timesheet_cutoffs')->where('status', 'Closed')->where('period_start', '<=', $end)->where('period_end', '>=', $start)
            ->get(['period_start as start_date', 'period_end as end_date'])
            ->map(static fn ($row): array => ['start_date' => (string) $row->start_date, 'end_date' => (string) $row->end_date])->all());

        return ['payroll' => $payroll, 'cutoff' => $cutoffs];
    }

    /** @param array{payroll: list<array{start_date: string, end_date: string}>, cutoff: list<array{start_date: string, end_date: string}>} $locks */
    private function dateLocked(string $date, array $locks): bool
    {
        foreach (['payroll', 'cutoff'] as $kind) {
            foreach ($locks[$kind] as $range) {
                if ($date >= $range['start_date'] && $date <= $range['end_date']) {
                    return true;
                }
            }
        }

        return false;
    }

    private function applyScope(Builder $query, User $user, string $permission, string $alias): void
    {
        $scope = $this->access->scope($user, $permission);
        if ($scope === 'all') {
            return;
        }

        $access = $this->access->for($user);
        if ($scope === 'department') {
            $query->where(function (Builder $query) use ($access, $alias): void {
                $query->where($alias.'.department_id', $access['department_id'] ?? '')
                    ->orWhere($alias.'.employee_id', $access['employee_id'] ?? '');
            });

            return;
        }
        if ($scope === 'own') {
            $query->where($alias.'.employee_id', $access['employee_id'] ?? '');

            return;
        }

        $query->whereRaw('1 = 0');
    }

    /**
     * @param  iterable<array{leave_request_id: string, employee_id: string, half_day: ?string, start_date: string, end_date: string, counted_dates: ?string, leave_name: string}>  $leaves
     * @return array{leave_request_id: string, employee_id: string, half_day: ?string, start_date: string, end_date: string, counted_dates: ?string, leave_name: string}|null
     */
    private function leaveOn(iterable $leaves, string $date): ?array
    {
        $found = null;
        foreach ($leaves as $leave) {
            if ($date < $leave['start_date'] || $date > $leave['end_date']) {
                continue;
            }
            $counted = $leave['counted_dates'] === null ? null : json_decode($leave['counted_dates'], true);
            if (is_array($counted) && ! in_array($date, $counted, true)) {
                continue;
            }
            if ($found === null || ($found['half_day'] && ! $leave['half_day'])) {
                $found = $leave;
            }
        }

        return $found;
    }

    /**
     * @param  iterable<array{employee_id: string, work_date: string, whole_day: int, hours: float, destination: string}>  $requests
     */
    private function coverWithOfficialBusiness(string $absenceId, iterable $requests, float $days, ?string $leaveId): void
    {
        $wholeDay = false;
        $hours = 0.0;
        $destination = '';
        foreach ($requests as $request) {
            $wholeDay = $wholeDay || $request['whole_day'] === 1;
            $hours += $request['hours'];
            $destination = min($destination ?: $request['destination'], $request['destination']);
        }
        $halfDayHours = max(0.5, (float) $this->settings->get('hours_per_day', 8) / 2);
        $covered = $wholeDay ? 99.0 : floor(round($hours / $halfDayHours, 2)) * 0.5;
        $left = max(0.0, ($leaveId !== null ? 0.5 : 1.0) - $covered);
        if ($left <= 0) {
            DB::table('absences')->where('absence_id', $absenceId)->update([
                'absence_type' => 'Official Business',
                'status' => 'Excused',
                'reason' => mb_substr('Covered by approved official business: '.$destination, 0, 500),
            ]);
        } elseif ($left < $days) {
            DB::table('absences')->where('absence_id', $absenceId)->update([
                'days' => $left,
                'reason' => 'Half a day not covered by the approved official business ('.rtrim(rtrim(number_format($hours, 2), '0'), '.').' h)',
            ]);
        }
    }
}
