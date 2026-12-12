<?php

namespace App\Core1\Booking;

use App\Core1\Hotel\HotelOperations;
use App\Core2\Restaurant\QrGuestService;
use App\Exceptions\RuleViolation;
use App\Fin\Financials\BudgetGuard;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Format;
use App\Support\Notifications\Notifier;
use App\Support\Settings;
use DateTime;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The self-service kiosk (legacy app/Core1/Hotel/guest-kiosk.php, docs/kiosk.md). A touch screen opens
 * /kiosk/?k=<device_key>. Food orders join the QR order queue (no table, kiosk_id set) and are paid at the counter;
 * room requests are saved as a Request (source Kiosk) for the front desk. The AI helper can only change the cart and
 * the room form; every dish, price and free room is checked again here. RuleViolation messages are for the guest.
 * The cart, order type, room draft and AI conversation live in the Laravel session.
 */
final class GuestKiosk
{
    public const MAX_PENDING = 25;     // food orders from one kiosk waiting for staff at the same time

    public const MAX_NIGHTS = 30;

    public const MAX_GUESTS = 12;

    public const ORDER_TYPES = ['Dine-in', 'Take-out'];

    public function __construct(
        private Settings $settings,
        private Request $request,
        private QrGuestService $qr,
        private HotelOperations $hotel,
        private BudgetGuard $numbers,
        private Notifier $notifier,
        private AuditTrail $audit,
    ) {}

    public function enabled(): bool
    {
        return (string) $this->settings->get('kiosk_enabled', '1') === '1';
    }

    public function aiEnabled(): bool
    {
        return (string) $this->settings->get('kiosk_ai_enabled', '1') === '1';
    }

    /** @return array<string, mixed>|null the active kiosk with this key, with its outlet (null when it takes no food orders) */
    public function device(string $key): ?array
    {
        $key = QrGuestService::cleanKey($key);
        $kiosk = $key !== '' ? Db::one('SELECT * FROM guest_kiosks WHERE device_key = ? AND is_active = 1', [$key]) : null;
        if (! $kiosk) {
            return null;
        }
        $kiosk['outlet'] = $kiosk['outlet_id'] ? Db::one('SELECT * FROM rest_outlets WHERE outlet_id = ? AND is_active = 1', [$kiosk['outlet_id']]) : null;
        $kiosk['takes_food'] = $kiosk['outlet'] !== null;
        $kiosk['takes_rooms'] = (bool) $kiosk['takes_rooms'];

        return $kiosk;
    }

    /** @param array<string, mixed> $kiosk remember that the kiosk is online (at most once a minute) */
    public function touch(array $kiosk): void
    {
        if (! $kiosk['last_seen_at'] || strtotime((string) $kiosk['last_seen_at']) < time() - 60) {
            Db::exec('UPDATE guest_kiosks SET last_seen_at = ? WHERE kiosk_id = ?', [now()->format('Y-m-d H:i:s'), $kiosk['kiosk_id']]);
        }
    }

    /** @return list<array<string, mixed>> available dishes in menu order, each with a short code (M1, M2, …) for the AI helper */
    public function menu(): array
    {
        $items = [];
        $n = 0;
        foreach ($this->qr->menu() as $category => $dishes) {
            foreach ($dishes as $d) {
                $items[] = ['code' => 'M'.(++$n), 'id' => $d['menu_item_id'], 'name' => $d['name'], 'category' => $category,
                    'kind' => $d['kind'], 'price' => (float) $d['price'], 'description' => (string) ($d['description'] ?? '')];
            }
        }

        return $items;
    }

    /** @return array<string, array{qty: int, note: string}> */
    public function cart(): array
    {
        $cart = $this->request->session()->get('kiosk_cart');

        return is_array($cart) ? $cart : [];
    }

    /** How many of a dish are in the cart (0 removes it); a null note keeps the note there is. */
    public function cartSet(string $menuItemId, int $qty, ?string $note = null): void
    {
        $cart = $this->cart();
        if ($qty <= 0) {
            unset($cart[$menuItemId]);
            $this->request->session()->put('kiosk_cart', $cart);

            return;
        }
        if (! Db::val('SELECT 1 FROM rest_menu_items WHERE menu_item_id = ? AND is_available = 1', [$menuItemId])) {
            throw new RuleViolation('That dish is not available right now.');
        }
        if (! isset($cart[$menuItemId]) && count($cart) >= QrGuestService::MAX_DISHES) {
            throw new RuleViolation('Please order up to '.QrGuestService::MAX_DISHES.' different dishes at a time.');
        }
        $cart[$menuItemId] = ['qty' => min(QrGuestService::MAX_QTY, $qty),
            'note' => $note !== null ? mb_substr(trim($note), 0, 120) : ($cart[$menuItemId]['note'] ?? '')];
        $this->request->session()->put('kiosk_cart', $cart);
    }

