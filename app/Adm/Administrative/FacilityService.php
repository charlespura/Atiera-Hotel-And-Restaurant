<?php

namespace Atiera\Adm\Administrative;

use Atiera\Exceptions\ValidationException;

/**
 * ADM Facilities: booking rooms, halls and equipment (refused when it overlaps an approved booking or exceeds the
 * capacity), approving and rejecting bookings, and the facility list. Halls are shared with CORE2 banquets.
 */
final class FacilityService
{
    /** The approved booking that overlaps [start, end) on this facility, if any. */
    public static function clash(string $facilityId, string $start, string $end, string $exceptId = ''): ?array
    {
        return hr_one(
            "SELECT r.*, CONCAT(e.first_name, ' ', e.last_name) AS name FROM facility_reservations r JOIN employees e ON e.employee_id = r.employee_id
                        WHERE r.facility_id = ? AND r.status = 'Approved' AND r.start_at < ? AND r.end_at > ? AND r.reservation_id <> ? LIMIT 1",
            [$facilityId, $end, $start, $exceptId]
        );
    }

    /** "Mon, Dec 21 · 9:00 AM – 10:00 AM" for a booking. */
    public static function span(array $r): string
    {
        return hr_date($r['start_at'], 'D, M j') . ' · ' . date('g:i A', strtotime($r['start_at'])) . ' – ' . date('g:i A', strtotime($r['end_at']));
    }

