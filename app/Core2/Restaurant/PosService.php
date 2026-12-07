<?php

namespace Atiera\Core2\Restaurant;

use RuntimeException;

/**
 * CORE2 Point of sale: open orders (dine-in, take-out, room service), add dishes and send them to the kitchen,
 * discounts and voids (a manager approves with their PIN), and closing the bill (rest_close_sale in
 * app/Support/core2/core2.php posts revenue and cost of sales to FIN and takes the recipe out of LOG1 stock).
 * Actions that need a manager take $managerApproval: a callable that returns the approving manager or throws.
 */
final class PosService
{
    /** Dish voids, order voids and discounts on $day, with who asked and which manager approved, newest first. */
    public static function managerActionReport(string $day): array
    {
        return hr_all("SELECT q.* FROM (
            SELECT l.void_requested_at AS event_at, 'Dish void' AS action, o.order_no AS reference, l.name AS item,
                   l.qty * l.unit_price AS amount, l.void_reason AS reason, COALESCE(CONCAT(rp.first_name, ' ', rp.last_name), ru.username) AS requested_by,
                   COALESCE(CONCAT(ap.first_name, ' ', ap.last_name), au.username) AS approved_by
              FROM rest_order_lines l JOIN rest_orders o ON o.order_id = l.order_id
              LEFT JOIN users ru ON ru.user_id = l.void_requested_by LEFT JOIN users au ON au.user_id = l.void_approved_by
              LEFT JOIN employees rp ON rp.user_id = ru.user_id LEFT JOIN employees ap ON ap.user_id = au.user_id
             WHERE l.void_requested_at IS NOT NULL AND DATE(l.void_requested_at) = ?
            UNION ALL
            SELECT o.void_requested_at, 'Order void', o.order_no, o.order_type, o.total, o.void_reason,
                   COALESCE(CONCAT(rp.first_name, ' ', rp.last_name), ru.username), COALESCE(CONCAT(ap.first_name, ' ', ap.last_name), au.username)
              FROM rest_orders o LEFT JOIN users ru ON ru.user_id = o.void_requested_by LEFT JOIN users au ON au.user_id = o.void_approved_by
              LEFT JOIN employees rp ON rp.user_id = ru.user_id LEFT JOIN employees ap ON ap.user_id = au.user_id
             WHERE o.void_requested_at IS NOT NULL AND o.status = 'Void' AND DATE(o.void_requested_at) = ?
            UNION ALL
            SELECT o.discount_requested_at, 'Discount', o.order_no, o.order_type, o.discount, o.discount_reason,
                   COALESCE(CONCAT(rp.first_name, ' ', rp.last_name), ru.username), COALESCE(CONCAT(ap.first_name, ' ', ap.last_name), au.username)
              FROM rest_orders o LEFT JOIN users ru ON ru.user_id = o.discount_requested_by LEFT JOIN users au ON au.user_id = o.discount_approved_by
              LEFT JOIN employees rp ON rp.user_id = ru.user_id LEFT JOIN employees ap ON ap.user_id = au.user_id
             WHERE o.discount_requested_at IS NOT NULL AND o.discount > 0 AND DATE(o.discount_requested_at) = ?
        ) q ORDER BY q.event_at DESC", [$day, $day, $day]);
    }

    public function outlets(): array
    {
        return hr_all('SELECT * FROM rest_outlets WHERE is_active = 1 ORDER BY name');
    }

