<?php

namespace App\Hr3\Leave;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Files\UploadStore;
use App\Support\Notifications\Notifier;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Laravel implementation of the HR3 leave request workflow. */
final class LeaveRequestService
{
    public function __construct(
        private AuditTrail $audit,
        private Notifier $notifier,
        private Settings $settings,
    ) {}

    /** @return array<mixed>|null */
    public function find(int $id): ?array
    {
        $row = DB::table('leave_requests as lr')->join('leave_types as lt', 'lt.leave_type_id', '=', 'lr.leave_type_id')
            ->join('employees as e', 'e.employee_id', '=', 'lr.employee_id')->leftJoin('departments as d', 'd.department_id', '=', 'e.department_id')
            ->leftJoin('employees as a', 'a.employee_id', '=', 'lr.approved_by')->leftJoin('employees as c', 'c.employee_id', '=', 'lr.cancelled_by')
            ->where('lr.leave_request_id', $id)->select('lr.*', 'lt.leave_name', 'lt.balance_rule', 'e.department_id', 'e.user_id',
                DB::raw("CONCAT(e.first_name, ' ', e.last_name) AS employee_name"), 'd.name as department_name',
                DB::raw("CONCAT(a.first_name, ' ', a.last_name) AS approver_name"), DB::raw("CONCAT(c.first_name, ' ', c.last_name) AS canceller_name"))->first();

        return $row ? (array) $row : null;
    }

    /** @param array<mixed> $leave */
    public function visible(array $leave, string $employeeId, Access $access, User $user): bool
    {
        return (string) $leave['employee_id'] === $employeeId || $access->can($user, 'leave.approve', $leave) || $access->can($user, 'leave.view', $leave);
    }

    /** @return array<int, array<mixed>> */
    public function requests(string $tab, string $employeeId, User $user, Access $access): array
    {
        $query = DB::table('leave_requests as lr')->join('leave_types as lt', 'lt.leave_type_id', '=', 'lr.leave_type_id')
            ->join('employees as e', 'e.employee_id', '=', 'lr.employee_id')->leftJoin('departments as d', 'd.department_id', '=', 'e.department_id')
            ->leftJoin('employees as a', 'a.employee_id', '=', 'lr.approved_by')
            ->select('lr.*', 'lt.leave_name', 'e.department_id', DB::raw("CONCAT(e.first_name, ' ', e.last_name) AS employee_name"), 'd.name as department_name', DB::raw("CONCAT(a.first_name, ' ', a.last_name) AS approver_name"));
        if ($tab === 'mine') {
            $query->where('lr.employee_id', $employeeId);
        } else {
            [$where, $params] = $access->scopeWhere($user, 'leave.approve', 'e');
            $query->whereRaw($where, $params);
            if ($tab === 'approve') {
                $query->where('lr.status', 'Pending')->where('lr.employee_id', '<>', $employeeId);
            }
        }

        return $query->orderByDesc('lr.created_at')->limit(250)->get()->map(fn ($row) => (array) $row)->all();
    }

    /** @return array<int, array<mixed>> */
    public function balances(string $employeeId, int $year): array
    {
        return DB::table('employee_leave_balance as b')->join('leave_types as lt', 'lt.leave_type_id', '=', 'b.leave_type_id')
            ->where('b.employee_id', $employeeId)->where('b.year', $year)->orderBy('lt.leave_name')
            ->select('b.*', 'lt.leave_name')->get()->map(fn ($row) => (array) $row)->all();
    }

