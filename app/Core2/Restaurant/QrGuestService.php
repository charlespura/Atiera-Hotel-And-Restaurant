<?php

namespace App\Core2\Restaurant;

use App\Core1\Booking\BookingSite;
use App\Exceptions\RuleViolation;
use App\Fin\Financials\BudgetGuard;
use App\Fin\Financials\JournalPoster;
use App\Hr4\Payroll\ServiceChargeRules;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Format;
use App\Support\Notifications\Notifier;
use App\Support\Settings;
use Illuminate\Support\Str;

/**
 * The guest side of CORE2 QR ordering (legacy app/Core2/Restaurant/qr-ordering.php, docs/qr-ordering.md): a QR key
 * on a table or in a hotel room opens /booking/order.php (no login). A room asks once for the checked-in guest's last
 * name. The order waits in CORE2 → QR orders until staff accept it (QrService). Messages thrown as RuleViolation are
 * for the guest.
 */
final class QrGuestService
{
    public const MAX_DISHES = 30;   // different dishes in one QR order

    public const MAX_QTY = 20;      // of one dish

    public const MAX_PENDING = 3;   // orders waiting at one table or room at the same time

    public function __construct(
        private Settings $settings,
        private ServiceChargeRules $serviceCharge,
        private BudgetGuard $numbers,
        private Notifier $notifier,
        private AuditTrail $audit,
    ) {}

    public function enabled(): bool
    {
        return (string) $this->settings->get('qr_ordering_enabled', '1') === '1';
    }

    /** A key from the URL, or '' when it is not 32 hex characters. */
    public static function cleanKey(mixed $key): string
    {
        $key = strtolower(trim(is_string($key) ? $key : ''));

        return preg_match('/^[a-f0-9]{32}$/D', $key) ? $key : '';
    }

    /** @return array<string, mixed>|null the outlet that takes room-service orders */
    public function roomOutlet(): ?array
    {
        $name = (string) $this->settings->get('qr_room_outlet', 'Room service');

        return Db::one('SELECT * FROM rest_outlets WHERE is_active = 1 ORDER BY name = ? DESC, name = ? DESC, name LIMIT 1', [$name, 'Room service']);
    }

