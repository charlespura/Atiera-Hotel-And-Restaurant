<?php

namespace App\Core1\Hotel;

use App\Exceptions\RuleViolation;
use App\Fin\Financials\BudgetGuard;
use App\Hr3\Staffing\Availability;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Format;
use App\Support\Lookups;
use App\Support\Notifications\Notifier;
use App\Support\Settings;
use Illuminate\Support\Str;

/** CORE1 Housekeeping: cleaning tasks, room status, and room repair work orders. */
final class HousekeepingService
{
    public function __construct(
        private HotelOperations $hotel,
        private Folio $folio,
        private Availability $availability,
        private BudgetGuard $budgets,
        private Notifier $notifier,
        private Settings $settings,
        private AuditTrail $audit,
    ) {}

    /** @return ?array<string, mixed> */
    public function task(string $id): ?array
    {
        return Db::one(
            'SELECT k.*, rm.room_no, rm.housekeeping_status FROM hotel_hk_tasks k JOIN hotel_rooms rm ON rm.room_id = k.room_id WHERE k.task_id = ?',
            [$id],
        );
    }

    /**
     * @param array<string, mixed> $task
     * @return array{0: ?array<string, mixed>, 1: ?string}
     */
    public function assign(array $task, string $employeeId): array
    {
        $employee = $employeeId !== '' ? Lookups::employee($employeeId) : null;
        $availability = $employee
            ? $this->availability->check((string) $employee['employee_id'], $task['task_date'].' 07:00:00', $task['task_date'].' 17:00:00', (string) $employee['full_name'])
            : ['block' => null, 'warn' => null];
        if (! empty($availability['block'])) {
            throw new RuleViolation(__(':value1 Assign someone else.', ['value1' => $availability['block']]));
        }

        Db::exec('UPDATE hotel_hk_tasks SET employee_id = ? WHERE task_id = ?', [$employee['employee_id'] ?? null, $task['task_id']]);
        if ($employee && ! empty($employee['user_id'])) {
            $this->notifier->user(
                'employee',
                (string) $employee['user_id'],
                null,
                'hotel_hk_tasks',
                (string) $task['task_id'],
                'Room '.$task['room_no'].' to clean',
                $task['kind'].' on '.Format::date((string) $task['task_date']).'.',
            );
        }

        return [$employee, $availability['warn'] ?? null];
    }

    /** @param array<string, mixed> $task */
    public function start(array $task, ?string $employeeId): bool
    {
        if ($task['status'] !== 'Pending') {
            return false;
        }
        Db::exec(
            "UPDATE hotel_hk_tasks SET status = 'In progress', started_at = ?, employee_id = COALESCE(employee_id, ?) WHERE task_id = ?",
            [date('Y-m-d H:i:s'), $employeeId, $task['task_id']],
        );

        return true;
    }

    /** @param array<string, mixed> $task */
    public function finish(array $task, string $notes): void
    {
        if (! in_array($task['status'], ['Pending', 'In progress'], true)) {
            throw new RuleViolation(__('This task is already finished.'));
        }
        $notes = mb_substr(trim($notes), 0, 255);
        Db::tx(function () use ($task, $notes): void {
            Db::exec(
                "UPDATE hotel_hk_tasks SET status = 'Done', done_at = ?, notes = COALESCE(NULLIF(?, ''), notes) WHERE task_id = ?",
                [date('Y-m-d H:i:s'), $notes, $task['task_id']],
            );
            if (Lookups::typeBehavior('housekeeping_task', (string) $task['kind']) !== 'turndown') {
                Db::exec("UPDATE hotel_rooms SET housekeeping_status = 'Clean' WHERE room_id = ? AND housekeeping_status = 'Dirty'", [$task['room_id']]);
            }
        });
        $this->notifier->permission(
            'housekeeping.manage',
            null,
            'hotel_hk_tasks',
            (string) $task['task_id'],
            'Room '.$task['room_no'].' ready to inspect',
            $task['kind'].' finished.',
        );
    }

