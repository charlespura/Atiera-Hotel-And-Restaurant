<?php

namespace App\Hr3\Shift;

use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\ListPage;
use App\Support\Notifications\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * @phpstan-import-type Listed from ListPage
 */
final class ShiftRequestService
{
    public const TYPE_LABELS = [
        'day_off' => 'Change of rest day',
        'swap' => 'Swap with a co-worker',
        'extra_shift' => 'Extra shift',
    ];

    private const COLUMNS = "r.*, rt.type_name AS request_type, rt.behavior_key AS request_behavior,
                   rs.status_name AS status, s.shift_code, s.name AS shift_name, s.start_time, s.end_time,
                   CONCAT(e.first_name, ' ', e.last_name) AS employee_name, d.name AS department, e.department_id,
                   CONCAT(w.first_name, ' ', w.last_name) AS swap_name";

    private const FROM = 'employee_shift_requests r
              JOIN employees e ON e.employee_id = r.employee_id
              LEFT JOIN departments d ON d.department_id = e.department_id
              LEFT JOIN employees w ON w.employee_id = r.swap_employee_id
              LEFT JOIN shifts s ON s.shift_id = r.shift_id
              LEFT JOIN request_types rt ON rt.type_id = r.request_type_id
              LEFT JOIN request_statuses rs ON rs.status_id = r.status_id';

    public function __construct(
        private Access $access,
        private AuditTrail $audit,
        private Notifier $notifier,
        private RosterService $roster,
    ) {}

    /**
     * One page of a tab, newest first: the person's own requests ('mine'), the pending ones of others they decide on
     * ('approve') or every request in their scope ('all').
     *
     * @return Listed
     */
    public function list(string $tab, User $user, string $employeeId, ListPage $list): array
    {
        [$where, $params] = $this->tab($tab, $user, $employeeId);

        return $list->read(
            self::COLUMNS, self::FROM, $where, $params, 'r.created_at DESC, r.request_id',
            ["CONCAT(e.first_name, ' ', e.last_name)", 'd.name', 'rt.type_name', 's.name', 's.shift_code', "CONCAT(w.first_name, ' ', w.last_name)", 'r.notes', 'rs.status_name'],
        );
    }

    /** @return array<string, int> how many requests a tab holds per status, in small letters */
    public function counts(string $tab, User $user, string $employeeId): array
    {
        [$where, $params] = $this->tab($tab, $user, $employeeId);
        $counts = [];
        foreach (Db::all('SELECT rs.status_name AS status, COUNT(*) AS n FROM '.self::FROM." WHERE $where GROUP BY rs.status_name", $params) as $row) {
            $counts[strtolower((string) $row['status'])] = (int) $row['n'];
        }

        return $counts;
    }

    /** @return array{string, list<mixed>} */
    private function tab(string $tab, User $user, string $employeeId): array
    {
        if ($tab === 'mine') {
            return ['(r.employee_id = ? OR r.swap_employee_id = ?)', [$employeeId, $employeeId]];
        }
        [$where, $params] = $this->access->scopeWhere($user, 'schedule.manage', 'e');

        return $tab === 'approve'
            ? ["($where) AND rs.status_name = 'Pending' AND r.employee_id <> ?", [...$params, $employeeId]]
            : ["($where)", $params];
    }

    /** @return array<string, mixed>|null */
    public function find(string $requestId): ?array
    {
        return Db::one('SELECT '.self::COLUMNS.' FROM '.self::FROM.' WHERE r.request_id = ?', [$requestId]);
    }

    /** @param array<string, mixed> $request */
    public function visible(User $user, array $request, string $employeeId): bool
    {
        return (string) $request['employee_id'] === $employeeId
            || (string) ($request['swap_employee_id'] ?? '') === $employeeId
            || $this->access->can($user, 'schedule.manage', $request);
    }

    /** @return array<int, array<string, mixed>> */
    public function requestTypes(): array
    {
        return Db::all('SELECT type_name, behavior_key FROM request_types WHERE is_active = 1 ORDER BY type_name');
    }

    /** @return array<int, array<string, mixed>> */
    public function activeShifts(): array
    {
        return Db::all('SELECT shift_id, shift_code, name AS shift_name, start_time, end_time FROM shifts WHERE is_active = 1 ORDER BY start_time');
    }

