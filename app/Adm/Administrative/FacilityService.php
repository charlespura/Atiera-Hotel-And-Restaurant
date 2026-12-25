<?php

namespace App\Adm\Administrative;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Notifications\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Str;

/** One reservation calendar shared by ADM facilities, CORE2 banquets, and HR2 training. */
final class FacilityService
{
    public function __construct(private Notifier $notifier, private AuditTrail $audit) {}

    /**
     * The approved booking that overlaps [start, end), if any.
     *
     * @return array<mixed>|null
     */
    public static function clash(string $facilityId, string $start, string $end, string $exceptId = '', bool $lock = false): ?array
    {
        $query = LaravelDB::table('facility_reservations as r')
            ->leftJoin('employees as e', 'e.employee_id', '=', 'r.employee_id')
            ->where('r.facility_id', $facilityId)->where('r.status', 'Approved')
            ->where('r.start_at', '<', $end)->where('r.end_at', '>', $start)
            ->where('r.reservation_id', '<>', $exceptId)
            ->orderBy('r.start_at')->orderBy('r.reservation_id');
        if ($lock) {
            $query->lockForUpdate();
        }
        $reservation = $query->first(['r.*', 'e.first_name', 'e.last_name']);

        return $reservation ? self::withName((array) $reservation) : null;
    }

    /**
     * Pending and approved bookings in the seven days from $from, grouped by calendar date.
     * Banquets appear here because confirmation writes the same facility_reservations row as ADM.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function week(string $from): array
    {
        $start = CarbonImmutable::parse($from)->startOfDay();
        $end = $start->addDays(7);
        $schedule = Db::all(
            "SELECT r.*, f.name AS facility, e.first_name, e.last_name
               FROM facility_reservations r
               JOIN facilities f ON f.facility_id = r.facility_id
               LEFT JOIN employees e ON e.employee_id = r.employee_id
              WHERE r.status IN ('Pending', 'Approved') AND r.start_at >= ? AND r.start_at < ?
              ORDER BY r.start_at",
            [$start->toDateTimeString(), $end->toDateTimeString()],
        );

        $byDay = [];
        foreach ($schedule as $reservation) {
            $byDay[substr((string) $reservation['start_at'], 0, 10)][] = self::withName($reservation);
        }

        return $byDay;
    }

    /**
     * @param array<string, string|null> $actor
     * @param array<mixed> $input
     */
    public function reserve(array $actor, bool $autoApprove, array $input): string
    {
        if (empty($actor['employee_id'])) {
            throw new RuleViolation(__('Your account is not linked to an employee record. Please contact HR.'));
        }

        return Db::tx(function () use ($actor, $autoApprove, $input): string {
            $facility = LaravelDB::table('facilities')->where('facility_id', $input['facility_id'])->where('is_active', 1)
                ->lockForUpdate()->first();
            if ($facility === null) {
                throw new RuleViolation(__('Choose a facility.'));
            }

            $start = $input['date'].' '.$input['start_time'].':00';
            $end = $input['date'].' '.$input['end_time'].':00';
            if ($end <= $start) {
                throw new RuleViolation(__('Enter the date and a start time before the end time.'));
            }
            if (CarbonImmutable::parse($start)->isPast()) {
                throw new RuleViolation(__('Choose a time in the future.'));
            }
            $attendees = $input['attendees'] ?? null;
            if ($attendees && $facility->capacity && $attendees > $facility->capacity) {
                throw new RuleViolation(__(':value1 holds up to :value2 people.', ['value1' => $facility->name, 'value2' => $facility->capacity]));
            }
            if ($clash = self::clash($facility->facility_id, $start, $end, lock: true)) {
                throw new RuleViolation(__(':value1 is already booked :value2 for :value3.', ['value1' => $facility->name, 'value2' => self::span($clash), 'value3' => $clash['purpose']]));
            }

            $id = (string) Str::uuid();
            LaravelDB::table('facility_reservations')->insert([
                'reservation_id' => $id,
                'facility_id' => $facility->facility_id,
                'employee_id' => $actor['employee_id'],
                'purpose' => $input['purpose'],
                'start_at' => $start,
                'end_at' => $end,
                'attendees' => $attendees,
                'status' => $autoApprove ? 'Approved' : 'Pending',
                'requested_by' => $actor['user_id'],
                'reviewed_by' => $autoApprove ? $actor['user_id'] : null,
                'reviewed_at' => $autoApprove ? now()->toDateTimeString() : null,
            ]);
            if (! $autoApprove) {
                $this->notifier->permission(
                    'facility.manage', null, 'facility_reservations', $id, 'Facility reservation',
                    $actor['name'].' wants '.$facility->name.' on '.CarbonImmutable::parse($start)->format('M j g:i A')
                        .'–'.CarbonImmutable::parse($end)->format('g:i A').': '.$input['purpose'].'.',
                );
            }

            return $facility->name.($autoApprove ? ' booked.' : ' requested. You will be notified when it is approved.');
        });
    }

    public function cancel(string $id, ?string $employeeId, bool $canManage): void
    {
        $booking = LaravelDB::table('facility_reservations')->where('reservation_id', $id)
            ->whereIn('status', ['Pending', 'Approved']);
        if (! $canManage) {
            $booking->where('employee_id', $employeeId ?? '');
        }
        if (! $booking->update(['status' => 'Cancelled'])) {
            throw new RuleViolation(__('This booking cannot be cancelled.'));
        }
    }

