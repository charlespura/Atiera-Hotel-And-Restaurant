<?php

namespace App\Hr3\Timesheet;

use App\Hr3\TimeAttendance\AbsenceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * hr3_timesheet_sync() from legacy/app/Hr3/time.php: makes or refreshes Pending timesheets from attendance and approved
 * leave. Approved / Rejected timesheets and dates in an approved payroll or closed cut-off are never touched. Absences
 * already recorded on days that approved leave or official business now covers become excused, as in legacy.
 *
 * Legacy wrote with INSERT ... ON DUPLICATE KEY UPDATE; here the row is read first and then inserted or updated with
 * the same values and the same "only while Pending" rule, so it also runs on the SQLite test database.
 */
final class TimesheetSync
{
    public function __construct(
        private TimeRules $rules,
        private AbsenceService $absences,
    ) {}

    /**
     * $filter: user_id, schedule_id, from, to (work dates).
     *
     * @param  array{user_id?: string, schedule_id?: string, from?: string, to?: string}  $filter
     * @return array{attendance: int, leave: int, removed: int, absences_covered?: int}
     */
    public function sync(array $filter = []): array
    {
        $rules = $this->rules->rules();
        $where = ['a.clock_in IS NOT NULL'];
        $params = [];
        foreach (['user_id' => 'a.user_id = ?', 'schedule_id' => 'a.schedule_id = ?'] as $key => $condition) {
            if (! empty($filter[$key])) {
                $where[] = $condition;
                $params[] = $filter[$key];
            }
        }
        if (! empty($filter['from'])) {
            $where[] = 'es.work_date >= ?';
            $params[] = $filter['from'];
        }
        if (! empty($filter['to'])) {
            $where[] = 'es.work_date <= ?';
            $params[] = $filter['to'];
        }
        $rows = DB::select(
            'SELECT a.user_id, a.schedule_id, a.clock_in, a.clock_out, a.break_in, a.break_out,
                    es.employee_id, es.work_date, es.rest_day_work, s.start_time, s.end_time, s.break_minutes, s.is_overnight,
                    t.timesheet_id, t.status AS ts_status, t.remarks AS ts_remarks
               FROM attendance a
               JOIN employee_schedules es ON es.schedule_id = a.schedule_id
               JOIN shifts s ON s.shift_id = es.shift_id
               LEFT JOIN timesheet t ON t.user_id = a.user_id AND t.period_start = es.work_date
              WHERE '.implode(' AND ', $where)."
                AND (t.timesheet_id IS NULL
                     OR (t.status = 'Pending' AND t.leave_request_id IS NULL
                         AND (t.calc_version < ? OR t.updated_at < a.updated_at OR t.updated_at < es.updated_at OR t.updated_at < s.updated_at)))",
            [...$params, TimeRules::VERSION],
        );

        $written = 0;
        foreach ($rows as $row) {
            $row = (array) $row;
            $row['work_date'] = substr((string) $row['work_date'], 0, 10);
            if ($this->rules->locked($row['work_date'])) {
                continue;
            }
            $day = TimeRules::dayResult($row, $row, $rules);
            $remarks = $day['complete'] ? null : 'Missing clock-out';
            if ($row['ts_remarks'] && $row['ts_remarks'] !== 'Missing clock-out' && $day['complete']) {
                $remarks = $row['ts_remarks']; // keep a reviewer's or half-day-leave note
            }
            $values = [
                'schedule_id' => $row['schedule_id'],
                'total_hours' => $day['total_hours'],
                'break_hours' => $day['break_hours'],
                'overtime_hours' => $day['overtime_hours'],
                'undertime_hours' => $day['undertime_hours'],
                'late_minutes' => $day['late_minutes'],
                'rest_day_work' => (int) $row['rest_day_work'],
                'calc_version' => TimeRules::VERSION,
                'remarks' => $remarks,
                'updated_at' => now(),
            ];
            $existing = DB::table('timesheet')->where('user_id', $row['user_id'])->where('period_start', $row['work_date'])
                ->first(['timesheet_id', 'employee_id', 'status']);
            if ($existing) {
                $update = ['employee_id' => $existing->employee_id ?? $row['employee_id']];
                if ($existing->status === 'Pending') {
                    $update += $values;
                }
                DB::table('timesheet')->where('timesheet_id', $existing->timesheet_id)->update($update);
            } else {
                DB::table('timesheet')->insert([
                    'timesheet_id' => (string) Str::uuid(),
                    'user_id' => $row['user_id'],
                    'employee_id' => $row['employee_id'],
                    'period_start' => $row['work_date'],
                    'period_end' => $row['work_date'],
                    'status' => 'Pending',
                    'created_at' => now(),
                    ...$values,
                ]);
            }
            $written++;
        }
        $leave = $this->leave($filter);
        try {
            $leave['absences_covered'] = $this->coverLeaveAbsences();
            $leave['absences_covered'] += $this->coverOfficialBusinessAbsences();
        } catch (Throwable $error) {
            Log::warning('Absence cover failed: '.$error->getMessage());
        }

        return ['attendance' => $written] + $leave;
    }

