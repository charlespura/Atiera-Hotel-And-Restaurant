<?php

namespace Atiera\Core1\Hotel;

use Atiera\Exceptions\ValidationException;

/**
 * CORE1 Rooms and rates: room types with their base rate (VAT included), rooms, seasonal rates, and the department
 * that earns room revenue in FIN. Needs app/Support/core1/site.php (CORE1 helpers), which the controller loads.
 */
final class RoomService
{
    /**
     * Adds ($id '' or unknown) or updates a room type. $in: code, name, description, max_guests, base_rate,
     * extra_person_rate (a number, or 0), amenities, sort_order, is_active. Returns the type's name.
     */
    public function saveType(string $id, array $in): string
    {
        $name = mb_substr($in['name'], 0, 80);
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $in['code']));
        if ($name === '' || $code === '' || erp_number($in['base_rate']) <= 0) {
            throw new ValidationException('Enter the code, name and base rate per night.');
        }
        if (hr_val('SELECT 1 FROM hotel_room_types WHERE (code = ? OR name = ?) AND type_id <> ?', [$code, $name, $id])) {
            throw new ValidationException('Another room type already uses that code or name.');
        }
        $values = [$code, $name, mb_substr($in['description'], 0, 500) ?: null, max(1, min(12, (int) $in['max_guests'])), fin_round(erp_number($in['base_rate'])),
            fin_round(max(0, $in['extra_person_rate'])), mb_substr($in['amenities'], 0, 255) ?: null, (int) $in['sort_order'], $in['is_active'] === '0' ? 0 : 1];
        if ($id !== '' && hr_val('SELECT 1 FROM hotel_room_types WHERE type_id = ?', [$id])) {
            hr_exec('UPDATE hotel_room_types SET code = ?, name = ?, description = ?, max_guests = ?, base_rate = ?, extra_person_rate = ?, amenities = ?, sort_order = ?, is_active = ? WHERE type_id = ?', [...$values, $id]);
        } else {
            hr_exec('INSERT INTO hotel_room_types (code, name, description, max_guests, base_rate, extra_person_rate, amenities, sort_order, is_active, type_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$values, hr_uuid()]);
        }
        hr_audit('core1.room_type.save', ['code' => $code, 'base_rate' => $values[4]]);
        return $name;
    }

    /** Adds ($id '' or unknown) or updates a room. $in: room_no, type_id, floor, is_active. Returns the room number. */
    public function saveRoom(string $id, array $in): string
    {
        $no = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', $in['room_no']));
        if ($no === '' || !$this->typeExists($in['type_id'])) {
            throw new ValidationException('Enter the room number and choose its type.');
        }
        if (hr_val('SELECT 1 FROM hotel_rooms WHERE room_no = ? AND room_id <> ?', [$no, $id])) {
            throw new ValidationException("Room $no already exists.");
        }
        $values = [$no, $in['type_id'], max(0, (int) $in['floor']), $in['is_active'] === '0' ? 0 : 1];
        if ($id !== '' && hr_val('SELECT 1 FROM hotel_rooms WHERE room_id = ?', [$id])) {
            hr_exec('UPDATE hotel_rooms SET room_no = ?, type_id = ?, floor = ?, is_active = ? WHERE room_id = ?', [...$values, $id]);
        } else {
            hr_exec('INSERT INTO hotel_rooms (room_no, type_id, floor, is_active, room_id) VALUES (?, ?, ?, ?, ?)', [...$values, hr_uuid()]);
        }
        return $no;
    }

    /** Adds a seasonal rate (for example Holy Week) for a room type. */
    public function addRate(string $typeId, string $name, ?string $start, ?string $end, string $rate): void
    {
        $rate = fin_round(erp_number($rate));
        $name = mb_substr($name, 0, 80);
        if (!$this->typeExists($typeId) || !$start || !$end || $end < $start || $rate <= 0 || $name === '') {
            throw new ValidationException('Choose the room type, a name (for example Holy Week), the dates and the rate.');
        }
        hr_exec('INSERT INTO hotel_rates (rate_id, type_id, name, start_date, end_date, rate) VALUES (?, ?, ?, ?, ?, ?)', [hr_uuid(), $typeId, $name, $start, $end, $rate]);
        hr_audit('core1.rate.create', ['name' => $name, 'rate' => $rate, 'from' => $start, 'to' => $end]);
    }

    /** Removes a seasonal rate; reservations already made keep their agreed rate. */
    public function deleteRate(string $rateId): void
    {
        hr_exec('DELETE FROM hotel_rates WHERE rate_id = ?', [$rateId]);
    }

    /** The department that earns room revenue in FIN ('' for none). */
    public function setRevenueDepartment(string $departmentId): void
    {
        if ($departmentId !== '' && !hr_val('SELECT 1 FROM departments WHERE department_id = ?', [$departmentId])) {
            throw new ValidationException('Choose a department.');
        }
        hr_exec('INSERT INTO erp_settings (setting_key, value, description) VALUES (\'hotel_department_id\', ?, \'Department that earns room revenue\') ON DUPLICATE KEY UPDATE value = VALUES(value)', [$departmentId]);
    }

    /** The room type a photo action is for, or null. */
    public function findType(string $typeId): ?array
    {
        return hr_one('SELECT type_id FROM hotel_room_types WHERE type_id = ?', [$typeId]);
    }

    /** Every room type, active ones first. */
    public function types(): array
    {
        return hr_all('SELECT * FROM hotel_room_types ORDER BY is_active DESC, sort_order, name');
    }

    private function typeExists(string $typeId): bool
    {
        return (bool) hr_val('SELECT 1 FROM hotel_room_types WHERE type_id = ?', [$typeId]);
    }
}
