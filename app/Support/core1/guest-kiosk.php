<?php

/**
 * Self-service kiosk with an AI helper (docs/kiosk.md).
 *
 *   Device:  a touch screen opens /kiosk/?k=<device_key>. Staff add kiosks in CORE2 → QR orders → Kiosks and choose
 *            the restaurant that cooks its food and whether it takes room requests. A new key stops the old link.
 *   Food:    the guest picks Dine-in or Take-out, fills the cart (by touch or with the AI helper) and taps Send.
 *            The order joins the QR order queue (rest_qr_orders, no table, kiosk_id set). Staff accept it in
 *            CORE2 → QR orders: a new POS bill opens and the dishes go to the kitchen display. The guest pays at
 *            the counter; the POS closes the bill as usual.
 *   Rooms:   the guest picks dates and a room type and leaves a name and mobile. The reservation is saved as a
 *            Request (source Kiosk); the front desk confirms it in CORE1 → Reservations and takes the deposit.
 *
 * The AI helper (app/Services/Kiosk/KioskAssistant.php) can only search the menu, change the cart, check free
 * rooms and pre-fill the room form. Sending an order or a room request is always the guest's own tap, and every
 * price, dish and free room is checked again here on the server.
 */
require_once dirname(__DIR__, 2) . '/Core2/Restaurant/qr-ordering.php';
if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    // Its own session, apart from staff and the guest website. A kiosk runs all day, so the session lasts 12 hours.
    ini_set('session.gc_maxlifetime', '43200');
    session_name('ATIERA_KIOSK');
    session_set_cookie_params(['lifetime' => 0, 'httponly' => true, 'samesite' => 'Strict', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
    session_start();
}
require_once dirname(__DIR__) . '/core1/booking.php'; // booking_mobile_normalize(), booking_rate_limited()

const GUEST_KIOSK_MAX_PENDING = 25;     // food orders from one kiosk waiting for staff at the same time
const GUEST_KIOSK_MAX_NIGHTS = 30;
const GUEST_KIOSK_MAX_GUESTS = 12;
const GUEST_KIOSK_ORDER_TYPES = ['Dine-in', 'Take-out'];

function guest_kiosk_enabled(): bool
{
    return erp_setting('kiosk_enabled', '1') === '1';
}

function guest_kiosk_ai_enabled(): bool
{
    return erp_setting('kiosk_ai_enabled', '1') === '1';
}

/** The active kiosk with this key, with its outlet (or null when it takes no food orders). */
function guest_kiosk_device(string $key): ?array
{
    $key = qr_clean_key($key);
    if ($key === '') {
        return null;
    }
    $kiosk = hr_one('SELECT * FROM guest_kiosks WHERE device_key = ? AND is_active = 1', [$key]);
    if (!$kiosk) {
        return null;
    }
    $kiosk['outlet'] = $kiosk['outlet_id'] ? hr_one('SELECT * FROM rest_outlets WHERE outlet_id = ? AND is_active = 1', [$kiosk['outlet_id']]) : null;
    $kiosk['takes_food'] = $kiosk['outlet'] !== null;
    $kiosk['takes_rooms'] = (bool) $kiosk['takes_rooms'];
    return $kiosk;
}

/** Remember that the kiosk is online (at most once a minute). */
function guest_kiosk_touch(array $kiosk): void
{
    if (!$kiosk['last_seen_at'] || strtotime($kiosk['last_seen_at']) < time() - 60) {
        hr_exec('UPDATE guest_kiosks SET last_seen_at = NOW() WHERE kiosk_id = ?', [$kiosk['kiosk_id']]);
    }
}

function guest_kiosk_url(string $key): string
{
    return hr_absolute_url('/kiosk/?k=' . $key);
}

/* ---------- Menu and cart ---------- */

/**
 * The menu as the kiosk shows it: available dishes in menu order, each with a short code (M1, M2, …) that the
 * AI helper uses instead of the long id. Codes stay the same for this session while the menu stays the same.
 */
function guest_kiosk_menu(): array
{
    $items = [];
    $n = 0;
    foreach (qr_menu() as $category => $dishes) {
        foreach ($dishes as $d) {
            $items[] = ['code' => 'M' . (++$n), 'id' => $d['menu_item_id'], 'name' => $d['name'], 'category' => $category,
                'kind' => $d['kind'], 'price' => (float) $d['price'], 'description' => (string) ($d['description'] ?? '')];
        }
    }
    return $items;
}

/** The guest's cart in the session: [menu_item_id => ['qty' => n, 'note' => '…']]. */
function guest_kiosk_cart(): array
{
    return is_array($_SESSION['kiosk_cart'] ?? null) ? $_SESSION['kiosk_cart'] : [];
}

/**
 * Set how many of a dish are in the cart (0 removes it). Only available dishes; at most QR_MAX_QTY of one dish
 * and QR_MAX_DISHES different dishes. A null note keeps the note there is. Throws RuntimeException for the guest.
 */
function guest_kiosk_cart_set(string $menuItemId, int $qty, ?string $note = null): void
{
    $cart = guest_kiosk_cart();
    if ($qty <= 0) {
        unset($cart[$menuItemId]);
        $_SESSION['kiosk_cart'] = $cart;
        return;
    }
    if (!hr_val('SELECT 1 FROM rest_menu_items WHERE menu_item_id = ? AND is_available = 1', [$menuItemId])) {
        throw new RuntimeException('That dish is not available right now.');
    }
    if (!isset($cart[$menuItemId]) && count($cart) >= QR_MAX_DISHES) {
        throw new RuntimeException('Please order up to ' . QR_MAX_DISHES . ' different dishes at a time.');
    }
    $cart[$menuItemId] = ['qty' => min(QR_MAX_QTY, $qty),
        'note' => $note !== null ? mb_substr(trim($note), 0, 120) : ($cart[$menuItemId]['note'] ?? '')];
    $_SESSION['kiosk_cart'] = $cart;
}

/** The cart with today's names and prices, and its totals for the order type. Unavailable dishes drop out. */
function guest_kiosk_cart_view(string $orderType): array
{
    $cart = guest_kiosk_cart();
    $lines = [];
    if ($cart) {
        $ids = array_keys($cart);
        $menu = array_column(hr_all('SELECT menu_item_id, name, kind, price FROM rest_menu_items WHERE is_available = 1 AND menu_item_id IN ('
            . implode(', ', array_fill(0, count($ids), '?')) . ')', $ids), null, 'menu_item_id');
        foreach ($cart as $id => $c) {
            if (isset($menu[$id])) {
                $lines[] = ['menu_item_id' => $id, 'name' => $menu[$id]['name'], 'kind' => $menu[$id]['kind'], 'qty' => (int) $c['qty'],
                    'unit_price' => (float) $menu[$id]['price'], 'notes' => $c['note'] !== '' ? $c['note'] : null];
            }
        }
    }
    $totals = qr_totals($lines, guest_kiosk_order_type($orderType));
    return ['lines' => $lines, 'count' => array_sum(array_column($lines, 'qty'))] + $totals;
}

function guest_kiosk_order_type(string $type): string
{
    return in_array($type, GUEST_KIOSK_ORDER_TYPES, true) ? $type : 'Take-out';
}

/**
 * Send the cart to the restaurant. Returns the new rest_qr_orders row. Throws RuntimeException for the guest.
 * The order waits in CORE2 → QR orders; the guest pays at the counter.
 */
function guest_kiosk_place_order(array $kiosk, string $orderType, string $guestName, string $note = ''): array
{
    if (!guest_kiosk_enabled()) {
        throw new RuntimeException('The kiosk is paused right now. Please order at the counter.');
    }
    if (!$kiosk['takes_food']) {
        throw new RuntimeException('This kiosk does not take food orders. Please ask our staff.');
    }
    $outlet = $kiosk['outlet'];
    if (!qr_outlet_open($outlet)) {
        throw new RuntimeException($outlet['name'] . ' is closed right now (' . site_hours($outlet) . ').');
    }
    $guestName = mb_substr(trim($guestName), 0, 60);
    if ($guestName === '') {
        throw new RuntimeException('Please type a name so we can call you when your order is ready.');
    }
    $type = guest_kiosk_order_type($orderType);
    $cart = guest_kiosk_cart();
    $lines = qr_cart_lines(array_map(static fn ($c) => $c['qty'], $cart), array_map(static fn ($c) => $c['note'], $cart));
    $pending = (int) hr_val("SELECT COUNT(*) FROM rest_qr_orders WHERE kiosk_id = ? AND status = 'Pending'", [$kiosk['kiosk_id']]);
    if ($pending >= GUEST_KIOSK_MAX_PENDING) {
        throw new RuntimeException('Our staff are busy with ' . $pending . ' kiosk orders. Please order at the counter.');
    }
    $id = hr_uuid();
    $totals = qr_totals($lines, $type);
    erp_tx(static function () use ($id, $kiosk, $outlet, $type, $lines, $guestName, $note, $totals) {
        hr_exec(
            'INSERT INTO rest_qr_orders (qr_order_id, ref_no, outlet_id, order_type, kiosk_id, guest_name, note, subtotal, guest_token)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, erp_next_no('KIO'), $outlet['outlet_id'], $type, $kiosk['kiosk_id'], $guestName, mb_substr(trim($note), 0, 255) ?: null,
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
        'New kiosk order · ' . $kiosk['name'],
        $order['ref_no'] . ' · ' . $type . ' · ' . $guestName . ' · ' . count($lines) . ' dish(es) · ' . hr_money($totals['total'])
        . '. The guest pays at the counter. Accept it in Restaurant → QR orders.'
    );
    hr_audit('core2.kiosk_order.place', ['ref_no' => $order['ref_no'], 'kiosk' => $kiosk['name'], 'type' => $type, 'subtotal' => $totals['subtotal']]);
    $_SESSION['kiosk_cart'] = [];
    return $order + ['total' => $totals['total'], 'service_charge' => $totals['service_charge']];
}

/* ---------- Rooms ---------- */

/**
 * Check stay dates from the guest or the AI. Returns [arrival, departure, guests] or throws RuntimeException.
 */
function guest_kiosk_stay(string $arrival, string $departure, int $guests): array
{
    $a = DateTime::createFromFormat('!Y-m-d', $arrival);
    $d = DateTime::createFromFormat('!Y-m-d', $departure);
    if (!$a || $a->format('Y-m-d') !== $arrival || !$d || $d->format('Y-m-d') !== $departure) {
        throw new RuntimeException('Choose your arrival and departure dates.');
    }
    if ($arrival < date('Y-m-d')) {
        throw new RuntimeException('The arrival date cannot be in the past.');
    }
    if ($departure <= $arrival) {
        throw new RuntimeException('The departure date must be after the arrival date.');
    }
    if (hotel_nights($arrival, $departure) > GUEST_KIOSK_MAX_NIGHTS) {
        throw new RuntimeException('The kiosk books up to ' . GUEST_KIOSK_MAX_NIGHTS . ' nights. For a longer stay, please ask the front desk.');
    }
    if ($arrival > date('Y-m-d', strtotime('+365 days'))) {
        throw new RuntimeException('Rooms can be requested up to a year ahead.');
    }
    if ($guests < 1 || $guests > GUEST_KIOSK_MAX_GUESTS) {
        throw new RuntimeException('Choose 1 to ' . GUEST_KIOSK_MAX_GUESTS . ' guests. For a bigger group, please ask the front desk.');
    }
    return [$arrival, $departure, $guests];
}

/**
 * Every active room type for the stay: free rooms, whether it fits the party and the price for the whole stay
 * (VAT included). Open rooms first, then cheapest.
 */
function guest_kiosk_rooms(string $arrival, string $departure, int $guests): array
{
    [$arrival, $departure, $guests] = guest_kiosk_stay($arrival, $departure, $guests);
    $rooms = [];
    foreach (hr_all('SELECT * FROM hotel_room_types WHERE is_active = 1 ORDER BY sort_order, base_rate') as $t) {
        $free = hotel_available($t['type_id'], $arrival, $departure);
        $fits = $guests <= (int) $t['max_guests'];
        $quote = $fits && $free > 0 ? hotel_quote($t['type_id'], $arrival, $departure, $guests) : null;
        $photos = site_room_photos($t);
        $rooms[] = ['type_id' => $t['type_id'], 'name' => $t['name'], 'max_guests' => (int) $t['max_guests'],
            'description' => (string) ($t['description'] ?? ''), 'amenities' => (string) ($t['amenities'] ?? ''),
            'base_rate' => (float) $t['base_rate'], 'free' => $free, 'fits' => $fits,
            'state' => !$fits ? 'too_small' : ($free < 1 ? 'full' : 'open'),
            'nights' => hotel_nights($arrival, $departure), 'total' => $quote['total'] ?? null, 'rate' => $quote['rate'] ?? null,
            'photo' => $photos[0]['url'] ?? null];
    }
    usort($rooms, static fn ($a, $b) => [$a['state'] !== 'open', $a['total'] ?? PHP_FLOAT_MAX] <=> [$b['state'] !== 'open', $b['total'] ?? PHP_FLOAT_MAX]);
    return ['arrival' => $arrival, 'departure' => $departure, 'guests' => $guests, 'rooms' => $rooms];
}

/**
 * Save a room request from the kiosk. Returns ['res_no', 'room', 'arrival', 'departure', 'nights', 'total'].
 * Throws RuntimeException for the guest. The front desk confirms it and takes the deposit at the counter.
 */
function guest_kiosk_request_room(array $kiosk, array $in): array
{
    if (!guest_kiosk_enabled()) {
        throw new RuntimeException('The kiosk is paused right now. Please ask the front desk.');
    }
    if (!$kiosk['takes_rooms']) {
        throw new RuntimeException('This kiosk does not take room requests. Please ask the front desk.');
    }
    [$arrival, $departure, $guests] = guest_kiosk_stay((string) ($in['arrival'] ?? ''), (string) ($in['departure'] ?? ''), (int) ($in['guests'] ?? 0));
    $type = hr_one('SELECT * FROM hotel_room_types WHERE type_id = ? AND is_active = 1', [(string) ($in['type_id'] ?? '')]);
    $first = mb_substr(trim((string) ($in['first_name'] ?? '')), 0, 80);
    $last = mb_substr(trim((string) ($in['last_name'] ?? '')), 0, 80);
    $email = mb_strtolower(trim((string) ($in['email'] ?? '')));
    $phone = booking_mobile_normalize((string) ($in['phone'] ?? ''));
    if (!$type) {
        throw new RuntimeException('Choose a room.');
    }
    if ($first === '' || $last === '') {
        throw new RuntimeException('Type your first and last name.');
    }
    if ($phone === null) {
        throw new RuntimeException('Type a mobile number such as 09171234567, or + and the country code for a number abroad.');
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('That email does not look right. You can also leave it empty.');
    }
    if (empty($in['consent'])) {
        throw new RuntimeException('Please agree to how we use your details.');
    }
    if ($guests > (int) $type['max_guests']) {
        throw new RuntimeException($type['name'] . ' sleeps up to ' . (int) $type['max_guests'] . ' guests.');
    }
    if (hotel_available($type['type_id'], $arrival, $departure) < 1) {
        throw new RuntimeException('Sorry, ' . $type['name'] . ' was just booked for those dates. Please choose another room.');
    }
    $quote = hotel_quote($type['type_id'], $arrival, $departure, $guests);
    $requests = mb_substr(trim((string) ($in['requests'] ?? '')), 0, 400);
    $id = hr_uuid();
    $no = erp_tx(static function () use ($id, $first, $last, $email, $phone, $type, $arrival, $departure, $guests, $quote, $requests, $kiosk) {
        $guestId = hotel_guest_upsert($first, $last, $email !== '' ? $email : null, $phone);
        $no = erp_next_no('RES');
        hr_exec(
            "INSERT INTO hotel_reservations (reservation_id, res_no, guest_id, type_id, arrival, departure, adults, rate, stay_total, source, status, special_requests)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Kiosk', 'Request', ?)",
            [$id, $no, $guestId, $type['type_id'], $arrival, $departure, $guests, $quote['rate'], $quote['total'],
             mb_substr('Sent from ' . $kiosk['name'] . ($requests !== '' ? ': ' . $requests : '.'), 0, 500)]
        );
        return $no;
    });
    hr_notify_permission(
        'reservation.manage',
        null,
        'hotel_reservations',
        $id,
        'Kiosk room request ' . $no,
        "$first $last asks for " . $type['name'] . ' from ' . hr_date($arrival, 'M j') . ' to ' . hr_date($departure, 'M j') . ' (' . hr_money($quote['total'])
        . '), sent from ' . $kiosk['name'] . '. The guest is coming to the front desk.'
    );
    hr_audit('core1.kiosk_room.request', ['res_no' => $no, 'kiosk' => $kiosk['name'], 'type' => $type['name'], 'total' => $quote['total']]);
    if ($email !== '' && !hr_is_local()) {
        hr_send_mail(
            $email,
            "We received your room request $no",
            '<p>Dear ' . hr_e($first) . ',</p><p>Thank you. We received your request for a ' . hr_e($type['name']) . ' from ' . hr_date($arrival) . ' to ' . hr_date($departure)
            . ' (' . hr_money($quote['total']) . ', VAT included). Please see our front desk to confirm it and pay the deposit.</p><p>Reference: <strong>' . hr_e($no) . '</strong></p><p>ATIERA Hotel &amp; Restaurant</p>'
        );
    }
    unset($_SESSION['kiosk_room_draft']);
    return ['res_no' => $no, 'room' => $type['name'], 'arrival' => $arrival, 'departure' => $departure, 'guests' => $guests,
        'nights' => $quote['nights'], 'total' => $quote['total']];
}

/* ---------- Session ---------- */

/** Start over for the next guest: empty cart, no room draft, no AI conversation. The kiosk stays signed in. */
function guest_kiosk_reset(): void
{
    unset($_SESSION['kiosk_cart'], $_SESSION['kiosk_room_draft'], $_SESSION['kiosk_ai'], $_SESSION['kiosk_type']);
}
