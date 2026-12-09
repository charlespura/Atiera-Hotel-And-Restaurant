<?php

namespace App\Adm\Administrative;

use App\Support\Db;
use Carbon\CarbonImmutable;

/** One reservation calendar shared by ADM facilities, CORE2 banquets, and HR2 training. */
final class FacilityService
{
    /** The approved booking that overlaps [start, end), if any. */
    public static function clash(string $facilityId, string $start, string $end, string $exceptId = ''): ?array
    {
        $reservation = Db::one(
            "SELECT r.*, e.first_name, e.last_name
               FROM facility_reservations r LEFT JOIN employees e ON e.employee_id = r.employee_id
              WHERE r.facility_id = ? AND r.status = 'Approved'
                AND r.start_at < ? AND r.end_at > ? AND r.reservation_id <> ?
              LIMIT 1",
            [$facilityId, $end, $start, $exceptId],
        );

        if ($reservation !== null) {
            $reservation['name'] = trim((string) ($reservation['first_name'] ?? '') . ' ' . (string) ($reservation['last_name'] ?? ''));
        }

        return $reservation;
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
            $reservation['name'] = trim((string) ($reservation['first_name'] ?? '') . ' ' . (string) ($reservation['last_name'] ?? ''));
            $byDay[substr((string) $reservation['start_at'], 0, 10)][] = $reservation;
        }

        return $byDay;
    }

    /** "Mon, Dec 21 · 9:00 AM – 10:00 AM" for a reservation. */
    public static function span(array $reservation): string
    {
        $start = CarbonImmutable::parse((string) $reservation['start_at']);
        $end = CarbonImmutable::parse((string) $reservation['end_at']);

        return $start->format('D, M j') . ' · ' . $start->format('g:i A') . ' – ' . $end->format('g:i A');
    }
}