    /**
     * Every leave type this person may file, with what is left of each: yearly types show total, used, pending and remaining
     * days; "each time" types show their cap; per-event types show how many uses are left. A type that cannot be filed
     * now stays in the list with `available` false and a `note` that says why.
     *
     * @return list<array<string, mixed>>
     */
    public function typeOptions(string $employeeId, int $year): array
    {
        $gender = (string) DB::table('employees')->where('employee_id', $employeeId)->value('gender');
        $balances = DB::table('employee_leave_balance')->where('employee_id', $employeeId)->where('year', $year)->get()->keyBy('leave_type_id');
        $pending = DB::table('leave_requests')->where('employee_id', $employeeId)->where('status', 'Pending')->where('balance_year', $year)
            ->selectRaw('leave_type_id, SUM(total_days) as days')->groupBy('leave_type_id')->pluck('days', 'leave_type_id');
        $events = DB::table('leave_requests')->where('employee_id', $employeeId)->where('status', 'Approved')
            ->selectRaw('leave_type_id, COUNT(*) as n')->groupBy('leave_type_id')->pluck('n', 'leave_type_id');
        $options = [];
        foreach (DB::table('leave_types')->orderBy('leave_name')->get() as $type) {
            if ($type->gender !== 'Both' && strcasecmp((string) $type->gender, $gender) !== 0) {
                continue;
            }
            $id = (int) $type->leave_type_id;
            $row = ['leave_type_id' => $id, 'leave_name' => $type->leave_name, 'gender' => $type->gender, 'balance_rule' => $type->balance_rule,
                'total' => null, 'used' => null, 'pending' => null, 'remaining' => null, 'max_days' => $type->max_days_per_year !== null ? (float) $type->max_days_per_year : null,
                'max_events' => $type->max_events !== null ? (int) $type->max_events : null, 'used_events' => null, 'available' => true, 'note' => null];
            if ($type->balance_rule === 'yearly') {
                $balance = $balances->get($id);
                if (! $balance) {
                    $row['available'] = false;
                    $row['note'] = "No $year balance yet. HR gives it in Leave Balance.";
                } else {
                    $held = (float) ($pending[$id] ?? 0);
                    $row['total'] = (float) $balance->total_days;
                    $row['used'] = (float) $balance->used_days;
                    $row['pending'] = $held;
                    $row['remaining'] = max(0, $row['total'] - $row['used'] - $held);
                    if ($row['remaining'] <= 0) {
                        $row['available'] = false;
                        $row['note'] = $held > 0 ? 'No days left (some are held by pending requests).' : 'No days left this year.';
                    }
                }
            } elseif ($type->balance_rule === 'per_event' && $row['max_events'] !== null) {
                $row['used_events'] = (int) ($events[$id] ?? 0);
                if ($row['used_events'] >= $row['max_events']) {
                    $row['available'] = false;
                    $row['note'] = "Already used {$row['used_events']} of {$row['max_events']} times.";
                }
            }
            $options[] = $row;
        }

        return $options;
    }

    /** @return array<string, mixed> */
    public function summary(User $user, Access $access, string $employeeId): array
    {
        [$where, $params] = $access->scopeWhere($user, 'leave.approve', 'e');
        $base = DB::table('leave_requests as lr')->join('employees as e', 'e.employee_id', '=', 'lr.employee_id')->whereRaw($where, $params);
        $count = fn ($status = null) => (clone $base)->when($status, fn ($q) => $q->where('lr.status', $status))->count();

        return ['toApprove' => (clone $base)->where('lr.status', 'Pending')->where('lr.employee_id', '<>', $employeeId)->count(),
            'stats' => ['total' => $count(), 'pending' => $count('Pending'), 'approved' => $count('Approved'), 'rejected' => $count('Rejected'),
                'employees' => DB::table('employees as e')->whereRaw($where, $params)->whereIn('e.status', [1, 2])->count(),
                'upcoming' => (clone $base)->where('lr.status', 'Approved')->where('lr.start_date', '>=', now()->toDateString())->count()]];
    }

