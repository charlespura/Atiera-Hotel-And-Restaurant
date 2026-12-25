<?php

namespace App\Hr3\Timesheet;

use App\Hr3\TimeAttendance\AbsenceService;
use App\Hr3\TimeAttendance\ExceptionService;
use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Notifications\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * HR3 cut-off and hand-off to payroll (legacy app/Hr3/Timesheet/cutoff.php and CutoffService.php). The 15-day
 * periods are 1–15 and 16 to the end of the month, the same as payroll.
 *
 *   Checklist   what must be decided before payroll can trust the period: open attendance exceptions (not "info"),
 *               pending attendance corrections, leave, overtime, official business and shift requests, and
 *               timesheets not yet approved. Staff with no schedule at all are listed as a warning.
 *   Close       HR (timesheet.approve for everyone) closes the period once it has ended. Open items need an
 *               override reason. A closed period is final for HR3 (TimeRules::locked()) and payroll is told.
 *   Reopen      HR can reopen it with a reason until the payroll for those dates is approved.
 */
final class CutoffService
{
    public function __construct(
        private Access $access,
        private AuditTrail $audit,
        private Notifier $notifier,
        private TimeRules $rules,
        private TimesheetSync $sync,
        private AbsenceService $absences,
        private ExceptionService $exceptions,
    ) {}

    /**
     * hr3_cutoff_periods(): the period of $date and the $count - 1 periods before it, newest first.
     *
     * @return list<array{0: string, 1: string}>
     */
    public function periods(int $count = 6, ?string $date = null): array
    {
        $periods = [];
        $date ??= now()->toDateString();
        for ($i = 0; $i < $count; $i++) {
            $period = TimeRules::halfMonth($date);
            $periods[] = $period;
            $date = CarbonImmutable::parse($period[0])->subDay()->toDateString();
        }

        return $periods;
    }

    /**
     * hr3_cutoff_get(): the cut-off row of a period, with who closed and reopened it.
     *
     * @return array<string, mixed>|null
     */
    public function get(string $start, string $end): ?array
    {
        $row = DB::table('timesheet_cutoffs as c')
            ->leftJoin('users as u', 'u.user_id', '=', 'c.closed_by')
            ->leftJoin('users as r', 'r.user_id', '=', 'c.reopened_by')
            ->where('c.period_start', $start)->where('c.period_end', $end)
            ->first(['c.*', 'u.username as closed_by_name', 'r.username as reopened_by_name']);

        return $row ? (array) $row : null;
    }

