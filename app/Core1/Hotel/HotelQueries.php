<?php

namespace App\Core1\Hotel;

use App\Support\Db;

/** The lists the front desk, reservations, housekeeping and restaurant pages read about stays and rooms. */
final class HotelQueries
{
    /** @return array<int, array<string, mixed>> checked-in stays, with whether tonight's room charge is posted */
    public function auditInHouse(): array
    {
        return Db::all(
            "SELECT r.*, rm.room_no,
                    (SELECT COUNT(*) FROM hotel_folio_items f WHERE f.reservation_id = r.reservation_id AND f.source = 'Room night' AND f.source_id = CURDATE()) AS charged
               FROM hotel_reservations r
               LEFT JOIN hotel_rooms rm ON rm.room_id = r.room_id
              WHERE r.status = 'Checked in'
              ORDER BY rm.room_no",
        );
    }

    /** @return array<int, array<string, mixed>> confirmed stays whose arrival day has passed */
    public function noShows(): array
    {
        return Db::all(
            "SELECT r.reservation_id, r.res_no, CONCAT(g.first_name, ' ', g.last_name) AS guest_name, r.arrival
               FROM hotel_reservations r
               JOIN hotel_guests g ON g.guest_id = r.guest_id
              WHERE r.status = 'Confirmed' AND r.arrival < CURDATE()
              ORDER BY r.arrival",
        );
    }

    /** @return array<int, array<string, mixed>> the front desk's 'inhouse' or 'departures' list, or else arrivals, with each balance */
    public function frontDeskList(string $list): array
    {
        $where = match ($list) {
            'inhouse' => "r.status = 'Checked in'",
            'departures' => "r.status = 'Checked in' AND r.departure <= CURDATE()",
            default => "r.status = 'Confirmed' AND r.arrival <= CURDATE()",
        };

        return Db::all(
            "SELECT r.*, CONCAT(g.first_name, ' ', g.last_name) AS guest_name, g.vip, t.code, rm.room_no, rm.housekeeping_status,
                    (SELECT COALESCE(SUM(amount), 0) FROM hotel_folio_items f WHERE f.reservation_id = r.reservation_id) AS balance
               FROM hotel_reservations r
               JOIN hotel_guests g ON g.guest_id = r.guest_id
               JOIN hotel_room_types t ON t.type_id = r.type_id
               LEFT JOIN hotel_rooms rm ON rm.room_id = r.room_id
              WHERE $where
              ORDER BY rm.room_no, r.arrival",
        );
    }

    /** @return array<int, array<string, mixed>> clean or inspected rooms of a type, for check-in */
    public function cleanRoomsOfType(string $typeId): array
    {
        return Db::all(
            "SELECT room_id, room_no, housekeeping_status FROM hotel_rooms
              WHERE type_id = ? AND is_active = 1 AND housekeeping_status IN ('Clean', 'Inspected') ORDER BY room_no",
            [$typeId],
        );
    }

    /** @return array<int, array<string, mixed>> rooms of a type that are not out of order, for assigning a room */
    public function usableRoomsOfType(string $typeId): array
    {
        return Db::all(
            "SELECT room_id, room_no, housekeeping_status FROM hotel_rooms
              WHERE type_id = ? AND is_active = 1 AND housekeeping_status <> 'Out of order' ORDER BY room_no",
            [$typeId],
        );
    }

    public function roomOccupied(string $roomId): bool
    {
        return (bool) Db::val("SELECT 1 FROM hotel_reservations WHERE room_id = ? AND status = 'Checked in'", [$roomId]);
    }

    /** @return array<int, array<string, mixed>> */
    public function folioItems(string $reservationId): array
    {
        return Db::all('SELECT * FROM hotel_folio_items WHERE reservation_id = ? ORDER BY posted_date, created_at', [$reservationId]);
    }

    /** @return array<int, array<string, mixed>> folio items with who asked for and who approved each one */
    public function folioItemsWithNames(string $reservationId): array
    {
        return Db::all(
            'SELECT f.*, ru.username AS requester_name, au.username AS approver_name
               FROM hotel_folio_items f
               LEFT JOIN users ru ON ru.user_id = f.requested_by
               LEFT JOIN users au ON au.user_id = f.approved_by
              WHERE f.reservation_id = ?
              ORDER BY f.posted_date, f.created_at',
            [$reservationId],
        );
    }

    /** @return array<int, array<string, mixed>> airport and other trips booked for a stay */
    public function trips(string $reservationId): array
    {
        return Db::all('SELECT trip_no, depart_at, status FROM fleet_trips WHERE reservation_id = ? ORDER BY depart_at', [$reservationId]);
    }

    /** @return array<int, array<string, mixed>> active rooms with their type code and whether someone is checked in */
    public function housekeepingRooms(): array
    {
        return Db::all(
            "SELECT rm.*, t.code,
                    (SELECT 1 FROM hotel_reservations r WHERE r.room_id = rm.room_id AND r.status = 'Checked in' LIMIT 1) AS occupied
               FROM hotel_rooms rm
               JOIN hotel_room_types t ON t.type_id = rm.type_id
              WHERE rm.is_active = 1
              ORDER BY rm.floor, rm.room_no",
        );
    }

    /** @return array<int, array<string, mixed>> checked-in guests a restaurant bill can be charged to */
    public function inHouseGuests(): array
    {
        return Db::all(
            "SELECT r.reservation_id, rm.room_no, CONCAT(g.first_name, ' ', g.last_name) AS guest_name
               FROM hotel_reservations r
               JOIN hotel_guests g ON g.guest_id = r.guest_id
               LEFT JOIN hotel_rooms rm ON rm.room_id = r.room_id
              WHERE r.status = 'Checked in'
              ORDER BY rm.room_no",
        );
    }
}