    /** @param array<mixed> $input */
    public function file(array $input, string $actorUserId, string $actorEmployeeId, bool $approveNow, ?string $attachment = null): int
    {
        $check = $this->validate($input, $attachment !== null);
        if ($check['errors']) {
            throw new RuleViolation(implode(' ', $check['errors']));
        }
        $employee = $check['employee'];
        $type = $check['type'];
        $half = in_array($input['half_day'] ?? '', ['AM', 'PM'], true) ? $input['half_day'] : null;
        $now = now();
        $id = DB::transaction(function () use ($check, $employee, $type, $input, $actorUserId, $actorEmployeeId, $approveNow, $attachment, $half, $now) {
            $status = 'Pending';
            if ($approveNow) {
                $status = 'Approved';
            }
            $id = DB::table('leave_requests')->insertGetId([
                'employee_id' => $employee->employee_id, 'leave_type_id' => $type->leave_type_id,
                'start_date' => $input['start_date'], 'end_date' => $half ? $input['start_date'] : $input['end_date'],
                'half_day' => $half, 'total_days' => $check['days'], 'balance_year' => $check['year'],
                'counted_dates' => json_encode($check['dates']), 'status' => $status,
                'reason' => trim((string) ($input['reason'] ?? '')), 'attachment' => $attachment,
                'filed_by' => $actorUserId, 'approved_by' => $approveNow ? ($actorEmployeeId ?: null) : null,
                'approved_date' => $approveNow ? $now : null, 'created_at' => $now,
            ]);
            if ($approveNow && $type->balance_rule === 'yearly') {
                $balance = DB::table('employee_leave_balance')->where('employee_id', $employee->employee_id)->where('leave_type_id', $type->leave_type_id)->where('year', $check['year'])->lockForUpdate()->first();
                if (! $balance || (float) $balance->total_days - (float) $balance->used_days < $check['days']) {
                    throw new RuleViolation(__('The leave balance changed. Please review the request again.'));
                }
                DB::table('employee_leave_balance')->where('employee_id', $employee->employee_id)->where('leave_type_id', $type->leave_type_id)->where('year', $check['year'])->increment('used_days', $check['days']);
            }

            return (int) $id;
        });
        $this->audit->log('leave.request.file', ['leave_request_id' => $id, 'employee_id' => $employee->employee_id, 'status' => $approveNow ? 'Approved' : 'Pending']);
        if (! $approveNow) {
            $this->notifier->permission('leave.approve', (string) $employee->department_id, 'leave_requests', (string) $id, 'Leave request needs review', $employee->first_name.' '.$employee->last_name.' filed a leave request.', ['action' => true]);
        } else {
            $this->syncApproved($id);
            if ($employee->user_id) {
                $this->notifier->user('employee', $employee->user_id, $employee->department_id, 'leave_requests', (string) $id, 'Leave approved', 'Your leave request was filed and approved.');
            }
        }

        return $id;
    }

