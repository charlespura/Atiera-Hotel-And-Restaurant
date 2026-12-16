<?php

namespace App\Core2\Restaurant;

use App\Support\Db;

/** The lists the POS, menu, QR and kiosk pages read about outlets, tables, kiosks and the day's sales. */
final class RestaurantQueries
{
    /** @return array<int, array<string, mixed>> an outlet's active tables */
    public function tables(string $outletId): array
    {
        return Db::all('SELECT * FROM rest_tables WHERE outlet_id = ? AND is_active = 1 ORDER BY name', [$outletId]);
    }

    /** @return array<int, array<string, mixed>> an outlet's active tables with their QR codes */
    public function tableCodes(string $outletId): array
    {
        return Db::all('SELECT table_id, name, seats, qr_key FROM rest_tables WHERE outlet_id = ? AND is_active = 1 ORDER BY name', [$outletId]);
    }

    /** @return array<int, array<string, mixed>> active rooms with their QR codes */
    public function roomCodes(): array
    {
        return Db::all('SELECT room_id, room_no, floor, qr_key FROM hotel_rooms WHERE is_active = 1 ORDER BY floor, room_no');
    }

    /** @return array<int, array<string, mixed>> */
    public function kiosks(): array
    {
        return Db::all('SELECT k.*, o.name AS outlet_name FROM guest_kiosks k LEFT JOIN rest_outlets o ON o.outlet_id = k.outlet_id ORDER BY k.name');
    }

    /** @return array<int, array<string, mixed>> an outlet's paid and charged-to-room bills closed on a day, newest first */
    public function daySales(string $outletId, string $day): array
    {
        return Db::all(
            "SELECT order_id, order_no, order_type, guest_name, total, payment_method, status, closed_at
               FROM rest_orders
              WHERE outlet_id = ? AND status IN ('Paid', 'Charged to room') AND DATE(closed_at) = ?
              ORDER BY closed_at DESC",
            [$outletId, $day],
        );
    }

    /** @return array<int, array<string, mixed>> every outlet with its storeroom and department names */
    public function outletsWithNames(): array
    {
        return Db::all(
            'SELECT o.*, s.name AS storeroom_name, d.name AS department_name
               FROM rest_outlets o
               LEFT JOIN inventory_storerooms s ON s.storeroom_id = o.storeroom_id
               LEFT JOIN departments d ON d.department_id = o.department_id
              ORDER BY o.name',
        );
    }

    /** @return array<string, mixed>|null a kiosk order by its guest token, with the outlet's name */
    public function kioskOrder(string $guestToken): ?array
    {
        return Db::one('SELECT q.*, o.name AS outlet FROM rest_qr_orders q JOIN rest_outlets o ON o.outlet_id = q.outlet_id
                         WHERE q.guest_token = ? AND q.kiosk_id IS NOT NULL', [$guestToken]);
    }
}
