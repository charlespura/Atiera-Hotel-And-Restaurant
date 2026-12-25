<?php

namespace App\Core2\Restaurant;

use App\Exceptions\RuleViolation;
use App\Fin\Financials\BudgetGuard;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Settings;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Str;

/** CORE2 QR ordering and self-service kiosks: incoming orders, QR key rotation, kiosk setup, and toggles. */
final class QrService
{
    private const PLACE_SQL = "CASE WHEN q.table_id IS NOT NULL THEN CONCAT('Table ', t.name)
                                    WHEN q.room_id IS NOT NULL THEN CONCAT('Room ', rm.room_no)
                                    ELSE CONCAT('Kiosk · ', COALESCE((SELECT k.name FROM guest_kiosks k WHERE k.kiosk_id = q.kiosk_id), 'kiosk')) END";

    public function __construct(
        private SaleCloser $closer,
        private BudgetGuard $budgets,
        private Settings $settings,
        private AuditTrail $audit,
    ) {}

    public static function newKey(): string
    {
        return bin2hex(random_bytes(16));
    }

    public function fillMissingKeys(): void
    {
        foreach (['rest_tables' => 'table_id', 'hotel_rooms' => 'room_id'] as $table => $id) {
            foreach (Db::all("SELECT $id AS id FROM $table WHERE qr_key IS NULL") as $row) {
                Db::exec("UPDATE $table SET qr_key = ? WHERE $id = ? AND qr_key IS NULL", [self::newKey(), $row['id']]);
            }
        }
    }

    /** @return array<string, mixed> */
    public function find(string $qrOrderId): array
    {
        $q = Db::one(
            'SELECT q.*, o.name AS outlet, t.name AS table_name, rm.room_no, '.self::PLACE_SQL.' AS place
               FROM rest_qr_orders q
               JOIN rest_outlets o ON o.outlet_id = q.outlet_id
               LEFT JOIN rest_tables t ON t.table_id = q.table_id
               LEFT JOIN hotel_rooms rm ON rm.room_id = q.room_id
              WHERE q.qr_order_id = ?',
            [$qrOrderId],
        );
        if (! $q) {
            throw new RuleViolation(__('QR order not found.'));
        }

        return $q;
    }

