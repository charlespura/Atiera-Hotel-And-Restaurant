<?php

namespace App\Hr2\Training;

use App\Adm\Administrative\FacilityService;
use App\Exceptions\RuleViolation;
use App\Exceptions\StepUpRequired;
use App\Fin\Financials\BudgetGuard;
use App\Hr3\Staffing\Availability;
use App\Support\Db;
use App\Support\Format;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Str;

/** HR2 training sessions, with the shared ADM room, FIN budget, and HR3 availability rules. */
final class SessionService
{
    public const ATTENDANCE = ['Invited', 'Present', 'Absent'];

    public function __construct(
        private BudgetGuard $budgets,
        private Availability $availability,
        private Notifier $notifier,
    ) {}

    /** @return array<string, mixed>|null */
    public function find(string $sessionId): ?array
    {
        return Db::one('SELECT * FROM training_sessions WHERE session_id = ?', [$sessionId]);
    }

    /**
     * @param array<string, string|null> $me
     * @param array<mixed> $input
     * @return array{0: string, 1: string}
     */
    public function create(array $me, array $input, bool $canOverride, bool $stepUpConfirmed, bool $canBookFacilities): array
    {
        try {
            $start = Carbon::createFromFormat('Y-m-d\TH:i', (string) $input['starts_at']);
            $end = Carbon::createFromFormat('Y-m-d\TH:i', (string) $input['ends_at']);
        } catch (\Throwable) {
            throw new RuleViolation(__('Enter a title and an end time after the start time.'));
        }
        if (trim((string) $input['title']) === '' || ! $start || ! $end || $end <= $start) {
            throw new RuleViolation(__('Enter a title and an end time after the start time.'));
        }
        $startsAt = $start->format('Y-m-d H:i:00');
        $endsAt = $end->format('Y-m-d H:i:00');
        $capacity = ($input['capacity'] ?? '') !== '' ? (int) $input['capacity'] : null;
        $facility = null;
        if (($input['facility_id'] ?? '') !== '') {
            $facility = Db::one("SELECT * FROM facilities WHERE facility_id = ? AND type IN ('Room', 'Hall') AND is_active = 1", [$input['facility_id']]);
            if ($facility) {
                if ($clash = FacilityService::clash($facility['facility_id'], $startsAt, $endsAt)) {
                    throw new RuleViolation(__(':value1 is already booked then (:value2). Choose another room or time.', ['value1' => $facility['name'], 'value2' => $clash['purpose']]));
                }
                if ($capacity && $facility['capacity'] && $capacity > (int) $facility['capacity']) {
                    throw new RuleViolation(__(':value1 holds up to :value2 people.', ['value1' => $facility['name'], 'value2' => (int) $facility['capacity']]));
                }
                if (empty($me['employee_id'])) {
                    throw new RuleViolation(__('Your account needs an employee record to book a room.'));
                }
            }
        }

        $cost = $this->budgets->round(max(0, (float) ($input['estimated_cost'] ?? 0)));
        $departmentId = (string) (($input['department_id'] ?? '') ?: ($me['department_id'] ?? ''));
        $reason = mb_substr((string) ($input['budget_reason'] ?? ''), 0, 500);
        $check = $cost > 0 && $departmentId !== ''
            ? $this->budgets->check((int) $start->format('Y'), $departmentId, ['5800' => $cost])
            : ['ok' => true, 'lines' => []];
        if (! $check['ok'] && (! $canOverride || mb_strlen($reason) < 10)) {
            throw new RuleViolation(__('Over the FIN training budget: :value1. :value2', ['value1' => $this->budgets->summary($check), 'value2' => $canOverride ? 'Write the reason to approve it over budget.' : 'Ask Finance to raise the budget, or lower the cost.']));
        }
        if (! $check['ok'] && ! $stepUpConfirmed) {
            throw new StepUpRequired('Confirm your identity before you create a session over budget.');
        }

        $sessionId = (string) Str::uuid();
        $facilityName = $facility['name'] ?? null;
        $approved = $canBookFacilities;
        $reservationId = Db::tx(function () use ($sessionId, $input, $facility, $facilityName, $startsAt, $endsAt, $capacity, $cost, $departmentId, $check, $reason, $approved, $me): ?string {
            $reservationId = null;
            if ($facility) {
                $reservationId = (string) Str::uuid();
                LaravelDB::table('facility_reservations')->insert([
                    'reservation_id' => $reservationId, 'facility_id' => $facility['facility_id'], 'employee_id' => $me['employee_id'],
                    'purpose' => mb_substr('Training: '.$input['title'], 0, 255), 'start_at' => $startsAt, 'end_at' => $endsAt,
                    'attendees' => $capacity, 'status' => $approved ? 'Approved' : 'Pending', 'requested_by' => $me['user_id'],
                    'reviewed_by' => $approved ? $me['user_id'] : null, 'reviewed_at' => $approved ? now()->toDateTimeString() : null,
                ]);
            }
            LaravelDB::table('training_sessions')->insert([
                'session_id' => $sessionId, 'title' => mb_substr(trim((string) $input['title']), 0, 200),
                'description' => ($input['description'] ?? '') ?: null, 'trainer' => ($input['trainer'] ?? '') ?: null,
                'location' => ($input['location'] ?? '') ?: $facilityName, 'starts_at' => $startsAt, 'ends_at' => $endsAt,
                'capacity' => $capacity, 'created_by' => $me['user_id'], 'facility_id' => $facility['facility_id'] ?? null,
                'facility_reservation_id' => $reservationId, 'department_id' => $departmentId ?: null,
                'estimated_cost' => $cost, 'budget_override_reason' => $check['ok'] ? null : $reason,
            ]);
            if ($cost > 0 && $departmentId !== '') {
                $year = (int) substr($startsAt, 0, 4);
                $this->budgets->record('training_sessions', $sessionId, 'Committed', $year, $departmentId, ['5800' => $cost]);
                if (! $check['ok']) {
                    $this->budgets->override('training_sessions', $sessionId, $departmentId, $check, $reason, $me);
                }
            }

            return $reservationId;
        });

        if ($facility && ! $approved) {
            $this->notifier->permission('facility.manage', null, 'facility_reservations', (string) $reservationId,
                'Room for a training session', $facilityName.' on '.$start->format('M j g:i A').': '.$input['title'].'.');
        }

        return [$sessionId, 'Session created.'.($facility ? ' '.$facilityName.($approved ? ' is booked.' : ' is requested from the Administrative office.') : '')
            .($cost > 0 ? ' '.Format::money($cost).' is committed against the training budget.' : '').' Add participants next.'];
    }

