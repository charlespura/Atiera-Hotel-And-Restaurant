<?php

/**
 * CORE1 Hotel helpers: rates and availability, guests, the folio (every charge and payment posts its
 * own FIN journal entry through hotel_folio_post()), room nights, check-in deposits and housekeeping.
 *
 *   room charge     Dr 1100 AR guests          Cr 4000 Room revenue + 2200 Output VAT (price includes VAT)
 *   other charges   Dr 1100                    Cr 4100/4110/4300 + 2200 (restaurant, transport, laundry…)
 *   deposit         Dr cash                    Cr 2300 Guest deposits     (before check-in)
 *   at check-in     Dr 2300                    Cr 1100                    (deposits applied to the stay)
 *   payment         Dr cash                    Cr 1100
 *   city ledger     Dr 1110 AR city ledger     Cr 1100                    (+ a FIN invoice to the company)
 *   discount        Dr 4000 + 2200             Cr 1100
 */
require_once dirname(__DIR__, 2) . '/Log1/log1.php';

const HOTEL_SOURCES = ['Walk-in', 'Phone', 'Email', 'Online', 'Travel agency', 'Corporate'];
const HOTEL_PAY_METHODS = ['Cash', 'Card', 'E-wallet', 'Bank transfer'];
const HOTEL_CHARGE_KINDS = ['Restaurant' => '4100', 'Minibar' => '4110', 'Transport' => '4300', 'Laundry' => '4300', 'Other' => '4300'];

/** Nights between arrival and departure. */
function hotel_nights(string $arrival, string $departure): int
{
    return max(0, (int) round((strtotime($departure) - strtotime($arrival)) / 86400));
}

/** Rate for one night: the latest seasonal rate covering the date, else the base rate (VAT included). */
function hotel_rate_for(string $typeId, string $date): float
{
    $season = hr_val('SELECT rate FROM hotel_rates WHERE type_id = ? AND ? BETWEEN start_date AND end_date ORDER BY start_date DESC LIMIT 1', [$typeId, $date]);
    return (float) ($season ?? hr_val('SELECT base_rate FROM hotel_room_types WHERE type_id = ?', [$typeId]) ?? 0);
}

/** Price of a stay: nights, total and the average rate per night. Extra persons above 2 adults are charged per night. */
function hotel_quote(string $typeId, string $arrival, string $departure, int $guests = 2): array
{
    $nights = hotel_nights($arrival, $departure);
    $type = hr_one('SELECT max_guests, extra_person_rate FROM hotel_room_types WHERE type_id = ?', [$typeId]);
    $extra = max(0, $guests - 2) * (float) ($type['extra_person_rate'] ?? 0);
    $total = 0.0;
    for ($i = 0; $i < $nights; $i++) {
        $total += hotel_rate_for($typeId, date('Y-m-d', strtotime("$arrival +$i day"))) + $extra;
    }
    return ['nights' => $nights, 'total' => fin_round($total), 'rate' => $nights ? fin_round($total / $nights) : 0.0,
        'fits' => !$type || $guests <= (int) $type['max_guests']];
}

