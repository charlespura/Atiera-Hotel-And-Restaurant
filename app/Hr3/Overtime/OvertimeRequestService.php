<?php

namespace App\Hr3\Overtime;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Notifications\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class OvertimeRequestService
{
    public const MAX_HOURS = 12;

    public function __construct(
        private Access $access,
        private AuditTrail $audit,
        private Notifier $notifier,
        private TimeRequestSupport $time,
    ) {}

    public function file(User $actor, string $date, string $from, string $to, string $reason): string
    {
        $me = $this->access->for($actor);
        $employeeId = (string) ($me['employee_id'] ?? '');
        if ($employeeId === '') {
            throw new RuleViolation(__('Your account is not linked to an employee record. Please contact HR.'));
        }
        $interval = $this->time->interval($date, $from, $to);
        if ($interval === null) {
            throw new RuleViolation(__('Enter the date and the start and end time.'));
        }
        [$start, $end] = $interval;
        $hours = round(($end->getTimestamp() - $start->getTimestamp()) / 3600, 2);
        $reason = mb_substr(trim($reason), 0, 500);
        if ($date < now()->subDays(TimeRequestSupport::MAX_DAYS_BACK)->toDateString()) {
            throw new RuleViolation(__('Overtime older than :value1 days cannot be filed here. Please talk to your manager.', ['value1' => TimeRequestSupport::MAX_DAYS_BACK]));
        }
        if ($date > now()->addDays(TimeRequestSupport::MAX_DAYS_AHEAD)->toDateString()) {
            throw new RuleViolation(__('You can file overtime up to :value1 days ahead.', ['value1' => TimeRequestSupport::MAX_DAYS_AHEAD]));
        }
        if ($hours < 0.5 || $hours > self::MAX_HOURS) {
            throw new RuleViolation(__('Overtime must be between 30 minutes and :value1 hours.', ['value1' => self::MAX_HOURS]));
        }
        if ($reason === '') {
            throw new RuleViolation(__('Tell your approver why the overtime is needed.'));
        }
        if ($this->time->locked($date)) {
            throw new RuleViolation(__('Payroll for this date is already approved, so overtime can no longer be filed for it.'));
        }
        if (DB::table('overtime_requests')->where('employee_id', $employeeId)->whereIn('status', ['Pending', 'Approved'])
            ->where('start_at', '<', $end->toDateTimeString())->where('end_at', '>', $start->toDateTimeString())->exists()) {
            throw new RuleViolation(__('You already have overtime filed for part of this time.'));
        }

        $id = (string) Str::uuid();
        $late = $start->lt(now());
        DB::table('overtime_requests')->insert([
            'request_id' => $id,
            'employee_id' => $employeeId,
            'work_date' => $date,
            'start_at' => $start->toDateTimeString(),
            'end_at' => $end->toDateTimeString(),
            'hours' => $hours,
            'reason' => $reason,
            'filed_late' => $late ? 1 : 0,
            'requested_by' => (string) $actor->user_id,
        ]);
        $this->notifier->permission(
            'overtime.approve',
            $me['department_id'],
            'overtime_requests',
            $id,
            'Overtime request',
            $actor->displayName().' requests '.$this->time->hours($hours).' overtime on '.$start->format('M j, Y').($late ? ' (filed after the overtime started).' : '.'),
        );

        return 'Overtime request sent: '.$this->time->hours($hours).' on '.$start->format('M j, Y').'. It is paid only after approval.';
    }

    public function cancel(User $actor, string $requestId): string
    {
        $employeeId = (string) ($this->access->for($actor)['employee_id'] ?? '');
        $updated = DB::table('overtime_requests')->where('request_id', $requestId)->where('employee_id', $employeeId)
            ->where('status', 'Pending')->update(['status' => 'Cancelled']);
        if ($updated === 0) {
            throw new RuleViolation(__('Only your own pending requests can be cancelled.'));
        }
        $request = (array) DB::table('overtime_requests as o')->join('employees as e', 'e.employee_id', '=', 'o.employee_id')
            ->where('o.request_id', $requestId)->first(['o.work_date', 'e.department_id', 'e.first_name', 'e.last_name']);
        $this->notifier->cancelled(
            'overtime.approve',
            (string) $request['department_id'],
            'overtime_requests',
            $requestId,
            'Overtime request cancelled',
            trim($request['first_name'].' '.$request['last_name']).' cancelled their overtime request for '.CarbonImmutable::parse((string) $request['work_date'])->format('M j, Y').'.',
        );

        return 'Overtime request cancelled.';
    }

    /** @return array<string, mixed>|null */
    public function findPending(string $requestId): ?array
    {
        $row = DB::table('overtime_requests as o')->join('employees as e', 'e.employee_id', '=', 'o.employee_id')
            ->where('o.request_id', $requestId)->where('o.status', 'Pending')
            ->first(['o.*', 'e.department_id', 'e.user_id', 'e.first_name', 'e.last_name']);
        if (! $row) {
            return null;
        }
        $request = (array) $row;
        $request['name'] = trim($row->first_name.' '.$row->last_name);

        return $request;
    }

