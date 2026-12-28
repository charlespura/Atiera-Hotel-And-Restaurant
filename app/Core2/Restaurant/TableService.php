<?php

namespace App\Core2\Restaurant;

use App\Exceptions\RuleViolation;
use App\Fin\Financials\BudgetGuard;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Mail\SendGuestEmail;
use App\Support\Mail\StaffNote;
use Illuminate\Support\Str;

/** CORE2 Tables and table reservations: 2-hour conflict guard, online requests, seating to POS, table setup. */
final class TableService
{
    public function __construct(
        private BudgetGuard $budgets,
        private AuditTrail $audit,
    ) {}

    /** @return list<array<string, mixed>> */
    public function outlets(): array
    {
        return Db::all('SELECT * FROM rest_outlets WHERE is_active = 1 ORDER BY name');
    }

    /** @param array<mixed> $in */
    public function book(string $outletId, string $day, array $in, string $userId): string
    {
        $time = (string) ($in['time'] ?? '');
        $at = $day !== '' && preg_match('/^\d{2}:\d{2}$/', $time) ? $day.' '.$time.':00' : null;
        $name = mb_substr(trim((string) ($in['guest_name'] ?? '')), 0, 120);
        $party = max(1, min(60, (int) ($in['party_size'] ?? 2)));
        $tableId = (string) ($in['table_id'] ?? '');
        $table = $tableId !== '' ? Db::one('SELECT * FROM rest_tables WHERE table_id = ? AND outlet_id = ?', [$tableId, $outletId]) : null;

        if (! $at || $name === '' || strtotime($at) < time() - 3600) {
            throw new RuleViolation(__('Enter the guest name and a time from now on.'));
        }
        if ($table && $party > (int) $table['seats']) {
            throw new RuleViolation(__('Table :value1 seats :value2.', ['value1' => $table['name'], 'value2' => (int) $table['seats']]));
        }
        $this->checkFree($table, $at);

        Db::exec(
            'INSERT INTO rest_table_bookings (booking_id, booking_no, outlet_id, table_id, guest_name, phone, party_size, reserved_at, notes, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                (string) Str::uuid(),
                $this->budgets->nextNumber('TBL'),
                $outletId,
                $table['table_id'] ?? null,
                $name,
                mb_substr(trim((string) ($in['phone'] ?? '')), 0, 40) ?: null,
                $party,
                $at,
                mb_substr(trim((string) ($in['notes'] ?? '')), 0, 255) ?: null,
                $userId,
            ],
        );

