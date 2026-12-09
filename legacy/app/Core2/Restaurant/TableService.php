<?php

namespace Atiera\Core2\Restaurant;

use RuntimeException;

/**
 * CORE2 Tables and table reservations: book a table (never twice within 2 hours), confirm or decline online
 * requests (the guest is emailed), seat the party (opens the POS order), cancel or no-show, and each outlet's tables.
 */
final class TableService
{
    public function outlets(): array
    {
        return hr_all('SELECT * FROM rest_outlets WHERE is_active = 1 ORDER BY name');
    }

    /** Books a table ($in: time, guest_name, party_size, table_id, phone, notes) on $day and returns the booking time. */
    public function book(string $outletId, string $day, array $in, string $userId): string
    {
        $at = $day && preg_match('/^\d{2}:\d{2}$/', $in['time']) ? $day . ' ' . $in['time'] . ':00' : null;
        $name = mb_substr($in['guest_name'], 0, 120);
        $party = max(1, min(60, (int) $in['party_size']));
        $table = $in['table_id'] !== '' ? hr_one('SELECT * FROM rest_tables WHERE table_id = ? AND outlet_id = ?', [$in['table_id'], $outletId]) : null;
        if (!$at || $name === '' || strtotime($at) < time() - 3600) {
            throw new RuntimeException('Enter the guest name and a time from now on.');
        }
        if ($table && $party > (int) $table['seats']) {
            throw new RuntimeException('Table ' . $table['name'] . ' seats ' . (int) $table['seats'] . '.');
        }
        $this->checkFree($table, $at);
        hr_exec(
            'INSERT INTO rest_table_bookings (booking_id, booking_no, outlet_id, table_id, guest_name, phone, party_size, reserved_at, notes, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [hr_uuid(), erp_next_no('TBL'), $outletId, $table['table_id'] ?? null, $name, mb_substr($in['phone'], 0, 40) ?: null, $party, $at, mb_substr($in['notes'], 0, 255) ?: null, $userId]
        );
        return $at;
    }

    /** Refuses a table already booked within 2 hours of $at. */
    private function checkFree(?array $table, string $at): void
    {
        if ($table && hr_val("SELECT 1 FROM rest_table_bookings WHERE table_id = ? AND status = 'Booked' AND ABS(TIMESTAMPDIFF(MINUTE, reserved_at, ?)) < 120", [$table['table_id'], $at])) {
            throw new RuntimeException('Table ' . $table['name'] . ' is already booked within 2 hours of that time.');
        }
    }

    /** An online request still waiting, with its outlet's name. */
    public function request(string $bookingId): array
    {
        $b = hr_one("SELECT b.*, o.name AS outlet_name FROM rest_table_bookings b JOIN rest_outlets o ON o.outlet_id = b.outlet_id WHERE b.booking_id = ? AND b.status = 'Requested'", [$bookingId]);
        if (!$b) {
            throw new RuntimeException('This request was already handled.');
        }
        return $b;
    }

    /** Confirms an online request, optionally on a table; emails the guest. Returns the table (or null). */
    public function confirm(array $b, string $tableId, string $userId): ?array
    {
        if (strtotime($b['reserved_at']) < time()) {
            throw new RuntimeException('That time has passed. Decline the request with a note instead.');
        }
        $table = $tableId !== '' ? hr_one('SELECT * FROM rest_tables WHERE table_id = ? AND outlet_id = ? AND is_active = 1', [$tableId, $b['outlet_id']]) : null;
        if ($table && (int) $b['party_size'] > (int) $table['seats']) {
            throw new RuntimeException('Table ' . $table['name'] . ' seats ' . (int) $table['seats'] . '.');
        }
        $this->checkFree($table, $b['reserved_at']);
        hr_exec("UPDATE rest_table_bookings SET status = 'Booked', table_id = ?, created_by = COALESCE(created_by, ?) WHERE booking_id = ?", [$table['table_id'] ?? null, $userId, $b['booking_id']]);
        $this->tell($b, 'confirm', 'Your table is confirmed: ' . $b['booking_no'], '<p>Dear ' . hr_e($b['guest_name']) . ',</p><p>Your table for ' . (int) $b['party_size'] . ' at ' . hr_e($b['outlet_name']) . ' on ' . $this->when($b) . ' is confirmed. See you then!</p>');
        return $table;
    }