    /** @return array<int, array<string, mixed>> */
    public function coworkers(string $employeeId): array
    {
        return Db::all(
            "SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name FROM employees
              WHERE status IN (1, 2)
                AND department_id = (SELECT department_id FROM employees WHERE employee_id = ?)
                AND employee_id <> ?
              ORDER BY first_name",
            [$employeeId, $employeeId],
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function employees(User $user): array
    {
        [$where, $params] = $this->access->scopeWhere($user, 'schedule.manage', 'e');

        return Db::all(
            "SELECT e.employee_id, CONCAT(e.first_name, ' ', e.last_name) AS name, e.department_id, d.name AS department
               FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id
              WHERE e.status IN (1, 2) AND $where
              ORDER BY e.first_name, e.last_name",
            $params,
        );
    }

    /** @param array<string, mixed> $input
     * @return array{ok: bool, message: string, request_id?: string, status?: string, warnings?: list<string>}
     */
    public function file(User $user, string $employeeId, array $input): array
    {
        $requesterId = (string) ($this->access->for($user)['employee_id'] ?? '');
        $employeeId = $employeeId !== '' ? $employeeId : $requesterId;
        $employee = Db::one(
            "SELECT e.employee_id, e.department_id, e.user_id, CONCAT(e.first_name, ' ', e.last_name) AS name
               FROM employees e WHERE e.employee_id = ?",
            [$employeeId],
        );
        if (! $employee) {
            return ['ok' => false, 'message' => __('Choose an employee.')];
        }
        $own = (string) $employee['employee_id'] === $requesterId;
        if (! $own && ! $this->access->can($user, 'schedule.manage', $employee)) {
            return ['ok' => false, 'message' => __('You can file shift requests only for yourself or for employees in your department.')];
        }

        $type = Db::one(
            'SELECT type_id, type_name, behavior_key, is_active FROM request_types WHERE type_name = ?',
            [(string) ($input['request_type'] ?? '')],
        );
        if (! $type) {
            return ['ok' => false, 'message' => __('Choose a request type.')];
        }
        $behavior = self::behavior((string) $type['type_name'], (string) ($type['behavior_key'] ?? ''));
        if (! (int) $type['is_active']) {
            return ['ok' => false, 'message' => $behavior === 'half_day' ? 'Half day is filed as half-day leave.' : 'Choose a request type.'];
        }
        if ($behavior === 'half_day') {
            return ['ok' => false, 'message' => __('Half day is filed as half-day leave.')];
        }

        $date = (string) ($input['request_date'] ?? '');
        $otherDate = (string) ($input['other_date'] ?? '');
        if (! self::validDate($date) || ($otherDate !== '' && ! self::validDate($otherDate))) {
            return ['ok' => false, 'message' => __('Enter valid dates.')];
        }
        $today = CarbonImmutable::today();
        foreach (array_filter([$date, $otherDate]) as $requestedDate) {
            $day = CarbonImmutable::parse($requestedDate);
            if ($day->lt($today)) {
                return ['ok' => false, 'message' => __('Shift requests are for today or later. Past days are corrected by HR.')];
            }
            if ($day->gt($today->addDays(60))) {
                return ['ok' => false, 'message' => __('Shift requests can be filed up to 60 days ahead.')];
            }
        }

        $swapEmployee = null;
        if ($behavior === 'swap') {
            $swapEmployee = Db::one(
                "SELECT employee_id, department_id, user_id, CONCAT(first_name, ' ', last_name) AS name
                   FROM employees WHERE employee_id = ? AND status IN (1, 2)",
                [(string) ($input['swap_employee_id'] ?? '')],
            );
            if (
                ! $swapEmployee
                || (string) $swapEmployee['employee_id'] === (string) $employee['employee_id']
                || (string) $swapEmployee['department_id'] !== (string) $employee['department_id']
            ) {
                return ['ok' => false, 'message' => __('Swap with a co-worker of the same department.')];
            }
        }
        if (Db::val(
            "SELECT 1 FROM employee_shift_requests r JOIN request_statuses s ON s.status_id = r.status_id
              WHERE r.employee_id = ? AND r.request_date = ? AND LOWER(s.status_name) = 'pending' LIMIT 1",
            [$employeeId, $date],
        )) {
            return ['ok' => false, 'message' => 'There is already a pending shift request for '.CarbonImmutable::parse($date)->format('M j, Y').'.'];
        }

        $row = [
            'employee_id' => $employeeId,
            'type_name' => (string) $type['type_name'],
            'behavior_key' => $behavior,
            'request_date' => $date,
            'other_date' => $otherDate !== '' ? $otherDate : null,
            'shift_id' => (string) ($input['shift_id'] ?? '') !== '' ? (string) $input['shift_id'] : null,
            'swap_employee_id' => $swapEmployee['employee_id'] ?? null,
        ];
        $changes = $this->changes($row);
        if (is_string($changes)) {
            return ['ok' => false, 'message' => $changes];
        }
        $preview = $this->roster->requestScheduleChanges($user, $changes, $behavior === 'swap');
        if ($preview['errors'] !== []) {
            return ['ok' => false, 'message' => implode(' ', $preview['errors'])];
        }

        $pendingStatusId = $this->statusId('pending');
        if ($pendingStatusId === null) {
            return ['ok' => false, 'message' => __('Shift request statuses are not configured.')];
        }
        $requestId = (string) Str::uuid();
        $notes = mb_substr(trim((string) ($input['notes'] ?? '')), 0, 1000);
        $duplicate = LaravelDB::transaction(function () use ($employeeId, $date, $requestId, $type, $row, $notes, $pendingStatusId, $behavior, $user): bool {
            LaravelDB::table('employees')->where('employee_id', $employeeId)->lockForUpdate()->first();
            if (Db::val(
                "SELECT 1 FROM employee_shift_requests r JOIN request_statuses s ON s.status_id = r.status_id
                  WHERE r.employee_id = ? AND r.request_date = ? AND LOWER(s.status_name) = 'pending' LIMIT 1",
                [$employeeId, $date],
            )) {
                return true;
            }
            LaravelDB::table('employee_shift_requests')->insert([
                'request_id' => $requestId,
                'employee_id' => $employeeId,
                'shift_id' => $row['shift_id'],
                'swap_employee_id' => $row['swap_employee_id'],
                'peer_status' => $behavior === 'swap' ? 'Pending' : null,
                'request_date' => $date,
                'other_date' => $row['other_date'],
                'request_type_id' => $type['type_id'],
                'status_id' => $pendingStatusId,
                'notes' => $notes,
                'filed_by' => $user->user_id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return false;
        });
        if ($duplicate) {
            return ['ok' => false, 'message' => 'There is already a pending shift request for '.CarbonImmutable::parse($date)->format('M j, Y').'.'];
        }

        $this->audit->log('shift.request.file', ['request_id' => $requestId] + $row, [
            'description' => 'Filed a '.str_replace('_', ' ', $behavior).' request for '.$employee['name'].' on '.$date,
        ]);
        if ($behavior === 'swap' && $swapEmployee) {
            $this->notifyEmployee(
                (string) $swapEmployee['employee_id'],
                $requestId,
                'Shift swap request',
                $employee['name'].' asks to swap shifts with you on '.CarbonImmutable::parse($date)->format('M j, Y').'. Accept or decline it in Shift → Request Shift.',
                true,
            );

            return [
                'ok' => true,
                'message' => 'Swap request sent. '.$swapEmployee['name'].' accepts it first, then your manager approves it.',
                'request_id' => $requestId,
                'status' => 'pending',
            ];
        }
        if (! $own) {
            $decision = $this->decide($user, $requestId, true, 'Filed by the approver');

            return [
                'ok' => $decision['ok'],
                'message' => $decision['ok'] ? 'Request filed and approved. '.implode(' ', $decision['warnings'] ?? []) : $decision['message'],
                'request_id' => $requestId,
                'status' => $decision['ok'] ? 'approved' : 'pending',
            ];
        }

        $this->notifyApprovers($requestId, $employee, $row, $notes);

        return [
            'ok' => true,
            'message' => 'Shift request sent to your manager.'.($preview['warnings'] !== [] ? ' Note: '.implode(' ', $preview['warnings']) : ''),
            'request_id' => $requestId,
            'status' => 'pending',
        ];
    }

    /** @return array{ok: bool, message: string, warnings?: list<string>} */
    public function peer(User $user, string $requestId, bool $accept): array
    {
        $employeeId = (string) ($this->access->for($user)['employee_id'] ?? '');
        $result = LaravelDB::transaction(function () use ($requestId, $employeeId, $accept): array {
            $request = $this->lockedRequest($requestId);
            if (
                ! $request
                || self::behavior((string) $request['request_type'], (string) ($request['request_behavior'] ?? '')) !== 'swap'
                || (string) ($request['swap_employee_id'] ?? '') !== $employeeId
            ) {
                return ['ok' => false, 'message' => __('Swap request not found.')];
            }
            if (strtolower((string) $request['status']) !== 'pending' || $request['peer_status'] !== 'Pending') {
                return ['ok' => false, 'message' => __('This swap was already answered.')];
            }
            $values = ['peer_status' => $accept ? 'Accepted' : 'Declined', 'peer_at' => now(), 'updated_at' => now()];
            if (! $accept) {
                $rejectedId = $this->statusId('rejected');
                if ($rejectedId === null) {
                    return ['ok' => false, 'message' => __('Shift request statuses are not configured.')];
                }
                $values['status_id'] = $rejectedId;
            }
            $updated = LaravelDB::table('employee_shift_requests')
                ->where('request_id', $requestId)
                ->where('peer_status', 'Pending')
                ->update($values);
            if ($updated !== 1) {
                return ['ok' => false, 'message' => __('This swap was already answered.')];
            }

            return ['ok' => true, 'message' => $accept ? 'Swap accepted. It now waits for the manager.' : 'Swap declined.', 'request' => $request];
        });
        if (! $result['ok']) {
            return $result;
        }

        $request = $result['request'];
        $peer = (string) ($request['swap_name'] ?? 'Your co-worker');
        $this->notifyEmployee(
            (string) $request['employee_id'],
            $requestId,
            $accept ? 'Swap accepted' : 'Swap declined',
            $peer.($accept ? ' accepted' : ' declined').' the shift swap on '.CarbonImmutable::parse((string) $request['request_date'])->format('M j, Y').'.'.($accept ? ' It now waits for your manager.' : ''),
        );
        if ($accept) {
            $this->notifyApprovers($requestId, $request, $request, (string) ($request['notes'] ?? ''));
        }

        return ['ok' => true, 'message' => $result['message']];
    }

    /** @return array{ok: bool, message: string, warnings?: list<string>} */
    public function decide(User $user, string $requestId, bool $approve, string $note = ''): array
    {
        $actorEmployeeId = (string) ($this->access->for($user)['employee_id'] ?? '');
        $note = mb_substr(trim($note), 0, 500);
        try {
            $result = LaravelDB::transaction(function () use ($user, $requestId, $approve, $note, $actorEmployeeId): array {
                $request = $this->lockedRequest($requestId);
                if (! $request) {
                    return ['ok' => false, 'message' => __('Request not found.')];
                }
                if ((string) $request['employee_id'] === $actorEmployeeId) {
                    return ['ok' => false, 'message' => __('You cannot approve your own shift request.')];
                }
                if (! $this->access->can($user, 'schedule.manage', $request)) {
                    return ['ok' => false, 'message' => __('Only the manager of this employee\'s department can decide this request.')];
                }
                if (strtolower((string) $request['status']) !== 'pending') {
                    return ['ok' => false, 'message' => 'This request was already '.(string) $request['status'].'.'];
                }

                $warnings = [];
                if ($approve) {
                    $behavior = self::behavior((string) $request['request_type'], (string) ($request['request_behavior'] ?? ''));
                    if ($behavior === 'swap' && $request['peer_status'] !== 'Accepted') {
                        return ['ok' => false, 'message' => __('The co-worker has not accepted the swap yet.')];
                    }
                    $changes = $this->changes($request);
                    if (is_string($changes)) {
                        return ['ok' => false, 'message' => $changes];
                    }
                    $preview = $this->roster->requestScheduleChanges($user, $changes, $behavior === 'swap');
                    if ($preview['errors'] !== []) {
                        return ['ok' => false, 'message' => 'Cannot apply it: '.implode(' ', $preview['errors'])];
                    }
                    $warnings = $preview['warnings'];
                }

                $statusId = $this->statusId($approve ? 'approved' : 'rejected');
                if ($statusId === null) {
                    return ['ok' => false, 'message' => __('Shift request statuses are not configured.')];
                }

                if ($approve) {
                    $applied = $this->roster->requestScheduleChanges($user, $changes, $behavior === 'swap', true);
                    if ($applied['errors'] !== []) {
                        return ['ok' => false, 'message' => 'Cannot apply it: '.implode(' ', $applied['errors'])];
                    }
                    $warnings = $applied['warnings'];
                }
                $updated = LaravelDB::table('employee_shift_requests')
                    ->where('request_id', $requestId)
                    ->where('status_id', $request['status_id'])
                    ->update([
                        'status_id' => $statusId,
                        'approver_id' => $actorEmployeeId !== '' ? $actorEmployeeId : null,
                        'approved_at' => now(),
                        'review_note' => $note !== '' ? $note : null,
                        'updated_at' => now(),
                    ]);
                if ($updated !== 1) {
                    throw new RuntimeException('This request was changed by someone else.');
                }

                return [
                    'ok' => true,
                    'message' => $approve ? 'Request approved and applied to the schedule.' : 'Request rejected.',
                    'warnings' => $warnings,
                    'request' => $request,
                ];
            });
        } catch (RuntimeException $exception) {
            return ['ok' => false, 'message' => $exception->getMessage()];
        }

        if (! $result['ok']) {
            return $result;
        }
        $request = $this->find($requestId);
        if ($request) {
            $this->notifyEmployee(
                (string) $request['employee_id'],
                $requestId,
                $approve ? 'Shift request approved' : 'Shift request not approved',
                $approve
                    ? 'Your request for '.$this->requestText($request).' was approved. Your schedule is updated.'
                    : 'Your request for '.$this->requestText($request).' was not approved.',
            );
        }
        $this->audit->log('shift.request.'.($approve ? 'approve' : 'reject'), [
            'request_id' => $requestId,
            'note' => $note,
            'warnings' => $result['warnings'],
        ], [
            'description' => ucfirst($approve ? 'Approved' : 'Rejected').' '.str_replace('_', ' ', self::behavior((string) ($request['request_type'] ?? ''), (string) ($request['request_behavior'] ?? ''))).' request of '.(string) ($request['employee_name'] ?? '').' for '.(string) ($request['request_date'] ?? ''),
        ]);

        return ['ok' => true, 'message' => $result['message'], 'warnings' => $result['warnings']];
    }

    /** @param list<string> $requestIds
     * @return array{ok: bool, message: string}
     */
    public function cancel(User $user, array $requestIds): array
    {
        $cancelled = 0;
        $lastMessage = '';
        foreach ($requestIds as $requestId) {
            $result = $this->cancelOne($user, $requestId);
            $cancelled += $result['ok'] ? 1 : 0;
            $lastMessage = $result['message'];
        }

        return [
            'ok' => $cancelled > 0,
            'message' => $cancelled > 1 ? "$cancelled requests cancelled." : ($lastMessage !== '' ? $lastMessage : 'Nothing was cancelled.'),
        ];
    }

    public static function behavior(string $name, string $behaviorKey = ''): string
    {
        return $behaviorKey !== '' ? $behaviorKey : str_replace(' ', '_', strtolower(trim($name)));
    }

    /** @param array<string, mixed> $request */
    public static function waitsForPeer(array $request): bool
    {
        return self::behavior((string) $request['request_type'], (string) ($request['request_behavior'] ?? '')) === 'swap'
            && ($request['peer_status'] ?? null) !== 'Accepted';
    }

    /** @return array{ok: bool, message: string} */
    private function cancelOne(User $user, string $requestId): array
    {
        $result = LaravelDB::transaction(function () use ($user, $requestId): array {
            $request = $this->lockedRequest($requestId);
            if (! $request) {
                return ['ok' => false, 'message' => __('Request not found.')];
            }
            $employeeId = (string) ($this->access->for($user)['employee_id'] ?? '');
            $own = (string) $request['employee_id'] === $employeeId;
            if (! $own && ! $this->access->can($user, 'schedule.manage', $request)) {
                return ['ok' => false, 'message' => __('You cannot cancel this request.')];
            }
            if (strtolower((string) $request['status']) !== 'pending') {
                return ['ok' => false, 'message' => __('Only pending requests can be cancelled (approved ones changed the schedule: change the schedule instead).')];
            }
            $cancelledId = $this->statusId('cancelled');
            if ($cancelledId === null) {
                return ['ok' => false, 'message' => __('Shift request statuses are not configured.')];
            }
            $updated = LaravelDB::table('employee_shift_requests')
                ->where('request_id', $requestId)
                ->where('status_id', $request['status_id'])
                ->update(['status_id' => $cancelledId, 'updated_at' => now()]);
            if ($updated !== 1) {
                return ['ok' => false, 'message' => __('This request was changed by someone else.')];
            }

            return ['ok' => true, 'message' => __('Request cancelled.'), 'request' => $own ? $request : null];
        });
        if ($result['ok']) {
            $this->audit->log('shift.request.cancel', ['request_id' => $requestId], ['description' => 'Cancelled shift request '.$requestId]);
            if ($result['request'] !== null) {
                $request = $result['request'];
                $name = (string) $request['employee_name'];
                $this->notifier->cancelled(
                    'schedule.manage',
                    (string) $request['department_id'],
                    'employee_shift_requests',
                    $requestId,
                    'Shift request cancelled',
                    $name.' cancelled their request for '.$this->requestText($request).'.',
                );
            }
        }

        return ['ok' => $result['ok'], 'message' => $result['message']];
    }

    /**
     * @param  array<string, mixed>  $request
     * @return list<array{0: string, 1: string, 2: string|null}>|string
     */
    private function changes(array $request): array|string
    {
        $type = self::behavior((string) ($request['type_name'] ?? $request['request_type'] ?? ''), (string) ($request['behavior_key'] ?? $request['request_behavior'] ?? ''));
        $date = (string) $request['request_date'];
        if ($type === 'extra_shift') {
            return empty($request['shift_id']) ? 'Choose the shift for the extra day.' : [[(string) $request['employee_id'], $date, (string) $request['shift_id']]];
        }
        if ($type === 'day_off') {
            if (empty($request['other_date']) || empty($request['shift_id'])) {
                return 'A change of rest day needs the day you will work instead and its shift. To be absent, file leave.';
            }
            if (RosterService::monday($date) !== RosterService::monday((string) $request['other_date'])) {
                return 'The day off and the day worked instead must be in the same week (Monday to Sunday).';
            }

            return [
                [(string) $request['employee_id'], $date, 'rest'],
                [(string) $request['employee_id'], (string) $request['other_date'], (string) $request['shift_id']],
            ];
        }
        if ($type === 'swap') {
            $swapId = (string) ($request['swap_employee_id'] ?? '');
            if ($swapId === '') {
                return 'Choose the co-worker to swap with.';
            }
            $mine = Db::one(
                'SELECT es.status, es.shift_id FROM employee_schedules es WHERE es.employee_id = ? AND es.work_date = ?',
                [$request['employee_id'], $date],
            );
            $theirs = Db::one(
                'SELECT es.status, es.shift_id FROM employee_schedules es WHERE es.employee_id = ? AND es.work_date = ?',
                [$swapId, $date],
            );
            if (! $mine || $mine['status'] !== 'scheduled' || empty($mine['shift_id'])) {
                return 'You have no shift on '.CarbonImmutable::parse($date)->format('M j, Y').' to swap.';
            }
            $otherValue = $theirs && $theirs['status'] === 'scheduled'
                ? (string) $theirs['shift_id']
                : ($theirs && $theirs['status'] === 'rest_day' ? 'rest' : null);
            if ($otherValue === (string) $mine['shift_id']) {
                return 'You both have the same shift on '.CarbonImmutable::parse($date)->format('M j, Y').'.';
            }

            return [
                [(string) $request['employee_id'], $date, $otherValue],
                [$swapId, $date, (string) $mine['shift_id']],
            ];
        }
        if ($type === 'half_day') {
            return 'Half day is filed as half-day leave (Leave → Request leave).';
        }

        return 'Unknown request type.';
    }

    /** @param array<string, mixed> $request */
    private function requestText(array $request): string
    {
        $behavior = self::behavior(
            (string) ($request['request_type'] ?? $request['type_name'] ?? ''),
            (string) ($request['request_behavior'] ?? $request['behavior_key'] ?? ''),
        );
        $what = match ($behavior) {
            'extra_shift' => 'an extra shift',
            'day_off' => 'a day off',
            'swap' => 'a shift swap',
            'half_day' => 'a half day',
            default => 'a '.str_replace('_', ' ', $behavior ?: 'shift change'),
        };
        $shift = '';
        if (! empty($request['shift_id']) && $behavior !== 'day_off') {
            $shiftInfo = ! empty($request['shift_name'])
                ? $request
                : Db::one('SELECT shift_code, name AS shift_name, start_time, end_time FROM shifts WHERE shift_id = ?', [$request['shift_id']]);
            if ($shiftInfo) {
                $shift = ': '.(string) $shiftInfo['shift_code'].' '.(string) $shiftInfo['shift_name'];
                if (! empty($shiftInfo['start_time']) && ! empty($shiftInfo['end_time'])) {
                    $shift .= ' ('.CarbonImmutable::parse((string) $shiftInfo['start_time'])->format('g:i A').' – '.CarbonImmutable::parse((string) $shiftInfo['end_time'])->format('g:i A').')';
                }
            }
        }

        return $what.' on '.CarbonImmutable::parse((string) $request['request_date'])->format('M j, Y').$shift;
    }

    /**
     * @param  array<string, mixed>  $employee
     * @param  array<string, mixed>  $request
     */
    private function notifyApprovers(string $requestId, array $employee, array $request, string $notes): void
    {
        $text = $this->requestText($request);
        $note = trim($notes) !== '' ? ' Note: '.mb_substr(trim($notes), 0, 500) : '';
        $name = (string) ($employee['name'] ?? $employee['employee_name'] ?? '');
        $this->notifier->permission(
            'schedule.manage',
            (string) $employee['department_id'],
            'employee_shift_requests',
            $requestId,
            'Shift request from '.$name,
            $name.' asked for '.$text.'.'.$note,
            ['action' => true],
        );
    }

    private function notifyEmployee(string $employeeId, string $requestId, string $title, string $message, bool $action = false): void
    {
        $employee = Db::one('SELECT user_id, department_id FROM employees WHERE employee_id = ?', [$employeeId]);
        if (! $employee || ! $employee['user_id']) {
            return;
        }
        $this->notifier->user(
            'employee',
            (string) $employee['user_id'],
            (string) $employee['department_id'],
            'employee_shift_requests',
            $requestId,
            $title,
            $message,
            true,
            $action,
        );
    }

    private function statusId(string $name): ?string
    {
        $id = Db::val('SELECT status_id FROM request_statuses WHERE LOWER(status_name) = ?', [$name]);

        return $id !== null ? (string) $id : null;
    }

    /** @return array<string, mixed>|null */
    private function lockedRequest(string $requestId): ?array
    {
        $request = LaravelDB::table('employee_shift_requests as r')
            ->join('employees as e', 'e.employee_id', '=', 'r.employee_id')
            ->leftJoin('departments as d', 'd.department_id', '=', 'e.department_id')
            ->leftJoin('employees as w', 'w.employee_id', '=', 'r.swap_employee_id')
            ->leftJoin('shifts as s', 's.shift_id', '=', 'r.shift_id')
            ->leftJoin('request_types as rt', 'rt.type_id', '=', 'r.request_type_id')
            ->leftJoin('request_statuses as rs', 'rs.status_id', '=', 'r.status_id')
            ->where('r.request_id', $requestId)
            ->lockForUpdate()
            ->first([
                'r.*',
                'rt.type_name as request_type',
                'rt.behavior_key as request_behavior',
                'rs.status_name as status',
                's.shift_code',
                's.name as shift_name',
                's.start_time',
                's.end_time',
                LaravelDB::raw("CONCAT(e.first_name, ' ', e.last_name) as employee_name"),
                'd.name as department',
                'e.department_id',
                LaravelDB::raw("CONCAT(w.first_name, ' ', w.last_name) as swap_name"),
            ]);

        return $request ? (array) $request : null;
    }

    private static function validDate(string $date): bool
    {
        $parsed = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', $date), null, false);

        return $parsed !== null && $parsed->format('Y-m-d') === $date;
    }
}
