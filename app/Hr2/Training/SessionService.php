<?php

namespace Atiera\Hr2\Training;

use Atiera\Exceptions\ValidationException;
use DateTime;

/**
 * HR2 Training sessions. Connected to:
 *   ADM  the room or hall is booked in Facilities (approved at once for facility managers, otherwise it waits
 *        for the Administrative office); a clash with an approved booking is refused; cancelling releases it.
 *   FIN  the estimated cost is checked against the paying department's 5800 Training and development budget
 *        and committed (over budget needs budget.override and a reason); the trainer's bill recorded in FIN
 *        Payables for this session turns the commitment into spending.
 *   HR3  participants on approved leave that day are not added; shift clashes are shown.
 * Needs app/Hr3/Staffing/workforce.php (hr.php + FIN budget helpers + HR3 leave check), which the controller loads.
 */
final class SessionService
{
    public const ATTENDANCE = ['Invited', 'Present', 'Absent'];

    public function find(string $sessionId): ?array
    {
        return hr_one('SELECT * FROM training_sessions WHERE session_id = ?', [$sessionId]);
    }

    /**
     * Creates a session from the form ($in: title, description, trainer, location, starts_at, ends_at, capacity,
     * facility_id, estimated_cost, department_id, budget_reason), books its room and commits its cost.
     * Returns [session id, message]; throws when the form or the booking is refused.
     */
    public function create(array $me, array $in): array
    {
        $start = DateTime::createFromFormat('Y-m-d\TH:i', $in['starts_at']);
        $end = DateTime::createFromFormat('Y-m-d\TH:i', $in['ends_at']);
        if ($in['title'] === '' || !$start || !$end || $end <= $start) {
            throw new ValidationException('Enter a title and an end time after the start time.');
        }
        $startsAt = $start->format('Y-m-d H:i:00');
        $endsAt = $end->format('Y-m-d H:i:00');
        $capacity = $in['capacity'] !== '' ? (int) $in['capacity'] : null;
        // ADM: the room or hall.
        $facility = $in['facility_id'] !== '' ? hr_one("SELECT * FROM facilities WHERE facility_id = ? AND type IN ('Room', 'Hall') AND is_active = 1", [$in['facility_id']]) : null;
        if ($facility) {
            $clash = hr_one("SELECT purpose FROM facility_reservations WHERE facility_id = ? AND status = 'Approved' AND start_at < ? AND end_at > ? LIMIT 1", [$facility['facility_id'], $endsAt, $startsAt]);
            if ($clash) {
                throw new ValidationException($facility['name'] . ' is already booked then (' . $clash['purpose'] . '). Choose another room or time.');
            }
            if ($capacity && $facility['capacity'] && $capacity > (int) $facility['capacity']) {
                throw new ValidationException($facility['name'] . ' holds up to ' . (int) $facility['capacity'] . ' people.');
            }
            if (!$me['employee_id']) {
                throw new ValidationException('Your account needs an employee record to book a room.');
            }
        }
        // FIN: the cost against the paying department's training budget.
        $cost = fin_round(max(0, $in['estimated_cost']));
        $department = $in['department_id'] ?: ($me['department_id'] ?? '');
        $reason = mb_substr($in['budget_reason'], 0, 500);
        $check = $cost > 0 && $department !== '' ? fin_budget_check((int) $start->format('Y'), $department, ['5800' => $cost]) : ['ok' => true, 'lines' => []];
        if (!$check['ok'] && !(hr_can('budget.override') && mb_strlen($reason) >= 10)) {
            throw new ValidationException('Over the FIN training budget: ' . fin_budget_summary($check) . '. ' . (hr_can('budget.override') ? 'Write the reason to approve it over budget.' : 'Ask Finance to raise the budget, or lower the cost.'));
        }
        if (!$check['ok'] && !hr_step_up_confirmed()) {
            throw new ValidationException('Confirm your identity before you create a session over budget.');
        }
        $id = hr_uuid();
        $approved = hr_can('facility.manage');
        $reservationId = erp_tx(static function () use ($id, $in, $facility, $startsAt, $endsAt, $capacity, $cost, $department, $check, $reason, $approved, $me) {
            $reservationId = null;
            if ($facility) {
                $reservationId = hr_uuid();
                hr_exec(
                    'INSERT INTO facility_reservations (reservation_id, facility_id, employee_id, purpose, start_at, end_at, attendees, status, requested_by, reviewed_by, reviewed_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$reservationId, $facility['facility_id'], $me['employee_id'], mb_substr('Training: ' . $in['title'], 0, 255), $startsAt, $endsAt, $capacity,
                     $approved ? 'Approved' : 'Pending', $me['user_id'], $approved ? $me['user_id'] : null, $approved ? date('Y-m-d H:i:s') : null]
                );
            }
            hr_exec(
                'INSERT INTO training_sessions (session_id, title, description, trainer, location, starts_at, ends_at, capacity, created_by, facility_id, facility_reservation_id, department_id, estimated_cost, budget_override_reason)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $in['title'], $in['description'] ?: null, $in['trainer'] ?: null, $in['location'] ?: ($facility['name'] ?? null), $startsAt, $endsAt, $capacity, $me['user_id'],
                 $facility['facility_id'] ?? null, $reservationId, $department ?: null, $cost, $check['ok'] ? null : $reason]
            );
            if ($cost > 0 && $department !== '') {
                fin_budget_record('training_sessions', $id, 'Committed', (int) substr($startsAt, 0, 4), $department, ['5800' => $cost]);
                if (!$check['ok']) {
                    fin_budget_override('training_sessions', $id, $department, $check, $reason);
                }
            }
            return $reservationId;
        });
        if ($facility && !$approved) {
            hr_notify_permission('facility.manage', null, 'facility_reservations', $reservationId, 'Room for a training session', $facility['name'] . ' on ' . hr_date($startsAt, 'M j') . ' ' . date('g:i A', strtotime($startsAt)) . ': ' . $in['title'] . '.');
        }
        return [$id, 'Session created.' . ($facility ? ' ' . $facility['name'] . ($approved ? ' is booked.' : ' is requested from the Administrative office.') : '')
            . ($cost > 0 ? ' ' . hr_money($cost) . ' is committed against the training budget.' : '') . ' Add participants next.'];
    }

    /**
     * Adds employees to the session and tells them. People on approved whole-day leave are left out (HR3).
     * Returns the flashes to show, each [type, message]; throws when the session would go over capacity.
     */
    public function addParticipants(array $session, array $ids): array
    {
        $flashes = [];
        // HR3: people on approved whole-day leave that day are not added.
        $onLeave = [];
        foreach ($ids as $k => $employeeId) {
            $check = wf_check($employeeId, $session['starts_at'], $session['ends_at']);
            if ($check['block']) {
                $onLeave[] = $check['block'];
                unset($ids[$k]);
            }
        }
        $ids = array_values($ids);
        if ($onLeave) {
            $flashes[] = ['warning', 'Not added: ' . implode(' ', $onLeave)];
        }
        $current = (int) hr_val('SELECT COUNT(*) FROM training_participants WHERE session_id = ?', [$session['session_id']]);
        if ($session['capacity'] && $current + count($ids) > (int) $session['capacity']) {
            $flashes[] = ['danger', 'That would exceed the session capacity of ' . (int) $session['capacity'] . '.'];
            return $flashes;
        }
        foreach ($ids as $employeeId) {
            if (hr_exec('INSERT IGNORE INTO training_participants (session_id, employee_id) SELECT ?, employee_id FROM employees WHERE employee_id = ?', [$session['session_id'], $employeeId])) {
                $userId = hr_val('SELECT user_id FROM employees WHERE employee_id = ?', [$employeeId]);
                if ($userId) {
                    hr_notify('employee', $userId, null, 'training_sessions', $session['session_id'], 'Training: ' . $session['title'], hr_datetime($session['starts_at']) . ' at ' . ($session['location'] ?: 'TBA'));
                }
            }
        }
        $conflicts = self::shiftConflicts($session, $ids);
        $flashes[] = [$conflicts ? 'warning' : 'success', count($ids) . ' participant(s) added.' . ($conflicts ? ' ' . count($conflicts) . ' of them have an HR3 shift at the same time: adjust their schedule or the session.' : '')];
        return $flashes;
    }

    public function removeParticipant(string $sessionId, string $employeeId): void
    {
        hr_exec('DELETE FROM training_participants WHERE session_id = ? AND employee_id = ?', [$sessionId, $employeeId]);
    }

    /** $attendance maps employee ids to Invited, Present or Absent; other values are skipped. */
    public function markAttendance(string $sessionId, array $attendance): void
    {
        foreach ($attendance as $employeeId => $value) {
            if (in_array($value, self::ATTENDANCE, true)) {
                hr_exec('UPDATE training_participants SET attendance = ? WHERE session_id = ? AND employee_id = ?', [$value, $sessionId, (string) $employeeId]);
            }
        }
    }

    /** Completes or cancels the session; cancelling releases its ADM room and FIN budget commitment. */
    public function close(array $session, string $action): void
    {
        erp_tx(static function () use ($action, $session) {
            hr_exec('UPDATE training_sessions SET status = ? WHERE session_id = ?', [$action === 'complete' ? 'Completed' : 'Cancelled', $session['session_id']]);
            if ($action === 'cancel') {
                // Release the ADM room and the FIN budget commitment.
                if ($session['facility_reservation_id']) {
                    hr_exec("UPDATE facility_reservations SET status = 'Cancelled', review_note = 'Training session cancelled' WHERE reservation_id = ? AND status IN ('Pending', 'Approved')", [$session['facility_reservation_id']]);
                }
                fin_budget_release('training_sessions', $session['session_id']);
            }
        });
    }

    public function participants(string $sessionId): array
    {
        return hr_all(
            "SELECT p.*, CONCAT(e.first_name, ' ', e.last_name) AS name, d.name AS department_name FROM training_participants p
               JOIN employees e ON e.employee_id = p.employee_id LEFT JOIN departments d ON d.department_id = e.department_id
              WHERE p.session_id = ? ORDER BY name",
            [$sessionId]
        );
    }

    /** Every session with its participant, attendance and rating counts: upcoming first, nearest first. */
    public function all(): array
    {
        return hr_all(
            "SELECT s.*, (SELECT COUNT(*) FROM training_participants p WHERE p.session_id = s.session_id) AS participants,
                    (SELECT COUNT(*) FROM training_participants p WHERE p.session_id = s.session_id AND p.attendance = 'Present') AS present,
                    (SELECT ROUND(AVG(p.rating), 1) FROM training_participants p WHERE p.session_id = s.session_id) AS avg_rating
               FROM training_sessions s ORDER BY s.starts_at < NOW(), ABS(TIMESTAMPDIFF(MINUTE, s.starts_at, NOW()))"
        );
    }

    /** HR3 shifts that overlap the session, per employee: [employee_id => "MORNING 08:00–15:00"]. */
    public static function shiftConflicts(array $session, array $employeeIds): array
    {
        if (!$employeeIds) {
            return [];
        }
        $start = strtotime($session['starts_at']);
        $end = strtotime($session['ends_at']);
        $marks = implode(',', array_fill(0, count($employeeIds), '?'));
        $rows = hr_all(
            'SELECT es.employee_id, es.work_date, s.name, s.start_time, s.end_time, s.is_overnight
               FROM employee_schedules es JOIN ' . "shifts s ON s.shift_id = es.shift_id
              WHERE es.work_date BETWEEN DATE_SUB(?, INTERVAL 1 DAY) AND ? AND es.employee_id IN ($marks)",
            [date('Y-m-d', $start), date('Y-m-d', $end), ...$employeeIds]
        );
        $conflicts = [];
        foreach ($rows as $row) {
            $shiftStart = strtotime($row['work_date'] . ' ' . $row['start_time']);
            $shiftEnd = strtotime($row['work_date'] . ' ' . $row['end_time']);
            if ($row['is_overnight'] || $shiftEnd <= $shiftStart) {
                $shiftEnd += 86400;
            }
            if ($start < $shiftEnd && $end > $shiftStart) {
                $conflicts[$row['employee_id']] = $row['name'] . ' ' . substr($row['start_time'], 0, 5) . '–' . substr($row['end_time'], 0, 5) . ' on ' . hr_date($row['work_date']);
            }
        }
        return $conflicts;
    }
}