    /**
     * @param array<string, mixed> $session
     * @param array<mixed> $ids
     * @return list<array{0: string, 1: string}>
     */
    public function addParticipants(array $session, array $ids): array
    {
        $flashes = [];
        $eligible = [];
        $onLeave = [];
        foreach (array_values(array_unique(array_filter($ids, 'is_string'))) as $employeeId) {
            $employee = Db::one('SELECT employee_id, first_name, last_name FROM employees WHERE employee_id = ? AND status IN (1, 2)', [$employeeId]);
            if (! $employee) {
                continue;
            }
            $name = trim($employee['first_name'].' '.$employee['last_name']);
            $check = $this->availability->check($employeeId, $session['starts_at'], $session['ends_at'], $name);
            if ($check['block']) {
                $onLeave[] = $check['block'];
            } else {
                $eligible[] = $employeeId;
            }
        }
        if ($onLeave) {
            $flashes[] = ['warning', 'Not added: '.implode(' ', $onLeave)];
        }
        $current = (int) Db::val('SELECT COUNT(*) FROM training_participants WHERE session_id = ?', [$session['session_id']]);
        if ($session['capacity'] && $current + count($eligible) > (int) $session['capacity']) {
            $flashes[] = ['danger', 'That would exceed the session capacity of '.(int) $session['capacity'].'.'];

            return $flashes;
        }
        $added = 0;
        foreach ($eligible as $employeeId) {
            $inserted = Db::exec('INSERT IGNORE INTO training_participants (session_id, employee_id) SELECT ?, employee_id FROM employees WHERE employee_id = ? AND status IN (1, 2)',
                [$session['session_id'], $employeeId]);
            if ($inserted > 0) {
                $added++;
                $userId = Db::val('SELECT user_id FROM employees WHERE employee_id = ?', [$employeeId]);
                if ($userId) {
                    $this->notifier->user('employee', (string) $userId, null, 'training_sessions', $session['session_id'],
                        'Training: '.$session['title'], Carbon::parse($session['starts_at'])->format('M j, Y g:i A').' at '.($session['location'] ?: 'TBA'));
                }
            }
        }
        $conflicts = self::shiftConflicts($session, $eligible);
        $flashes[] = [$conflicts ? 'warning' : 'success', $added.' participant(s) added.'.($conflicts ? ' '.count($conflicts).' of them have an HR3 shift at the same time: adjust their schedule or the session.' : '')];

        return $flashes;
    }

    public function removeParticipant(string $sessionId, string $employeeId): void
    {
        Db::exec('DELETE FROM training_participants WHERE session_id = ? AND employee_id = ?', [$sessionId, $employeeId]);
    }