    /** @param array<string, mixed> $task */
    public function inspect(array $task, bool $passed, string $notes, string $userId): void
    {
        if ($task['status'] !== 'Done') {
            throw new RuleViolation(__('Only a finished room can be inspected.'));
        }
        if (! $passed) {
            Db::exec(
                "UPDATE hotel_hk_tasks SET status = 'In progress', notes = ? WHERE task_id = ?",
                ['Redo: '.mb_substr(trim($notes), 0, 240), $task['task_id']],
            );

            return;
        }
        Db::tx(function () use ($task, $userId): void {
            Db::exec(
                "UPDATE hotel_hk_tasks SET status = 'Inspected', inspected_by = ?, inspected_at = ? WHERE task_id = ?",
                [$userId, date('Y-m-d H:i:s'), $task['task_id']],
            );
            Db::exec(
                "UPDATE hotel_rooms SET housekeeping_status = 'Inspected' WHERE room_id = ? AND housekeeping_status IN ('Clean', 'Dirty')",
                [$task['room_id']],
            );
        });
    }

    /** @return array<string, mixed> */
    public function plan(string $roomId, string $kind, string $date, string $notes): array
    {
        $room = Db::one('SELECT * FROM hotel_rooms WHERE room_id = ? AND is_active = 1', [$roomId]);
        if (! $room) {
            throw new RuleViolation(__('Choose the room.'));
        }
        if (! Lookups::typeIsActive('housekeeping_task', $kind)) {
            throw new RuleViolation(__('Choose an active housekeeping task type.'));
        }
        $this->hotel->createHousekeepingTask((string) $room['room_id'], $date, $kind, mb_substr(trim($notes), 0, 255) ?: null);
        if (Lookups::typeBehavior('housekeeping_task', $kind) === 'deep_clean') {
            Db::exec(
                "UPDATE hotel_rooms SET housekeeping_status = 'Dirty'
                  WHERE room_id = ? AND housekeeping_status IN ('Clean', 'Inspected')
                    AND NOT EXISTS (SELECT 1 FROM hotel_reservations r WHERE r.room_id = hotel_rooms.room_id AND r.status = 'Checked in')",
                [$room['room_id']],
            );
        }

        return $room;
    }

    /** @return array{0: array<string, mixed>, 1: string} */
    public function setRoomStatus(string $roomId, string $status, string $note): array
    {
        $room = Db::one('SELECT * FROM hotel_rooms WHERE room_id = ?', [$roomId]);
        $status = in_array($status, ['Clean', 'Dirty', 'Inspected', 'Out of order'], true) ? $status : null;
        $note = mb_substr(trim($note), 0, 255);
        if (! $room || ! $status) {
            throw new RuleViolation(__('Choose the room and its status.'));
        }
        if ($status === 'Out of order') {
            if ($note === '') {
                throw new RuleViolation(__('Write why the room is out of order.'));
            }
            if (Db::val("SELECT 1 FROM hotel_reservations WHERE room_id = ? AND status = 'Checked in'", [$room['room_id']])) {
                throw new RuleViolation(__('A guest is in this room. Move the guest at the front desk first.'));
            }
        }
        Db::exec(
            'UPDATE hotel_rooms SET housekeeping_status = ?, status_note = ? WHERE room_id = ?',
            [$status, $status === 'Out of order' ? $note : null, $room['room_id']],
        );
        if ($status === 'Out of order') {
            $future = (int) Db::val("SELECT COUNT(*) FROM hotel_reservations WHERE room_id = ? AND status = 'Confirmed'", [$room['room_id']]);
            if ($future > 0) {
                Db::exec("UPDATE hotel_reservations SET room_id = NULL WHERE room_id = ? AND status = 'Confirmed'", [$room['room_id']]);
                $this->notifier->permission(
                    'reservation.manage',
                    null,
                    'hotel_reservations',
                    (string) $room['room_id'],
                    'Room '.$room['room_no'].' out of order',
                    "$future reservation(s) lost their room assignment: $note",
                );
            }
        }
        $this->audit->log('core1.room.status', ['room' => $room['room_no'], 'status' => $status, 'note' => $note]);

        return [$room, $status];
    }

