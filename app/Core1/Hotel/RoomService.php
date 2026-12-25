<?php

namespace App\Core1\Hotel;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use DateTimeImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Str;

final class RoomService
{
    public function __construct(private AuditTrail $audit) {}

    /** @return array<string, array<mixed>> */
    public function board(string $today): array
    {
        $rooms = Db::all(
            "SELECT rm.room_no, rm.floor, rm.housekeeping_status, rm.status_note, t.name AS type_name, t.code,
                    stay.reservation_id, CONCAT(guest.first_name, ' ', guest.last_name) AS guest,
                    stay.departure, CONCAT(arriving_guest.first_name, ' ', arriving_guest.last_name) AS arriving
               FROM hotel_rooms rm JOIN hotel_room_types t ON t.type_id = rm.type_id
               LEFT JOIN hotel_reservations stay ON stay.reservation_id = (
                   SELECT r.reservation_id FROM hotel_reservations r WHERE r.room_id = rm.room_id AND r.status = 'Checked in'
                   ORDER BY r.arrival, r.reservation_id LIMIT 1
               )
               LEFT JOIN hotel_guests guest ON guest.guest_id = stay.guest_id
               LEFT JOIN hotel_reservations arrival ON arrival.reservation_id = (
                   SELECT r.reservation_id FROM hotel_reservations r
                    WHERE r.room_id = rm.room_id AND r.status = 'Confirmed' AND r.arrival = ?
                    ORDER BY r.reservation_id LIMIT 1
               )
               LEFT JOIN hotel_guests arriving_guest ON arriving_guest.guest_id = arrival.guest_id
              WHERE rm.is_active = 1 ORDER BY rm.floor, rm.room_no",
            [$today],
        );
        $counts = ['Occupied' => 0, 'Vacant ready' => 0, 'Dirty' => 0, 'Out of order' => 0];
        $floors = [];
        foreach ($rooms as $room) {
            $state = match (true) {
                $room['reservation_id'] !== null => 'Occupied',
                $room['housekeeping_status'] === 'Out of order' => 'Out of order',
                $room['housekeeping_status'] === 'Dirty' => 'Dirty',
                default => 'Vacant ready',
            };
            $counts[$state]++;
            $floors[$room['floor']][] = $room + ['state' => $state];
        }

        $start = new DateTimeImmutable($today);
        $end = $start->modify('+7 days')->format('Y-m-d');
        $capacity = max(1, count($rooms));
        $stays = Db::all(
            "SELECT arrival, departure FROM hotel_reservations WHERE status IN ('Confirmed', 'Checked in')
                AND arrival < ? AND departure > ?",
            [$end, $today],
        );
        $arrivals = array_column(Db::all(
            "SELECT arrival, COUNT(*) AS total FROM hotel_reservations
                WHERE status = 'Confirmed' AND arrival >= ? AND arrival < ? GROUP BY arrival",
            [$today, $end],
        ), 'total', 'arrival');
        $forecast = [];
        for ($day = 0; $day < 7; $day++) {
            $date = $start->modify("+$day day")->format('Y-m-d');
            $sold = count(array_filter($stays, static fn (array $stay): bool => $stay['arrival'] <= $date && $stay['departure'] > $date));
            $forecast[] = [
                'date' => $date, 'arrivals' => (int) ($arrivals[$date] ?? 0), 'sold' => $sold,
                'rooms' => $capacity, 'pct' => (int) round($sold / $capacity * 100),
            ];
        }

        return [
            'counts' => $counts,
            'floors' => array_map(static fn (int $floor, array $rows): array => ['floor' => $floor, 'rooms' => $rows], array_keys($floors), array_values($floors)),
            'forecast' => $forecast,
        ];
    }

    /** @return list<array<string, mixed>> */
    public function types(): array
    {
        return Db::all(
            'SELECT t.*, (SELECT COUNT(*) FROM hotel_rooms r WHERE r.type_id = t.type_id) AS room_count
               FROM hotel_room_types t ORDER BY t.is_active DESC, t.sort_order, t.name',
        );
    }

    /** @return list<array<string, mixed>> */
    public function rooms(): array
    {
        return Db::all('SELECT rm.*, t.name AS type_name FROM hotel_rooms rm JOIN hotel_room_types t ON t.type_id = rm.type_id ORDER BY rm.floor, rm.room_no');
    }