    /**
     * hr3_leave_timesheet_sync(): an Approved row per counted leave date with no attendance (paid leave: the shift's
     * paid hours or hours_per_day; unpaid: 0). A half-day leave on a worked day only adds a note. Rows of leave that
     * is no longer approved are removed (unless the date is locked).
     *
     * @param  array{user_id?: string, from?: string}  $filter
     * @return array{leave: int, removed: int}
     */
    public function leave(array $filter = []): array
    {
        $hoursPerDay = $this->rules->rules()['hours_per_day'];
        $query = DB::table('leave_requests as lr')
            ->join('employees as e', 'e.employee_id', '=', 'lr.employee_id')
            ->join('leave_types as lt', 'lt.leave_type_id', '=', 'lr.leave_type_id')
            ->where('lr.status', 'Approved')->whereNotNull('e.user_id')->where('e.user_id', '<>', '');
        if (! empty($filter['user_id'])) {
            $query->where('e.user_id', $filter['user_id']);
        }
        if (! empty($filter['from'])) {
            $query->where('lr.end_date', '>=', $filter['from']);
        }
        $leaves = $query->get(['lr.leave_request_id', 'lr.employee_id', 'lr.start_date', 'lr.end_date', 'lr.half_day', 'lr.counted_dates',
            'e.user_id', 'lt.leave_name', 'lt.is_paid']);
        $wanted = [];
        $written = 0;
        foreach ($leaves as $leave) {
            $leave = (array) $leave;
            $dates = TimeRules::leaveDates($leave);
            $schedules = $dates ? $this->rules->scheduleRows((string) $leave['employee_id'], min($dates), max($dates)) : [];
            foreach ($dates as $date) {
                $wanted[$leave['user_id'].'|'.$date] = true;
                if ($this->rules->locked($date)) {
                    continue;
                }
                $existing = DB::table('timesheet')->where('user_id', $leave['user_id'])->where('period_start', $date)
                    ->first(['timesheet_id', 'leave_request_id', 'status', 'remarks']);
                $label = $leave['leave_name'].($leave['half_day'] ? ' ('.$leave['half_day'].' half day)' : '').((int) $leave['is_paid'] ? ' (Paid)' : ' (Unpaid)');
                if ($existing && $existing->leave_request_id === null) {
                    // Worked that day: attendance wins. A half-day leave only adds a note while the timesheet is pending.
                    if ($leave['half_day'] && $existing->status === 'Pending' && ! str_contains((string) $existing->remarks, $label)) {
                        DB::table('timesheet')->where('timesheet_id', $existing->timesheet_id)
                            ->update(['remarks' => trim(($existing->remarks ? $existing->remarks.' · ' : '').$label)]);
                    }

                    continue;
                }
                $shift = $schedules[$date] ?? null;
                $full = $shift && TimeRules::dayKind($shift) === 'work' ? TimeRules::shiftHours($shift) : $hoursPerDay;
                $hours = (int) $leave['is_paid'] ? ($leave['half_day'] ? $full / 2 : $full) : 0.0;
                if ($existing) {
                    if ((int) $existing->leave_request_id !== (int) $leave['leave_request_id'] || $existing->remarks !== $label) {
                        DB::table('timesheet')->where('timesheet_id', $existing->timesheet_id)->update([
                            'leave_request_id' => $leave['leave_request_id'],
                            'total_hours' => $hours,
                            'remarks' => $label,
                            'status' => 'Approved',
                        ]);
                        $written++;
                    }

                    continue;
                }
                DB::table('timesheet')->insert([
                    'timesheet_id' => (string) Str::uuid(),
                    'user_id' => $leave['user_id'],
                    'employee_id' => $leave['employee_id'],
                    'schedule_id' => $shift['schedule_id'] ?? null,
                    'leave_request_id' => $leave['leave_request_id'],
                    'period_start' => $date,
                    'period_end' => $date,
                    'total_hours' => $hours,
                    'break_hours' => 0,
                    'overtime_hours' => 0,
                    'undertime_hours' => 0,
                    'late_minutes' => 0,
                    'calc_version' => TimeRules::VERSION,
                    'status' => 'Approved',
                    'remarks' => $label,
                ]);
                $written++;
            }
        }
        // Leave rows whose leave was cancelled, rejected or no longer counts that date.
        $removed = 0;
        $rows = DB::table('timesheet as t')->whereNotNull('t.leave_request_id')
            ->when(! empty($filter['user_id']), fn ($query) => $query->where('t.user_id', $filter['user_id']))
            ->get(['t.timesheet_id', 't.user_id', 't.period_start']);
        foreach ($rows as $row) {
            $date = substr((string) $row->period_start, 0, 10);
            if (! isset($wanted[$row->user_id.'|'.$date]) && ! $this->rules->locked($date)) {
                $removed += DB::table('timesheet')->where('timesheet_id', $row->timesheet_id)->delete();
            }
        }

        return ['leave' => $written, 'removed' => $removed];
    }