    /**
     * hr3_cutoff_checklist(): the checklist of a period, for one department or everyone ($departmentId null).
     *
     * @return array<string, array{label: string, count: int, blocking: bool, link: string, hint: string}>
     */
    public function checklist(string $start, string $end, ?string $departmentId = null): array
    {
        $dept = $departmentId !== null ? ' AND e.department_id = ?' : '';
        $count = static function (string $sql, array $params) use ($dept, $departmentId): int {
            try {
                return (int) DB::scalar($sql.$dept, $departmentId !== null ? [...$params, $departmentId] : $params);
            } catch (Throwable) {
                return 0; // module not installed on this database
            }
        };
        $items = [
            'exceptions' => ['Attendance exceptions to decide', $count("SELECT COUNT(*) FROM attendance_exceptions x JOIN employees e ON e.employee_id = x.employee_id
                              WHERE x.work_date BETWEEN ? AND ? AND x.status IN ('Open', 'Explained') AND x.severity <> 'info'", [$start, $end]), true,
                '/hr3/time-attendance/exceptions.php', 'Missing clock-outs, absences, overtime not approved…'],
            'corrections' => ['Attendance corrections waiting', $count("SELECT COUNT(*) FROM attendance_corrections c JOIN employees e ON e.employee_id = c.employee_id
                              WHERE c.work_date BETWEEN ? AND ? AND c.status = 'Pending'", [$start, $end]), true, '/hr3/time-attendance/corrections.php', ''],
            'leave' => ['Leave requests waiting', $count("SELECT COUNT(*) FROM leave_requests l JOIN employees e ON e.employee_id = l.employee_id
                              WHERE l.status = 'Pending' AND l.start_date <= ? AND l.end_date >= ?", [$end, $start]), true, '/hr3/leave/assign-leave.php', ''],
            'overtime' => ['Overtime requests waiting', $count("SELECT COUNT(*) FROM overtime_requests o JOIN employees e ON e.employee_id = o.employee_id
                              WHERE o.status = 'Pending' AND o.work_date BETWEEN ? AND ?", [$start, $end]), true, '/hr3/overtime/requests.php', ''],
            'ob' => ['Official business waiting', $count("SELECT COUNT(*) FROM ob_requests o JOIN employees e ON e.employee_id = o.employee_id
                              WHERE o.status = 'Pending' AND o.work_date BETWEEN ? AND ?", [$start, $end]), true, '/hr3/overtime/official-business.php', ''],
            'shift_requests' => ['Shift requests waiting', $count("SELECT COUNT(*) FROM employee_shift_requests r JOIN employees e ON e.employee_id = r.employee_id
                              JOIN request_statuses s ON s.status_id = r.status_id WHERE s.status_name = 'pending' AND r.request_date BETWEEN ? AND ?", [$start, $end]), true,
                '/hr3/shift/req-shift.php', ''],
            'timesheets' => ['Timesheets not approved', $count("SELECT COUNT(*) FROM timesheet t JOIN employees e ON e.user_id = t.user_id
                              WHERE t.status = 'Pending' AND t.period_start BETWEEN ? AND ?", [$start, $end]), true, '/hr3/timesheet/timesheet15day.php',
                'Pending timesheets are not paid.'],
            'no_schedule' => ['Active staff with no schedule in the period', $count(
                'SELECT COUNT(*) FROM employees e WHERE e.status IN (1, 2)
                              AND (e.hire_date IS NULL OR e.hire_date <= ?) AND NOT EXISTS (SELECT 1 FROM employee_schedules es WHERE es.employee_id = e.employee_id AND es.work_date BETWEEN ? AND ?)',
                [$end, $start, $end],
            ), false, '/hr3/shift/no-shift.php', 'Payroll pays them the monthly salary and asks the approver to confirm.'],
            'info' => ['Small items (left a few minutes early)', $count("SELECT COUNT(*) FROM attendance_exceptions x JOIN employees e ON e.employee_id = x.employee_id
                              WHERE x.work_date BETWEEN ? AND ? AND x.status IN ('Open', 'Explained') AND x.severity = 'info'", [$start, $end]), false,
                '/hr3/time-attendance/exceptions.php', 'For information: they do not stop the cut-off.'],
        ];
        $out = [];
        foreach ($items as $key => [$label, $n, $blocking, $link, $hint]) {
            $out[$key] = ['label' => $label, 'count' => $n, 'blocking' => $blocking, 'link' => $link, 'hint' => $hint];
        }

        return $out;
    }

    /**
     * hr3_cutoff_blocking(): the items that stop the cut-off.
     *
     * @param  array<string, array{count: int, blocking: bool}>  $checklist
     */
    public static function blocking(array $checklist): int
    {
        return array_sum(array_map(static fn (array $item): int => $item['blocking'] ? $item['count'] : 0, $checklist));
    }

    /** hr3_cutoff_refresh(): bring the period up to date: absences, timesheets and attendance exceptions. */
    public function refresh(string $start, string $end): void
    {
        $to = min($end, now()->toDateString());
        if ($to < $start) {
            return;
        }
        $this->absences->detect(null, $start, $to);
        $this->sync->sync(['from' => $start, 'to' => $to]);
        $this->exceptions->recheckScheduled($start, $to);
    }

    /**
     * hr3_cutoff_close(): close a period (HR). $override: the reason when items are still open.
     *
     * @return array{ok: bool, message: string}
     */
    public function close(User $user, string $start, string $end, string $override = ''): array
    {
        if ($this->access->scope($user, 'timesheet.approve') !== 'all') {
            return ['ok' => false, 'message' => __('Only HR closes the cut-off.')];
        }
        if (TimeRules::halfMonth($start) !== [$start, $end]) {
            return ['ok' => false, 'message' => __('Choose a cut-off period.')];
        }
        if ($end >= now()->toDateString()) {
            return ['ok' => false, 'message' => 'The period is not over yet. It can be closed from '.self::date(self::dayAfter($end)).'.'];
        }
        $existing = $this->get($start, $end);
        if ($existing && $existing['status'] === 'Closed') {
            return ['ok' => false, 'message' => __('This cut-off is already closed.')];
        }
        $this->refresh($start, $end);
        $checklist = $this->checklist($start, $end);
        $blocking = self::blocking($checklist);
        $override = mb_substr(trim($override), 0, 500);
        if ($blocking > 0 && $override === '') {
            return ['ok' => false, 'message' => "$blocking item(s) are still open. Decide them, or give the reason to close anyway."];
        }
        $snapshot = (string) json_encode(array_map(static fn (array $item): int => $item['count'], $checklist));
        $values = [
            'status' => 'Closed',
            'closed_by' => (string) $user->user_id,
            'closed_at' => now()->format('Y-m-d H:i:s'),
            'override_reason' => $override !== '' ? $override : null,
            'checklist' => $snapshot,
        ];
        if ($existing) {
            DB::table('timesheet_cutoffs')->where('cutoff_id', $existing['cutoff_id'])->update($values);
            $id = (string) $existing['cutoff_id'];
        } else {
            $id = (string) Str::uuid();
            DB::table('timesheet_cutoffs')->insert(['cutoff_id' => $id, 'period_start' => $start, 'period_end' => $end] + $values);
        }
        $this->rules->forgetLocks();
        $label = self::label($start, $end);
        $this->audit->log(
            'timesheet.cutoff.close',
            ['period_start' => $start, 'period_end' => $end, 'open_items' => $blocking, 'override' => $override],
            ['description' => "Closed the HR3 cut-off $label".($override !== '' ? " with $blocking open item(s)" : '')],
        );
        $this->notifier->permission(
            'payroll.run',
            null,
            'timesheet_cutoffs',
            $id,
            "HR3 cut-off $label closed",
            "HR closed the attendance cut-off for $label. Payroll can be computed from the approved timesheets."
                .($blocking > 0 ? " Closed with $blocking open item(s): ".$override : ''),
            ['action' => false],
        );

        return ['ok' => true, 'message' => "Cut-off $label closed. Its HR3 records are now final and payroll was told."];
    }

    /**
     * hr3_cutoff_reopen(): reopen a closed period (HR), until its payroll is approved.
     *
     * @return array{ok: bool, message: string}
     */
    public function reopen(User $user, string $start, string $end, string $reason): array
    {
        $existing = $this->get($start, $end);
        $reason = mb_substr(trim($reason), 0, 500);
        if ($this->access->scope($user, 'timesheet.approve') !== 'all') {
            return ['ok' => false, 'message' => __('Only HR reopens the cut-off.')];
        }
        if (! $existing || $existing['status'] !== 'Closed') {
            return ['ok' => false, 'message' => __('This cut-off is not closed.')];
        }
        if ($reason === '') {
            return ['ok' => false, 'message' => __('Give the reason for reopening.')];
        }
        if ($this->payrollApproved($start, $end)) {
            return ['ok' => false, 'message' => __('The payroll for these dates is already approved. Correct it with an adjustment in the next payroll.')];
        }
        DB::table('timesheet_cutoffs')->where('cutoff_id', $existing['cutoff_id'])->update([
            'status' => 'Reopened',
            'reopened_by' => (string) $user->user_id,
            'reopened_at' => now()->format('Y-m-d H:i:s'),
            'reopen_reason' => $reason,
        ]);
        $this->rules->forgetLocks();
        $label = self::label($start, $end);
        $this->audit->log('timesheet.cutoff.reopen', ['period_start' => $start, 'period_end' => $end, 'reason' => $reason], ['description' => "Reopened the HR3 cut-off $label"]);
        $this->notifier->permission(
            'payroll.run',
            null,
            'timesheet_cutoffs',
            (string) $existing['cutoff_id'],
            "HR3 cut-off $label reopened",
            "HR reopened the attendance cut-off for $label: $reason. Wait until it is closed again before computing payroll.",
            ['action' => false],
        );

        return ['ok' => true, 'message' => "Cut-off $label reopened. HR3 records of those dates can change again."];
    }

    /**
     * hr3_cutoff_payroll_status(): one line for payroll about the cut-offs covering a payroll period.
     *
     * @return array{0: string, 1: string}
     */
    public function payrollStatus(string $start, string $end): array
    {
        if ($end < $start) {
            return ['warning', 'The payroll date range is invalid.'];
        }
        $closed = [];
        $open = [];
        $cursor = $start;
        while ($cursor <= $end) {
            [$s, $e] = TimeRules::halfMonth($cursor);
            $row = $this->get($s, $e);
            if ($row && $row['status'] === 'Closed') {
                $closed[] = self::label($s, $e).' (closed '.self::date((string) $row['closed_at'], 'M j').($row['override_reason'] ? ', with open items' : '').')';
            } else {
                $open[] = self::label($s, $e);
            }
            $cursor = self::dayAfter($e);
        }
        if (! $open) {
            return ['success', 'HR3 cut-off closed for '.implode(' and ', $closed).': attendance, leave and overtime are final.'];
        }

        return ['warning', 'HR3 has not closed the cut-off for '.implode(' and ', $open).' yet: attendance, leave and overtime may still change. Compute again after HR closes it.'];
    }

    /** @return array<int, array{department_id: string, name: string}> */
    public function departments(): array
    {
        return DB::table('departments')->orderBy('name')->get(['department_id', 'name'])
            ->map(static fn (object $row): array => ['department_id' => (string) $row->department_id, 'name' => (string) $row->name])->all();
    }

    /**
     * The regular payroll period that overlaps the cut-off, if any.
     *
     * @return array{name: string, status: string}|null
     */
    public function payrollFor(string $start, string $end): ?array
    {
        $row = DB::table('payroll_periods')->where('run_type', 'Regular')
            ->where('start_date', '<=', $end)->where('end_date', '>=', $start)
            ->orderBy('start_date')->first(['name', 'status']);

        return $row ? ['name' => (string) $row->name, 'status' => (string) $row->status] : null;
    }

    /** An approved or released regular payroll covers part of the period. */
    public function payrollApproved(string $start, string $end): bool
    {
        return DB::table('payroll_periods')->where('run_type', 'Regular')->whereIn('status', ['Approved', 'Released'])
            ->where('start_date', '<=', $end)->where('end_date', '>=', $start)->exists();
    }

    /** hr3_period_label(): "Dec 1–15", "Dec 16–31", or "Dec 16–Jan 15" across months. */
    public static function label(string $start, string $end): string
    {
        return CarbonImmutable::parse($start)->format('M j').'–'.(
            substr($start, 0, 7) === substr($end, 0, 7)
                ? CarbonImmutable::parse($end)->format('j')
                : CarbonImmutable::parse($end)->format('M j')
        );
    }

    /** hr_date(): "Dec 16, 2026", or "—" for no date. */
    public static function date(?string $value, string $format = 'M j, Y'): string
    {
        if (! $value || str_starts_with($value, '0000')) {
            return '—';
        }
        $time = strtotime($value);

        return $time ? date($format, $time) : '—';
    }

    public static function dayAfter(string $date): string
    {
        return CarbonImmutable::parse($date)->addDay()->toDateString();
    }
}
