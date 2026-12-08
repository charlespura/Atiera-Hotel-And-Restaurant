<?php

/**
 * CORE2 Digital room service and QR table ordering (docs/qr-ordering.md).
 *
 *   Guest:  scans the QR code on a table or in a hotel room → /booking/order.php?k=<qr_key> (no login) → menu →
 *           sends an order (rest_qr_orders). A room asks once for the checked-in guest's last name first.
 *           The status link (?k=…&o=<guest_token>) shows Received → Preparing → Ready / On the way → Served.
 *   Staff:  CORE2 → QR orders (pos.use) accepts the order: its dishes are added to the table's open POS order
 *           (or a new one; room orders go to the stay's open room-service order) and sent straight to the
 *           kitchen display. Or rejects it with a reason the guest reads.
 *   Billing: unchanged. The bill is closed in the POS: paid at the table, or charged to the room's folio.
 *
 * A QR code holds only a random key (32 hex characters). It says nothing about the table or room by itself, and
 * a new key (QR codes tab) makes the printed code stop working.
 */
require_once dirname(__DIR__, 2) . '/Support/core1/site.php'; // outlets' opening hours; loads core2.php

const QR_MAX_DISHES = 30;        // different dishes in one QR order
const QR_MAX_QTY = 20;           // of one dish
const QR_MAX_PENDING = 3;        // orders waiting at one table or room at the same time

/** Where an order goes, for staff lists: 'Table T3', 'Room 205' or 'Kiosk · Lobby kiosk'. Needs aliases q, t, rm, k. */
const QR_PLACE_SQL = "CASE WHEN q.table_id IS NOT NULL THEN CONCAT('Table ', t.name) WHEN q.room_id IS NOT NULL THEN CONCAT('Room ', rm.room_no)
                      ELSE CONCAT('Kiosk · ', COALESCE((SELECT k.name FROM guest_kiosks k WHERE k.kiosk_id = q.kiosk_id), 'kiosk')) END";

function qr_enabled(): bool
{
    return erp_setting('qr_ordering_enabled', '1') === '1';
}

function qr_new_key(): string
{
    return bin2hex(random_bytes(16));
}

/** A key from the URL, or '' when it is not 32 hex characters. */
function qr_clean_key(string $key): string
{
    $key = strtolower(trim($key));
    return preg_match('/^[a-f0-9]{32}$/D', $key) ? $key : '';
}

/** Give every table and room that has no key one. Called by the staff QR codes page. */
function qr_fill_missing_keys(): void
{
    foreach (['rest_tables' => 'table_id', 'hotel_rooms' => 'room_id'] as $table => $id) {
        foreach (hr_all("SELECT $id AS id FROM $table WHERE qr_key IS NULL") as $row) {
            hr_exec("UPDATE $table SET qr_key = ? WHERE $id = ? AND qr_key IS NULL", [qr_new_key(), $row['id']]);
        }
    }
}

/** The public ordering link printed in the QR code. */
function qr_order_url(string $key): string
{
    return hr_absolute_url('/booking/order.php?k=' . $key);
}

/** Outlet that takes room-service orders: the qr_room_outlet setting, else "Room service", else the first outlet. */
function qr_room_outlet(): ?array
{
    $name = erp_setting('qr_room_outlet', 'Room service');
    return hr_one('SELECT * FROM rest_outlets WHERE is_active = 1 ORDER BY name = ? DESC, name = ? DESC, name LIMIT 1', [$name, 'Room service']);
}

/**
 * What a QR key opens, or null:
 *   ['kind' => 'table', 'label' => 'Table T3', 'outlet' => [...], 'table_id' => …]
 *   ['kind' => 'room',  'label' => 'Room 205', 'outlet' => [...], 'room_id' => …, 'room_no' => …]
 */