/** Rooms of a type still free on every night of the stay (rooms that are not out of order minus overlapping holds). */
function hotel_available(string $typeId, string $arrival, string $departure, ?string $exceptReservation = null): int
{
    $rooms = (int) hr_val("SELECT COUNT(*) FROM hotel_rooms WHERE type_id = ? AND is_active = 1 AND housekeeping_status <> 'Out of order'", [$typeId]);
    $holds = hr_all("SELECT arrival, departure FROM hotel_reservations WHERE type_id = ? AND status IN ('Confirmed', 'Checked in')
                       AND arrival < ? AND departure > ? AND reservation_id <> ?", [$typeId, $departure, $arrival, (string) $exceptReservation]);
    $free = $rooms;
    for ($d = $arrival; $d < $departure; $d = date('Y-m-d', strtotime("$d +1 day"))) {
        $taken = count(array_filter($holds, static fn ($h) => $h['arrival'] <= $d && $h['departure'] > $d));
        $free = min($free, $rooms - $taken);
    }
    return max(0, $free);
}

/** Is this room free for the stay (no other confirmed or in-house reservation on it)? */
function hotel_room_free(string $roomId, string $arrival, string $departure, ?string $exceptReservation = null): bool
{
    return !hr_val(
        "SELECT 1 FROM hotel_reservations WHERE room_id = ? AND status IN ('Confirmed', 'Checked in') AND arrival < ? AND departure > ? AND reservation_id <> ? LIMIT 1",
        [$roomId, $departure, $arrival, (string) $exceptReservation]
    );
}

/*
 * Overbooking guard. hotel_available() and hotel_room_free() only read, so two staff saving at the same moment can
 * both see the last room free. Every change that takes a room (new confirmed booking, confirm, new dates, room
 * assignment, check-in) therefore runs in erp_tx() and calls these locks FIRST, then checks again:
 *   - the second save waits on the lock until the first commits, then its check sees the first booking;
 *   - "first" matters: InnoDB fixes a transaction's snapshot at its first plain SELECT, so any read before the lock
 *     would keep showing the room as free;
 *   - lock order is always room type → room → reservation, so two saves can never wait on each other (deadlock).
 */

/** Lock a room type until the transaction ends; every save that sells that type queues behind this lock. */
function hotel_lock_type(string $typeId): void
{
    hr_val('SELECT type_id FROM hotel_room_types WHERE type_id = ? FOR UPDATE', [$typeId]);
}

/** Lock one room until the transaction ends (room assignment and check-in). */
function hotel_lock_room(string $roomId): void
{
    hr_val('SELECT room_id FROM hotel_rooms WHERE room_id = ? FOR UPDATE', [$roomId]);
}

/** The reservation row as it is now, locked, so its status cannot change under the caller (for example declined meanwhile). */
function hotel_reservation_locked(string $id): array
{
    $row = hr_one('SELECT * FROM hotel_reservations WHERE reservation_id = ? FOR UPDATE', [$id]);
    if (!$row) {
        throw new RuntimeException('Reservation not found.');
    }
    return $row;
}

function hotel_reservation(string $id): ?array
{
    return hr_one("SELECT r.*, CONCAT(g.first_name, ' ', g.last_name) AS guest_name, g.email AS guest_email, g.phone AS guest_phone, g.vip, g.blacklisted,
                          t.name AS type_name, t.code AS type_code, rm.room_no, c.name AS customer_name
                     FROM hotel_reservations r JOIN hotel_guests g ON g.guest_id = r.guest_id JOIN hotel_room_types t ON t.type_id = r.type_id
                     LEFT JOIN hotel_rooms rm ON rm.room_id = r.room_id LEFT JOIN fin_customers c ON c.customer_id = r.customer_id
                    WHERE r.reservation_id = ?", [$id]);
}

/** Folio balance: charges minus payments (positive = the guest owes). */
function hotel_folio_balance(string $reservationId): float
{
    return fin_round((float) hr_val('SELECT COALESCE(SUM(amount), 0) FROM hotel_folio_items WHERE reservation_id = ?', [$reservationId]));
}

/** Department that earns room revenue (setting), or null. */
function hotel_department(): ?string
{
    $id = erp_setting('hotel_department_id');
    return $id !== '' ? $id : null;
}

/**
 * Add one folio line and post its journal entry. Charges are positive, payments negative.
 * $opts: source, source_id (once per reservation), method, reference, cash_account, account (revenue),
 *        department_id, revenue ([[account, VAT-inclusive amount, department], ...] for mixed sales),
 *        customer_id (city ledger), date.
 * Returns the folio item id (the existing one when the same source was already posted).
 */
function hotel_folio_post(array $res, string $kind, string $description, float $amount, array $opts = []): string
{
    $source = $opts['source'] ?? 'manual';
    $sourceId = $opts['source_id'] ?? hr_uuid();
    $existing = hr_val('SELECT item_id FROM hotel_folio_items WHERE reservation_id = ? AND source = ? AND source_id = ?', [$res['reservation_id'], $source, $sourceId]);
    if ($existing) {
        return (string) $existing;
    }
    $amount = fin_round($amount);
    $date = $opts['date'] ?? date('Y-m-d');
    $memo = $res['res_no'] . ' · ' . ($res['guest_name'] ?? '');
    $department = $opts['department_id'] ?? hotel_department();
    $cash = $opts['cash_account'] ?? '1000';
    $lines = [];
    switch ($kind) {
        case 'Payment':
        case 'Deposit':
            if (!fin_is_cash_account($cash)) {
                throw new RuntimeException('Choose the cash or bank account the money went into.');
            }
            $lines = [fin_dr($cash, -$amount, null, ($opts['method'] ?? 'Cash') . ' ' . ($opts['reference'] ?? '')), fin_cr($kind === 'Deposit' ? '2300' : '1100', -$amount, null, $memo)];
            break;
        case 'Refund':
            $lines = [fin_dr($opts['from_account'] ?? '1100', $amount, null, $memo), fin_cr($cash, $amount, null, 'Refund')];
            break;
        case 'City ledger':
            $lines = [fin_dr('1110', -$amount, null, $opts['customer_name'] ?? ''), fin_cr('1100', -$amount, null, $memo)];
            break;
        default: // charges and discounts: revenue + VAT, split from the VAT-inclusive amount
            $parts = $opts['revenue'] ?? [[$opts['account'] ?? ($kind === 'Room' || $kind === 'Discount' ? '4000' : (HOTEL_CHARGE_KINDS[$kind] ?? '4300')), $amount, $department]];
            $lines[] = fin_dr('1100', $amount, null, $memo);
            foreach ($parts as [$account, $inclusive, $dept]) {
                [$net, $vat] = fin_vat_split((float) $inclusive);
                $lines[] = fin_cr($account, $net, $dept, $description);
                $lines[] = fin_cr('2200', $vat, null, 'Output VAT');
            }
    }
    return erp_tx(static function () use ($res, $kind, $description, $amount, $opts, $source, $sourceId, $date, $lines) {
        $itemId = hr_uuid();
        $entry = fin_post('Folio', $itemId, $date, $res['res_no'] . ': ' . $description, $lines, 'Posted', $_SESSION['user_id'] ?? null);
        hr_exec(
            'INSERT INTO hotel_folio_items (item_id, reservation_id, posted_date, kind, description, amount, method, reference_no, source, source_id, entry_id, created_by, requested_by, approved_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$itemId, $res['reservation_id'], $date, $kind, mb_substr($description, 0, 255), $amount, $opts['method'] ?? null, mb_substr((string) ($opts['reference'] ?? ''), 0, 64) ?: null,
             $source, $sourceId, $entry, $_SESSION['user_id'] ?? null, $opts['requested_by'] ?? null, $opts['approved_by'] ?? null]
        );
        return $itemId;
    });
}

/** Post the room charge for every night of the stay up to (not including) $until that is not posted yet. Returns nights posted. */
function hotel_post_room_nights(array $res, string $until): int
{
    $posted = 0;
    $last = min($until, $res['departure']);
    for ($night = $res['arrival']; $night < $last; $night = date('Y-m-d', strtotime("$night +1 day"))) {
        if (hr_val("SELECT 1 FROM hotel_folio_items WHERE reservation_id = ? AND source = 'Room night' AND source_id = ?", [$res['reservation_id'], $night])) {
            continue;
        }
        hotel_folio_post(
            $res,
            'Room',
            'Room ' . ($res['room_no'] ?? '') . ' · night of ' . hr_date($night, 'M j'),
            (float) $res['rate'],
            ['source' => 'Room night', 'source_id' => $night, 'date' => $night]
        );
        $posted++;
    }
    return $posted;
}

/** At check-in: deposits held in 2300 become payments on the stay (Dr 2300, Cr 1100). */
function hotel_apply_deposits(array $res): void
{
    $deposits = -(float) hr_val("SELECT COALESCE(SUM(amount), 0) FROM hotel_folio_items WHERE reservation_id = ? AND kind = 'Deposit'", [$res['reservation_id']]);
    if ($deposits > 0 && !$res['deposit_applied']) {
        fin_post(
            'Deposit applied',
            $res['reservation_id'],
            date('Y-m-d'),
            $res['res_no'] . ': deposit applied at check-in',
            [fin_dr('2300', $deposits), fin_cr('1100', $deposits, null, $res['res_no'])],
            'Posted',
            $_SESSION['user_id'] ?? null
        );
    }
    hr_exec('UPDATE hotel_reservations SET deposit_applied = 1 WHERE reservation_id = ?', [$res['reservation_id']]);
}

/** Find a guest by email (or exact name and phone) or create one. Returns guest_id. */
function hotel_guest_upsert(string $first, string $last, ?string $email, ?string $phone): string
{
    $email = $email ? mb_strtolower(trim($email)) : null;
    $found = $email ? hr_val('SELECT guest_id FROM hotel_guests WHERE email = ? ORDER BY created_at LIMIT 1', [$email])
        : ($phone ? hr_val('SELECT guest_id FROM hotel_guests WHERE first_name = ? AND last_name = ? AND phone = ? LIMIT 1', [$first, $last, $phone]) : null);
    if ($found) {
        hr_exec('UPDATE hotel_guests SET phone = COALESCE(?, phone) WHERE guest_id = ?', [$phone ?: null, $found]);
        return (string) $found;
    }
    $id = hr_uuid();
    hr_exec(
        'INSERT INTO hotel_guests (guest_id, first_name, last_name, email, phone) VALUES (?, ?, ?, ?, ?)',
        [$id, mb_substr($first, 0, 80), mb_substr($last, 0, 80), $email, $phone ? mb_substr($phone, 0, 40) : null]
    );
    return $id;
}

/** Create a housekeeping task once per room, day and kind. */
function hotel_hk_task(string $roomId, string $date, string $kind, ?string $note = null): void
{
    hr_exec('INSERT IGNORE INTO hotel_hk_tasks (task_id, room_id, task_date, kind, notes) VALUES (?, ?, ?, ?, ?)', [hr_uuid(), $roomId, $date, $kind, $note]);
}

/** Room type options with their base rate. */
function hotel_type_options($selected = null, bool $blank = true): string
{
    $map = [];
    foreach (hr_all('SELECT type_id, name, base_rate FROM hotel_room_types WHERE is_active = 1 ORDER BY sort_order, name') as $t) {
        $map[$t['type_id']] = $t['name'] . ' · ' . hr_money($t['base_rate']) . '/night';
    }
    return hr_options_map($map, $selected, $blank, 'Select room type…');
}

/** In-house stays for "charge to room" pickers (CORE2 POS, LOG2 transfers). */
function hotel_inhouse_options($selected = null): string
{
    $map = [];
    foreach (hr_all("SELECT r.reservation_id, rm.room_no, CONCAT(g.first_name, ' ', g.last_name) AS name FROM hotel_reservations r
                       JOIN hotel_guests g ON g.guest_id = r.guest_id LEFT JOIN hotel_rooms rm ON rm.room_id = r.room_id
                      WHERE r.status = 'Checked in' ORDER BY rm.room_no") as $r) {
        $map[$r['reservation_id']] = 'Room ' . ($r['room_no'] ?? '?') . ' · ' . $r['name'];
    }
    return hr_options_map($map, $selected, true, 'Select in-house guest…');
}

/** Occupancy forecast: rooms sold per night for the next $days (for the HR3 staffing card and front desk). */
function hotel_forecast(int $days = 7): array
{
    $rooms = max(1, (int) hr_val("SELECT COUNT(*) FROM hotel_rooms WHERE is_active = 1"));
    $start = date('Y-m-d');
    $end = date('Y-m-d', strtotime("+$days day"));
    $stays = hr_all("SELECT arrival, departure FROM hotel_reservations WHERE status IN ('Confirmed', 'Checked in') AND arrival < ? AND departure > ?", [$end, $start]);
    $out = [];
    for ($i = 0; $i < $days; $i++) {
        $d = date('Y-m-d', strtotime("$start +$i day"));
        $sold = count(array_filter($stays, static fn ($s) => $s['arrival'] <= $d && $s['departure'] > $d));
        $out[$d] = ['sold' => $sold, 'rooms' => $rooms, 'pct' => (int) round($sold / $rooms * 100),
            'arrivals' => (int) hr_val("SELECT COUNT(*) FROM hotel_reservations WHERE status = 'Confirmed' AND arrival = ?", [$d])];
    }
    return $out;
}