    /** @return array<string, mixed> the cart at today's names and prices, with its totals; unavailable dishes drop out */
    public function cartView(string $orderType): array
    {
        $cart = $this->cart();
        $lines = [];
        if ($cart) {
            $ids = array_map('strval', array_keys($cart));
            $menu = array_column(Db::all('SELECT menu_item_id, name, kind, price FROM rest_menu_items WHERE is_available = 1 AND menu_item_id IN ('
                .implode(', ', array_fill(0, count($ids), '?')).')', $ids), null, 'menu_item_id');
            foreach ($cart as $id => $c) {
                if (isset($menu[$id])) {
                    $lines[] = ['menu_item_id' => (string) $id, 'name' => $menu[$id]['name'], 'kind' => $menu[$id]['kind'], 'qty' => (int) $c['qty'],
                        'unit_price' => (float) $menu[$id]['price'], 'notes' => $c['note'] !== '' ? $c['note'] : null];
                }
            }
        }

        return ['lines' => $lines, 'count' => array_sum(array_column($lines, 'qty'))] + $this->qr->totals($lines, self::orderType($orderType));
    }

    public static function orderType(string $type): string
    {
        return in_array($type, self::ORDER_TYPES, true) ? $type : 'Take-out';
    }

    /**
     * @param  array<string, mixed>  $kiosk
     * @return array<string, mixed> the new rest_qr_orders row with total and service_charge
     */
    public function placeOrder(array $kiosk, string $orderType, string $guestName, string $note = ''): array
    {
        if (! $this->enabled()) {
            throw new RuleViolation('The kiosk is paused right now. Please order at the counter.');
        }
        if (! $kiosk['takes_food']) {
            throw new RuleViolation('This kiosk does not take food orders. Please ask our staff.');
        }
        $outlet = $kiosk['outlet'];
        if (! QrGuestService::outletOpen($outlet)) {
            throw new RuleViolation($outlet['name'].' is closed right now ('.BookingSite::hours($outlet).').');
        }
        $guestName = mb_substr(trim($guestName), 0, 60);
        if ($guestName === '') {
            throw new RuleViolation('Please type a name so we can call you when your order is ready.');
        }
        $type = self::orderType($orderType);
        $cart = $this->cart();
        $lines = $this->qr->cartLines(array_map(static fn ($c) => $c['qty'], $cart), array_map(static fn ($c) => $c['note'], $cart));
        $pending = (int) Db::val("SELECT COUNT(*) FROM rest_qr_orders WHERE kiosk_id = ? AND status = 'Pending'", [$kiosk['kiosk_id']]);
        if ($pending >= self::MAX_PENDING) {
            throw new RuleViolation('Our staff are busy with '.$pending.' kiosk orders. Please order at the counter.');
        }
        $id = (string) Str::uuid();
        $totals = $this->qr->totals($lines, $type);
        Db::tx(function () use ($id, $kiosk, $outlet, $type, $lines, $guestName, $note, $totals): void {
            Db::exec('INSERT INTO rest_qr_orders (qr_order_id, ref_no, outlet_id, order_type, kiosk_id, guest_name, note, subtotal, guest_token)
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [$id, $this->numbers->nextNumber('KIO'), $outlet['outlet_id'], $type, $kiosk['kiosk_id'], $guestName,
                mb_substr(trim($note), 0, 255) ?: null, $totals['subtotal'], bin2hex(random_bytes(16))]);
            foreach ($lines as $l) {
                Db::exec('INSERT INTO rest_qr_order_lines (line_id, qr_order_id, menu_item_id, name, kind, qty, unit_price, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [(string) Str::uuid(), $id, $l['menu_item_id'], $l['name'], $l['kind'], $l['qty'], $l['unit_price'], $l['notes']]);
            }
        });
        $order = Db::one('SELECT * FROM rest_qr_orders WHERE qr_order_id = ?', [$id]);
        $this->notifier->permission('pos.use', null, 'rest_qr_orders', $id, 'New kiosk order · '.$kiosk['name'],
            $order['ref_no'].' · '.$type.' · '.$guestName.' · '.count($lines).' dish(es) · '.Format::money($totals['total']).'. The guest pays at the counter. Accept it in Restaurant → QR orders.');
        $this->audit->log('core2.kiosk_order.place', ['ref_no' => $order['ref_no'], 'kiosk' => $kiosk['name'], 'type' => $type, 'subtotal' => $totals['subtotal']]);
        $this->request->session()->put('kiosk_cart', []);

        return $order + ['total' => $totals['total'], 'service_charge' => $totals['service_charge']];
    }

    /** @return array{0: string, 1: string, 2: int} checked stay dates and party size */
    public function stay(string $arrival, string $departure, int $guests): array
    {
        $a = DateTime::createFromFormat('!Y-m-d', $arrival);
        $d = DateTime::createFromFormat('!Y-m-d', $departure);
        if (! $a || $a->format('Y-m-d') !== $arrival || ! $d || $d->format('Y-m-d') !== $departure) {
            throw new RuleViolation('Choose your arrival and departure dates.');
        }
        if ($arrival < date('Y-m-d')) {
            throw new RuleViolation('The arrival date cannot be in the past.');
        }
        if ($departure <= $arrival) {
            throw new RuleViolation('The departure date must be after the arrival date.');
        }
        if ($this->hotel->nights($arrival, $departure) > self::MAX_NIGHTS) {
            throw new RuleViolation('The kiosk books up to '.self::MAX_NIGHTS.' nights. For a longer stay, please ask the front desk.');
        }
        if ($arrival > date('Y-m-d', strtotime('+365 days'))) {
            throw new RuleViolation('Rooms can be requested up to a year ahead.');
        }
        if ($guests < 1 || $guests > self::MAX_GUESTS) {
            throw new RuleViolation('Choose 1 to '.self::MAX_GUESTS.' guests. For a bigger group, please ask the front desk.');
        }

        return [$arrival, $departure, $guests];
    }

    /** @return array<string, mixed> every active room type for the stay: free rooms, fit and whole-stay price; open rooms first, then cheapest */
    public function rooms(string $arrival, string $departure, int $guests): array
    {
        [$arrival, $departure, $guests] = $this->stay($arrival, $departure, $guests);
        $rooms = [];
        foreach (Db::all('SELECT * FROM hotel_room_types WHERE is_active = 1 ORDER BY sort_order, base_rate') as $t) {
            $free = $this->hotel->available((string) $t['type_id'], $arrival, $departure);
            $fits = $guests <= (int) $t['max_guests'];
            $quote = $fits && $free > 0 ? $this->hotel->quote((string) $t['type_id'], $arrival, $departure, $guests) : null;
            $photos = BookingSite::roomPhotos($t);
            $rooms[] = ['type_id' => $t['type_id'], 'name' => $t['name'], 'max_guests' => (int) $t['max_guests'],
                'description' => (string) ($t['description'] ?? ''), 'amenities' => (string) ($t['amenities'] ?? ''),
                'base_rate' => (float) $t['base_rate'], 'free' => $free, 'fits' => $fits,
                'state' => ! $fits ? 'too_small' : ($free < 1 ? 'full' : 'open'),
                'nights' => $this->hotel->nights($arrival, $departure), 'total' => $quote['total'] ?? null, 'rate' => $quote['rate'] ?? null,
                'photo' => $photos[0]['url'] ?? null];
        }
        usort($rooms, static fn ($a, $b) => [$a['state'] !== 'open', $a['total'] ?? PHP_FLOAT_MAX] <=> [$b['state'] !== 'open', $b['total'] ?? PHP_FLOAT_MAX]);

        return ['arrival' => $arrival, 'departure' => $departure, 'guests' => $guests, 'rooms' => $rooms];
    }

    /**
     * @param  array<string, mixed>  $kiosk
     * @param  array<string, mixed>  $in
     * @return array<string, mixed> res_no, room, arrival, departure, guests, nights, total
     */
    public function requestRoom(array $kiosk, array $in): array
    {
        if (! $this->enabled()) {
            throw new RuleViolation('The kiosk is paused right now. Please ask the front desk.');
        }
        if (! $kiosk['takes_rooms']) {
            throw new RuleViolation('This kiosk does not take room requests. Please ask the front desk.');
        }
        [$arrival, $departure, $guests] = $this->stay((string) ($in['arrival'] ?? ''), (string) ($in['departure'] ?? ''), (int) ($in['guests'] ?? 0));
        $type = Db::one('SELECT * FROM hotel_room_types WHERE type_id = ? AND is_active = 1', [(string) ($in['type_id'] ?? '')]);
        $first = mb_substr(trim((string) ($in['first_name'] ?? '')), 0, 80);
        $last = mb_substr(trim((string) ($in['last_name'] ?? '')), 0, 80);
        $email = mb_strtolower(trim((string) ($in['email'] ?? '')));
        $phone = BookingSite::mobile((string) ($in['phone'] ?? ''));
        if (! $type) {
            throw new RuleViolation('Choose a room.');
        }
        if ($first === '' || $last === '') {
            throw new RuleViolation('Type your first and last name.');
        }
        if ($phone === null) {
            throw new RuleViolation('Type a mobile number such as 09171234567, or + and the country code for a number abroad.');
        }
        if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuleViolation('That email does not look right. You can also leave it empty.');
        }
        if (empty($in['consent'])) {
            throw new RuleViolation('Please agree to how we use your details.');
        }
        if ($guests > (int) $type['max_guests']) {
            throw new RuleViolation($type['name'].' sleeps up to '.(int) $type['max_guests'].' guests.');
        }
        if ($this->hotel->available((string) $type['type_id'], $arrival, $departure) < 1) {
            throw new RuleViolation('Sorry, '.$type['name'].' was just booked for those dates. Please choose another room.');
        }
        $quote = $this->hotel->quote((string) $type['type_id'], $arrival, $departure, $guests);
        $requests = mb_substr(trim((string) ($in['requests'] ?? '')), 0, 400);
        $id = (string) Str::uuid();
        $no = Db::tx(function () use ($id, $first, $last, $email, $phone, $type, $arrival, $departure, $guests, $quote, $requests, $kiosk): string {
            $guestId = $this->hotel->upsertGuest($first, $last, $email !== '' ? $email : null, $phone);
            $no = $this->numbers->nextNumber('RES');
            Db::exec("INSERT INTO hotel_reservations (reservation_id, res_no, guest_id, type_id, arrival, departure, adults, rate, stay_total, source, status, special_requests)
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Kiosk', 'Request', ?)", [$id, $no, $guestId, $type['type_id'], $arrival, $departure, $guests, $quote['rate'],
                $quote['total'], mb_substr('Sent from '.$kiosk['name'].($requests !== '' ? ': '.$requests : '.'), 0, 500)]);

            return $no;
        });
        $this->notifier->permission('reservation.manage', null, 'hotel_reservations', $id, 'Kiosk room request '.$no,
            "$first $last asks for ".$type['name'].' from '.Format::date($arrival, 'M j').' to '.Format::date($departure, 'M j').' ('.Format::money($quote['total'])
            .'), sent from '.$kiosk['name'].'. The guest is coming to the front desk.');
        $this->audit->log('core1.kiosk_room.request', ['res_no' => $no, 'kiosk' => $kiosk['name'], 'type' => $type['name'], 'total' => $quote['total']]);
        if ($email !== '' && ! app()->environment('local')) {
            BookingSite::mail($email, "We received your room request $no",
                '<p>Dear '.e($first).',</p><p>Thank you. We received your request for a '.e($type['name']).' from '.Format::date($arrival).' to '.Format::date($departure)
                .' ('.Format::money($quote['total']).', VAT included). Please see our front desk to confirm it and pay the deposit.</p><p>Reference: <strong>'.e($no).'</strong></p><p>ATIERA Hotel &amp; Restaurant</p>');
        }
        $this->request->session()->forget('kiosk_room_draft');

        return ['res_no' => $no, 'room' => $type['name'], 'arrival' => $arrival, 'departure' => $departure, 'guests' => $guests,
            'nights' => $quote['nights'], 'total' => $quote['total']];
    }

    /** Start over for the next guest: empty cart, no room draft, no AI conversation. */
    public function reset(): void
    {
        $this->request->session()->forget(['kiosk_cart', 'kiosk_room_draft', 'kiosk_ai', 'kiosk_type']);
    }
}