    /**
     * Books a facility for $me. Facility managers' own bookings ($autoApprove) are approved at once; others wait
     * for approval and the managers are told. Returns the message to show.
     */
    public function reserve(array $me, bool $autoApprove, string $facilityId, ?string $date, string $startTime, string $endTime, string $attendees, string $purpose): string
    {
        $facility = hr_one('SELECT * FROM facilities WHERE facility_id = ? AND is_active = 1', [$facilityId]);
        $start = $date && preg_match('/^\d{2}:\d{2}$/', $startTime) ? "$date " . $startTime . ':00' : null;
        $end = $date && preg_match('/^\d{2}:\d{2}$/', $endTime) ? "$date " . $endTime . ':00' : null;
        $attendees = $attendees !== '' ? max(1, (int) $attendees) : null;
        $purpose = mb_substr($purpose, 0, 255);
        $clash = $facility && $start && $end ? self::clash($facility['facility_id'], $start, $end) : null;
        if (empty($me['employee_id'])) {
            throw new ValidationException('Your account is not linked to an employee record. Please contact HR.');
        } elseif (!$facility) {
            throw new ValidationException('Choose a facility.');
        } elseif (!$start || !$end || $end <= $start) {
            throw new ValidationException('Enter the date and a start time before the end time.');
        } elseif (strtotime($start) < time()) {
            throw new ValidationException('Choose a time in the future.');
        } elseif ($purpose === '') {
            throw new ValidationException('Enter what the booking is for.');
        } elseif ($attendees && $facility['capacity'] && $attendees > (int) $facility['capacity']) {
            throw new ValidationException($facility['name'] . ' holds up to ' . (int) $facility['capacity'] . ' people.');
        } elseif ($clash) {
            throw new ValidationException($facility['name'] . ' is already booked ' . self::span($clash) . ' for ' . $clash['purpose'] . '.');
        }
        $id = hr_uuid();
        hr_exec(
            'INSERT INTO facility_reservations (reservation_id, facility_id, employee_id, purpose, start_at, end_at, attendees, status, requested_by, reviewed_by, reviewed_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $facility['facility_id'], $me['employee_id'], $purpose, $start, $end, $attendees, $autoApprove ? 'Approved' : 'Pending', $me['user_id'],
             $autoApprove ? $me['user_id'] : null, $autoApprove ? date('Y-m-d H:i:s') : null]
        );
        if (!$autoApprove) {
            hr_notify_permission(
                'facility.manage',
                null,
                'facility_reservations',
                $id,
                'Facility reservation',
                $me['name'] . ' wants ' . $facility['name'] . ' on ' . hr_date($start, 'M j') . ' ' . date('g:i A', strtotime($start)) . '–' . date('g:i A', strtotime($end)) . ': ' . $purpose . '.'
            );
        }
        return $facility['name'] . ($autoApprove ? ' booked.' : ' requested. You will be notified when it is approved.');
    }

    /** Cancels a pending or approved booking: the requester's own, or any for facility managers (code 1 when it cannot be). */
    public function cancel(string $reservationId, ?string $employeeId, bool $canManage): void
    {
        $r = hr_one('SELECT * FROM facility_reservations WHERE reservation_id = ?', [$reservationId]);
        if (!$r || !in_array($r['status'], ['Pending', 'Approved'], true) || ($r['employee_id'] !== $employeeId && !$canManage)) {
            throw new ValidationException('This booking cannot be cancelled.', 1);
        }
        hr_exec("UPDATE facility_reservations SET status = 'Cancelled' WHERE reservation_id = ?", [$r['reservation_id']]);
    }

    /**
     * Approves ($approve) or rejects a pending booking (approving re-checks for clashes; rejecting needs a note) and
     * tells the requester. Returns the new status. Code 1 when it is no longer pending.
     */
    public function review(string $reservationId, bool $approve, string $note, string $userId): string
    {
        $r = hr_one("SELECT r.*, f.name AS facility, e.user_id FROM facility_reservations r JOIN facilities f ON f.facility_id = r.facility_id
                       JOIN employees e ON e.employee_id = r.employee_id WHERE r.reservation_id = ?", [$reservationId]);
        $note = mb_substr($note, 0, 500);
        $clash = $r && $approve ? self::clash($r['facility_id'], $r['start_at'], $r['end_at'], $r['reservation_id']) : null;
        if (!$r || $r['status'] !== 'Pending') {
            throw new ValidationException('This booking is no longer pending.', 1);
        } elseif ($clash) {
            throw new ValidationException('It clashes with ' . $clash['name'] . "'s approved booking (" . self::span($clash) . '). Reject it or ask them to change the time.');
        } elseif (!$approve && $note === '') {
            throw new ValidationException('Add a short note so the requester knows why it was rejected.');
        }
        $status = $approve ? 'Approved' : 'Rejected';
        hr_exec(
            "UPDATE facility_reservations SET status = ?, reviewed_by = ?, reviewed_at = NOW(), review_note = ? WHERE reservation_id = ? AND status = 'Pending'",
            [$status, $userId, $note ?: null, $r['reservation_id']]
        );
        hr_audit('adm.facility.' . ($approve ? 'approve' : 'reject'), ['reservation_id' => $r['reservation_id'], 'facility' => $r['facility']], $r['user_id']);
        if ($r['user_id']) {
            hr_notify(
                'employee',
                $r['user_id'],
                null,
                'facility_reservations',
                $r['reservation_id'],
                $r['facility'] . ' booking ' . strtolower($status),
                self::span($r) . ' was ' . strtolower($status) . ($note ? ": $note" : '.')
            );
        }
        return $status;
    }

    /** Adds or updates a facility ($id '' adds; $in: name, type, location, capacity, description, is_active). */
    public function save(string $id, array $in): void
    {
        $name = mb_substr($in['name'], 0, 128);
        $type = $in['type'];
        $old = $id !== '' ? $this->find($id) : null;
        if ($name === '') {
            throw new ValidationException('Enter the facility name.');
        } elseif (!hr_configurable_type_is_active('facility_type', $type) && (!$old || $old['type'] !== $type)) {
            throw new ValidationException('Choose an active facility type.');
        } elseif (hr_val('SELECT 1 FROM facilities WHERE name = ? AND facility_id <> ?', [$name, $id])) {
            throw new ValidationException('A facility with that name already exists.');
        }
        $values = [$name, $type, $in['location'] ?: null, $in['capacity'] !== '' ? max(1, (int) $in['capacity']) : null, mb_substr($in['description'], 0, 500) ?: null, $in['is_active'] === '0' ? 0 : 1];
        if ($old) {
            hr_exec('UPDATE facilities SET name = ?, type = ?, location = ?, capacity = ?, description = ?, is_active = ? WHERE facility_id = ?', [...$values, $id]);
        } else {
            hr_exec('INSERT INTO facilities (facility_id, name, type, location, capacity, description, is_active) VALUES (?, ?, ?, ?, ?, ?, ?)', [hr_uuid(), ...$values]);
        }
    }

    public function find(string $facilityId): ?array
    {
        return hr_one('SELECT * FROM facilities WHERE facility_id = ?', [$facilityId]);
    }

    /** Every facility, active ones first. */
    public function all(): array
    {
        return hr_all('SELECT * FROM facilities ORDER BY is_active DESC, FIELD(type, "Hall", "Room", "Equipment", "Vehicle"), name');
    }

    /** Pending and approved bookings in the 7 days from $from, by day. */
    public function week(string $from): array
    {
        $schedule = hr_all("SELECT r.*, f.name AS facility, CONCAT(e.first_name, ' ', e.last_name) AS name
                              FROM facility_reservations r JOIN facilities f ON f.facility_id = r.facility_id JOIN employees e ON e.employee_id = r.employee_id
                             WHERE r.status IN ('Pending', 'Approved') AND r.start_at >= ? AND r.start_at < DATE_ADD(?, INTERVAL 7 DAY)
                             ORDER BY r.start_at", [$from, $from]);
        $byDay = [];
        foreach ($schedule as $r) {
            $byDay[substr($r['start_at'], 0, 10)][] = $r;
        }
        return $byDay;
    }

    public function mine(string $employeeId): array
    {
        return hr_all("SELECT r.*, f.name AS facility FROM facility_reservations r JOIN facilities f ON f.facility_id = r.facility_id
                        WHERE r.employee_id = ? ORDER BY r.start_at DESC", [$employeeId]);
    }

    /** Pending bookings to approve, each with the approved booking it clashes with ('clash'). */
    public function queue(): array
    {
        $queue = hr_all("SELECT r.*, f.name AS facility, f.capacity, CONCAT(e.first_name, ' ', e.last_name) AS name, d.name AS department_name
                           FROM facility_reservations r JOIN facilities f ON f.facility_id = r.facility_id JOIN employees e ON e.employee_id = r.employee_id
                           LEFT JOIN departments d ON d.department_id = e.department_id
                          WHERE r.status = 'Pending' ORDER BY r.start_at");
        foreach ($queue as &$q) {
            $q['clash'] = self::clash($q['facility_id'], $q['start_at'], $q['end_at'], $q['reservation_id']);
        }
        unset($q);
        return $queue;
    }
}