    public function review(string $id, bool $approve, ?string $note, string $userId): string
    {
        return Db::tx(function () use ($id, $approve, $note, $userId): string {
            $facilityId = LaravelDB::table('facility_reservations')->where('reservation_id', $id)->value('facility_id');
            $facility = LaravelDB::table('facilities')->where('facility_id', $facilityId)->lockForUpdate()->first();
            $booking = LaravelDB::table('facility_reservations')->where('reservation_id', $id)->lockForUpdate()->first();
            if (! $facility || ! $booking || $booking->status !== 'Pending') {
                throw new RuleViolation(__('This booking is no longer pending.'));
            }
            if ($approve && ($clash = self::clash($booking->facility_id, $booking->start_at, $booking->end_at, $id, true))) {
                throw new RuleViolation(__('It clashes with :value1\'s approved booking (:value2). Reject it or ask them to change the time.', ['value1' => $clash['name'], 'value2' => self::span($clash)]));
            }
            if (! $approve && ($note === null || $note === '')) {
                throw new RuleViolation(__('Add a short note so the requester knows why it was rejected.'));
            }

            $status = $approve ? 'Approved' : 'Rejected';
            LaravelDB::table('facility_reservations')->where('reservation_id', $id)->update([
                'status' => $status,
                'reviewed_by' => $userId,
                'reviewed_at' => now()->toDateTimeString(),
                'review_note' => $note,
            ]);
            $recipient = LaravelDB::table('employees')->where('employee_id', $booking->employee_id)->value('user_id');
            $this->audit->log('adm.facility.'.($approve ? 'approve' : 'reject'), [
                'reservation_id' => $id, 'facility' => $facility->name,
            ], ['target_user_id' => $recipient]);
            if ($recipient) {
                $this->notifier->user(
                    'employee', $recipient, null, 'facility_reservations', $id, $facility->name.' booking '.strtolower($status),
                    self::span((array) $booking).' was '.strtolower($status).($note ? ': '.$note : '.'),
                );
            }

            return $status;
        });
    }

    /** @param array<mixed> $values */
    public function save(?string $id, array $values): void
    {
        $existing = $id !== null ? $this->find($id) : null;
        if ($id !== null && ! $existing) {
            throw new RuleViolation(__('Choose a facility.'));
        }
        if (! in_array($values['type'], $this->types(), true) && ($existing['type'] ?? null) !== $values['type']) {
            throw new RuleViolation(__('Choose an active facility type.'));
        }
        $duplicate = LaravelDB::table('facilities')->where('name', $values['name'])->where('facility_id', '<>', $id ?? '');
        if ($duplicate->exists()) {
            throw new RuleViolation(__('A facility with that name already exists.'));
        }
        if ($id === null) {
            LaravelDB::table('facilities')->insert($values + ['facility_id' => (string) Str::uuid()]);
        } else {
            LaravelDB::table('facilities')->where('facility_id', $id)->update($values);
        }
    }

    /** @return array<string, mixed>|null */
    public function find(string $id): ?array
    {
        return Db::one('SELECT * FROM facilities WHERE facility_id = ?', [$id]);
    }

    /** @return list<mixed> */
    public function types(): array
    {
        return array_column(Db::all(
            "SELECT name FROM hr_configurable_types WHERE group_key = 'facility_type' AND is_active = 1 ORDER BY sort_order, name",
        ), 'name');
    }

    /** @return list<array<string, mixed>> */
    public function facilities(bool $includeInactive): array
    {
        $filter = $includeInactive ? '' : 'WHERE is_active = 1';

        return Db::all("SELECT * FROM facilities $filter ORDER BY is_active DESC,
            CASE type WHEN 'Hall' THEN 1 WHEN 'Room' THEN 2 WHEN 'Equipment' THEN 3 WHEN 'Vehicle' THEN 4 ELSE 0 END, name");
    }

    /** @return list<array<string, mixed>> */
    public function mine(?string $employeeId): array
    {
        return Db::all('SELECT r.*, f.name AS facility FROM facility_reservations r
            JOIN facilities f ON f.facility_id = r.facility_id WHERE r.employee_id = ? ORDER BY r.start_at DESC', [$employeeId]);
    }

    /** @return list<array<mixed>> */
    public function queue(): array
    {
        $rows = Db::all("SELECT r.*, f.name AS facility, f.capacity, e.first_name, e.last_name, d.name AS department_name
            FROM facility_reservations r JOIN facilities f ON f.facility_id = r.facility_id
            JOIN employees e ON e.employee_id = r.employee_id LEFT JOIN departments d ON d.department_id = e.department_id
            WHERE r.status = 'Pending' ORDER BY r.start_at");

        return array_map(static function (array $row): array {
            return self::withName($row) + ['clash' => self::clash($row['facility_id'], $row['start_at'], $row['end_at'], $row['reservation_id'])];
        }, $rows);
    }

    /**
     * @param array<mixed> $row
     * @return array<mixed>
     */
    private static function withName(array $row): array
    {
        $row['name'] = trim(($row['first_name'] ?? '').' '.($row['last_name'] ?? ''));
        unset($row['first_name'], $row['last_name']);

        return $row;
    }

    /**
     * "Mon, Dec 21 · 9:00 AM – 10:00 AM" for a reservation.
     *
     * @param array<mixed> $reservation
     */
    public static function span(array $reservation): string
    {
        $start = CarbonImmutable::parse((string) $reservation['start_at']);
        $end = CarbonImmutable::parse((string) $reservation['end_at']);

        return $start->format('D, M j').' · '.$start->format('g:i A').' – '.$end->format('g:i A');
    }
}
