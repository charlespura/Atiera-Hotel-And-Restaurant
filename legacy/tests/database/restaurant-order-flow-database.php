<?php

/**
 * CORE2 restaurant orders with the demo server, cook and supervisor: open a table → dishes → kitchen display
 * (New → Preparing → Ready → Served) → void and discount need a manager → pay (cash received at least the total) →
 * a room-service order charged to an in-house guest's folio (CORE1) → a whole order voided. Every sale posts a
 * balanced journal entry. Everything is rolled back.
 *
 *   ATIERA_DB_TEST=1 php tests/database/restaurant-order-flow-database.php
 */
require_once dirname(__DIR__) . '/support/database-test.php';
require_once APP_ROOT . '/app/Core1/core1.php';
require_once APP_ROOT . '/app/Core2/core2.php';

use Atiera\Core2\Restaurant\KitchenService;
use Atiera\Core2\Restaurant\PosService;

db_test_run('CORE2 restaurant orders', static function (): void {
    $since = hr_val('SELECT NOW()');
    $pos = new PosService();
    $kitchen = new KitchenService();
    $supervisor = db_as('demo.restaurant');
    $noManager = static function (): array {
        throw new RuntimeException('A manager must approve this.');
    };
    $manager = static fn (): array => ['user_id' => $supervisor['user_id'], 'username' => 'demo.restaurant'];

    $table = hr_one("SELECT t.* FROM rest_tables t JOIN rest_outlets o ON o.outlet_id = t.outlet_id
                      WHERE t.is_active = 1 AND o.is_active = 1 AND NOT EXISTS (SELECT 1 FROM rest_orders r WHERE r.table_id = t.table_id AND r.status = 'Open') ORDER BY t.name LIMIT 1");
    $dishes = hr_all("SELECT * FROM rest_menu_items WHERE is_available = 1 AND price > 0 ORDER BY kind, name LIMIT 2");
    db_check($table && count($dishes) === 2, 'the demo has a free table and two dishes');
    if (!$table || count($dishes) < 2) {
        return;
    }

    // 1. The server opens the table; opening it again finds the same order.
    $server = db_as('demo.server');
    db_check(db_refuses(fn () => $pos->open($table['outlet_id'], ['order_type' => 'Dine-in', 'table_id' => '', 'reservation_id' => '', 'guest_name' => '', 'covers' => '2'], $server)), 'dine-in needs a table');
    [$orderId, $new] = $pos->open($table['outlet_id'], ['order_type' => 'Dine-in', 'table_id' => $table['table_id'], 'reservation_id' => '', 'guest_name' => '', 'covers' => '2'], $server);
    [$again, $newAgain] = $pos->open($table['outlet_id'], ['order_type' => 'Dine-in', 'table_id' => $table['table_id'], 'reservation_id' => '', 'guest_name' => '', 'covers' => '2'], $server);
    db_check($new && !$newAgain && $again === $orderId, 'one open order per table');
    $order = $pos->order($orderId);
    $pos->add($order, $dishes[0]['menu_item_id'], '2', '');
    $pos->add($order, $dishes[1]['menu_item_id'], '1', 'no ice');
    db_check(db_refuses(fn () => $pos->add($order, 'no-such-dish', '1', '')), 'an unavailable dish cannot be ordered');
    $order = $pos->order($orderId);
    $subtotal = 2 * (float) $dishes[0]['price'] + (float) $dishes[1]['price'];
    db_check(abs((float) $order['subtotal'] - $subtotal) < 0.01, 'the subtotal is the dishes × quantities');

    // 2. Kitchen display.
    db_check($pos->send($order) === 2, 'two dishes go to the kitchen');
    db_check($pos->send($order) === 0, 'sending again sends nothing twice');
    db_as('demo.cook');
    $lines = hr_all('SELECT line_id FROM rest_order_lines WHERE order_id = ? ORDER BY name', [$orderId]);
    $kitchen->move('preparing', $lines[0]['line_id'], $orderId);
    $kitchen->move('ready', $lines[0]['line_id'], $orderId);
    $kitchen->move('ready', $lines[1]['line_id'], $orderId); // still New: not moved
    db_check(hr_val('SELECT kitchen_status FROM rest_order_lines WHERE line_id = ?', [$lines[1]['line_id']]) === 'New', 'a dish cannot skip Preparing');
    $kitchen->move('ready_all', '', $orderId);
    db_check((int) hr_val("SELECT COUNT(*) FROM rest_order_lines WHERE order_id = ? AND kitchen_status = 'Ready'", [$orderId]) === 2, 'the whole order is ready');
    $server = db_as('demo.server');
    $pos->served($pos->order($orderId));

    // 3. Voids and discounts need a manager.
    $order = $pos->order($orderId);
    $voidLine = hr_val('SELECT line_id FROM rest_order_lines WHERE order_id = ? AND menu_item_id = ?', [$orderId, $dishes[1]['menu_item_id']]);
    db_check(db_refuses(fn () => $pos->voidLine($order, $voidLine, '', $server['user_id'], $manager)), 'a void needs a reason');
    db_check(db_refuses(fn () => $pos->voidLine($order, $voidLine, 'Spilled', $server['user_id'], $noManager)), 'a void needs a manager');
    $pos->voidLine($order, $voidLine, 'Spilled', $server['user_id'], $manager);
    $order = $pos->order($orderId);
    db_check(abs((float) $order['subtotal'] - 2 * (float) $dishes[0]['price']) < 0.01, 'the voided dish leaves the bill');
    db_check(db_refuses(fn () => $pos->discount($order, 'percent', '50', 'Regular guest', $server['user_id'], $noManager)), 'a big discount needs a manager');
    db_check(db_refuses(fn () => $pos->discount($order, 'amount', '999999', 'Too much', $server['user_id'], $manager)), 'a discount cannot be more than the bill');
    $pos->discount($order, 'percent', '5', 'Birthday', $server['user_id'], $noManager);
    $order = $pos->order($orderId);
    db_check((float) $order['discount'] > 0 && (float) $order['discount_approved_by'] === 0.0, 'a small discount needs no manager');

    // 4. Pay in cash: at least the total.
    db_check(db_refuses(fn () => $pos->close($order, 'pay', ['method' => 'Cash', 'tendered' => '1', 'reference' => '', 'cash_account' => '1000'])), 'cash below the total is refused');
    db_check(db_refuses(fn () => $pos->close($order, 'pay', ['method' => 'Card', 'tendered' => '', 'reference' => '', 'cash_account' => '1010'])), 'a card payment needs its approval code');
    $closed = $pos->close($order, 'pay', ['method' => 'Cash', 'tendered' => (string) ceil((float) $order['total'] + 100), 'reference' => '', 'cash_account' => '1000']);
    db_check($closed['status'] === 'Paid', 'the bill is paid');
    db_check(db_refuses(fn () => $pos->close($closed, 'pay', ['method' => 'Cash', 'tendered' => '99999', 'reference' => '', 'cash_account' => '1000'])), 'a paid bill cannot be closed again');
    db_check((bool) hr_val("SELECT 1 FROM fin_journal WHERE source = 'POS sale' AND source_id = ?", [$orderId]), 'the sale is in the ledger');

    // 5. Room service charged to an in-house guest's folio.
    $res = hr_one("SELECT reservation_id FROM hotel_reservations WHERE status = 'Checked in' ORDER BY arrival LIMIT 1");
    db_check($res !== null, 'the demo has a guest in house');
    if ($res) {
        $folioBefore = hotel_folio_balance($res['reservation_id']);
        [$roomOrderId] = $pos->open($table['outlet_id'], ['order_type' => 'Room service', 'table_id' => '', 'reservation_id' => $res['reservation_id'], 'guest_name' => '', 'covers' => '1'], $server);
        $roomOrder = $pos->order($roomOrderId);
        $pos->add($roomOrder, $dishes[0]['menu_item_id'], '1', '');
        $pos->send($roomOrder);
        $roomOrder = $pos->order($roomOrderId);
        $charged = $pos->close($roomOrder, 'room', ['reservation_id' => $res['reservation_id']]);
        db_check($charged['status'] === 'Charged to room', 'room service is charged to the room');
        db_check(abs(hotel_folio_balance($res['reservation_id']) - $folioBefore - (float) $roomOrder['total']) < 0.01, 'the guest\'s folio grows by the order total');
    }

    // 6. A whole order voided by a manager.
    [$voidId] = $pos->open($table['outlet_id'], ['order_type' => 'Take-out', 'table_id' => '', 'reservation_id' => '', 'guest_name' => 'Walk-in', 'covers' => '1'], $server);
    $voidOrder = $pos->order($voidId);
    db_check(db_refuses(fn () => $pos->voidOrder($voidOrder, 'Guest left', $server['user_id'], $noManager)), 'voiding an order needs a manager');
    $pos->voidOrder($voidOrder, 'Guest left', $server['user_id'], $manager);
    db_check($pos->order($voidId)['status'] === 'Void', 'the order is void');

    db_check(db_journal_balanced($since), 'every journal entry of the orders balances');
});