    public function decide(int $id, bool $approve, string $note, string $actorEmployeeId, User $user, Access $access): void
    {
        DB::transaction(function () use ($id, $approve, $note, $actorEmployeeId, $user, $access) {
            DB::table('leave_requests')->where('leave_request_id', $id)->lockForUpdate()->first();
            $leave = $this->find($id);
            if (! $leave || $leave['status'] !== 'Pending' || $leave['employee_id'] === $actorEmployeeId || ! $access->can($user, 'leave.approve', $leave)) {
                throw new RuleViolation(__('This request is no longer available to approve.'));
            }
            if ($approve) {
                $check = $this->validate(['employee_id' => $leave['employee_id'], 'leave_type_id' => $leave['leave_type_id'], 'start_date' => $leave['start_date'], 'end_date' => $leave['end_date'], 'half_day' => $leave['half_day'], 'exclude_id' => $id, 'at_approval' => true, 'has_attachment' => (bool) $leave['attachment']]);
                if ($check['errors']) {
                    throw new RuleViolation(implode(' ', $check['errors']));
                }
                $type = DB::table('leave_types')->where('leave_type_id', $leave['leave_type_id'])->first();
                if ($type->balance_rule === 'yearly') {
                    $balance = DB::table('employee_leave_balance')->where('employee_id', $leave['employee_id'])->where('leave_type_id', $leave['leave_type_id'])->where('year', $check['year'])->lockForUpdate()->first();
                    if (! $balance || (float) $balance->total_days - (float) $balance->used_days < $check['days']) {
                        throw new RuleViolation(__('There are not enough leave days left to approve this request.'));
                    }
                    DB::table('employee_leave_balance')->where('employee_id', $leave['employee_id'])->where('leave_type_id', $leave['leave_type_id'])->where('year', $check['year'])->increment('used_days', $check['days']);
                }
            }
            $note = trim($note);
            DB::table('leave_requests')->where('leave_request_id', $id)->update(['status' => $approve ? 'Approved' : 'Rejected', 'approved_by' => $approve ? ($actorEmployeeId ?: null) : null, 'approved_date' => now(), 'review_note' => mb_substr($note ?: ($approve ? '' : 'Not approved'), 0, 500)]);
            $this->audit->log($approve ? 'leave.request.approve' : 'leave.request.reject', ['leave_request_id' => $id]);
        });
        $leave = $this->find($id);
        if ($leave && $approve) {
            $this->syncApproved($id);
        }
        if ($leave && $leave['user_id']) {
            $this->notifier->user('employee', $leave['user_id'], $leave['department_id'], 'leave_requests', (string) $id, $approve ? 'Leave approved' : 'Leave request not approved', $approve ? 'Your leave request was approved.' : 'Your leave request was not approved.');
        }
    }

    public function cancel(int $id, string $reason, string $employeeId, User $user, Access $access): void
    {
        $leave = DB::transaction(function () use ($id, $reason, $employeeId, $user, $access): array {
            DB::table('leave_requests')->where('leave_request_id', $id)->lockForUpdate()->first();
            $leave = $this->find($id);
            if (! $leave || ! $this->visible($leave, $employeeId, $access, $user) || ! in_array($leave['status'], ['Pending', 'Approved'], true)) {
                throw new RuleViolation(__('This leave request cannot be cancelled.'));
            }
            $mine = $leave['employee_id'] === $employeeId;
            if ($mine && $leave['status'] === 'Approved' && $leave['start_date'] <= now()->toDateString()) {
                throw new RuleViolation(__('Approved leave can only be cancelled before it starts.'));
            }
            if (! $mine && ! $access->can($user, 'leave.approve', $leave)) {
                throw new RuleViolation(__('You cannot cancel this request.'));
            }
            if ($leave['status'] === 'Approved') {
                if (trim($reason) === '') {
                    throw new RuleViolation(__('Add a reason to cancel approved leave.'));
                }
                if ($this->firstLocked($leave['start_date'], $leave['end_date'])) {
                    throw new RuleViolation(__('Payroll for this period is already approved or closed. This leave can no longer be cancelled.'));
                }
                if ($leave['balance_rule'] === 'yearly') {
                    DB::table('employee_leave_balance')->where('employee_id', $leave['employee_id'])->where('leave_type_id', $leave['leave_type_id'])->where('year', $leave['balance_year'])->decrement('used_days', $leave['total_days']);
                }
            }
            DB::table('leave_requests')->where('leave_request_id', $id)->update(['status' => 'Cancelled', 'cancelled_by' => $employeeId ?: null, 'cancelled_at' => now(), 'cancel_reason' => mb_substr(trim($reason) ?: ($mine ? 'Cancelled by employee' : 'Cancelled by approver'), 0, 500)]);
            $this->audit->log('leave.request.cancel', ['leave_request_id' => $id]);

            return $leave + ['mine' => $mine];
        });
        if ($leave['status'] === 'Approved') {
            $this->removeLeaveTimesheets($id);
        }
        if ($leave['mine']) {
            $this->notifyCancelled($id, $leave);
        }
    }