        return $at;
    }

    /** @return array<string, mixed> */
    public function request(string $bookingId): array
    {
        $b = Db::one(
            "SELECT b.*, o.name AS outlet_name
               FROM rest_table_bookings b
               JOIN rest_outlets o ON o.outlet_id = b.outlet_id
              WHERE b.booking_id = ? AND b.status = 'Requested'",
            [$bookingId],
        );
        if (! $b) {
            throw new RuleViolation(__('This request was already handled.'));
        }

        return $b;
    }

    /**
     * @param array<string, mixed> $b
     * @return ?array<string, mixed>
     */
    public function confirm(array $b, string $tableId, string $userId): ?array
    {
        if (strtotime((string) $b['reserved_at']) < time()) {
            throw new RuleViolation(__('That time has passed. Decline the request with a note instead.'));
        }
        $table = $tableId !== '' ? Db::one('SELECT * FROM rest_tables WHERE table_id = ? AND outlet_id = ? AND is_active = 1', [$tableId, $b['outlet_id']]) : null;
        if ($table && (int) $b['party_size'] > (int) $table['seats']) {
            throw new RuleViolation(__('Table :value1 seats :value2.', ['value1' => $table['name'], 'value2' => (int) $table['seats']]));
        }
        $this->checkFree($table, (string) $b['reserved_at']);

        Db::exec(
            "UPDATE rest_table_bookings SET status = 'Booked', table_id = ?, created_by = COALESCE(created_by, ?) WHERE booking_id = ?",
            [$table['table_id'] ?? null, $userId, $b['booking_id']],
        );
        $this->tell(
            $b,
            'confirm',
            'Your table is confirmed: '.$b['booking_no'],
            '<p>Dear '.e((string) $b['guest_name']).',</p><p>Your table for '.(int) $b['party_size'].' at '.e((string) $b['outlet_name']).' on '.$this->when($b).' is confirmed. See you then!</p>',
        );

        return $table;
    }

    /** @param array<string, mixed> $b */
    public function decline(array $b, string $note, string $userId): void
    {
        $note = mb_substr(trim($note), 0, 255);
        if ($note === '') {
            throw new RuleViolation(__('Write a short note for the guest, for example another time that is free.'));
        }
        Db::exec(
            "UPDATE rest_table_bookings SET status = 'Cancelled', review_note = ?, created_by = COALESCE(created_by, ?) WHERE booking_id = ?",
            [$note, $userId, $b['booking_id']],
        );
        $this->tell(
            $b,
            'decline',
            'About your table request '.$b['booking_no'],
            '<p>Dear '.e((string) $b['guest_name']).',</p><p>Sorry, we cannot take your table request for '.$this->when($b).' at '.e((string) $b['outlet_name']).'.</p><p>'.e($note).'</p>',
        );
    }

    /** @return array<string, mixed> */
    public function booked(string $bookingId): array
    {
        $b = Db::one("SELECT * FROM rest_table_bookings WHERE booking_id = ? AND status = 'Booked'", [$bookingId]);
        if (! $b) {
            throw new RuleViolation(__('This booking is no longer open.'));
        }

        return $b;
    }

    /**
     * @param array<string, mixed> $b
     * @param array<string, string|null> $me
     */
    public function seat(array $b, string $tableId, array $me): string
    {
        $tableId = $tableId !== '' ? $tableId : (string) ($b['table_id'] ?? '');
        if ($tableId === '' || Db::val("SELECT 1 FROM rest_orders WHERE table_id = ? AND status = 'Open'", [$tableId])) {
            throw new RuleViolation(__('Choose a free table.'));
        }
        $orderId = (string) Str::uuid();
        Db::tx(function () use ($b, $tableId, $orderId, $me): void {
            Db::exec("UPDATE rest_table_bookings SET status = 'Seated', table_id = ? WHERE booking_id = ?", [$tableId, $b['booking_id']]);
            Db::exec(
                "INSERT INTO rest_orders (order_id, order_no, outlet_id, order_type, table_id, guest_name, covers, server_id, opened_by) VALUES (?, ?, ?, 'Dine-in', ?, ?, ?, ?, ?)",
                [$orderId, $this->budgets->nextNumber('ORD'), $b['outlet_id'], $tableId, $b['guest_name'], $b['party_size'], $me['employee_id'] ?? null, $me['user_id']],
            );
        });

        return $orderId;
    }

    /** @param array<string, mixed> $b */
    public function close(array $b, string $status): void
    {
        Db::exec('UPDATE rest_table_bookings SET status = ? WHERE booking_id = ?', [$status, $b['booking_id']]);
    }

    /** @param array<mixed> $in */
    public function saveTable(string $outletId, array $in): string
    {
        $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 20);
        $id = (string) ($in['table_id'] ?? '');
        if ($name === '' || ! Db::val('SELECT 1 FROM rest_outlets WHERE outlet_id = ?', [$outletId])) {
            throw new RuleViolation(__('Enter the table name.'));
        }
        if (Db::val('SELECT 1 FROM rest_tables WHERE outlet_id = ? AND name = ? AND table_id <> ?', [$outletId, $name, $id])) {
            throw new RuleViolation(__('Table :value1 already exists in this outlet.', ['value1' => $name]));
        }
        $values = [$name, max(1, min(30, (int) ($in['seats'] ?? 4))), ($in['is_active'] ?? true) ? 1 : 0];
        if ($id !== '' && Db::val('SELECT 1 FROM rest_tables WHERE table_id = ?', [$id])) {
            Db::exec('UPDATE rest_tables SET name = ?, seats = ?, is_active = ? WHERE table_id = ?', [...$values, $id]);
        } else {
            Db::exec(
                'INSERT INTO rest_tables (name, seats, is_active, table_id, outlet_id) VALUES (?, ?, ?, ?, ?)',
                [...$values, (string) Str::uuid(), $outletId],
            );
        }

        return $name;
    }

    public function waiting(): int
    {
        return (int) Db::val("SELECT COUNT(*) FROM rest_table_bookings WHERE status = 'Requested'");
    }

    /** @return list<array<string, mixed>> */
    public function tables(string $outletId): array
    {
        return Db::all('SELECT * FROM rest_tables WHERE outlet_id = ? ORDER BY is_active DESC, name', [$outletId]);
    }

    /** @return list<array<string, mixed>> */
    public function bookings(string $outletId, string $day): array
    {
        return Db::all(
            'SELECT b.*, t.name AS table_name
               FROM rest_table_bookings b
               LEFT JOIN rest_tables t ON t.table_id = b.table_id
              WHERE b.outlet_id = ? AND b.reserved_at >= ? AND b.reserved_at < ?
              ORDER BY b.reserved_at',
            [$outletId, $day.' 00:00:00', date('Y-m-d', (int) strtotime("$day +1 day")).' 00:00:00'],
        );
    }

    /** @return list<array<string, mixed>> */
    public function requests(string $outletId): array
    {
        return Db::all(
            "SELECT b.*, t.name AS table_name
               FROM rest_table_bookings b
               LEFT JOIN rest_tables t ON t.table_id = b.table_id
              WHERE b.outlet_id = ? AND b.status = 'Requested'
              ORDER BY b.reserved_at",
            [$outletId],
        );
    }

    /** @param array<string, mixed>|null $table */
    private function checkFree(?array $table, string $at): void
    {
        if (! $table) {
            return;
        }
        $target = strtotime($at);
        foreach (Db::all("SELECT reserved_at FROM rest_table_bookings WHERE table_id = ? AND status = 'Booked'", [$table['table_id']]) as $row) {
            if (abs(strtotime((string) $row['reserved_at']) - $target) < 7200) {
                throw new RuleViolation(__('Table :value1 is already booked within 2 hours of that time.', ['value1' => $table['name']]));
            }
        }
    }

    /** @param array<string, mixed> $b */
    private function when(array $b): string
    {
        return date('l, F j \a\t g:i A', (int) strtotime((string) $b['reserved_at']));
    }

    /** @param array<string, mixed> $b */
    private function tell(array $b, string $action, string $subject, string $body): void
    {
        $this->audit->log('core2.table_request.'.$action, ['booking_no' => $b['booking_no']]);
        if (! empty($b['email']) && ! app()->isLocal()) {
            SendGuestEmail::later(
                (string) $b['email'],
                $subject,
                $body.'<p>Reference: <strong>'.e((string) $b['booking_no']).'</strong></p><p>ATIERA Hotel &amp; Restaurant</p>',
                new StaffNote('table.manage', null, 'rest_table_bookings', (string) $b['booking_id'], 'Guest email not sent: '.$b['booking_no'],
                    'The email telling '.$b['guest_name'].' that the table request was '.($action === 'confirm' ? 'confirmed' : 'declined').' could not be sent to '.$b['email'].'. Please call or message the guest.'),
            );
        }
    }
}
