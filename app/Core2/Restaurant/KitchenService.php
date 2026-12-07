<?php

namespace Atiera\Core2\Restaurant;

/**
 * CORE2 Kitchen display: dishes sent from the POS, oldest first, and moving them New → Preparing → Ready.
 */
final class KitchenService
{
    /** Moves a dish on ('preparing' or 'ready'), or every sent dish of an order to Ready ('ready_all'); other actions do nothing. */
    public function move(string $action, string $lineId, string $orderId): void
    {
        $to = ['preparing' => ['New', 'Preparing'], 'ready' => ['Preparing', 'Ready'], 'ready_all' => [null, 'Ready']][$action] ?? null;
        if (!$to) {
            return;
        }
        if ($action === 'ready_all') {
            hr_exec("UPDATE rest_order_lines SET kitchen_status = 'Ready', ready_at = NOW() WHERE order_id = ? AND sent_at IS NOT NULL AND kitchen_status IN ('New', 'Preparing')", [$orderId]);
        } else {
            hr_exec('UPDATE rest_order_lines SET kitchen_status = ?, ready_at = IF(? = \'Ready\', NOW(), ready_at) WHERE line_id = ? AND kitchen_status = ?', [$to[1], $to[1], $lineId, $to[0]]);
        }
    }

    /** Sent dishes of open orders still on the display, oldest first (one outlet, or all when $outletId is ''). */
    public function lines(string $outletId): array
    {
        return hr_all("SELECT l.*, o.order_no, o.order_type, o.outlet_id, ou.name AS outlet, t.name AS table_name, rm.room_no
                         FROM rest_order_lines l JOIN rest_orders o ON o.order_id = l.order_id AND o.status = 'Open' JOIN rest_outlets ou ON ou.outlet_id = o.outlet_id
                         LEFT JOIN rest_tables t ON t.table_id = o.table_id LEFT JOIN hotel_reservations r ON r.reservation_id = o.reservation_id LEFT JOIN hotel_rooms rm ON rm.room_id = r.room_id
                        WHERE l.sent_at IS NOT NULL AND l.kitchen_status IN ('New', 'Preparing', 'Ready')" . ($outletId !== '' ? ' AND o.outlet_id = ?' : '') . '
                        ORDER BY l.sent_at, l.created_at', $outletId !== '' ? [$outletId] : []);
    }
}