function qr_target(string $key): ?array
{
    $key = qr_clean_key($key);
    if ($key === '') {
        return null;
    }
    $table = hr_one('SELECT t.table_id, t.name, t.outlet_id FROM rest_tables t JOIN rest_outlets o ON o.outlet_id = t.outlet_id
                      WHERE t.qr_key = ? AND t.is_active = 1 AND o.is_active = 1', [$key]);
    if ($table) {
        return ['kind' => 'table', 'key' => $key, 'label' => 'Table ' . $table['name'], 'table_id' => $table['table_id'],
            'outlet' => hr_one('SELECT * FROM rest_outlets WHERE outlet_id = ?', [$table['outlet_id']])];
    }
    $room = hr_one('SELECT room_id, room_no FROM hotel_rooms WHERE qr_key = ? AND is_active = 1', [$key]);
    $outlet = $room ? qr_room_outlet() : null;
    if ($room && $outlet) {
        return ['kind' => 'room', 'key' => $key, 'label' => 'Room ' . $room['room_no'], 'room_id' => $room['room_id'], 'room_no' => $room['room_no'], 'outlet' => $outlet];
    }
    return null;
}

/** The stay checked in to a room now: ['reservation_id', 'last_name', 'first_name'] or null. */
function qr_room_stay(string $roomId): ?array
{
    return hr_one("SELECT r.reservation_id, g.first_name, g.last_name FROM hotel_reservations r JOIN hotel_guests g ON g.guest_id = r.guest_id
                    WHERE r.room_id = ? AND r.status = 'Checked in' ORDER BY r.arrival DESC LIMIT 1", [$roomId]);
}

/** Last names match when they are the same apart from case, accents-as-typed, spaces and punctuation. */
function qr_same_last_name(string $typed, string $stored): bool
{
    $clean = static fn (string $s): string => preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower(trim($s)));
    return $clean($typed) !== '' && hash_equals($clean($stored), $clean($typed));
}

/**
 * Whether the outlet takes orders at this time (its opening hours on the website). No hours means always.
 * A closing time before the opening time runs past midnight; 23:59 counts as midnight.
 */
function qr_outlet_open(array $outlet, ?string $now = null): bool
{
    if (empty($outlet['opens_at']) || empty($outlet['closes_at'])) {
        return true;
    }
    $now = $now ?? date('H:i:s');
    $open = $outlet['opens_at'];
    $close = $outlet['closes_at'] >= '23:59:00' ? '24:00:00' : $outlet['closes_at'];
    if ($open === $close) {
        return true;
    }
    return $open < $close ? ($now >= $open && $now < $close) : ($now >= $open || $now < $close);
}

/** Menu shown to guests: available dishes grouped by category, in the menu's own order. */
function qr_menu(): array
{
    $groups = [];
    foreach (hr_all("SELECT m.menu_item_id, m.name, m.category, m.kind, m.price, m.description FROM rest_menu_items m
                      LEFT JOIN hr_configurable_types ct ON ct.group_key = 'restaurant_category' AND ct.name = m.category
                     WHERE m.is_available = 1 ORDER BY COALESCE(ct.sort_order, 9999), m.category, m.name") as $item) {
        $groups[$item['category']][] = $item;
    }
    return $groups;
}

/**
 * Check a guest's cart against the menu. $qty and $notes are keyed by menu_item_id.
 * Returns the lines with today's menu price; throws RuntimeException with a message for the guest.
 */
function qr_cart_lines(array $qty, array $notes = []): array
{
    $wanted = [];
    foreach ($qty as $id => $n) {
        $n = (int) $n;
        if (is_string($id) && preg_match('/^[A-Za-z0-9-]{1,36}$/D', $id) && $n > 0) {
            $wanted[$id] = min(QR_MAX_QTY, $n);
        }
    }
    if (!$wanted) {
        throw new RuntimeException('Choose at least one dish.');
    }
    if (count($wanted) > QR_MAX_DISHES) {
        throw new RuntimeException('Please order up to ' . QR_MAX_DISHES . ' different dishes at a time.');
    }
    $marks = implode(', ', array_fill(0, count($wanted), '?'));
    $menu = array_column(hr_all("SELECT menu_item_id, name, kind, price FROM rest_menu_items WHERE is_available = 1 AND menu_item_id IN ($marks)", array_keys($wanted)), null, 'menu_item_id');
    $lines = [];
    foreach ($wanted as $id => $n) {
        if (!isset($menu[$id])) {
            throw new RuntimeException('A dish you chose is no longer available. Please check the menu again.');
        }
        $note = mb_substr(trim((string) ($notes[$id] ?? '')), 0, 255);
        $lines[] = ['menu_item_id' => $id, 'name' => $menu[$id]['name'], 'kind' => $menu[$id]['kind'], 'qty' => $n,
            'unit_price' => (float) $menu[$id]['price'], 'notes' => $note !== '' ? $note : null];
    }
    return $lines;
}

/** Subtotal, service charge and estimated total of QR lines (VAT included). */
function qr_totals(array $lines, string $orderType): array
{
    $subtotal = fin_round(array_sum(array_map(static fn ($l) => (float) $l['qty'] * (float) $l['unit_price'], $lines)));
    $service = sc_applies_to_order($orderType) ? sc_amount($subtotal) : 0.0;
    return ['subtotal' => $subtotal, 'service_charge' => $service, 'total' => fin_round($subtotal + $service)];
}

/**
 * Save a guest's QR order. $target from qr_target(); $reservationId is the verified stay for a room.
 * Returns the new rest_qr_orders row. Throws RuntimeException with a message for the guest.
 */
function qr_place_order(array $target, array $lines, string $guestName, string $note, ?string $reservationId = null): array
{
    if (!qr_enabled()) {
        throw new RuntimeException('Ordering by QR code is turned off right now. Please ask our staff.');
    }
    if (!qr_outlet_open($target['outlet'])) {
        throw new RuntimeException($target['outlet']['name'] . ' is closed right now (' . site_hours($target['outlet']) . ').');
    }
    $type = $target['kind'] === 'room' ? 'Room service' : 'Dine-in';
    if ($type === 'Room service') {
        $stay = qr_room_stay($target['room_id']);
        if (!$stay || $stay['reservation_id'] !== $reservationId) {
            throw new RuntimeException('Please confirm your last name again before ordering.');
        }
    }
    $where = $type === 'Room service' ? 'room_id = ?' : 'table_id = ?';
    $pending = (int) hr_val("SELECT COUNT(*) FROM rest_qr_orders WHERE $where AND status = 'Pending'", [$target['kind'] === 'room' ? $target['room_id'] : $target['table_id']]);
    if ($pending >= QR_MAX_PENDING) {
        throw new RuntimeException('There are already ' . $pending . ' orders waiting here. Please wait until our staff accepts them.');
    }
    $id = hr_uuid();
    $totals = qr_totals($lines, $type);
    erp_tx(static function () use ($id, $target, $type, $lines, $guestName, $note, $reservationId, $totals) {
        hr_exec(
            'INSERT INTO rest_qr_orders (qr_order_id, ref_no, outlet_id, order_type, table_id, room_id, reservation_id, guest_name, note, subtotal, guest_token)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, erp_next_no('QRO'), $target['outlet']['outlet_id'], $type, $target['table_id'] ?? null, $target['room_id'] ?? null,
             $type === 'Room service' ? $reservationId : null, mb_substr(trim($guestName), 0, 120) ?: null, mb_substr(trim($note), 0, 255) ?: null,
             $totals['subtotal'], qr_new_key()]
        );
        foreach ($lines as $l) {
            hr_exec(
                'INSERT INTO rest_qr_order_lines (line_id, qr_order_id, menu_item_id, name, kind, qty, unit_price, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [hr_uuid(), $id, $l['menu_item_id'], $l['name'], $l['kind'], $l['qty'], $l['unit_price'], $l['notes']]
            );
        }
    });
    $order = hr_one('SELECT * FROM rest_qr_orders WHERE qr_order_id = ?', [$id]);
    hr_notify_permission(
        'pos.use',
        null,
        'rest_qr_orders',
        $id,
        'New QR order · ' . $target['label'],
        $order['ref_no'] . ' · ' . $target['outlet']['name'] . ' · ' . count($lines) . ' dish(es) · ' . hr_money($totals['total']) . '. Accept it in Restaurant → QR orders.'
    );
    hr_audit('core2.qr_order.place', ['ref_no' => $order['ref_no'], 'where' => $target['label'], 'subtotal' => $totals['subtotal']]);
    return $order;
}

function qr_order_lines(string $qrOrderId): array
{
    return hr_all('SELECT * FROM rest_qr_order_lines WHERE qr_order_id = ? ORDER BY name', [$qrOrderId]);
}

/** A QR order with where it is going: label, outlet name, table, room. */
function qr_order(string $qrOrderId): ?array
{
    return hr_one("SELECT q.*, o.name AS outlet, t.name AS table_name, rm.room_no, " . QR_PLACE_SQL . " AS place
                     FROM rest_qr_orders q JOIN rest_outlets o ON o.outlet_id = q.outlet_id
                     LEFT JOIN rest_tables t ON t.table_id = q.table_id LEFT JOIN hotel_rooms rm ON rm.room_id = q.room_id
                    WHERE q.qr_order_id = ?", [$qrOrderId]);
}

/**
 * Accept a pending QR order: add its dishes to the POS and send them to the kitchen. Returns the POS order id.
 * Dine-in: the table's open order, or a new one for $covers guests. Room service: the stay's open room-service
 * order in the outlet, or a new one. Throws RuntimeException with a message for staff.
 */
function qr_accept(string $qrOrderId, array $me, int $covers = 1): string
{
    return erp_tx(static function () use ($qrOrderId, $me, $covers) {
        $q = hr_one('SELECT * FROM rest_qr_orders WHERE qr_order_id = ? FOR UPDATE', [$qrOrderId]);
        if (!$q || $q['status'] !== 'Pending') {
            throw new RuntimeException('This QR order was already handled.');
        }
        $kiosk = $q['table_id'] === null && $q['room_id'] === null;
        if ($kiosk) {
            $orderId = null; // every kiosk order is its own bill, paid at the counter
        } elseif ($q['order_type'] === 'Room service') {
            $stay = $q['room_id'] ? qr_room_stay($q['room_id']) : null;
            if (!$stay || $stay['reservation_id'] !== $q['reservation_id']) {
                throw new RuntimeException('The guest is no longer checked in to that room. Reject the order with a note.');
            }
            $orderId = hr_val(
                "SELECT order_id FROM rest_orders WHERE reservation_id = ? AND outlet_id = ? AND order_type = 'Room service' AND status = 'Open' ORDER BY opened_at LIMIT 1 FOR UPDATE",
                [$q['reservation_id'], $q['outlet_id']]
            );
        } else {
            $orderId = hr_val("SELECT order_id FROM rest_orders WHERE table_id = ? AND status = 'Open' LIMIT 1 FOR UPDATE", [$q['table_id']]);
        }
        if (!$orderId) {
            $orderId = hr_uuid();
            $guest = $q['guest_name'];
            if ($q['order_type'] === 'Room service') {
                $guest = (string) hr_val("SELECT CONCAT(g.first_name, ' ', g.last_name) FROM hotel_reservations r JOIN hotel_guests g ON g.guest_id = r.guest_id WHERE r.reservation_id = ?", [$q['reservation_id']]);
            }
            hr_exec(
                "INSERT INTO rest_orders (order_id, order_no, outlet_id, order_type, source, table_id, reservation_id, guest_name, covers, server_id, opened_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$orderId, erp_next_no('ORD'), $q['outlet_id'], $q['order_type'], $kiosk ? 'Kiosk' : 'QR', $q['table_id'], $q['order_type'] === 'Room service' ? $q['reservation_id'] : null,
                 $guest ?: null, max(1, min(60, $covers)), $me['employee_id'] ?? null, $me['user_id']]
            );
        }
        foreach (qr_order_lines($q['qr_order_id']) as $l) {
            hr_exec(
                'INSERT INTO rest_order_lines (line_id, order_id, qr_order_id, menu_item_id, name, kind, qty, unit_price, notes, sent_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())',
                [hr_uuid(), $orderId, $q['qr_order_id'], $l['menu_item_id'], $l['name'], $l['kind'], $l['qty'], $l['unit_price'], $l['notes']]
            );
        }
        rest_recalc($orderId);
        hr_exec("UPDATE rest_qr_orders SET status = 'Accepted', order_id = ?, handled_by = ?, handled_at = NOW() WHERE qr_order_id = ?", [$orderId, $me['user_id'], $q['qr_order_id']]);
        hr_audit('core2.qr_order.accept', ['ref_no' => $q['ref_no'], 'order_id' => $orderId]);
        return $orderId;
    });
}

function qr_reject(string $qrOrderId, array $me, string $reason): void
{
    $reason = mb_substr(trim($reason), 0, 255);
    if ($reason === '') {
        throw new RuntimeException('Write a short reason the guest will read.');
    }
    $q = hr_one('SELECT ref_no FROM rest_qr_orders WHERE qr_order_id = ?', [$qrOrderId]);
    if (!$q || !hr_exec(
        "UPDATE rest_qr_orders SET status = 'Rejected', reject_reason = ?, handled_by = ?, handled_at = NOW() WHERE qr_order_id = ? AND status = 'Pending'",
        [$reason, $me['user_id'], $qrOrderId]
    )) {
        throw new RuntimeException('This QR order was already handled.');
    }
    hr_audit('core2.qr_order.reject', ['ref_no' => $q['ref_no'], 'reason' => $reason]);
}

/**
 * Where a guest's order is, for the status page:
 *   ['step' => 0..3, 'label' => …, 'tone' => 'ok'|'warn'|'off', 'lines' => [...with kitchen status]]
 * Steps: 0 Received (waiting for staff), 1 Preparing, 2 Ready / On the way, 3 Served / Delivered.
 */
function qr_guest_status(array $q): array
{
    $room = $q['order_type'] === 'Room service';
    if ($q['status'] === 'Rejected') {
        return ['step' => -1, 'label' => 'Not accepted', 'tone' => 'off', 'lines' => qr_order_lines($q['qr_order_id'])];
    }
    if ($q['status'] === 'Cancelled') {
        return ['step' => -1, 'label' => 'Cancelled', 'tone' => 'off', 'lines' => qr_order_lines($q['qr_order_id'])];
    }
    if ($q['status'] === 'Pending') {
        $kiosk = $q['table_id'] === null && $q['room_id'] === null;
        return ['step' => 0, 'label' => $kiosk ? 'Received · please pay at the counter' : 'Received · waiting for our staff', 'tone' => 'warn', 'lines' => qr_order_lines($q['qr_order_id'])];
    }
    $lines = hr_all('SELECT name, qty, unit_price, notes, kitchen_status FROM rest_order_lines WHERE qr_order_id = ? ORDER BY name', [$q['qr_order_id']]);
    $live = array_values(array_filter($lines, static fn ($l) => $l['kitchen_status'] !== 'Void'));
    $states = array_column($live, 'kitchen_status');
    if (!$live) {
        return ['step' => -1, 'label' => 'Cancelled by the restaurant', 'tone' => 'off', 'lines' => $lines];
    }
    if (!array_diff($states, ['Served'])) {
        return ['step' => 3, 'label' => $room ? 'Delivered · enjoy your meal' : ($q['order_type'] === 'Take-out' ? 'Picked up · enjoy your meal' : 'Served · enjoy your meal'), 'tone' => 'ok', 'lines' => $lines];
    }
    if (!array_diff($states, ['Ready', 'Served'])) {
        $ready = $room ? 'On the way to your room' : ($q['table_id'] === null ? 'Ready · please pick it up at the counter' : 'Ready · coming to your table');
        return ['step' => 2, 'label' => $ready, 'tone' => 'ok', 'lines' => $lines];
    }
    return ['step' => 1, 'label' => 'Accepted · preparing in the kitchen', 'tone' => 'warn', 'lines' => $lines];
}
