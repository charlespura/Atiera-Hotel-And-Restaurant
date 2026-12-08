<?php

namespace Atiera\Core1\Hotel;

use RuntimeException;

/**
 * CORE1 Housekeeping: cleaning tasks (assign, start, finish, inspect or send back), planning tasks, room status
 * (out of order rooms stop being sold) and reporting a problem in a room as a LOG1 maintenance work order.
 * Room status: check-out → Dirty → cleaned (Clean) → inspected (Inspected, ready to sell).
 * Needs app/Hr3/Staffing/workforce.php (CORE1 helpers, HR3 leave and shift check), which the controller loads.
 */
final class HousekeepingService
{
    /** A task with its room number and the room's status. */
    public function task(string $id): ?array
    {
        return hr_one('SELECT k.*, rm.room_no, rm.housekeeping_status FROM hotel_hk_tasks k JOIN hotel_rooms rm ON rm.room_id = k.room_id WHERE k.task_id = ?', [$id]);
    }

    /**
     * Assigns a task to an attendant ('' unassigns) and tells them. HR3 leave that day blocks; no shift only gives a
     * warning. Returns [employee or null, warning or null].
     */
    public function assign(array $task, string $employeeId): array
    {
        $employee = $employeeId !== '' ? hr_employee($employeeId) : null;
        $availability = $employee ? wf_check($employee['employee_id'], $task['task_date'] . ' 07:00:00', $task['task_date'] . ' 17:00:00', $employee['full_name']) : ['block' => null, 'warn' => null];
        if ($availability['block']) {
            throw new RuntimeException($availability['block'] . ' Assign someone else.');
        }
        hr_exec('UPDATE hotel_hk_tasks SET employee_id = ? WHERE task_id = ?', [$employee['employee_id'] ?? null, $task['task_id']]);
        if ($employee && $employee['user_id']) {
            hr_notify('employee', $employee['user_id'], null, 'hotel_hk_tasks', $task['task_id'], 'Room ' . $task['room_no'] . ' to clean', $task['kind'] . ' on ' . hr_date($task['task_date']) . '.');
        }
        return [$employee, $availability['warn']];
    }

    /** Starts a pending task (it becomes the starter's when unassigned); false when it was not pending. */
    public function start(array $task, ?string $employeeId): bool
    {
        if ($task['status'] !== 'Pending') {
            return false;
        }
        hr_exec("UPDATE hotel_hk_tasks SET status = 'In progress', started_at = NOW(), employee_id = COALESCE(employee_id, ?) WHERE task_id = ?", [$employeeId, $task['task_id']]);
        return true;
    }

    /** Finishes a task: the room becomes Clean (not for a turndown) and a supervisor is asked to inspect it. */
    public function finish(array $task, string $notes): void
    {
        if (!in_array($task['status'], ['Pending', 'In progress'], true)) {
            throw new RuntimeException('This task is already finished.');
        }
        erp_tx(static function () use ($task, $notes) {
            hr_exec("UPDATE hotel_hk_tasks SET status = 'Done', done_at = NOW(), notes = COALESCE(NULLIF(?, ''), notes) WHERE task_id = ?", [mb_substr($notes, 0, 255), $task['task_id']]);
            if (hr_configurable_type_behavior('housekeeping_task', $task['kind']) !== 'turndown') {
                hr_exec("UPDATE hotel_rooms SET housekeeping_status = 'Clean' WHERE room_id = ? AND housekeeping_status = 'Dirty'", [$task['room_id']]);
            }
        });
        hr_notify_permission('housekeeping.manage', null, 'hotel_hk_tasks', $task['task_id'], 'Room ' . $task['room_no'] . ' ready to inspect', $task['kind'] . ' finished.');
    }

    /** Inspects a finished room: passed ($passed) makes it Inspected (ready to sell), else it goes back to the attendant. */
    public function inspect(array $task, bool $passed, string $notes, string $userId): void
    {
        if ($task['status'] !== 'Done') {
            throw new RuntimeException('Only a finished room can be inspected.');
        }
        if (!$passed) {
            hr_exec("UPDATE hotel_hk_tasks SET status = 'In progress', notes = ? WHERE task_id = ?", ['Redo: ' . mb_substr($notes, 0, 240), $task['task_id']]);
            return;
        }
        erp_tx(static function () use ($task, $userId) {
            hr_exec("UPDATE hotel_hk_tasks SET status = 'Inspected', inspected_by = ?, inspected_at = NOW() WHERE task_id = ?", [$userId, $task['task_id']]);
            hr_exec("UPDATE hotel_rooms SET housekeeping_status = 'Inspected' WHERE room_id = ? AND housekeeping_status IN ('Clean', 'Dirty')", [$task['room_id']]);
        });
    }