    /** Declines an online request with a note for the guest, who is emailed. */
    public function decline(array $b, string $note, string $userId): void
    {
        $note = mb_substr(trim($note), 0, 255);
        if ($note === '') {
            throw new RuntimeException('Write a short note for the guest, for example another time that is free.');
        }
        hr_exec("UPDATE rest_table_bookings SET status = 'Cancelled', review_note = ?, created_by = COALESCE(created_by, ?) WHERE booking_id = ?", [$note, $userId, $b['booking_id']]);
        $this->tell($b, 'decline', 'About your table request ' . $b['booking_no'], '<p>Dear ' . hr_e($b['guest_name']) . ',</p><p>Sorry, we cannot take your table request for ' . $this->when($b) . ' at ' . hr_e($b['outlet_name']) . '.</p><p>' . hr_e($note) . '</p>');
    }

    private function when(array $b): string
    {
        return date('l, F j \a\t g:i A', strtotime($b['reserved_at']));
    }

    private function tell(array $b, string $action, string $subject, string $body): void
    {
        hr_audit('core2.table_request.' . $action, ['booking_no' => $b['booking_no']]);
        if ($b['email'] && !hr_is_local()) {
            hr_send_mail($b['email'], $subject, $body . '<p>Reference: <strong>' . hr_e($b['booking_no']) . '</strong></p><p>ATIERA Hotel &amp; Restaurant</p>');
        }
    }

    /** A booking that is still Booked. */
    public function booked(string $bookingId): array
    {
        $b = hr_one("SELECT * FROM rest_table_bookings WHERE booking_id = ? AND status = 'Booked'", [$bookingId]);
        if (!$b) {
            throw new RuntimeException('This booking is no longer open.');
        }
        return $b;
    }

    /** Seats the party on a free table and opens their POS order; returns the order id. */
    public function seat(array $b, string $tableId, array $me): string
    {
        $tableId = $tableId ?: $b['table_id'];
        if (!$tableId || hr_val("SELECT 1 FROM rest_orders WHERE table_id = ? AND status = 'Open'", [$tableId])) {
            throw new RuntimeException('Choose a free table.');
        }
        $orderId = hr_uuid();
        erp_tx(static function () use ($b, $tableId, $orderId, $me) {
            hr_exec("UPDATE rest_table_bookings SET status = 'Seated', table_id = ? WHERE booking_id = ?", [$tableId, $b['booking_id']]);
            hr_exec(
                "INSERT INTO rest_orders (order_id, order_no, outlet_id, order_type, table_id, guest_name, covers, server_id, opened_by) VALUES (?, ?, ?, 'Dine-in', ?, ?, ?, ?, ?)",
                [$orderId, erp_next_no('ORD'), $b['outlet_id'], $tableId, $b['guest_name'], $b['party_size'], $me['employee_id'], $me['user_id']]
            );
        });
        return $orderId;
    }

    /** Closes a booking as 'Cancelled' or 'No-show'. */
    public function close(array $b, string $status): void
    {
        hr_exec('UPDATE rest_table_bookings SET status = ? WHERE booking_id = ?', [$status, $b['booking_id']]);
    }

    /** Adds or updates a table of the outlet ($in: table_id, name, seats, is_active); returns its name. */
    public function saveTable(string $outletId, array $in): string
    {
        $name = mb_substr($in['name'], 0, 20);
        $id = $in['table_id'];
        if ($name === '' || !hr_val('SELECT 1 FROM rest_outlets WHERE outlet_id = ?', [$outletId])) {
            throw new RuntimeException('Enter the table name.');
        }
        if (hr_val('SELECT 1 FROM rest_tables WHERE outlet_id = ? AND name = ? AND table_id <> ?', [$outletId, $name, $id])) {
            throw new RuntimeException("Table $name already exists in this outlet.");
        }
        $values = [$name, max(1, min(30, (int) $in['seats'])), $in['is_active'] === '0' ? 0 : 1];
        if ($id !== '' && hr_val('SELECT 1 FROM rest_tables WHERE table_id = ?', [$id])) {
            hr_exec('UPDATE rest_tables SET name = ?, seats = ?, is_active = ? WHERE table_id = ?', [...$values, $id]);
        } else {
            hr_exec('INSERT INTO rest_tables (name, seats, is_active, table_id, outlet_id) VALUES (?, ?, ?, ?, ?)', [...$values, hr_uuid(), $outletId]);
        }
        return $name;
    }

    public function waiting(): int
    {
        return (int) hr_val("SELECT COUNT(*) FROM rest_table_bookings WHERE status = 'Requested'");
    }

    public function tables(string $outletId): array
    {
        return hr_all('SELECT * FROM rest_tables WHERE outlet_id = ? ORDER BY is_active DESC, name', [$outletId]);
    }
}
