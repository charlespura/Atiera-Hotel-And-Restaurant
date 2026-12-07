<?php

namespace Atiera\Core1\Hotel;

use RuntimeException;

/**
 * CORE1 Reservations: new reservations, confirming or declining online requests, room assignment, changes,
 * deposits (Dr cash, Cr 2300 Guest deposits), cancellations and no-shows (the deposit is refunded, or kept as a
 * fee: Dr 2300, Cr 4900 Other income). A room type is never sold beyond its rooms that are not out of order: each
 * change locks the room type or room first (the overbooking guard in app/Support/core1/core1.php).
 * Needs app/Support/core1/core1.php, which the controller loads. Refusals are RuntimeException, as the core1.php
 * helpers throw them.
 */
final class ReservationService
{
    /** Deposits still held for a reservation (2300). */
    public static function deposits(string $id): float
    {
        return -(float) hr_val("SELECT COALESCE(SUM(amount), 0) FROM hotel_folio_items WHERE reservation_id = ? AND kind IN ('Deposit', 'Refund')", [$id]);
    }

    /**
     * Books a confirmed reservation. $in: type_id, arrival, departure (dates or null), adults, children, first_name,
     * last_name, email, phone, source, rate ('' for the quoted rate), customer_id, special_requests.
     * Returns [reservation id, reservation number, nights, rate].
     */
    public function create(array $in, array $me, string $today): array
    {
        $type = hr_one('SELECT * FROM hotel_room_types WHERE type_id = ? AND is_active = 1', [$in['type_id']]);
        $arrival = $in['arrival'];
        $departure = $in['departure'];
        $adults = max(1, (int) $in['adults']);
        $children = max(0, (int) $in['children']);
        $first = mb_substr($in['first_name'], 0, 80);
        $last = mb_substr($in['last_name'], 0, 80);
        $source = in_array($in['source'], HOTEL_SOURCES, true) ? $in['source'] : 'Phone';
        if (!$type || !$arrival || !$departure || $departure <= $arrival || $first === '' || $last === '') {
            throw new RuntimeException('Enter the guest name, the room type, and an arrival before the departure.');
        }
        if ($arrival < $today) {
            throw new RuntimeException('The arrival date is in the past.');
        }
        if ($in['email'] !== '' && !filter_var($in['email'], FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Enter a valid email address.');
        }
        $quote = hotel_quote($type['type_id'], $arrival, $departure, $adults + $children);
        if (!$quote['fits']) {
            throw new RuntimeException($type['name'] . ' sleeps up to ' . (int) $type['max_guests'] . ' guests.');
        }
        $rate = erp_number($in['rate']) ?: $quote['rate'];
        $customer = $in['customer_id'] !== '' ? hr_one('SELECT customer_id FROM fin_customers WHERE customer_id = ? AND is_active = 1', [$in['customer_id']]) : null;
        $id = hr_uuid();
        $no = erp_tx(static function () use ($id, $first, $last, $type, $arrival, $departure, $adults, $children, $rate, $quote, $source, $customer, $me, $in) {
            hotel_lock_type($type['type_id']); // first statement: see the overbooking guard in core1.php
            if (hotel_available($type['type_id'], $arrival, $departure) < 1) {
                throw new RuntimeException('No ' . $type['name'] . ' is free for every night of that stay. Check the Availability tab.');
            }
            $guestId = hotel_guest_upsert($first, $last, $in['email'] ?: null, $in['phone'] ?: null);
            if (hr_val('SELECT blacklisted FROM hotel_guests WHERE guest_id = ?', [$guestId])) {
                throw new RuntimeException('This guest is on the blacklist. Check the guest profile before booking.');
            }
            $no = erp_next_no('RES');
            hr_exec(
                "INSERT INTO hotel_reservations (reservation_id, res_no, guest_id, type_id, arrival, departure, adults, children, rate, stay_total, source, customer_id, status,
                                                     special_requests, deposit_required, created_by, confirmed_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Confirmed', ?, ?, ?, ?)",
                [$id, $no, $guestId, $type['type_id'], $arrival, $departure, $adults, $children, fin_round($rate), fin_round($rate * $quote['nights']), $source, $customer['customer_id'] ?? null,
                 mb_substr($in['special_requests'], 0, 500) ?: null, fin_round($rate * max(0, (int) erp_setting('hotel_deposit_nights', '1'))), $me['user_id'], $me['user_id']]
            );
            return $no;
        });
        hr_audit('core1.reservation.create', ['res_no' => $no, 'arrival' => $arrival, 'nights' => $quote['nights']]);
        return [$id, $no, $quote['nights'], $rate];
    }

    /** Confirms an online booking request when its room type is still free, and emails the guest (not in local mode). */
    public function confirm(array $res, array $me): void
    {
        erp_tx(static function () use ($res, $me) {
            hotel_lock_type($res['type_id']); // first statement: see the overbooking guard in core1.php
            $now = hotel_reservation_locked($res['reservation_id']);
            if ($now['status'] !== 'Request') {
                throw new RuntimeException('This is not a booking request (it may have just been confirmed or declined).');
            }
            if (hotel_available($now['type_id'], $now['arrival'], $now['departure']) < 1) {
                throw new RuntimeException('The room type is now full for those dates. Offer another type, or decline the request.');
            }
            hr_exec(
                "UPDATE hotel_reservations SET status = 'Confirmed', confirmed_by = ?, deposit_required = ? WHERE reservation_id = ?",
                [$me['user_id'], fin_round((float) $now['rate'] * max(0, (int) erp_setting('hotel_deposit_nights', '1'))), $now['reservation_id']]
            );
        });
        if ($res['guest_email'] && !hr_is_local()) {
            hr_send_mail(
                $res['guest_email'],
                'Your ATIERA booking ' . $res['res_no'] . ' is confirmed',
                '<p>Dear ' . hr_e($res['guest_name']) . ',</p><p>Your ' . hr_e($res['type_name']) . ' from ' . hr_date($res['arrival']) . ' to ' . hr_date($res['departure'])
                . ' is confirmed (reference ' . hr_e($res['res_no']) . '). Check-in is from ' . hr_e(erp_setting('hotel_checkin_time', '14:00')) . '.</p><p>ATIERA Hotel &amp; Restaurant</p>'
            );
        }
        hr_audit('core1.reservation.confirm', ['res_no' => $res['res_no']]);
    }

    /** Declines an online booking request with the reason, and emails the guest (not in local mode). */
    public function decline(array $res, string $note): void
    {
        if ($res['status'] !== 'Request' || $note === '') {
            throw new RuntimeException('Write why the request is declined (for example: fully booked).');
        }
        hr_exec("UPDATE hotel_reservations SET status = 'Cancelled', cancel_reason = ? WHERE reservation_id = ?", [$note, $res['reservation_id']]);
        if ($res['guest_email'] && !hr_is_local()) {
            hr_send_mail(
                $res['guest_email'],
                'About your ATIERA booking request ' . $res['res_no'],
                '<p>Dear ' . hr_e($res['guest_name']) . ',</p><p>We are sorry, we cannot confirm your request: ' . hr_e($note) . '.</p><p>ATIERA Hotel &amp; Restaurant</p>'
            );
        }
    }

    /** Assigns a room of the reservation's type that is not out of order and free for the stay; returns the room. */
    public function assign(array $res, string $roomId, string $today): array
    {
        $room = hr_one("SELECT * FROM hotel_rooms WHERE room_id = ? AND type_id = ? AND is_active = 1 AND housekeeping_status <> 'Out of order'", [$roomId, $res['type_id']]);
        if (!in_array($res['status'], ['Confirmed', 'Checked in'], true) || !$room) {
            throw new RuntimeException('Choose a ' . $res['type_name'] . ' room that is not out of order.');
        }
        erp_tx(static function () use ($res, $room, $today) {
            hotel_lock_room($room['room_id']); // first statement: see the overbooking guard in core1.php
            $now = hotel_reservation_locked($res['reservation_id']);
            if (!in_array($now['status'], ['Confirmed', 'Checked in'], true)) {
                throw new RuntimeException('This reservation is no longer confirmed or in house.');
            }
            if (!hotel_room_free($room['room_id'], max($now['arrival'], $now['status'] === 'Checked in' ? $today : $now['arrival']), $now['departure'], $now['reservation_id'])) {
                throw new RuntimeException('Room ' . $room['room_no'] . ' is taken for part of this stay.');
            }
            hr_exec('UPDATE hotel_reservations SET room_id = ? WHERE reservation_id = ?', [$room['room_id'], $now['reservation_id']]);
        });
        return $room;
    }

    /**
     * Changes the dates, adults and rate ('' for the quoted rate) of a future reservation. Returns [nights, rate,
     * unassigned]: unassigned is true when the assigned room is not free on the new dates and was taken off.
     */
    public function modify(array $res, ?string $arrival, ?string $departure, string $adults, string $rate, string $today): array
    {
        $adults = max(1, (int) $adults);
        if (!in_array($res['status'], ['Request', 'Confirmed'], true) || !$arrival || !$departure || $departure <= $arrival || $arrival < $today) {
            throw new RuntimeException('Only a future reservation can be changed, with an arrival before the departure.');
        }
        $quote = hotel_quote($res['type_id'], $arrival, $departure, $adults + (int) $res['children']);
        $rate = erp_number($rate) ?: $quote['rate'];
        $unassigned = erp_tx(static function () use ($res, $arrival, $departure, $adults, $rate, $quote) {
            hotel_lock_type($res['type_id']); // first statement: see the overbooking guard in core1.php
            if ($res['room_id']) {
                hotel_lock_room($res['room_id']);
            }
            $now = hotel_reservation_locked($res['reservation_id']);
            if (!in_array($now['status'], ['Request', 'Confirmed'], true)) {
                throw new RuntimeException('Only a future reservation can be changed (this one changed status meanwhile).');
            }
            if ($now['room_id'] !== $res['room_id']) { // the room locked above is no longer the assigned one
                throw new RuntimeException('Someone changed the room on this reservation just now. Open it again and repeat the change.');
            }
            if ($now['status'] === 'Confirmed' && hotel_available($now['type_id'], $arrival, $departure, $now['reservation_id']) < 1) {
                throw new RuntimeException('No ' . $res['type_name'] . ' is free for the new dates.');
            }
            $unassigned = $now['room_id'] && !hotel_room_free($now['room_id'], $arrival, $departure, $now['reservation_id']);
            hr_exec(
                'UPDATE hotel_reservations SET arrival = ?, departure = ?, adults = ?, rate = ?, stay_total = ?, room_id = ' . ($unassigned ? 'NULL' : 'room_id') . ' WHERE reservation_id = ?',
                [$arrival, $departure, $adults, fin_round($rate), fin_round($rate * $quote['nights']), $now['reservation_id']]
            );
            return $unassigned;
        });
        hr_audit('core1.reservation.modify', ['res_no' => $res['res_no'], 'arrival' => $arrival, 'departure' => $departure]);
        return [$quote['nights'], $rate, $unassigned];
    }

    /** Takes a deposit on a confirmed reservation (held in 2300 Guest deposits until check-in); returns the amount. */
    public function deposit(array $res, string $amount, string $method, string $reference, string $cashAccount): float
    {
        $amount = fin_round(erp_number($amount));
        $method = in_array($method, HOTEL_PAY_METHODS, true) ? $method : 'Cash';
        if ($res['status'] !== 'Confirmed' || $amount <= 0) {
            throw new RuntimeException('Deposits are taken on confirmed reservations before check-in. After check-in, record payments at the front desk.');
        }
        if ($method !== 'Cash' && $reference === '') {
            throw new RuntimeException('Enter the card approval or transfer reference.');
        }
        hotel_folio_post($res, 'Deposit', 'Deposit · ' . $method, -$amount, ['method' => $method, 'reference' => $reference, 'cash_account' => $cashAccount ?: '1010']);
        hr_audit('core1.reservation.deposit', ['res_no' => $res['res_no'], 'amount' => $amount]);
        return $amount;
    }

    /**
     * Cancels a reservation that has not checked in, or marks it a no-show ($noShow, on or after the arrival date).
     * A held deposit is kept as a fee ($keepDeposit, always for a no-show) or refunded from $cashAccount.
     * Returns [deposit held, kept].
     */
    public function cancel(array $res, bool $noShow, string $note, bool $keepDeposit, string $cashAccount, string $today): array
    {
        $action = $noShow ? 'no_show' : 'cancel';
        if (!in_array($res['status'], ['Request', 'Confirmed'], true)) {
            throw new RuntimeException('Only a reservation that has not checked in can be cancelled.');
        }
        if ($noShow && $res['arrival'] > $today) {
            throw new RuntimeException('A no-show can only be recorded on or after the arrival date.');
        }
        if ($note === '' && !$noShow) {
            throw new RuntimeException('Write the reason for cancelling.');
        }
        $held = self::deposits($res['reservation_id']);
        $keep = $keepDeposit || $noShow;
        erp_tx(static function () use ($res, $held, $keep, $action, $note, $cashAccount) {
            if ($held > 0 && $keep) {
                fin_post(
                    'Cancellation fee',
                    $res['reservation_id'],
                    date('Y-m-d'),
                    $res['res_no'] . ': deposit kept (' . ($action === 'no_show' ? 'no-show' : 'cancellation') . ')',
                    [fin_dr('2300', $held), fin_cr('4900', $held, hotel_department(), 'Cancellation / no-show fee')],
                    'Posted',
                    $_SESSION['user_id'] ?? null
                );
            } elseif ($held > 0) {
                hotel_folio_post($res, 'Refund', 'Deposit refunded', $held, ['from_account' => '2300', 'cash_account' => $cashAccount ?: '1010', 'source' => 'Refund', 'source_id' => $res['reservation_id']]);
            }
            hr_exec(
                'UPDATE hotel_reservations SET status = ?, cancel_reason = ? WHERE reservation_id = ?',
                [$action === 'no_show' ? 'No-show' : 'Cancelled', $note ?: ($action === 'no_show' ? 'Guest did not arrive' : null), $res['reservation_id']]
            );
        });
        hr_audit('core1.reservation.' . $action, ['res_no' => $res['res_no'], 'deposit' => $held, 'deposit_kept' => $keep]);
        return [$held, $keep];
    }

    /** Tab counts: confirmed arrivals in the next 14 days, and online requests waiting. */
    public function counts(): array
    {
        return [
            'upcoming' => (int) hr_val("SELECT COUNT(*) FROM hotel_reservations WHERE status = 'Confirmed' AND arrival BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 14 DAY)"),
            'requests' => (int) hr_val("SELECT COUNT(*) FROM hotel_reservations WHERE status = 'Request'"),
        ];
    }

    /** Active room types, in display order. */
    public function activeTypes(): array
    {
        return hr_all('SELECT * FROM hotel_room_types WHERE is_active = 1 ORDER BY sort_order, name');
    }
}