    /** Plans a task of an active type for an active room on $date (a deep clean makes an empty room Dirty); returns the room. */
    public function plan(string $roomId, string $kind, string $date, string $notes): array
    {
        $room = hr_one('SELECT * FROM hotel_rooms WHERE room_id = ? AND is_active = 1', [$roomId]);
        if (!$room) {
            throw new RuntimeException('Choose the room.');
        }
        if (!hr_configurable_type_is_active('housekeeping_task', $kind)) {
            throw new RuntimeException('Choose an active housekeeping task type.');
        }
        hotel_hk_task($room['room_id'], $date, $kind, mb_substr($notes, 0, 255) ?: null);
        if (hr_configurable_type_behavior('housekeeping_task', $kind) === 'deep_clean') {
            hr_exec("UPDATE hotel_rooms SET housekeeping_status = 'Dirty' WHERE room_id = ? AND housekeeping_status IN ('Clean', 'Inspected')
                      AND NOT EXISTS (SELECT 1 FROM hotel_reservations r WHERE r.room_id = hotel_rooms.room_id AND r.status = 'Checked in')", [$room['room_id']]);
        }
        return $room;
    }

    /**
     * Sets a room's status. Out of order needs a reason and an empty room; confirmed reservations then lose the
     * room and the reservations desk is told. Returns [room, status].
     */
    public function setRoomStatus(string $roomId, string $status, string $note): array
    {
        $room = hr_one('SELECT * FROM hotel_rooms WHERE room_id = ?', [$roomId]);
        $status = in_array($status, ['Clean', 'Dirty', 'Inspected', 'Out of order'], true) ? $status : null;
        $note = mb_substr($note, 0, 255);
        if (!$room || !$status) {
            throw new RuntimeException('Choose the room and its status.');
        }
        if ($status === 'Out of order') {
            if ($note === '') {
                throw new RuntimeException('Write why the room is out of order.');
            }
            if (hr_val("SELECT 1 FROM hotel_reservations WHERE room_id = ? AND status = 'Checked in'", [$room['room_id']])) {
                throw new RuntimeException('A guest is in this room. Move the guest at the front desk first.');
            }
        }
        hr_exec('UPDATE hotel_rooms SET housekeeping_status = ?, status_note = ? WHERE room_id = ?', [$status, $status === 'Out of order' ? $note : null, $room['room_id']]);
        if ($status === 'Out of order') {
            $future = (int) hr_val("SELECT COUNT(*) FROM hotel_reservations WHERE room_id = ? AND status = 'Confirmed'", [$room['room_id']]);
            if ($future) {
                hr_exec("UPDATE hotel_reservations SET room_id = NULL WHERE room_id = ? AND status = 'Confirmed'", [$room['room_id']]);
                hr_notify_permission('reservation.manage', null, 'hotel_reservations', $room['room_id'], 'Room ' . $room['room_no'] . ' out of order', "$future reservation(s) lost their room assignment: $note");
            }
        }
        hr_audit('core1.room.status', ['room' => $room['room_no'], 'status' => $status, 'note' => $note]);
        return [$room, $status];
    }

    /** Reports a problem in a room as a LOG1 maintenance work order (priority Low to Urgent); returns its number. */
    public function reportProblem(string $roomId, string $issue, string $priority, array $me): string
    {
        $room = hr_one('SELECT * FROM hotel_rooms WHERE room_id = ?', [$roomId]);
        $issue = mb_substr($issue, 0, 500);
        if (!$room || $issue === '' || !$me['employee_id']) {
            throw new RuntimeException('Choose the room and describe the problem.');
        }
        $woId = hr_uuid();
        $woNo = erp_tx(static function () use ($woId, $room, $issue, $me, $priority) {
            $no = erp_next_no('WO');
            hr_exec(
                'INSERT INTO maintenance_orders (wo_id, wo_no, location, department_id, employee_id, type, priority, issue) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$woId, $no, 'Room ' . $room['room_no'], hotel_department(), $me['employee_id'], 'Repair', in_array($priority, ['Low', 'Medium', 'High', 'Urgent'], true) ? $priority : 'Medium', $issue]
            );
            return $no;
        });
        hr_notify_permission('maintenance.manage', null, 'maintenance_orders', $woId, 'Room ' . $room['room_no'] . ' repair ' . $woNo, $issue);
        return $woNo;
    }

    /** The day's tasks: all of them for supervisors ($all), else the attendant's own. */
    public function tasks(string $date, bool $all, string $employeeId): array
    {
        [$scopeSql, $scopeParams] = $all ? ['1 = 1', []] : ['k.employee_id = ?', [$employeeId]];
        return hr_all("SELECT k.*, rm.room_no, rm.floor, rm.housekeeping_status, t.code, CONCAT(e.first_name, ' ', e.last_name) AS attendant,
                              (SELECT CONCAT(g.first_name, ' ', g.last_name) FROM hotel_reservations r JOIN hotel_guests g ON g.guest_id = r.guest_id WHERE r.room_id = k.room_id AND r.status = 'Checked in' LIMIT 1) AS guest,
                              (SELECT 1 FROM hotel_reservations r WHERE r.room_id = k.room_id AND r.status = 'Confirmed' AND r.arrival = k.task_date LIMIT 1) AS arrival_today
                         FROM hotel_hk_tasks k JOIN hotel_rooms rm ON rm.room_id = k.room_id JOIN hotel_room_types t ON t.type_id = rm.type_id
                         LEFT JOIN employees e ON e.employee_id = k.employee_id
                        WHERE k.task_date = ? AND $scopeSql ORDER BY arrival_today DESC, FIELD(k.status, 'In progress', 'Pending', 'Done', 'Inspected'), rm.room_no", [$date, ...$scopeParams]);
    }

    /** Attendants for the picker: the housekeeping department (staffing setting) or every active employee. */
    public function attendants(): array
    {
        $hkDepartment = erp_setting('staffing_dept_housekeeping');
        return array_column(hr_all(
            "SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name FROM employees WHERE status IN (1, 2)" . ($hkDepartment !== '' ? ' AND department_id = ?' : '') . ' ORDER BY name',
            $hkDepartment !== '' ? [$hkDepartment] : []
        ), 'name', 'employee_id');
    }

    /** Active rooms: [room_id => room number]. */
    public function rooms(): array
    {
        return array_column(hr_all('SELECT room_id, room_no FROM hotel_rooms WHERE is_active = 1 ORDER BY room_no'), 'room_no', 'room_id');
    }
}