    /**
     * The employee cancelled their own leave: tell the people who were asked to approve it,
     * and the approver too when it was already approved.
     *
     * @param  array<string, mixed>  $leave
     */
    private function notifyCancelled(int $id, array $leave): void
    {
        $name = trim((string) ($leave['employee_name'] ?? ''));
        $approver = $leave['status'] === 'Approved' && $leave['approved_by']
            ? DB::table('employees')->where('employee_id', $leave['approved_by'])->value('user_id')
            : null;
        $start = CarbonImmutable::parse((string) $leave['start_date']);
        $end = CarbonImmutable::parse((string) $leave['end_date']);
        $dates = $start->equalTo($end) ? $start->format('M j, Y') : $start->format('M j').' to '.$end->format('M j, Y');
        $this->notifier->cancelled(
            'leave.approve',
            (string) $leave['department_id'],
            'leave_requests',
            (string) $id,
            'Leave request cancelled',
            ($name !== '' ? $name : 'An employee').' cancelled their '.($leave['status'] === 'Approved' ? 'approved ' : '').'leave request ('.$leave['leave_name'].', '.$dates.').',
            $approver !== null ? (string) $approver : null,
        );
    }

    /** @param array<mixed> $leave */
    public function attachmentPath(array $leave, UploadStore $uploads): string
    {
        $stored = (string) ($leave['attachment'] ?? '');
        if (str_starts_with($stored, 'private:')) {
            $stored = substr($stored, 8);
        }

        return $uploads->resolve($stored);
    }

    /** @param array<mixed> $leave */
    public static function daysText(array $leave): string
    {
        return rtrim(rtrim(number_format((float) $leave['total_days'], 2, '.', ''), '0'), '.').(! empty($leave['half_day']) ? ' ('.$leave['half_day'].')' : '');
    }