    /** @return list<array<string, mixed>> */
    public function rates(string $today): array
    {
        return Db::all(
            'SELECT r.*, t.name AS type_name, t.base_rate FROM hotel_rates r JOIN hotel_room_types t ON t.type_id = r.type_id
              ORDER BY r.end_date < ?, r.start_date',
            [$today],
        );
    }

    /** @param array<mixed> $input */
    public function saveType(?string $id, array $input): string
    {
        $name = $input['name'] ?? '';
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $input['code'] ?? ''));
        $base = round((float) ($input['base_rate'] ?? 0), 2);
        if ($name === '' || $code === '' || $base <= 0) {
            throw new RuleViolation(__('Enter the code, name and base rate per night.'));
        }
        $values = [
            'code' => $code, 'name' => $name, 'description' => $input['description'] ?? null,
            'max_guests' => max(1, min(12, (int) ($input['max_guests'] ?? 2))),
            'base_rate' => $base, 'extra_person_rate' => round(max(0, (float) ($input['extra_person_rate'] ?? 0)), 2),
            'amenities' => $input['amenities'] ?? null, 'sort_order' => (int) ($input['sort_order'] ?? 0),
            'is_active' => (bool) ($input['is_active'] ?? true),
        ];
        $types = LaravelDB::table('hotel_room_types');
        try {
            if ($id !== null && (clone $types)->where('type_id', $id)->exists()) {
                $types->where('type_id', $id)->update($values);
            } else {
                $types->insert($values + ['type_id' => (string) Str::uuid()]);
            }
        } catch (UniqueConstraintViolationException) {
            throw new RuleViolation(__('Another room type already uses that code or name.'));
        }
        $this->audit->log('core1.room_type.save', ['code' => $code, 'base_rate' => $base]);

        return $name;
    }

    /** @param array<mixed> $input */
    public function saveRoom(?string $id, array $input): string
    {
        $number = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', $input['room_no'] ?? ''));
        $type = $input['type_id'] ?? '';
        if ($number === '' || ! $this->typeExists($type)) {
            throw new RuleViolation(__('Enter the room number and choose its type.'));
        }
        $values = [
            'room_no' => $number, 'type_id' => $type, 'floor' => max(0, (int) ($input['floor'] ?? 1)),
            'is_active' => (bool) ($input['is_active'] ?? true),
        ];
        $rooms = LaravelDB::table('hotel_rooms');
        try {
            if ($id !== null && (clone $rooms)->where('room_id', $id)->exists()) {
                $rooms->where('room_id', $id)->update($values);
            } else {
                $rooms->insert($values + ['room_id' => (string) Str::uuid()]);
            }
        } catch (UniqueConstraintViolationException) {
            throw new RuleViolation(__('Room :value1 already exists.', ['value1' => $number]));
        }

        return $number;
    }

    /** @param array<mixed> $input */
    public function addRate(array $input): string
    {
        $type = $input['type_id'] ?? '';
        $name = $input['name'] ?? '';
        $from = $input['start_date'] ?? null;
        $to = $input['end_date'] ?? null;
        $rate = round((float) ($input['rate'] ?? 0), 2);
        if (! $this->typeExists($type) || ! $from || ! $to || $to < $from || $rate <= 0 || $name === '') {
            throw new RuleViolation(__('Choose the room type, a name (for example Holy Week), the dates and the rate.'));
        }
        LaravelDB::table('hotel_rates')->insert([
            'rate_id' => (string) Str::uuid(), 'type_id' => $type, 'name' => $name,
            'start_date' => $from, 'end_date' => $to, 'rate' => $rate,
        ]);
        $this->audit->log('core1.rate.create', ['name' => $name, 'rate' => $rate, 'from' => $from, 'to' => $to]);

        return $name;
    }

    public function deleteRate(string $id): void
    {
        LaravelDB::table('hotel_rates')->where('rate_id', $id)->delete();
    }

    public function revenueDepartment(): string
    {
        return (string) Db::val("SELECT value FROM erp_settings WHERE setting_key = 'hotel_department_id'");
    }

    public function setRevenueDepartment(string $department): void
    {
        if ($department !== '' && ! Db::val('SELECT 1 FROM departments WHERE department_id = ?', [$department])) {
            throw new RuleViolation(__('Choose a department.'));
        }

        LaravelDB::table('erp_settings')->upsert([[
            'setting_key' => 'hotel_department_id', 'value' => $department, 'description' => 'Department that earns room revenue',
        ]], ['setting_key'], ['value']);
    }

    private function typeExists(string $type): bool
    {
        return (bool) Db::val('SELECT 1 FROM hotel_room_types WHERE type_id = ?', [$type]);
    }
}
