<?php

namespace App\Core2\Restaurant;

use App\Support\Db;

/** CORE2 Kitchen display: dishes sent from the POS, oldest first, moving New -> Preparing -> Ready. */
final class KitchenService
{
    public function move(string $action, string $lineId, string $orderId): void
    {
        $to = match ($action) {
            'preparing' => ['New', 'Preparing'],
            'ready' => ['Preparing', 'Ready'],
            'ready_all' => [null, 'Ready'],
            default => null,
        };
        if ($to === null) {
            return;
        }
        if ($action === 'ready_all') {
            Db::exec(
                "UPDATE rest_order_lines SET kitchen_status = 'Ready', ready_at = ? WHERE order_id = ? AND sent_at IS NOT NULL AND kitchen_status IN ('New', 'Preparing')",
                [date('Y-m-d H:i:s'), $orderId],
            );

            return;
        }
        Db::exec(
            'UPDATE rest_order_lines SET kitchen_status = ?, ready_at = CASE WHEN ? = \'Ready\' THEN ? ELSE ready_at END WHERE line_id = ? AND kitchen_status = ?',
            [$to[1], $to[1], date('Y-m-d H:i:s'), $lineId, $to[0]],
        );
    }

    /** @return list<array<string, mixed>> */
    public function lines(string $outletId): array
    {
        return Db::all(
            "SELECT l.*, o.order_no, o.order_type, o.outlet_id, ou.name AS outlet, t.name AS table_name, rm.room_no
               FROM rest_order_lines l
               JOIN rest_orders o ON o.order_id = l.order_id AND o.status = 'Open'
               JOIN rest_outlets ou ON ou.outlet_id = o.outlet_id
               LEFT JOIN rest_tables t ON t.table_id = o.table_id
               LEFT JOIN hotel_reservations r ON r.reservation_id = o.reservation_id
               LEFT JOIN hotel_rooms rm ON rm.room_id = r.room_id
              WHERE l.sent_at IS NOT NULL AND l.kitchen_status IN ('New', 'Preparing', 'Ready')"
            . ($outletId !== '' ? ' AND o.outlet_id = ?' : '')
            . ' ORDER BY l.sent_at, l.created_at',
            $outletId !== '' ? [$outletId] : [],
        );
    }
}