    /** @return array<string, mixed>|null qr_target(): kind table|room, key, label, outlet and table_id or room_id/room_no */
    public function target(string $key): ?array
    {
        $key = self::cleanKey($key);
        if ($key === '') {
            return null;
        }
        $table = Db::one('SELECT t.table_id, t.name, t.outlet_id FROM rest_tables t JOIN rest_outlets o ON o.outlet_id = t.outlet_id
                           WHERE t.qr_key = ? AND t.is_active = 1 AND o.is_active = 1', [$key]);
        if ($table) {
            return ['kind' => 'table', 'key' => $key, 'label' => 'Table '.$table['name'], 'table_id' => $table['table_id'],
                'outlet' => Db::one('SELECT * FROM rest_outlets WHERE outlet_id = ?', [$table['outlet_id']])];
        }
        $room = Db::one('SELECT room_id, room_no FROM hotel_rooms WHERE qr_key = ? AND is_active = 1', [$key]);
        $outlet = $room ? $this->roomOutlet() : null;
        if ($room && $outlet) {
            return ['kind' => 'room', 'key' => $key, 'label' => 'Room '.$room['room_no'], 'room_id' => $room['room_id'], 'room_no' => $room['room_no'], 'outlet' => $outlet];
        }

        return null;
    }

    /** @return array{reservation_id: string, first_name: string, last_name: string}|null the stay checked in to a room now */
    public function roomStay(string $roomId): ?array
    {
        return Db::one("SELECT r.reservation_id, g.first_name, g.last_name FROM hotel_reservations r JOIN hotel_guests g ON g.guest_id = r.guest_id
                         WHERE r.room_id = ? AND r.status = 'Checked in' ORDER BY r.arrival DESC LIMIT 1", [$roomId]);
    }

    /** Last names match when they are the same apart from case, spaces and punctuation. */
    public static function sameLastName(string $typed, string $stored): bool
    {
        $clean = static fn (string $s): string => (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower(trim($s)));

        return $clean($typed) !== '' && hash_equals($clean($stored), $clean($typed));
    }

    /** @param array<string, mixed> $outlet the outlet's opening hours (none = always; past midnight allowed; 23:59 = midnight) */
    public static function outletOpen(array $outlet, ?string $now = null): bool
    {
        if (empty($outlet['opens_at']) || empty($outlet['closes_at'])) {
            return true;
        }
        $now ??= date('H:i:s');
        $open = (string) $outlet['opens_at'];
        $close = $outlet['closes_at'] >= '23:59:00' ? '24:00:00' : (string) $outlet['closes_at'];
        if ($open === $close) {
            return true;
        }

        return $open < $close ? ($now >= $open && $now < $close) : ($now >= $open || $now < $close);
    }

    /** @return array<string, list<array<string, mixed>>> available dishes by category, in the menu's own order */
    public function menu(): array
    {
        $groups = [];
        foreach (Db::all("SELECT m.menu_item_id, m.name, m.category, m.kind, m.price, m.description FROM rest_menu_items m
                           LEFT JOIN hr_configurable_types ct ON ct.group_key = 'restaurant_category' AND ct.name = m.category
                          WHERE m.is_available = 1 ORDER BY COALESCE(ct.sort_order, 9999), m.category, m.name") as $item) {
            $groups[$item['category']][] = $item;
        }

        return $groups;
    }

    /**
     * qr_cart_lines(): the guest's cart checked against the menu, at today's prices.
     *
     * @param  array<mixed>  $qty  menu_item_id => quantity
     * @param  array<mixed>  $notes  menu_item_id => note
     * @return list<array<string, mixed>>
     */
    public function cartLines(array $qty, array $notes = []): array
    {
        $wanted = [];
        foreach ($qty as $id => $n) {
            $n = (int) $n;
            if (is_string($id) && preg_match('/^[A-Za-z0-9-]{1,36}$/D', $id) && $n > 0) {
                $wanted[$id] = min(self::MAX_QTY, $n);
            }
        }
        if (! $wanted) {
            throw new RuleViolation(__('Choose at least one dish.'));
        }
        if (count($wanted) > self::MAX_DISHES) {
            throw new RuleViolation(__('Please order up to :value1 different dishes at a time.', ['value1' => self::MAX_DISHES]));
        }
        $marks = implode(', ', array_fill(0, count($wanted), '?'));
        $menu = array_column(Db::all("SELECT menu_item_id, name, kind, price FROM rest_menu_items WHERE is_available = 1 AND menu_item_id IN ($marks)", array_map('strval', array_keys($wanted))), null, 'menu_item_id');
        $lines = [];
        foreach ($wanted as $id => $n) {
            if (! isset($menu[$id])) {
                throw new RuleViolation(__('A dish you chose is no longer available. Please check the menu again.'));
            }
            $note = mb_substr(trim((string) ($notes[$id] ?? '')), 0, 255);
            $lines[] = ['menu_item_id' => (string) $id, 'name' => $menu[$id]['name'], 'kind' => $menu[$id]['kind'], 'qty' => $n,
                'unit_price' => (float) $menu[$id]['price'], 'notes' => $note !== '' ? $note : null];
        }

        return $lines;
    }

    public function serviceChargeApplies(string $orderType): bool
    {
        return $this->serviceCharge->rate() > 0 && in_array($orderType, $this->serviceCharge->orderTypes(), true);
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array{subtotal: float, service_charge: float, total: float} VAT included
     */
    public function totals(array $lines, string $orderType): array
    {
        $subtotal = JournalPoster::round(array_sum(array_map(static fn (array $l): float => (float) $l['qty'] * (float) $l['unit_price'], $lines)));
        $service = $this->serviceChargeApplies($orderType) ? JournalPoster::round(max(0, $subtotal) * $this->serviceCharge->rate()) : 0.0;

        return ['subtotal' => $subtotal, 'service_charge' => $service, 'total' => JournalPoster::round($subtotal + $service)];
    }

    /**
     * qr_place_order(): save a guest's order; $reservationId is the verified stay for a room. Returns the new
     * rest_qr_orders row.
     *
     * @param  array<string, mixed>  $target
     * @param  list<array<string, mixed>>  $lines
     * @return array<string, mixed>
     */
    public function placeOrder(array $target, array $lines, string $guestName, string $note, ?string $reservationId = null): array
    {
        if (! $this->enabled()) {
            throw new RuleViolation(__('Ordering by QR code is turned off right now. Please ask our staff.'));
        }
        if (! self::outletOpen($target['outlet'])) {
            throw new RuleViolation(__(':value1 is closed right now (:value2).', ['value1' => $target['outlet']['name'], 'value2' => BookingSite::hours($target['outlet'])]));
        }
        $type = $target['kind'] === 'room' ? 'Room service' : 'Dine-in';
        if ($type === 'Room service') {
            $stay = $this->roomStay((string) $target['room_id']);
            if (! $stay || $stay['reservation_id'] !== $reservationId) {
                throw new RuleViolation(__('Please confirm your last name again before ordering.'));
            }
        }
        $where = $type === 'Room service' ? 'room_id = ?' : 'table_id = ?';
        $pending = (int) Db::val("SELECT COUNT(*) FROM rest_qr_orders WHERE $where AND status = 'Pending'", [$target['kind'] === 'room' ? $target['room_id'] : $target['table_id']]);
        if ($pending >= self::MAX_PENDING) {
            throw new RuleViolation(__('There are already :value1 orders waiting here. Please wait until our staff accepts them.', ['value1' => $pending]));
        }
        $id = (string) Str::uuid();
        $totals = $this->totals($lines, $type);
        Db::tx(function () use ($id, $target, $type, $lines, $guestName, $note, $reservationId, $totals): void {
            Db::exec('INSERT INTO rest_qr_orders (qr_order_id, ref_no, outlet_id, order_type, table_id, room_id, reservation_id, guest_name, note, subtotal, guest_token)
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
                $id, $this->numbers->nextNumber('QRO'), $target['outlet']['outlet_id'], $type, $target['table_id'] ?? null, $target['room_id'] ?? null,
                $type === 'Room service' ? $reservationId : null, mb_substr(trim($guestName), 0, 120) ?: null, mb_substr(trim($note), 0, 255) ?: null,
                $totals['subtotal'], bin2hex(random_bytes(16)),
            ]);
            foreach ($lines as $l) {
                Db::exec('INSERT INTO rest_qr_order_lines (line_id, qr_order_id, menu_item_id, name, kind, qty, unit_price, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [(string) Str::uuid(), $id, $l['menu_item_id'], $l['name'], $l['kind'], $l['qty'], $l['unit_price'], $l['notes']]);
            }
        });
        $order = Db::one('SELECT * FROM rest_qr_orders WHERE qr_order_id = ?', [$id]);
        $this->notifier->permission('pos.use', null, 'rest_qr_orders', $id, 'New QR order · '.$target['label'],
            $order['ref_no'].' · '.$target['outlet']['name'].' · '.count($lines).' dish(es) · '.Format::money($totals['total']).'. Accept it in Restaurant → QR orders.',
            ['alerts' => false]); // every order: bell only, never emailed
        $this->audit->log('core2.qr_order.place', ['ref_no' => $order['ref_no'], 'where' => $target['label'], 'subtotal' => $totals['subtotal']]);

        return $order;
    }

    /** @return list<array<string, mixed>> */
    public function orderLines(string $qrOrderId): array
    {
        return Db::all('SELECT * FROM rest_qr_order_lines WHERE qr_order_id = ? ORDER BY name', [$qrOrderId]);
    }

    /** Cancels a guest's order while the restaurant has not taken it. Returns false once it was taken. */
    public function cancelPending(string $guestToken): bool
    {
        return Db::exec("UPDATE rest_qr_orders SET status = 'Cancelled', handled_at = ? WHERE guest_token = ? AND status = 'Pending'", [now(), $guestToken]) > 0;
    }

    /**
     * @param  array<string, mixed>  $target
     * @return array<string, mixed>|null the order with this guest token, placed from this table or room
     */
    public function guestOrder(string $guestToken, array $target): ?array
    {
        return Db::one('SELECT * FROM rest_qr_orders WHERE guest_token = ? AND (table_id = ? OR room_id = ?)', [$guestToken, $target['table_id'] ?? '', $target['room_id'] ?? '']);
    }

    /**
     * @param  list<string>  $guestTokens
     * @return array<int, array<string, mixed>> newest first
     */
    public function guestOrders(array $guestTokens): array
    {
        if (! $guestTokens) {
            return [];
        }

        return Db::all('SELECT * FROM rest_qr_orders WHERE guest_token IN ('.implode(', ', array_fill(0, count($guestTokens), '?')).') ORDER BY created_at DESC', $guestTokens);
    }

    /**
     * qr_guest_status(): step 0 Received, 1 Preparing, 2 Ready / On the way, 3 Served / Delivered, -1 not going ahead.
     *
     * @param  array<string, mixed>  $q
     * @return array{step: int, label: string, tone: string, lines: list<array<string, mixed>>}
     */
    public function guestStatus(array $q): array
    {
        $room = $q['order_type'] === 'Room service';
        if ($q['status'] === 'Rejected') {
            return ['step' => -1, 'label' => 'Not accepted', 'tone' => 'off', 'lines' => $this->orderLines((string) $q['qr_order_id'])];
        }
        if ($q['status'] === 'Cancelled') {
            return ['step' => -1, 'label' => 'Cancelled', 'tone' => 'off', 'lines' => $this->orderLines((string) $q['qr_order_id'])];
        }
        if ($q['status'] === 'Pending') {
            $kiosk = $q['table_id'] === null && $q['room_id'] === null;

            return ['step' => 0, 'label' => $kiosk ? 'Received · please pay at the counter' : 'Received · waiting for our staff', 'tone' => 'warn',
                'lines' => $this->orderLines((string) $q['qr_order_id'])];
        }
        $lines = Db::all('SELECT name, qty, unit_price, notes, kitchen_status FROM rest_order_lines WHERE qr_order_id = ? ORDER BY name', [$q['qr_order_id']]);
        $live = array_values(array_filter($lines, static fn (array $l): bool => $l['kitchen_status'] !== 'Void'));
        $states = array_column($live, 'kitchen_status');
        if (! $live) {
            return ['step' => -1, 'label' => 'Cancelled by the restaurant', 'tone' => 'off', 'lines' => $lines];
        }
        if (! array_diff($states, ['Served'])) {
            return ['step' => 3, 'label' => $room ? 'Delivered · enjoy your meal' : ($q['order_type'] === 'Take-out' ? 'Picked up · enjoy your meal' : 'Served · enjoy your meal'),
                'tone' => 'ok', 'lines' => $lines];
        }
        if (! array_diff($states, ['Ready', 'Served'])) {
            return ['step' => 2, 'label' => $room ? 'On the way to your room' : ($q['table_id'] === null ? 'Ready · please pick it up at the counter' : 'Ready · coming to your table'),
                'tone' => 'ok', 'lines' => $lines];
        }

        return ['step' => 1, 'label' => 'Accepted · preparing in the kitchen', 'tone' => 'warn', 'lines' => $lines];
    }

    /**
     * @param  list<string>  $menuItemIds
     * @return array<string, string> site_menu_photo_urls(): the first photo of each dish
     */
    public static function menuPhotoUrls(array $menuItemIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('strval', $menuItemIds))));
        if (! $ids) {
            return [];
        }
        $urls = [];
        foreach (Db::all("SELECT owner_id, file FROM site_photos WHERE owner_type = 'menu_item' AND owner_id IN (".implode(', ', array_fill(0, count($ids), '?')).')
                          ORDER BY sort_order DESC, created_at DESC', $ids) as $r) {
            $urls[$r['owner_id']] = self::photoUrl((string) $r['file']); // sorted last-to-first, so the first photo wins
        }

        return $urls;
    }

    /** site_photo_url() */
    public static function photoUrl(string $file): string
    {
        return str_starts_with($file, 'asset:')
            ? url('/assets/site/photos/'.rawurlencode(substr($file, 6)))
            : url('/booking/photo.php?f='.rawurlencode($file));
    }
}