    /** @param array<string, mixed> $request */
    public function decide(User $actor, array $request, string $action, string $note): string
    {
        $me = $this->access->for($actor);
        $note = mb_substr(trim($note), 0, 500);
        if (! in_array($action, ['approve', 'reject'], true)) {
            throw new RuleViolation(__('Choose approve or reject.'));
        }
        if ($request['employee_id'] === ($me['employee_id'] ?? null)) {
            throw new RuleViolation(__('You cannot approve your own overtime.'));
        }
        if (! $this->access->can($actor, 'overtime.approve', [
            'employee_id' => $request['employee_id'],
            'department_id' => $request['department_id'],
        ])) {
            throw new RuleViolation(__('You do not approve overtime for this employee.'));
        }
        if ($this->time->locked((string) $request['work_date'])) {
            throw new RuleViolation(__('Payroll for this date is already approved, so this request can no longer change.'));
        }
        if ($action === 'reject' && $note === '') {
            throw new RuleViolation(__('Add a short note so the employee knows why it was rejected.'));
        }
        $status = $action === 'approve' ? 'Approved' : 'Rejected';
        $updated = DB::table('overtime_requests')->where('request_id', $request['request_id'])->where('status', 'Pending')
            ->update([
                'status' => $status,
                'reviewed_by' => (string) $actor->user_id,
                'reviewed_at' => now(),
                'review_note' => $note !== '' ? $note : null,
            ]);
        if ($updated === 0) {
            throw new RuleViolation(__('This request is no longer pending.'));
        }
        $this->audit->log('hr3.overtime.'.$action, [
            'request_id' => $request['request_id'],
            'employee_id' => $request['employee_id'],
            'work_date' => $request['work_date'],
            'hours' => (float) $request['hours'],
        ]);
        if (! empty($request['user_id'])) {
            $this->notifier->user('employee', (string) $request['user_id'], null, 'overtime_requests', (string) $request['request_id'],
                'Overtime '.strtolower($status),
                'Your '.$this->time->hours((float) $request['hours']).' overtime on '.CarbonImmutable::parse((string) $request['work_date'])->format('M j, Y').' was '.strtolower($status).($note !== '' ? ': '.$note : '.'));
        }

        return $request['name']."'s overtime ".strtolower($status).'.';
    }

    /** @return array<int, array<string, mixed>> */
    public function mine(string $employeeId): array
    {
        return DB::table('overtime_requests')->where('employee_id', $employeeId)->orderByDesc('work_date')->orderByDesc('start_at')
            ->get()->map(function ($row): array {
                $request = (array) $row;
                $request['span'] = $this->time->span([
                    'work_date' => (string) $row->work_date,
                    'start_at' => (string) $row->start_at,
                    'end_at' => (string) $row->end_at,
                ]);

                return $request;
            })->all();
    }

    public function approvedThisMonth(string $employeeId): float
    {
        return (float) DB::table('overtime_requests')->where('employee_id', $employeeId)->where('status', 'Approved')
            ->whereBetween('work_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
            ->sum('hours');
    }

    /** @return array<int, array<string, mixed>> */
    public function queue(User $actor): array
    {
        $employeeId = (string) ($this->access->for($actor)['employee_id'] ?? '');
        $query = DB::table('overtime_requests as o')->join('employees as e', 'e.employee_id', '=', 'o.employee_id')
            ->leftJoin('departments as d', 'd.department_id', '=', 'e.department_id')
            ->where('o.status', 'Pending')->where('o.employee_id', '<>', $employeeId);
        $this->time->applyEmployeeScope($query, $actor, 'overtime.approve');
        $rows = $query->orderBy('o.work_date')->orderBy('o.start_at')
            ->get(['o.*', 'e.first_name', 'e.last_name', 'e.user_id', 'e.department_id', 'd.name as department_name']);

        return $rows->map(function ($row): array {
            $request = (array) $row;
            $request['name'] = trim($row->first_name.' '.$row->last_name);
            $request['span'] = $this->time->span([
                'work_date' => (string) $row->work_date,
                'start_at' => (string) $row->start_at,
                'end_at' => (string) $row->end_at,
            ]);
            $request['context'] = $this->time->dayContext((string) $row->employee_id, $row->user_id ? (string) $row->user_id : null, (string) $row->work_date);
            $request['clocked_ot'] = $this->time->clockedOvertime($row->user_id ? (string) $row->user_id : null, (string) $row->work_date);

            return $request;
        })->all();
    }

    /** @return array<int, array<string, mixed>> */
    public function decided(User $actor): array
    {
        $employeeId = (string) ($this->access->for($actor)['employee_id'] ?? '');
        $query = DB::table('overtime_requests as o')->join('employees as e', 'e.employee_id', '=', 'o.employee_id')
            ->whereIn('o.status', ['Approved', 'Rejected'])->where('o.employee_id', '<>', $employeeId)
            ->where('o.reviewed_at', '>=', now()->subDays(30));
        $this->time->applyEmployeeScope($query, $actor, 'overtime.approve');
        $rows = $query->orderByDesc('o.reviewed_at')->limit(30)->get(['o.*', 'e.first_name', 'e.last_name']);

        return $rows->map(function ($row): array {
            $request = (array) $row;
            $request['name'] = trim($row->first_name.' '.$row->last_name);
            $request['span'] = $this->time->span([
                'work_date' => (string) $row->work_date,
                'start_at' => (string) $row->start_at,
                'end_at' => (string) $row->end_at,
            ]);

            return $request;
        })->all();
    }
}
