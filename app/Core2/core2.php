<?php

/**
 * CORE2 Restaurant helpers: order totals and closing a sale.
 * Closing a sale (paid or charged to a room) does three things at once:
 *   1. revenue   paid:   Dr cash/bank                Cr 4100 Food / 4110 Beverage revenue + 2200 Output VAT
 *                        (+ Cr 2170 Service charges payable on dine-in and room service, app/Support/hr4/service-charge.php)
 *                room:   the CORE1 folio line posts Dr 1100 AR guests, same credits
 *   2. stock     each dish's recipe ingredients leave the outlet's LOG1 storeroom (weighted average cost)
 *   3. cost      Dr 5000/5010 cost of sales (outlet department)   Cr inventory
 * Menu prices include VAT. A storeroom that runs short never blocks a sale: what is missing is noted on the
 * order and the storekeeper is told, so the count can be corrected.
 */
require_once dirname(__DIR__) . '/Support/core1/core1.php';
require_once dirname(__DIR__) . '/Support/hr4/service-charge.php';

const REST_PAY_METHODS = ['Cash', 'Card', 'E-wallet'];
const REST_ORDER_TYPES = ['Dine-in', 'Take-out', 'Room service'];

function rest_order(string $id): ?array
{
    return hr_one("SELECT o.*, ou.name AS outlet, ou.storeroom_id, ou.department_id, t.name AS table_name, rm.room_no,
                          CONCAT(e.first_name, ' ', e.last_name) AS server_name, vu.username AS void_requester, va.username AS void_approver,
                          du.username AS discount_requester, da.username AS discount_approver
                     FROM rest_orders o JOIN rest_outlets ou ON ou.outlet_id = o.outlet_id LEFT JOIN rest_tables t ON t.table_id = o.table_id
                     LEFT JOIN hotel_reservations r ON r.reservation_id = o.reservation_id LEFT JOIN hotel_rooms rm ON rm.room_id = r.room_id
                     LEFT JOIN employees e ON e.employee_id = o.server_id
                     LEFT JOIN users vu ON vu.user_id = o.void_requested_by LEFT JOIN users va ON va.user_id = o.void_approved_by
                     LEFT JOIN users du ON du.user_id = o.discount_requested_by LEFT JOIN users da ON da.user_id = o.discount_approved_by
                    WHERE o.order_id = ?", [$id]);
}

function rest_lines(string $orderId): array
{
    return hr_all('SELECT l.*, vu.username AS void_requester, va.username AS void_approver FROM rest_order_lines l
                   LEFT JOIN users vu ON vu.user_id = l.void_requested_by LEFT JOIN users va ON va.user_id = l.void_approved_by
                   WHERE l.order_id = ? ORDER BY l.created_at', [$orderId]);
}

/**
 * Recompute an open order's subtotal, service charge and total from its lines (void lines excluded).
 * Total = subtotal - discount + service charge (dine-in and room service only; VAT included).
 */
function rest_recalc(string $orderId): array
{
    $subtotal = fin_round((float) hr_val("SELECT COALESCE(SUM(qty * unit_price), 0) FROM rest_order_lines WHERE order_id = ? AND kitchen_status <> 'Void'", [$orderId]));
    $order = hr_one('SELECT discount, order_type FROM rest_orders WHERE order_id = ?', [$orderId]);
    $discount = min($subtotal, (float) ($order['discount'] ?? 0));
    $serviceCharge = sc_applies_to_order((string) ($order['order_type'] ?? '')) ? sc_amount($subtotal - $discount) : 0.0;
    $total = fin_round($subtotal - $discount + $serviceCharge);
    hr_exec('UPDATE rest_orders SET subtotal = ?, discount = ?, service_charge = ?, total = ? WHERE order_id = ?', [$subtotal, $discount, $serviceCharge, $total, $orderId]);
    return ['subtotal' => $subtotal, 'discount' => $discount, 'service_charge' => $serviceCharge, 'total' => $total];
}

/** VAT-inclusive sales per kind after the discount (service charge excluded), spread proportionally: ['Food' => x, 'Beverage' => y]. */
function rest_sales_by_kind(array $order): array
{
    $byKind = ['Food' => 0.0, 'Beverage' => 0.0];
    foreach (rest_lines($order['order_id']) as $line) {
        if ($line['kitchen_status'] !== 'Void') {
            $byKind[$line['kind']] += (float) $line['qty'] * (float) $line['unit_price'];
        }
    }
    $subtotal = array_sum($byKind);
    $sales = (float) $order['total'] - (float) ($order['service_charge'] ?? 0);
    $factor = $subtotal > 0 ? $sales / $subtotal : 0;
    $food = fin_round($byKind['Food'] * $factor);
    return ['Food' => $food, 'Beverage' => fin_round($sales - $food)];
}

/**
 * Close a sale. $mode 'pay' (method, cash account, reference, tendered) or 'room' (reservation_id).
 * Runs in one transaction; throws RuntimeException with a user message.
 */
function rest_close_sale(array $order, string $mode, array $opts): void
{
    erp_tx(static function () use ($order, $mode, $opts) {
        $locked = hr_one('SELECT status FROM rest_orders WHERE order_id = ? FOR UPDATE', [$order['order_id']]);
        if (!$locked || $locked['status'] !== 'Open') {
            throw new RuntimeException('This order is already closed.');
        }
        $totals = rest_recalc($order['order_id']);
        if ($totals['total'] <= 0) {
            throw new RuntimeException('The order has nothing to bill.');
        }
        $order = array_merge($order, $totals);
        $sales = rest_sales_by_kind($order);
        $dept = $order['department_id'];
        // Service charge: the staff's money (2170), VAT-able. Its part without VAT is kept for payroll.
        [$scNet, $scVat] = fin_vat_split((float) $order['service_charge']);
        hr_exec('UPDATE rest_orders SET service_charge_net = ? WHERE order_id = ?', [$scNet, $order['order_id']]);
        $userId = $_SESSION['user_id'] ?? null;

        if ($mode === 'room') {
            $res = hotel_reservation((string) ($opts['reservation_id'] ?? ''));
            if (!$res || $res['status'] !== 'Checked in') {
                throw new RuntimeException('Choose a guest who is checked in.');
            }
            hotel_folio_post(
                $res,
                'Restaurant',
                $order['outlet'] . ' · ' . $order['order_no'],
                $order['total'],
                ['source' => 'rest_orders', 'source_id' => $order['order_id'], 'revenue' => array_values(array_filter([['4100', $sales['Food'], $dept], ['4110', $sales['Beverage'], $dept],
                    ['2170', (float) $order['service_charge'], null]], static fn (array $part): bool => $part[1] > 0))]
            );
            hr_exec(
                "UPDATE rest_orders SET status = 'Charged to room', reservation_id = ?, payment_method = 'Room charge', closed_by = ?, closed_at = NOW() WHERE order_id = ?",
                [$res['reservation_id'], $userId, $order['order_id']]
            );
        } else {
            $method = in_array($opts['method'] ?? '', REST_PAY_METHODS, true) ? $opts['method'] : 'Cash';
            $cash = $opts['cash_account'] ?? ($method === 'Cash' ? '1000' : '1010');
            if (!fin_is_cash_account($cash)) {
                throw new RuntimeException('Choose the cash or bank account.');
            }
            $tendered = $method === 'Cash' ? (float) ($opts['tendered'] ?? 0) : (float) $order['total'];
            if ($method === 'Cash' && $tendered + 0.004 < (float) $order['total']) {
                throw new RuntimeException('The cash received is less than the total of ' . hr_money($order['total']) . '.');
            }
            if ($method !== 'Cash' && trim((string) ($opts['reference'] ?? '')) === '') {
                throw new RuntimeException('Enter the card approval or e-wallet reference.');
            }
            [$foodNet, $foodVat] = fin_vat_split($sales['Food']);
            [$bevNet, $bevVat] = fin_vat_split($sales['Beverage']);
            fin_post('POS sale', $order['order_id'], date('Y-m-d'), $order['order_no'] . ' · ' . $order['outlet'] . ' · ' . $method, [
                fin_dr($cash, $order['total'], null, $method . ' ' . ($opts['reference'] ?? '')),
                fin_cr('4100', $foodNet, $dept, 'Food sales'), fin_cr('4110', $bevNet, $dept, 'Beverage sales'), fin_cr('2200', $foodVat + $bevVat + $scVat, null, 'Output VAT'),
                fin_cr('2170', $scNet, null, 'Service charge for staff (RA 11360)'),
            ], 'Posted', $userId);
            hr_exec(
                "UPDATE rest_orders SET status = 'Paid', payment_method = ?, amount_tendered = ?, reference_no = ?, closed_by = ?, closed_at = NOW() WHERE order_id = ?",
                [$method, fin_round($tendered), mb_substr((string) ($opts['reference'] ?? ''), 0, 64) ?: null, $userId, $order['order_id']]
            );
        }

        // Recipe ingredients leave the outlet's storeroom; their cost is posted as cost of sales.
        $short = [];
        $issued = [];
        if ($order['storeroom_id']) {
            $needs = hr_all("SELECT r.item_id, i.name, i.unit, i.category, SUM(r.qty * l.qty) AS need FROM rest_order_lines l
                               JOIN rest_recipe_lines r ON r.menu_item_id = l.menu_item_id JOIN inventory_items i ON i.item_id = r.item_id
                              WHERE l.order_id = ? AND l.kitchen_status <> 'Void' GROUP BY r.item_id", [$order['order_id']]);
            foreach ($needs as $need) {
                $onHand = (float) (hr_val('SELECT qty FROM inventory_stock WHERE item_id = ? AND storeroom_id = ?', [$need['item_id'], $order['storeroom_id']]) ?? 0);
                $take = round(min($onHand, (float) $need['need']), 3);
                if ($take > 0) {
                    $issued[] = [$need['category'], log_stock_move(
                        $need['item_id'],
                        $order['storeroom_id'],
                        -$take,
                        null,
                        ['type' => 'Issue', 'ref_type' => 'rest_orders', 'ref_id' => $order['order_id'], 'ref_no' => $order['order_no'], 'department_id' => $dept, 'note' => 'Recipe usage']
                    ), ];
                }
                if ($take + 0.0005 < (float) $need['need']) {
                    $short[] = $need['name'] . ' ' . log_qty((float) $need['need'] - $take) . ' ' . $need['unit'];
                }
            }
            if ($issued && $dept) {
                log_post_issue('POS cost of sales', $order['order_id'], $dept, 'Cost of sales ' . $order['order_no'], $issued);
            }
        }
        if ($short) {
            hr_exec('UPDATE rest_orders SET stock_note = ? WHERE order_id = ?', ['Storeroom short: ' . mb_substr(implode(', ', $short), 0, 480), $order['order_id']]);
            hr_notify_permission('inventory.manage', null, 'rest_orders', $order['order_id'], 'Recipe stock short', $order['order_no'] . ' used more than the storeroom shows: ' . implode(', ', $short) . '. Check the count.');
        }
        hr_audit('core2.order.close', ['order_no' => $order['order_no'], 'mode' => $mode, 'total' => $order['total']]);
    });
}

function rest_outlet_options($selected = null): string
{
    return hr_options_map(array_column(hr_all('SELECT outlet_id, name FROM rest_outlets WHERE is_active = 1 ORDER BY name'), 'name', 'outlet_id'), $selected);
}

/** Recipe cost of one serving at current average costs. */
function rest_recipe_cost(string $menuItemId): float
{
    return fin_round((float) hr_val('SELECT COALESCE(SUM(r.qty * i.avg_cost), 0) FROM rest_recipe_lines r JOIN inventory_items i ON i.item_id = r.item_id WHERE r.menu_item_id = ?', [$menuItemId]));
}

/** Department that earns banquet revenue: the main restaurant outlet's department (or the first outlet that has one). */
function rest_banquet_department(): ?string
{
    $id = hr_val("SELECT department_id FROM rest_outlets WHERE department_id IS NOT NULL ORDER BY name = 'Main restaurant' DESC, name LIMIT 1");
    return $id ? (string) $id : null;
}

/** An approved ADM booking of this hall that overlaps the time (shared with ADM Facilities, so nothing is double-booked). */
function rest_hall_clash(string $facilityId, string $start, string $end, ?string $exceptReservation = null): ?array
{
    return hr_one(
        "SELECT r.purpose, r.start_at, r.end_at FROM facility_reservations r WHERE r.facility_id = ? AND r.status = 'Approved' AND r.start_at < ? AND r.end_at > ? AND r.reservation_id <> ? LIMIT 1",
        [$facilityId, $end, $start, (string) $exceptReservation]
    );
}