    /** @param array<string, string|null> $me */
    public function accept(string $qrOrderId, array $me, int $covers = 1): string
    {
        return Db::tx(function () use ($qrOrderId, $me, $covers): string {
            $qRow = LaravelDB::table('rest_qr_orders')->where('qr_order_id', $qrOrderId)->lockForUpdate()->first();
            $q = $qRow ? (array) $qRow : null;
            if (! $q || $q['status'] !== 'Pending') {
                throw new RuleViolation(__('This QR order was already handled.'));
            }

            $kiosk = $q['table_id'] === null && $q['room_id'] === null;
            if ($kiosk) {
                $orderId = null;
            } elseif ($q['order_type'] === 'Room service') {
                $stay = $q['room_id'] ? Db::one(
                    "SELECT r.reservation_id FROM hotel_reservations r WHERE r.room_id = ? AND r.status = 'Checked in' ORDER BY r.arrival DESC LIMIT 1",
                    [$q['room_id']],
                ) : null;
                if (! $stay || $stay['reservation_id'] !== $q['reservation_id']) {
                    throw new RuleViolation(__('The guest is no longer checked in to that room. Reject the order with a note.'));
                }
                $orderId = LaravelDB::table('rest_orders')
                    ->where('reservation_id', $q['reservation_id'])
                    ->where('outlet_id', $q['outlet_id'])
                    ->where('order_type', 'Room service')
                    ->where('status', 'Open')
                    ->orderBy('opened_at')
                    ->lockForUpdate()
                    ->value('order_id');
            } else {
                $orderId = LaravelDB::table('rest_orders')
                    ->where('table_id', $q['table_id'])
                    ->where('status', 'Open')
                    ->lockForUpdate()
                    ->value('order_id');
            }

            if (! $orderId) {
                $orderId = (string) Str::uuid();
                $guest = $q['guest_name'];
                if ($q['order_type'] === 'Room service') {
                    $guest = (string) Db::val(
                        "SELECT CONCAT(g.first_name, ' ', g.last_name) FROM hotel_reservations r JOIN hotel_guests g ON g.guest_id = r.guest_id WHERE r.reservation_id = ?",
                        [$q['reservation_id']],
                    );
                }
                Db::exec(
                    'INSERT INTO rest_orders (order_id, order_no, outlet_id, order_type, source, table_id, reservation_id, guest_name, covers, server_id, opened_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $orderId,
                        $this->budgets->nextNumber('ORD'),
                        $q['outlet_id'],
                        $q['order_type'],
                        $kiosk ? 'Kiosk' : 'QR',
                        $q['table_id'],
                        $q['order_type'] === 'Room service' ? $q['reservation_id'] : null,
                        $guest ?: null,
                        max(1, min(60, $covers)),
                        $me['employee_id'] ?? null,
                        $me['user_id'],
                    ],
                );
            }

            $now = date('Y-m-d H:i:s');
            foreach (Db::all('SELECT * FROM rest_qr_order_lines WHERE qr_order_id = ? ORDER BY name', [$q['qr_order_id']]) as $l) {
                Db::exec(
                    'INSERT INTO rest_order_lines (line_id, order_id, qr_order_id, menu_item_id, name, kind, qty, unit_price, notes, sent_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [(string) Str::uuid(), $orderId, $q['qr_order_id'], $l['menu_item_id'], $l['name'], $l['kind'], $l['qty'], $l['unit_price'], $l['notes'], $now],
                );
            }

            $this->closer->recalculate((string) $orderId);
            Db::exec(
                "UPDATE rest_qr_orders SET status = 'Accepted', order_id = ?, handled_by = ?, handled_at = ? WHERE qr_order_id = ?",
                [$orderId, $me['user_id'], $now, $q['qr_order_id']],
            );
            $this->audit->log('core2.qr_order.accept', ['ref_no' => $q['ref_no'], 'order_id' => $orderId]);

            return (string) $orderId;
        });
    }

    /** @param array<string, string|null> $me */
    public function reject(string $qrOrderId, array $me, string $reason): void
    {
        $reason = mb_substr(trim($reason), 0, 255);
        if ($reason === '') {
            throw new RuleViolation(__('Write a short reason the guest will read.'));
        }
        $q = Db::one('SELECT ref_no FROM rest_qr_orders WHERE qr_order_id = ?', [$qrOrderId]);
        if (! $q || ! Db::exec(
            "UPDATE rest_qr_orders SET status = 'Rejected', reject_reason = ?, handled_by = ?, handled_at = ? WHERE qr_order_id = ? AND status = 'Pending'",
            [$reason, $me['user_id'], date('Y-m-d H:i:s'), $qrOrderId],
        )) {
            throw new RuleViolation(__('This QR order was already handled.'));
        }
        $this->audit->log('core2.qr_order.reject', ['ref_no' => $q['ref_no'], 'reason' => $reason]);
    }

    public function newCode(string $kind, string $id): void
    {
        [$table, $column] = $kind === 'room' ? ['hotel_rooms', 'room_id'] : ['rest_tables', 'table_id'];
        if (! Db::exec("UPDATE $table SET qr_key = ? WHERE $column = ?", [self::newKey(), $id])) {
            throw new RuleViolation(__('Not found.'));
        }
        $this->audit->log('core2.qr_code.renew', ['kind' => $kind, 'id' => $id]);
    }

    public function checkOutlet(string $outletId): void
    {
        if ($outletId !== '' && ! Db::val('SELECT 1 FROM rest_outlets WHERE outlet_id = ? AND is_active = 1', [$outletId])) {
            throw new RuleViolation(__('Choose an active restaurant, or "No food orders".'));
        }
    }

    public function saveKiosk(string $kioskId, bool $isNew, string $name, string $outletId, bool $takesRooms, string $userId): string
    {
        $name = mb_substr(trim($name), 0, 80);
        $rooms = $takesRooms ? 1 : 0;
        if ($name === '') {
            throw new RuleViolation(__('Give the kiosk a name, such as "Lobby kiosk".'));
        }
        if ($outletId === '' && ! $rooms) {
            throw new RuleViolation(__('A kiosk must take food orders, room requests, or both.'));
        }
        if ($isNew) {
            Db::exec(
                'INSERT INTO guest_kiosks (kiosk_id, name, device_key, outlet_id, takes_rooms, created_by) VALUES (?, ?, ?, ?, ?, ?)',
                [(string) Str::uuid(), $name, self::newKey(), $outletId !== '' ? $outletId : null, $rooms, $userId],
            );
        } else {
            Db::exec(
                'UPDATE guest_kiosks SET name = ?, outlet_id = ?, takes_rooms = ? WHERE kiosk_id = ?',
                [$name, $outletId !== '' ? $outletId : null, $rooms, $kioskId],
            );
        }
        $this->audit->log('core2.kiosk.'.($isNew ? 'add' : 'edit'), ['name' => $name, 'food' => $outletId !== '', 'rooms' => (bool) $rooms]);

        return $name;
    }

    public function newKioskLink(string $kioskId): void
    {
        if (! Db::exec('UPDATE guest_kiosks SET device_key = ? WHERE kiosk_id = ?', [self::newKey(), $kioskId])) {
            throw new RuleViolation(__('Kiosk not found.'));
        }
        $this->audit->log('core2.kiosk.new_link', ['kiosk_id' => $kioskId]);
    }

    public function setKioskActive(string $kioskId, bool $on): void
    {
        Db::exec('UPDATE guest_kiosks SET is_active = ? WHERE kiosk_id = ?', [$on ? 1 : 0, $kioskId]);
        $this->audit->log('core2.kiosk.'.($on ? 'on' : 'off'), ['kiosk_id' => $kioskId]);
    }

    public function setKioskSetting(string $setting, bool $on): string
    {
        $setting = $setting === 'kiosk_ai_enabled' ? 'kiosk_ai_enabled' : 'kiosk_enabled';
        $this->setSetting(
            $setting,
            $on,
            $setting === 'kiosk_enabled'
                ? 'Kiosk: 1 lets the kiosks take orders and room requests, 0 pauses every kiosk'
                : 'Kiosk: 1 shows the AI helper, 0 hides it',
        );
        $this->audit->log('core2.'.$setting.'.'.($on ? 'on' : 'off'));

        return $setting;
    }

    public function setQrOrdering(bool $on): void
    {
        $this->setSetting('qr_ordering_enabled', $on, 'QR ordering: 1 lets guests order from the table and room QR codes, 0 turns it off');
        $this->audit->log('core2.qr_ordering.'.($on ? 'on' : 'off'));
    }

    public function pendingCount(): int
    {
        return (int) Db::val("SELECT COUNT(*) FROM rest_qr_orders WHERE status = 'Pending'");
    }

    /** @return list<array<string, mixed>> */
    public function pendingOrders(): array
    {
        $orders = Db::all(
            'SELECT q.*, o.name AS outlet, t.name AS table_name, rm.room_no, '.self::PLACE_SQL." AS place
               FROM rest_qr_orders q
               JOIN rest_outlets o ON o.outlet_id = q.outlet_id
               LEFT JOIN rest_tables t ON t.table_id = q.table_id
               LEFT JOIN hotel_rooms rm ON rm.room_id = q.room_id
              WHERE q.status = 'Pending'
              ORDER BY q.created_at",
        );

        foreach ($orders as &$order) {
            $order['lines'] = Db::all('SELECT * FROM rest_qr_order_lines WHERE qr_order_id = ? ORDER BY name', [$order['qr_order_id']]);
        }
        unset($order);

        return $orders;
    }

    private function setSetting(string $key, bool $on, string $description): void
    {
        LaravelDB::table('erp_settings')->updateOrInsert(
            ['setting_key' => $key],
            ['value' => $on ? '1' : '0', 'description' => $description],
        );
        $this->settings->forget($key);
    }
}