    /** @param array<mixed> $attendance */
    public function markAttendance(string $sessionId, array $attendance): void
    {
        foreach ($attendance as $employeeId => $value) {
            if (in_array($value, self::ATTENDANCE, true)) {
                Db::exec('UPDATE training_participants SET attendance = ? WHERE session_id = ? AND employee_id = ?', [$value, $sessionId, (string) $employeeId]);
            }
        }
    }

    /** @param array<string, mixed> $session */
    public function close(array $session, string $action): void
    {
        Db::tx(function () use ($session, $action): void {
            LaravelDB::table('training_sessions')->where('session_id', $session['session_id'])
                ->update(['status' => $action === 'complete' ? 'Completed' : 'Cancelled']);
            if ($action === 'cancel') {
                if ($session['facility_reservation_id']) {
                    LaravelDB::table('facility_reservations')->where('reservation_id', $session['facility_reservation_id'])
                        ->whereIn('status', ['Pending', 'Approved'])->update(['status' => 'Cancelled', 'review_note' => 'Training session cancelled']);
                }
                $this->budgets->release('training_sessions', $session['session_id']);
            }
        });
    }

    /** @return list<array<string, mixed>> */
    public function participants(string $sessionId): array
    {
        return Db::all("SELECT p.*, CONCAT(e.first_name, ' ', e.last_name) AS name, d.name AS department_name FROM training_participants p
            JOIN employees e ON e.employee_id = p.employee_id LEFT JOIN departments d ON d.department_id = e.department_id
            WHERE p.session_id = ? ORDER BY name", [$sessionId]);
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return Db::all("SELECT s.*, (SELECT COUNT(*) FROM training_participants p WHERE p.session_id = s.session_id) AS participants,
            (SELECT COUNT(*) FROM training_participants p WHERE p.session_id = s.session_id AND p.attendance = 'Present') AS present,
            (SELECT ROUND(AVG(p.rating), 1) FROM training_participants p WHERE p.session_id = s.session_id) AS avg_rating
            FROM training_sessions s ORDER BY s.starts_at < NOW(), ABS(TIMESTAMPDIFF(MINUTE, s.starts_at, NOW()))");
    }

    /**
     * @param list<string> $employeeIds @return array<string, string>
     * @param array<string, mixed> $session
     * @return array<array-key, string>
     */
    public static function shiftConflicts(array $session, array $employeeIds): array
    {
        if ($employeeIds === []) {
            return [];
        }
        $start = strtotime($session['starts_at']);
        $end = strtotime($session['ends_at']);
        $marks = implode(',', array_fill(0, count($employeeIds), '?'));
        $rows = Db::all('SELECT es.employee_id, es.work_date, s.name, s.start_time, s.end_time, s.is_overnight
            FROM employee_schedules es JOIN shifts s ON s.shift_id = es.shift_id
            WHERE es.work_date BETWEEN DATE_SUB(?, INTERVAL 1 DAY) AND ? AND es.employee_id IN ('.$marks.')',
            [date('Y-m-d', $start), date('Y-m-d', $end), ...$employeeIds]);
        $conflicts = [];
        foreach ($rows as $row) {
            $shiftStart = strtotime($row['work_date'].' '.$row['start_time']);
            $shiftEnd = strtotime($row['work_date'].' '.$row['end_time']);
            if ($row['is_overnight'] || $shiftEnd <= $shiftStart) {
                $shiftEnd += 86400;
            }
            if ($start < $shiftEnd && $end > $shiftStart) {
                $conflicts[$row['employee_id']] = $row['name'].' '.substr($row['start_time'], 0, 5).'–'.substr($row['end_time'], 0, 5).' on '.Carbon::parse($row['work_date'])->format('M j');
            }
        }

        return $conflicts;
    }

    /** @return array<string, mixed>|null the supplier bill raised for a session's cost, unless void */
    public function bill(string $sessionId): ?array
    {
        return Db::one("SELECT bill_no, gross_amount, status FROM fin_bills WHERE training_session_id = ? AND status <> 'Void' LIMIT 1", [$sessionId]);
    }

    /** @return array<string, mixed>|null the room or hall booked for a session */
    public function facilityReservation(string $reservationId): ?array
    {
        return Db::one('SELECT r.status, f.name FROM facility_reservations r JOIN facilities f ON f.facility_id = r.facility_id WHERE r.reservation_id = ?', [$reservationId]);
    }

    /** @return array<int, array<string, mixed>> active and on-leave employees with their department */
    public function activeEmployees(): array
    {
        return Db::all("SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name, department_id FROM employees WHERE status IN (1, 2) ORDER BY first_name, last_name");
    }

    /** @return array<int, array<string, mixed>> active rooms and halls a session can use */
    public function trainingRooms(): array
    {
        return Db::all("SELECT facility_id, name, capacity FROM facilities WHERE type IN ('Room', 'Hall') AND is_active = 1 ORDER BY name");
    }
}
