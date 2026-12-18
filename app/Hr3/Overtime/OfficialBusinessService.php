<?php

namespace App\Hr3\Overtime;

use App\Exceptions\RuleViolation;
use App\Hr3\TimeAttendance\AbsenceService;
use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Notifications\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class OfficialBusinessService
{
    public const MAX_HOURS = 16;

    public function __construct(
        private Access $access,
        private AuditTrail $audit,
        private Notifier $notifier,
        private TimeRequestSupport $time,
        private AbsenceService $absences,
    ) {}

    public function file(User $actor, string $date, bool $wholeDay, string $from, string $to, string $destination, string $purpose): string
    {
        $me = $this->access->for($actor);
        $employeeId = (string) ($me['employee_id'] ?? '');
        if ($employeeId === '') {
            throw new RuleViolation(__('Your account is not linked to an employee record. Please contact HR.'));
        }

        $breakHours = 0.0;
        if ($wholeDay) {
            $shift = DB::table('employee_schedules as es')->join('shifts as s', 's.shift_id', '=', 'es.shift_id')
                ->where('es.employee_id', $employeeId)->where('es.work_date', $date)
                ->first(['s.start_time', 's.end_time', 's.break_minutes']);
            $startTime = $shift ? substr((string) $shift->start_time, 0, 5) : '08:00';
            $endTime = $shift ? substr((string) $shift->end_time, 0, 5) : '17:00';
            $interval = $this->time->interval($date, $startTime, $endTime);
            $breakHours = ((float) ($shift->break_minutes ?? 60)) / 60;
        } else {
            $interval = $this->time->interval($date, $from, $to);
        }
        if ($interval === null) {
            throw new RuleViolation(__('Enter the date, and either tick "Whole day" or enter the start and end time.'));
        }
        [$start, $end] = $interval;
        $hours = round(max(0, ($end->getTimestamp() - $start->getTimestamp()) / 3600 - $breakHours), 2);
        $destination = mb_substr(trim($destination), 0, 200);
        $purpose = mb_substr(trim($purpose), 0, 500);
        if ($date < now()->subDays(TimeRequestSupport::MAX_DAYS_BACK)->toDateString()) {
            throw new RuleViolation(__('Official business older than :value1 days cannot be filed here. Please talk to your manager.', ['value1' => TimeRequestSupport::MAX_DAYS_BACK]));
        }
        if ($date > now()->addDays(TimeRequestSupport::MAX_DAYS_AHEAD)->toDateString()) {
            throw new RuleViolation(__('You can file official business up to :value1 days ahead.', ['value1' => TimeRequestSupport::MAX_DAYS_AHEAD]));
        }
        if ($hours < 0.5 || $hours > self::MAX_HOURS) {
            throw new RuleViolation(__('Official business must be between 30 minutes and :value1 hours.', ['value1' => self::MAX_HOURS]));
        }
        if ($destination === '' || $purpose === '') {
            throw new RuleViolation(__('Enter where you are going and why.'));
        }
        if ($this->time->locked($date)) {
            throw new RuleViolation(__('Payroll for this date is already approved, so official business can no longer be filed for it.'));
        }
        if (DB::table('ob_requests')->where('employee_id', $employeeId)->whereIn('status', ['Pending', 'Approved'])
            ->where('start_at', '<', $end->toDateTimeString())->where('end_at', '>', $start->toDateTimeString())->exists()) {
            throw new RuleViolation(__('You already have official business filed for part of this time.'));
        }

        $id = (string) Str::uuid();
        $late = $start->lt(now());
        DB::table('ob_requests')->insert([
            'request_id' => $id,
            'employee_id' => $employeeId,
            'work_date' => $date,
            'whole_day' => $wholeDay ? 1 : 0,
            'start_at' => $start->toDateTimeString(),
            'end_at' => $end->toDateTimeString(),
            'hours' => $hours,
            'destination' => $destination,
            'purpose' => $purpose,
            'filed_late' => $late ? 1 : 0,
            'requested_by' => (string) $actor->user_id,
        ]);
        $this->notifier->permission(
            'ob.approve',
            $me['department_id'],
            'ob_requests',
            $id,
            'Official business request',
            $actor->displayName().' filed official business on '.$start->format('M j, Y').' ('.($wholeDay ? 'whole day' : $this->time->hours($hours)).') at '.$destination.'.',
        );

        return 'Official business sent for approval: '.$start->format('M j, Y').', '.($wholeDay ? 'whole day' : $this->time->hours($hours)).'.';
    }

    public function cancel(User $actor, string $requestId): string
    {
        $employeeId = (string) ($this->access->for($actor)['employee_id'] ?? '');
        $updated = DB::table('ob_requests')->where('request_id', $requestId)->where('employee_id', $employeeId)
            ->where('status', 'Pending')->update(['status' => 'Cancelled']);
        if ($updated === 0) {
            throw new RuleViolation(__('Only your own pending requests can be cancelled.'));
        }
        $request = (array) DB::table('ob_requests as o')->join('employees as e', 'e.employee_id', '=', 'o.employee_id')
            ->where('o.request_id', $requestId)->first(['o.work_date', 'e.department_id', 'e.first_name', 'e.last_name']);
        $this->notifier->cancelled(
            'ob.approve',
            (string) $request['department_id'],
            'ob_requests',
            $requestId,
            'Official business cancelled',
            trim($request['first_name'].' '.$request['last_name']).' cancelled their official business request for '.CarbonImmutable::parse((string) $request['work_date'])->format('M j, Y').'.',
        );

        return 'Official business request cancelled.';
    }

    /** @return array<string, mixed>|null */
    public function findPending(string $requestId): ?array
    {
        $row = DB::table('ob_requests as o')->join('employees as e', 'e.employee_id', '=', 'o.employee_id')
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
            throw new RuleViolation(__('You cannot approve your own official business.'));
        }
        if (! $this->access->can($actor, 'ob.approve', [
            'employee_id' => $request['employee_id'],
            'department_id' => $request['department_id'],
        ])) {
            throw new RuleViolation(__('You do not approve official business for this employee.'));
        }
        if ($this->time->locked((string) $request['work_date'])) {
            throw new RuleViolation(__('Payroll for this date is already approved, so this request can no longer change.'));
        }
        if ($action === 'reject' && $note === '') {
            throw new RuleViolation(__('Add a short note so the employee knows why it was rejected.'));
        }
        $status = $action === 'approve' ? 'Approved' : 'Rejected';
        DB::transaction(function () use ($request, $actor, $status, $note, $action): void {
            $updated = DB::table('ob_requests')->where('request_id', $request['request_id'])->where('status', 'Pending')
                ->update([
                    'status' => $status,
                    'reviewed_by' => (string) $actor->user_id,
                    'reviewed_at' => now(),
                    'review_note' => $note !== '' ? $note : null,
                ]);
            if ($updated === 0) {
                throw new RuleViolation(__('This request is no longer pending.'));
            }
            if ($action === 'approve') {
                $this->absences->coverApprovedOfficialBusiness((string) $request['request_id']);
            }
        });
        $this->audit->log('hr3.ob.'.$action, [
            'request_id' => $request['request_id'],
            'employee_id' => $request['employee_id'],
            'work_date' => $request['work_date'],
            'hours' => (float) $request['hours'],
        ]);
        if (! empty($request['user_id'])) {
            $this->notifier->user('employee', (string) $request['user_id'], null, 'ob_requests', (string) $request['request_id'],
                'Official business '.strtolower($status),
                'Your official business on '.CarbonImmutable::parse((string) $request['work_date'])->format('M j, Y').' was '.strtolower($status).($note !== '' ? ': '.$note : '.'));
        }

        return $request['name']."'s official business ".strtolower($status).'.';
    }

    /** @return array<int, array<string, mixed>> */
    public function mine(string $employeeId): array
    {
        return DB::table('ob_requests')->where('employee_id', $employeeId)->orderByDesc('work_date')->orderByDesc('start_at')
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

    /** @return array<int, array<string, mixed>> */
    public function queue(User $actor): array
    {
        $employeeId = (string) ($this->access->for($actor)['employee_id'] ?? '');
        $query = DB::table('ob_requests as o')->join('employees as e', 'e.employee_id', '=', 'o.employee_id')
            ->leftJoin('departments as d', 'd.department_id', '=', 'e.department_id')
            ->where('o.status', 'Pending')->where('o.employee_id', '<>', $employeeId);
        $this->time->applyEmployeeScope($query, $actor, 'ob.approve');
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

            return $request;
        })->all();
    }

    /** @return array<int, array<string, mixed>> */
    public function decided(User $actor): array
    {
        $employeeId = (string) ($this->access->for($actor)['employee_id'] ?? '');
        $query = DB::table('ob_requests as o')->join('employees as e', 'e.employee_id', '=', 'o.employee_id')
            ->whereIn('o.status', ['Approved', 'Rejected'])->where('o.employee_id', '<>', $employeeId)
            ->where('o.reviewed_at', '>=', now()->subDays(30));
        $this->time->applyEmployeeScope($query, $actor, 'ob.approve');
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