    /**
     * Opens an order ($in: order_type, table_id, reservation_id, guest_name, covers). Returns [order id, true] for a
     * new order, or [the open order's id, false] when the table already has one.
     */
    public function open(string $outletId, array $in, array $me): array
    {
        $outlet = hr_one('SELECT * FROM rest_outlets WHERE outlet_id = ? AND is_active = 1', [$outletId]);
        $type = in_array($in['order_type'], REST_ORDER_TYPES, true) ? $in['order_type'] : 'Dine-in';
        $table = $type === 'Dine-in' ? hr_one('SELECT * FROM rest_tables WHERE table_id = ? AND outlet_id = ? AND is_active = 1', [$in['table_id'], $outletId]) : null;
        $res = $type === 'Room service' ? hotel_reservation($in['reservation_id']) : null;
        if (!$outlet) {
            throw new RuntimeException('Choose the outlet.');
        }
        if ($type === 'Dine-in' && !$table) {
            throw new RuntimeException('Choose the table.');
        }
        if ($type === 'Room service' && (!$res || $res['status'] !== 'Checked in')) {
            throw new RuntimeException('Choose the in-house guest for room service.');
        }
        if ($table && ($open = hr_val("SELECT order_id FROM rest_orders WHERE table_id = ? AND status = 'Open'", [$table['table_id']]))) {
            return [$open, false];
        }
        $id = hr_uuid();
        hr_exec(
            'INSERT INTO rest_orders (order_id, order_no, outlet_id, order_type, table_id, reservation_id, guest_name, covers, server_id, opened_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, erp_next_no('ORD'), $outletId, $type, $table['table_id'] ?? null, $res['reservation_id'] ?? null,
             mb_substr($in['guest_name'], 0, 120) ?: ($res['guest_name'] ?? null), max(1, min(60, (int) $in['covers'])), $me['employee_id'], $me['user_id']]
        );
        return [$id, true];
    }

    public function order(string $orderId): ?array
    {
        return rest_order($orderId);
    }

    public function add(array $order, string $menuItemId, string $qty, string $notes): void
    {
        $menu = hr_one('SELECT * FROM rest_menu_items WHERE menu_item_id = ? AND is_available = 1', [$menuItemId]);
        $qty = max(1, min(50, (int) $qty));
        if (!$menu) {
            throw new RuntimeException('That dish is not available.');
        }
        hr_exec(
            'INSERT INTO rest_order_lines (line_id, order_id, menu_item_id, name, kind, qty, unit_price, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [hr_uuid(), $order['order_id'], $menu['menu_item_id'], $menu['name'], $menu['kind'], $qty, $menu['price'], mb_substr($notes, 0, 255) ?: null]
        );
        rest_recalc($order['order_id']);
    }

    /** Removes a dish not yet sent to the kitchen. */
    public function remove(array $order, string $lineId): void
    {
        hr_exec('DELETE FROM rest_order_lines WHERE line_id = ? AND order_id = ? AND sent_at IS NULL', [$lineId, $order['order_id']]);
        rest_recalc($order['order_id']);
    }

    /** Sends the new dishes to the kitchen; returns how many. */
    public function send(array $order): int
    {
        return hr_exec("UPDATE rest_order_lines SET sent_at = NOW() WHERE order_id = ? AND sent_at IS NULL AND kitchen_status = 'New'", [$order['order_id']]);
    }

    public function served(array $order): void
    {
        hr_exec("UPDATE rest_order_lines SET kitchen_status = 'Served' WHERE order_id = ? AND kitchen_status = 'Ready'", [$order['order_id']]);
    }

    /** Voids a dish already sent to the kitchen (with a reason and a manager's approval). */
    public function voidLine(array $order, string $lineId, string $reason, string $userId, callable $managerApproval): void
    {
        if ($reason === '') {
            throw new RuntimeException('Write why the dish is voided.');
        }
        $line = hr_one('SELECT name, qty, unit_price, sent_at, kitchen_status FROM rest_order_lines WHERE line_id = ? AND order_id = ?', [$lineId, $order['order_id']]);
        if (!$line || empty($line['sent_at']) || $line['kitchen_status'] === 'Void') {
            throw new RuntimeException('Only a dish already sent to the kitchen can be voided.');
        }
        $manager = $managerApproval();
        hr_exec(
            "UPDATE rest_order_lines SET kitchen_status = 'Void', void_reason = ?, void_requested_by = ?, void_approved_by = ?, void_requested_at = NOW() WHERE line_id = ? AND order_id = ? AND kitchen_status <> 'Void'",
            [$reason, $userId, $manager['user_id'], $lineId, $order['order_id']]
        );
        rest_recalc($order['order_id']);
        hr_audit('core2.order.void_line', ['order_no' => $order['order_no'], 'dish' => $line['name'], 'qty' => (int) $line['qty'], 'amount' => (float) $line['qty'] * (float) $line['unit_price'], 'reason' => $reason, 'approved_by' => $manager['username']]);
    }

    /**
     * Applies a discount ('percent' of the subtotal or an amount) with a reason; above the pos_discount_manager_percent
     * setting a manager approves. Returns the amount.
     */
    public function discount(array $order, string $kind, string $value, string $reason, string $userId, callable $managerApproval): float
    {
        $totals = rest_recalc($order['order_id']);
        $amount = $kind === 'percent' ? fin_round($totals['subtotal'] * min(100, erp_number($value)) / 100) : fin_round(erp_number($value));
        if ($reason === '' || $amount <= 0 || $amount > $totals['subtotal']) {
            throw new RuntimeException('Write the reason, and enter a positive discount within the bill.');
        }
        $limitPercent = erp_amount_setting('pos_discount_manager_percent', 10);
        $manager = $amount > $totals['subtotal'] * $limitPercent / 100 ? $managerApproval() : null;
        hr_exec(
            'UPDATE rest_orders SET discount = ?, discount_reason = ?, discount_requested_by = ?, discount_approved_by = ?, discount_requested_at = NOW() WHERE order_id = ?',
            [$amount, $reason, $userId, $manager['user_id'] ?? null, $order['order_id']]
        );
        rest_recalc($order['order_id']);
        hr_audit('core2.order.discount', ['order_no' => $order['order_no'], 'amount' => $amount, 'subtotal' => $totals['subtotal'], 'reason' => $reason, 'approved_by' => $manager['username'] ?? null]);
        return $amount;
    }

    /** Closes the bill ('pay' with $data method, tendered, reference, cash_account; or 'room' with reservation_id); returns the closed order. */
    public function close(array $order, string $how, array $data): array
    {
        rest_close_sale($order, $how, $data);
        return rest_order($order['order_id']);
    }

    /** Voids a whole order (with a reason and a manager's approval). */
    public function voidOrder(array $order, string $reason, string $userId, callable $managerApproval): void
    {
        if ($reason === '') {
            throw new RuntimeException('Write why the order is voided.');
        }
        $manager = $managerApproval();
        hr_exec(
            "UPDATE rest_orders SET status = 'Void', void_reason = ?, void_requested_by = ?, void_approved_by = ?, void_requested_at = NOW(), closed_by = ?, closed_at = NOW() WHERE order_id = ?",
            [$reason, $userId, $manager['user_id'], $userId, $order['order_id']]
        );
        hr_exec("UPDATE rest_order_lines SET kitchen_status = 'Void' WHERE order_id = ? AND kitchen_status <> 'Served'", [$order['order_id']]);
        hr_audit('core2.order.void', ['order_no' => $order['order_no'], 'amount' => $order['total'], 'reason' => $reason, 'approved_by' => $manager['username']]);
    }

    public function openCount(string $outletId): int
    {
        return (int) hr_val("SELECT COUNT(*) FROM rest_orders WHERE status = 'Open' AND outlet_id = ?", [$outletId]);
    }

    /** Available dishes, by category. */
    public function menu(): array
    {
        return hr_all("SELECT m.* FROM rest_menu_items m LEFT JOIN hr_configurable_types ct ON ct.group_key = 'restaurant_category' AND ct.name = m.category
                        WHERE m.is_available = 1 ORDER BY COALESCE(ct.sort_order, 9999), m.category, m.name");
    }
}