    /**
     * hr3_absences_cover_all(): every approved leave that has unexcused absences on its dates covers them
     * (sick leave filed on return). Only leave with a matching Recorded absence is read.
     */
    public function coverLeaveAbsences(): int
    {
        $changed = 0;
        $ids = DB::select("SELECT DISTINCT lr.leave_request_id FROM leave_requests lr
                             JOIN absences ab ON ab.employee_id = lr.employee_id AND ab.absence_date BETWEEN lr.start_date AND lr.end_date
                            WHERE lr.status = 'Approved' AND ab.status = 'Recorded' AND ab.payroll_period_id IS NULL
                              AND (ab.leave_request_id IS NULL OR (lr.half_day IS NULL AND ab.days > 0))");
        foreach ($ids as $row) {
            $changed += $this->coverLeave((int) $row->leave_request_id);
        }

        return $changed;
    }

    /** hr3_absences_cover(): a leave was approved, so absences already recorded on its dates become excused. */
    public function coverLeave(int $leaveRequestId): int
    {
        $leave = DB::table('leave_requests as lr')->join('leave_types as lt', 'lt.leave_type_id', '=', 'lr.leave_type_id')
            ->where('lr.leave_request_id', $leaveRequestId)->first(['lr.*', 'lt.leave_name']);
        if (! $leave || $leave->status !== 'Approved') {
            return 0;
        }
        $changed = 0;
        foreach (TimeRules::leaveDates((array) $leave) as $date) {
            if ($this->rules->locked($date)) {
                continue;
            }
            $absences = DB::table('absences')->where('employee_id', $leave->employee_id)->where('absence_date', $date)->where('status', 'Recorded');
            $changed += $leave->half_day
                ? $absences->where('days', '>', 0.5)->update([
                    'days' => 0.5,
                    'leave_request_id' => $leaveRequestId,
                    'reason' => 'Half-day leave ('.$leave->half_day.') only: the other half has no clock-in',
                ])
                : $absences->update([
                    'absence_type' => 'Approved Leave',
                    'status' => 'Excused',
                    'days' => 1,
                    'leave_request_id' => $leaveRequestId,
                    'reason' => 'Covered by approved '.$leave->leave_name,
                ]);
        }

        return $changed;
    }

    /**
     * hr3_absences_cover_ob(null): official business approved after the absence was recorded excuses it, or makes it
     * smaller. Each approved request with a Recorded absence on its date goes through the same cover rule the
     * Official business page uses (AbsenceService::coverApprovedOfficialBusiness()).
     */
    public function coverOfficialBusinessAbsences(): int
    {
        if (! Schema::hasTable('ob_requests')) {
            return 0; // official business not installed
        }
        $requests = DB::table('ob_requests as o')
            ->join('absences as ab', function ($join): void {
                $join->on('ab.employee_id', '=', 'o.employee_id')->on('ab.absence_date', '=', 'o.work_date');
            })
            ->where('o.status', 'Approved')->where('ab.status', 'Recorded')->where('ab.absence_type', 'Unexcused')
            ->whereNull('ab.reviewed_at')->whereNull('ab.payroll_period_id')->where('ab.days', '>', 0)
            ->groupBy('o.employee_id', 'o.work_date')
            ->selectRaw('MIN(o.request_id) AS request_id')
            ->pluck('request_id');
        $changed = 0;
        foreach ($requests as $requestId) {
            $changed += $this->absences->coverApprovedOfficialBusiness((string) $requestId);
        }

        return $changed;
    }
}