    /**
     * @param array<mixed> $in
     * @return array<string, mixed>
     */
    private function validate(array $in, bool $hasAttachment = false): array
    {
        $employee = DB::table('employees')->where('employee_id', (string) ($in['employee_id'] ?? ''))->first();
        $type = DB::table('leave_types')->where('leave_type_id', (int) ($in['leave_type_id'] ?? 0))->first();
        $errors = [];
        $warnings = [];
        if (! $employee) {
            $errors[] = 'Choose an employee.';
        }
        if (! $type) {
            $errors[] = 'Choose a leave type.';
        }
        $start = (string) ($in['start_date'] ?? '');
        $end = in_array($in['half_day'] ?? '', ['AM', 'PM'], true) ? $start : (string) ($in['end_date'] ?? '');
        $valid = static fn (string $date): bool => preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $part) === 1 && checkdate((int) $part[2], (int) $part[3], (int) $part[1]);
        if (! $valid($start) || ! $valid($end)) {
            $errors[] = 'Enter valid start and end dates.';
        } elseif ($end < $start) {
            $errors[] = 'The end date cannot be before the start date.';
        }
        if ($errors) {
            return compact('employee', 'type', 'errors') + ['warnings' => [], 'days' => 0, 'dates' => [], 'year' => null];
        }
        $back = max(0, (int) $this->settings->get('leave_backdate_days', 30));
        if (empty($in['at_approval']) && $start < now()->subDays($back)->toDateString()) {
            $errors[] = "Leave can be filed at most $back days after it started. Ask HR.";
        }
        if ($end > now()->addYear()->toDateString()) {
            $errors[] = 'Leave cannot end more than a year from today.';
        }
        if ($type->balance_rule === 'yearly' && substr($start, 0, 4) !== substr($end, 0, 4)) {
            $errors[] = 'This leave crosses into a new year: file each year separately.';
        }
        if ($type->gender !== 'Both' && strcasecmp((string) $type->gender, (string) $employee->gender) !== 0) {
            $errors[] = $type->leave_name.' is only for '.strtolower($type->gender).' employees.';
        }
        if ((int) $type->min_service_months > 0 && (! $employee->hire_date || date('Y-m-d', (int) strtotime($employee->hire_date.' +'.$type->min_service_months.' months')) > $start)) {
            $errors[] = $type->leave_name.' needs at least '.$type->min_service_months.' months of service.';
        }
        $dates = [];
        for ($day = (int) strtotime($start); $day <= (int) strtotime($end); $day = (int) strtotime('+1 day', $day)) {
            $dates[] = date('Y-m-d', $day);
        }
        if ($type->count_rule === 'work_days') {
            $rest = (int) $this->settings->get('default_rest_day', 7);
            $holidayRows = DB::table('holidays')->where('status', 'Active')->where(function ($query) use ($start, $end) {
                $query->whereBetween('holiday_date', [$start, $end])->orWhere('is_recurring_yearly', 1);
            })->get(['holiday_date', 'is_recurring_yearly']);
            $holidays = [];
            foreach ($holidayRows as $holiday) {
                $holidayDate = (string) $holiday->holiday_date;
                foreach ($dates as $date) {
                    if ($date === $holidayDate || ((int) $holiday->is_recurring_yearly === 1 && substr($date, 5) === substr($holidayDate, 5))) {
                        $holidays[$date] = true;
                    }
                }
            }
            $scheduleRows = DB::table('employee_schedules')->where('employee_id', $employee->employee_id)->whereBetween('work_date', [$start, $end])->get(['work_date', 'shift_id', 'status']);
            $scheduled = [];
            foreach ($scheduleRows as $row) {
                $scheduled[$row->work_date] = $row->status === 'rest_day' ? 'rest' : ($row->status === 'scheduled' && $row->shift_id !== null ? 'work' : 'none');
            }
            $dates = array_values(array_filter($dates, fn ($date) => ($scheduled[$date] ?? 'none') === 'work' || (($scheduled[$date] ?? 'none') === 'none' && ! isset($holidays[$date]) && (int) date('N', (int) strtotime($date)) !== $rest)));
        }
        $half = in_array($in['half_day'] ?? '', ['AM', 'PM'], true);
        if ($half) {
            $dates = array_slice($dates, 0, 1);
        }
        $days = $half ? (count($dates) ? .5 : 0) : count($dates);
        $year = (int) substr($start, 0, 4);
        if ($days <= 0) {
            $errors[] = 'There are no work days in these dates (rest days and holidays do not count).';
        }
        if ($this->firstLocked($start, $end)) {
            $errors[] = 'The payroll for these dates is already approved or closed.';
        }
        $exclude = (int) ($in['exclude_id'] ?? 0);
        $overlap = DB::table('leave_requests')->where('employee_id', $employee->employee_id)->whereIn('status', ['Pending', 'Approved'])->where('start_date', '<=', $end)->where('end_date', '>=', $start)->where('leave_request_id', '<>', $exclude)->get();
        foreach ($overlap as $other) {
            if (! ($half && $other->half_day && $other->half_day !== $in['half_day'] && $other->start_date === $start)) {
                $errors[] = 'This overlaps '.strtolower($other->status).' leave on '.$other->start_date.'.';
                break;
            }
        }
        if (empty($type->ignores_blackout) && $dates) {
            try {
                $blackout = DB::table('leave_blackouts')->where('start_date', '<=', max($dates))->where('end_date', '>=', min($dates))
                    ->where(fn ($q) => $q->whereNull('department_id')->orWhere('department_id', '')->orWhere('department_id', $employee->department_id))->orderBy('start_date')->first();
                if ($blackout) {
                    $message = $blackout->name.' is a blackout period: '.$type->leave_name.' cannot be taken then.';
                    if (empty($in['at_approval'])) {
                        $errors[] = $message;
                    } else {
                        $warnings[] = $message;
                    }
                }
            } catch (\Throwable) { /* Optional blackout table in older installations. */
            }
        }
        if ($type->balance_rule === 'yearly') {
            $balance = DB::table('employee_leave_balance')->where('employee_id', $employee->employee_id)->where('leave_type_id', $type->leave_type_id)->where('year', $year)->first();
            if (! $balance) {
                $errors[] = "There is no $year {$type->leave_name} balance yet. HR gives it in Leave Balance.";
            } else {
                $pending = (float) DB::table('leave_requests')->where('employee_id', $employee->employee_id)->where('leave_type_id', $type->leave_type_id)->where('status', 'Pending')->where('balance_year', $year)->where('leave_request_id', '<>', $exclude)->sum('total_days');
                $remaining = (float) $balance->total_days - (float) $balance->used_days;
                $available = $remaining - (empty($in['at_approval']) ? $pending : 0);
                if ($days > $available) {
                    $errors[] = number_format($days, 2).' day(s) requested, but only '.max(0, $available).' day(s) are available.';
                }
            }
        } elseif ((float) $type->max_days_per_year > 0 && $days > (float) $type->max_days_per_year) {
            $errors[] = $type->leave_name.' is up to '.$type->max_days_per_year.' day(s) each time.';
        }
        if ($type->balance_rule === 'per_event' && $type->max_events !== null) {
            $usedEvents = DB::table('leave_requests')->where('employee_id', $employee->employee_id)->where('leave_type_id', $type->leave_type_id)->where('status', 'Approved')->where('leave_request_id', '<>', $exclude)->count();
            if ($usedEvents >= (int) $type->max_events) {
                $errors[] = $type->leave_name.' can be used '.$type->max_events.' times; it was already used '.$usedEvents.' times.';
            }
        }
        if ($type->attachment_after_days !== null && $days > (float) $type->attachment_after_days && ! $hasAttachment && empty($in['has_attachment'])) {
            $errors[] = $type->leave_name.' needs an attachment.';
        }

