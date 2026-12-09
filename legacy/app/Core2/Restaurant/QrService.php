<?php

namespace Atiera\Core2\Restaurant;

use RuntimeException;

/**
 * CORE2 QR orders and kiosks: accept or reject guests' QR orders (app/Core2/Restaurant/qr-ordering.php adds the dishes to
 * the POS order), new QR codes for tables and rooms, the self-service kiosks and their links, and the switches
 * that turn QR ordering, the kiosks and the kiosk AI helper on or off.
 */
final class QrService
{
    public function find(string $qrOrderId): array
    {
        $q = qr_order($qrOrderId);
        if (!$q) {
            throw new RuntimeException('QR order not found.');
        }
        return $q;
    }

    /** Adds the order's dishes to the table's (or room's) POS order and sends them to the kitchen; returns that order's id. */
    public function accept(array $q, array $me, string $covers): string
    {
        return qr_accept($q['qr_order_id'], $me, (int) $covers);
    }

    public function reject(array $q, array $me, string $reason): void
    {
        qr_reject($q['qr_order_id'], $me, $reason);
    }

    /** A new QR code for a 'table' or 'room' (the old printed code stops working). */
    public function newCode(string $kind, string $id): void
    {
        [$table, $column] = $kind === 'room' ? ['hotel_rooms', 'room_id'] : ['rest_tables', 'table_id'];
        if (!hr_exec("UPDATE $table SET qr_key = ? WHERE $column = ?", [qr_new_key(), $id])) {
            throw new RuntimeException('Not found.');
        }
        hr_audit('core2.qr_code.renew', ['kind' => $kind, 'id' => $id]);
    }

    /** Refuses an outlet that is not active ('' means the kiosk takes no food orders). */
    public function checkOutlet(string $outletId): void
    {
        if ($outletId !== '' && !hr_val('SELECT 1 FROM rest_outlets WHERE outlet_id = ? AND is_active = 1', [$outletId])) {
            throw new RuntimeException('Choose an active restaurant, or "No food orders".');
        }
    }

    /** Adds a kiosk ($isNew) or updates kiosk $kioskId; returns its name. */
    public function saveKiosk(string $kioskId, bool $isNew, string $name, string $outletId, bool $takesRooms, string $userId): string
    {
        $name = mb_substr(trim($name), 0, 80);
        $rooms = $takesRooms ? 1 : 0;
        if ($name === '') {
            throw new RuntimeException('Give the kiosk a name, such as "Lobby kiosk".');
        }
        if ($outletId === '' && !$rooms) {
            throw new RuntimeException('A kiosk must take food orders, room requests, or both.');
        }
        if ($isNew) {
            hr_exec(
                'INSERT INTO guest_kiosks (kiosk_id, name, device_key, outlet_id, takes_rooms, created_by) VALUES (?, ?, ?, ?, ?, ?)',
                [hr_uuid(), $name, qr_new_key(), $outletId ?: null, $rooms, $userId]
            );
        } else {
            hr_exec('UPDATE guest_kiosks SET name = ?, outlet_id = ?, takes_rooms = ? WHERE kiosk_id = ?', [$name, $outletId ?: null, $rooms, $kioskId]);
        }
        hr_audit('core2.kiosk.' . ($isNew ? 'add' : 'edit'), ['name' => $name, 'food' => $outletId !== '', 'rooms' => (bool) $rooms]);
        return $name;
    }

    /** A new secret link for a kiosk (the old link stops working). */
    public function newKioskLink(string $kioskId): void
    {
        if (!hr_exec('UPDATE guest_kiosks SET device_key = ? WHERE kiosk_id = ?', [qr_new_key(), $kioskId])) {
            throw new RuntimeException('Kiosk not found.');
        }
        hr_audit('core2.kiosk.new_link', ['kiosk_id' => $kioskId]);
    }

    public function setKioskActive(string $kioskId, bool $on): void
    {
        hr_exec('UPDATE guest_kiosks SET is_active = ? WHERE kiosk_id = ?', [$on ? 1 : 0, $kioskId]);
        hr_audit('core2.kiosk.' . ($on ? 'on' : 'off'), ['kiosk_id' => $kioskId]);
    }

    /** Turns 'kiosk_ai_enabled' or 'kiosk_enabled' (any other name) on or off; returns the setting changed. */
    public function setKioskSetting(string $setting, bool $on): string
    {
        $setting = $setting === 'kiosk_ai_enabled' ? 'kiosk_ai_enabled' : 'kiosk_enabled';
        $this->setSetting($setting, $on, $setting === 'kiosk_enabled' ? 'Kiosk: 1 lets the kiosks take orders and room requests, 0 pauses every kiosk' : 'Kiosk: 1 shows the AI helper, 0 hides it');
        hr_audit('core2.' . $setting . '.' . ($on ? 'on' : 'off'));
        return $setting;
    }

    public function setQrOrdering(bool $on): void
    {
        $this->setSetting('qr_ordering_enabled', $on, 'QR ordering: 1 lets guests order from the table and room QR codes, 0 turns it off');
        hr_audit('core2.qr_ordering.' . ($on ? 'on' : 'off'));
    }

    private function setSetting(string $key, bool $on, string $description): void
    {
        hr_exec(
            'INSERT INTO erp_settings (setting_key, value, description) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)',
            [$key, $on ? '1' : '0', $description]
        );
    }

    public function pendingCount(): int
    {
        return (int) hr_val("SELECT COUNT(*) FROM rest_qr_orders WHERE status = 'Pending'");
    }
}