    public function reportProblem(string $roomId, string $issue, string $priority, ?string $employeeId): string
    {
        $room = Db::one('SELECT * FROM hotel_rooms WHERE room_id = ?', [$roomId]);
        $issue = mb_substr(trim($issue), 0, 500);
        if (! $room || $issue === '' || ! $employeeId) {
            throw new RuleViolation(__('Choose the room and describe the problem.'));
        }
        $woId = (string) Str::uuid();
        $woNo = Db::tx(function () use ($woId, $room, $issue, $employeeId, $priority): string {
            $no = $this->budgets->nextNumber('WO');
            Db::exec(
                'INSERT INTO maintenance_orders (wo_id, wo_no, location, department_id, employee_id, type, priority, issue) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $woId, $no, 'Room '.$room['room_no'], $this->folio->department(), $employeeId, 'Repair',
                    in_array($priority, ['Low', 'Medium', 'High', 'Urgent'], true) ? $priority : 'Medium', $issue,
                ],
            );

            return $no;
        });
        $this->notifier->permission(
            'maintenance.manage',
            null,
            'maintenance_orders',
            $woId,
            'Room '.$room['room_no'].' repair '.$woNo,
            $issue,
        );

        return $woNo;
    }

    /** @return list<array<string, mixed>> */
    public function tasks(string $date, bool $all, string $employeeId): array
    {
        [$scopeSql, $scopeParams] = $all ? ['1 = 1', []] : ['k.employee_id = ?', [$employeeId]];

        return Db::all(
            "SELECT k.*, rm.room_no, rm.floor, rm.housekeeping_status, t.code, CONCAT(e.first_name, ' ', e.last_name) AS attendant,
                    (SELECT CONCAT(g.first_name, ' ', g.last_name) FROM hotel_reservations r JOIN hotel_guests g ON g.guest_id = r.guest_id WHERE r.room_id = k.room_id AND r.status = 'Checked in' LIMIT 1) AS guest,
                    (SELECT 1 FROM hotel_reservations r WHERE r.room_id = k.room_id AND r.status = 'Confirmed' AND r.arrival = k.task_date LIMIT 1) AS arrival_today
               FROM hotel_hk_tasks k
               JOIN hotel_rooms rm ON rm.room_id = k.room_id
               JOIN hotel_room_types t ON t.type_id = rm.type_id
               LEFT JOIN employees e ON e.employee_id = k.employee_id
              WHERE k.task_date = ? AND $scopeSql
              ORDER BY arrival_today DESC, CASE k.status WHEN 'In progress' THEN 1 WHEN 'Pending' THEN 2 WHEN 'Done' THEN 3 WHEN 'Inspected' THEN 4 ELSE 5 END, rm.room_no",
            [$date, ...$scopeParams],
        );
    }

    /** @return list<array{id: string, name: string, label: string, selected: bool, disabled: bool, check: array<string, mixed>}> */
    public function attendantChoices(string $date): array
    {
        $hkDepartment = trim((string) $this->settings->get('staffing_dept_housekeeping', ''));
        $rows = Db::all(
            "SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name FROM employees WHERE status IN (1, 2)"
            .($hkDepartment !== '' ? ' AND department_id = ?' : '')
            .' ORDER BY name',
            $hkDepartment !== '' ? [$hkDepartment] : [],
        );
        $names = array_column($rows, 'name', 'employee_id');

        return $this->availability->options($names, $date.' 07:00:00', $date.' 17:00:00');
    }

    /** @return list<array<string, mixed>> room_id, room_no */
    public function rooms(): array
    {
        return Db::all('SELECT room_id, room_no FROM hotel_rooms WHERE is_active = 1 ORDER BY room_no');
    }
}