        return compact('employee', 'type', 'errors', 'days', 'dates', 'year', 'warnings');
    }

    private function firstLocked(string $start, string $end): bool
    {
        try {
            if (DB::table('payroll_periods')->where('run_type', 'Regular')->whereIn('status', ['Approved', 'Released'])->where('start_date', '<=', $end)->where('end_date', '>=', $start)->exists()) {
                return true;
            }
        } catch (\Throwable) { /* payroll periods may not be installed */
        }
        try {
            return DB::table('timesheet_cutoffs')->where('status', 'Closed')->where('period_start', '<=', $end)->where('period_end', '>=', $start)->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    /** Reflect approvals in attendance records and in the HR3 timesheet, while leaving payroll-locked dates alone. */
    private function syncApproved(int $id): void
    {
        $leave = DB::table('leave_requests as lr')->join('leave_types as lt', 'lt.leave_type_id', '=', 'lr.leave_type_id')
            ->join('employees as e', 'e.employee_id', '=', 'lr.employee_id')->where('lr.leave_request_id', $id)
            ->select('lr.*', 'lt.leave_name', 'lt.is_paid', 'lt.balance_rule', 'e.user_id')->first();
        if (! $leave || $leave->status !== 'Approved') {
            return;
        }
        $dates = json_decode((string) $leave->counted_dates, true);
        if (! is_array($dates)) {
            $dates = $this->dates($leave->start_date, $leave->end_date);
        }
        $schedules = DB::table('employee_schedules as es')->leftJoin('shifts as s', 's.shift_id', '=', 'es.shift_id')
            ->where('es.employee_id', $leave->employee_id)->whereBetween('es.work_date', [$leave->start_date, $leave->end_date])
            ->get(['es.schedule_id', 'es.work_date', 'es.status', 'es.shift_id', 's.start_time', 's.end_time', 's.break_minutes', 's.is_overnight'])->keyBy('work_date');
        foreach ($dates as $date) {
            if (! is_string($date) || $this->firstLocked($date, $date)) {
                continue;
            }
            DB::table('absences')->where('employee_id', $leave->employee_id)->where('absence_date', $date)->where('status', 'Recorded')->whereNull('payroll_period_id')->when($leave->half_day, fn ($q) => $q->where('days', '>', .5)->update(['days' => .5, 'leave_request_id' => $id, 'reason' => 'Half-day leave: the other half has no clock-in']), function ($q) use ($id, $leave) {
                $q->update(['absence_type' => 'Approved Leave', 'status' => 'Excused', 'days' => 1, 'leave_request_id' => $id, 'reason' => 'Covered by approved '.$leave->leave_name]);
            });
            if (! $leave->user_id) {
                continue;
            }
            $existing = DB::table('timesheet')->where('user_id', $leave->user_id)->where('period_start', $date)->first(['timesheet_id', 'leave_request_id', 'status', 'remarks']);
            $label = $leave->leave_name.($leave->half_day ? ' ('.$leave->half_day.' half day)' : '').((int) $leave->is_paid ? ' (Paid)' : ' (Unpaid)');
            if ($existing && $existing->leave_request_id === null) {
                if ($leave->half_day && $existing->status === 'Pending' && ! str_contains((string) $existing->remarks, $label)) {
                    DB::table('timesheet')->where('timesheet_id', $existing->timesheet_id)->update(['remarks' => trim(($existing->remarks ? $existing->remarks.' · ' : '').$label)]);
                }

                continue;
            }
            $schedule = $schedules[$date] ?? null;
            $hours = (float) $this->settings->get('hours_per_day', 8);
            if ($schedule && $schedule->shift_id && $schedule->start_time && $schedule->end_time) {
                $startAt = strtotime($schedule->start_time);
                $endAt = strtotime($schedule->end_time);
                if ($endAt <= $startAt) {
                    $endAt += 86400;
                }
                $hours = max(0, ($endAt - $startAt) / 3600 - (int) $schedule->break_minutes / 60);
            }
            $total = (int) $leave->is_paid ? ($leave->half_day ? $hours / 2 : $hours) : 0;
            $values = ['employee_id' => $leave->employee_id, 'schedule_id' => $schedule?->schedule_id, 'leave_request_id' => $id,
                'period_start' => $date, 'period_end' => $date, 'total_hours' => $total, 'break_hours' => 0, 'overtime_hours' => 0,
                'undertime_hours' => 0, 'late_minutes' => 0, 'calc_version' => 1, 'status' => 'Approved', 'remarks' => $label];
            if ($existing) {
                DB::table('timesheet')->where('timesheet_id', $existing->timesheet_id)->update($values);
            } else {
                DB::table('timesheet')->insert(['timesheet_id' => (string) Str::uuid(), 'user_id' => $leave->user_id, ...$values]);
            }
        }
    }

    private function removeLeaveTimesheets(int $id): void
    {
        $rows = DB::table('timesheet')->where('leave_request_id', $id)->get(['timesheet_id', 'period_start']);
        foreach ($rows as $row) {
            if (! $this->firstLocked($row->period_start, $row->period_start)) {
                DB::table('timesheet')->where('timesheet_id', $row->timesheet_id)->delete();
            }
        }
        DB::table('absences')->where('leave_request_id', $id)->whereNull('payroll_period_id')->update(['absence_type' => 'Unexcused', 'status' => 'Recorded', 'days' => 1, 'leave_request_id' => null, 'reason' => 'No clock-in record found (the covering leave was cancelled)']);
    }

    /** @return list<string> */
    private function dates(string $start, string $end): array
    {
        $dates = [];
        for ($day = (int) strtotime($start); $day <= (int) strtotime($end); $day = (int) strtotime('+1 day', $day)) {
            $dates[] = date('Y-m-d', $day);
        }

        return $dates;
    }
}
