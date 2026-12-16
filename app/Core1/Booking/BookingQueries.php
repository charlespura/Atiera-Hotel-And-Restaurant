<?php

namespace App\Core1\Booking;

use App\Support\Db;

/**
 * What the guest website reads and saves outside a room request: room types, the menu and halls shown on the
 * landing page, "My booking" look-ups, table requests, feedback after check-out and registered photos.
 */
final class BookingQueries
{
    /** @return array<string, mixed>|null a table request by its TBL-… reference and the email it was made with */
    public function tableBookingByRef(string $ref, string $email): ?array
    {
        return Db::one("SELECT b.booking_no AS ref, 'table' AS kind, b.status, b.reserved_at, b.party_size, b.review_note, o.name AS outlet_name
                          FROM rest_table_bookings b JOIN rest_outlets o ON o.outlet_id = b.outlet_id WHERE b.booking_no = ? AND b.email = ?", [$ref, $email]);
    }

    /** @return array<string, mixed>|null a room request by its RES-… reference and the guest's email */
    public function roomRequestByRef(string $ref, string $email): ?array
    {
        return Db::one("SELECT r.res_no AS ref, 'room' AS kind, r.status, r.arrival, r.departure, r.stay_total, t.name AS type_name FROM hotel_reservations r
                          JOIN hotel_guests g ON g.guest_id = r.guest_id JOIN hotel_room_types t ON t.type_id = r.type_id WHERE r.res_no = ? AND g.email = ?", [$ref, $email]);
    }

    /** @return array<int, array<string, mixed>> */
    public function activeRoomTypes(): array
    {
        return Db::all('SELECT * FROM hotel_room_types WHERE is_active = 1 ORDER BY sort_order, base_rate');
    }

    /** @return array<string, mixed>|null */
    public function activeRoomType(string $typeId): ?array
    {
        return Db::one('SELECT * FROM hotel_room_types WHERE type_id = ? AND is_active = 1', [$typeId]);
    }

    /** @return array<int, array<string, mixed>> eight available dishes, in the menu's category order */
    public function featuredMenu(): array
    {
        return Db::all("SELECT m.name, m.category, m.price FROM rest_menu_items m
                         LEFT JOIN hr_configurable_types ct ON ct.group_key = 'restaurant_category' AND ct.name = m.category
                        WHERE m.is_available = 1 ORDER BY COALESCE(ct.sort_order, 9999), m.category, m.name LIMIT 8");
    }

    /** @return array<int, array<string, mixed>> */
    public function halls(): array
    {
        return Db::all("SELECT name, capacity FROM facilities WHERE type = 'Hall' AND is_active = 1 ORDER BY capacity DESC");
    }

    /** @return array<string, mixed>|null an outlet that shows online and takes table bookings */
    public function bookableOutlet(string $outletId): ?array
    {
        return Db::one('SELECT * FROM rest_outlets WHERE outlet_id = ? AND is_active = 1 AND show_online = 1 AND takes_bookings = 1', [$outletId]);
    }

    public function saveTableRequest(string $id, string $no, string $outletId, string $name, string $phone, string $email, int $party, string $at, ?string $notes): void
    {
        Db::exec("INSERT INTO rest_table_bookings (booking_id, booking_no, outlet_id, guest_name, phone, email, party_size, reserved_at, status, source, notes)
                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Requested', 'Online', ?)", [$id, $no, $outletId, $name, $phone, $email, $party, $at, $notes]);
    }

    /** @return array<string, mixed>|null the checked-out stay a feedback link belongs to, with whether it was answered */
    public function stayForFeedback(string $token): ?array
    {
        return Db::one("SELECT r.reservation_id, r.res_no, r.guest_id, r.arrival, r.departure, g.first_name, t.name AS type_name,
                               (SELECT 1 FROM hotel_feedback f WHERE f.reservation_id = r.reservation_id) AS answered
                          FROM hotel_reservations r JOIN hotel_guests g ON g.guest_id = r.guest_id JOIN hotel_room_types t ON t.type_id = r.type_id
                         WHERE r.feedback_token = ? AND r.status = 'Checked out'", [$token]);
    }

    /** Saves the first rating for a stay; a second one for the same stay is ignored. */
    public function saveFeedback(string $id, string $reservationId, string $guestId, int $rating, ?string $comments): void
    {
        Db::exec("INSERT INTO hotel_feedback (feedback_id, reservation_id, guest_id, rating, comments, source)
                  SELECT ?, ?, ?, ?, ?, 'Guest' WHERE NOT EXISTS (SELECT 1 FROM hotel_feedback WHERE reservation_id = ?)",
            [$id, $reservationId, $guestId, $rating, $comments, $reservationId]);
    }

    public function isSitePhoto(string $file): bool
    {
        return (bool) Db::val('SELECT 1 FROM site_photos WHERE file = ? LIMIT 1', [$file]);
    }
}
