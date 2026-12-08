<?php

/**
 * CORE1 hotel stay with the demo front desk: reservation → deposit → room assignment → check-in (deposit applied) →
 * folio charges and a discount → night audit (once per night) → check-out only at a zero balance → the room goes to
 * housekeeping. Every folio line posts a balanced journal entry. Everything is rolled back.
 *
 *   ATIERA_DB_TEST=1 php tests/database/hotel-stay-flow-database.php
 */
require_once dirname(__DIR__) . '/support/database-test.php';
require_once APP_ROOT . '/app/Core1/core1.php';
require_once APP_ROOT . '/app/System/manager-approval.php';

use Atiera\Core1\Hotel\FrontDeskService;
use Atiera\Core1\Hotel\ReservationService;

db_test_run('CORE1 hotel stay', static function (): void {
    $since = hr_val('SELECT NOW()');
    $today = date('Y-m-d');
    $departure = date('Y-m-d', strtotime('+2 days'));
    $reservations = new ReservationService();
    $frontDesk = new FrontDeskService();
    $desk = db_as('demo.frontdesk');

    // A room type and one of its rooms that are free tonight and tomorrow (the demo may have guests in house).
    $room = null;
    foreach (hr_all('SELECT rm.* FROM hotel_rooms rm JOIN hotel_room_types t ON t.type_id = rm.type_id WHERE rm.is_active = 1 AND t.is_active = 1 ORDER BY rm.room_no') as $candidate) {
        if (hotel_available($candidate['type_id'], $today, $departure) > 0 && hotel_room_free($candidate['room_id'], $today, $departure, '')
            && !hr_val("SELECT 1 FROM hotel_reservations WHERE room_id = ? AND status = 'Checked in'", [$candidate['room_id']])) {
            $room = $candidate;
            break;
        }
    }
    db_check($room !== null, 'the demo has a free room for two nights');
    if (!$room) {
        return;
    }
    hr_exec("UPDATE hotel_rooms SET housekeeping_status = 'Dirty' WHERE room_id = ?", [$room['room_id']]);

    // 1. Reservation rules.
    $guest = ['type_id' => $room['type_id'], 'arrival' => $today, 'departure' => $departure, 'adults' => '2', 'children' => '0', 'first_name' => 'Test',
        'last_name' => 'Guest', 'email' => 'test.guest@example.com', 'phone' => '', 'source' => 'Phone', 'rate' => '', 'customer_id' => '', 'special_requests' => ''];
    db_check(db_refuses(fn () => $reservations->create(['arrival' => date('Y-m-d', strtotime('-1 day'))] + $guest, $desk, $today)), 'no reservation in the past');
    db_check(db_refuses(fn () => $reservations->create(['departure' => $today] + $guest, $desk, $today)), 'the departure must be after the arrival');
    db_check(db_refuses(fn () => $reservations->create(['adults' => '40'] + $guest, $desk, $today)), 'no more guests than the room type sleeps');
    [$resId, $resNo, $nights, $rate] = $reservations->create($guest, $desk, $today);
    $res = hotel_reservation($resId);
    db_check($res['status'] === 'Confirmed' && $nights === 2 && (float) $res['stay_total'] === round($rate * 2, 2), "$resNo: confirmed, 2 nights at the quoted rate");

    // 2. Deposit, then room assignment and check-in.
    db_check(db_refuses(fn () => $reservations->deposit($res, '500', 'Card', '', '1010')), 'a card deposit needs its approval code');
    $reservations->deposit($res, '500', 'Cash', '', '1000');
    db_check(abs(hotel_folio_balance($resId) + 500) < 0.01, 'the deposit is held (balance -₱500)');
    $reservations->assign($res, $room['room_id'], $today);
    $res = hotel_reservation($resId);
    db_check(db_refuses(fn () => $frontDesk->checkIn($res, '', ['id_type' => '', 'id_number' => '', 'nationality' => '', 'address' => ''], $today)), 'no check-in to a dirty room');
    hr_exec("UPDATE hotel_rooms SET housekeeping_status = 'Inspected' WHERE room_id = ?", [$room['room_id']]);
    $frontDesk->checkIn($res, '', ['id_type' => 'Passport', 'id_number' => 'P1234567', 'nationality' => 'Filipino', 'address' => ''], $today);
    $res = hotel_reservation($resId);
    db_check($res['status'] === 'Checked in', 'checked in to the inspected room');
    $storedId = (string) hr_val('SELECT id_number FROM hotel_guests WHERE guest_id = ?', [$res['guest_id']]);
    db_check($storedId !== '' && $storedId !== 'P1234567' && hr_decrypt($storedId) === 'P1234567', 'the guest ID number is stored encrypted');
    db_check(db_refuses(fn () => $reservations->deposit($res, '100', 'Cash', '', '1000')), 'after check-in, money is a payment, not a deposit');

    // 3. Folio: a charge; the deposit still covers it.
    db_check(db_refuses(fn () => $frontDesk->postCharge($res, false, '0', 'Minibar', 'Minibar', $desk)), 'a charge needs an amount');
    $frontDesk->postCharge($res, false, '300', 'Minibar', 'Minibar', $desk);
    db_check(db_refuses(fn () => $frontDesk->postCharge($res, true, '50', 'Late room service', '', $desk)), 'no discount while the deposit still covers the folio (balance below zero)');

    // 4. The night audit posts tonight's room once, however often it runs.
    db_check(db_refuses(fn () => $frontDesk->nightAudit(date('Y-m-d', strtotime('+1 day')), $today)), 'no night audit for a future date');
    $frontDesk->nightAudit($today, $today);
    $frontDesk->nightAudit($today, $today);
    db_check((int) hr_val("SELECT COUNT(*) FROM hotel_folio_items WHERE reservation_id = ? AND source = 'Room night'", [$resId]) === 1, 'one room night after two audits of the same night');
    db_check((bool) hr_val("SELECT 1 FROM hotel_hk_tasks WHERE room_id = ? AND task_date = ?", [$room['room_id'], date('Y-m-d', strtotime('+1 day'))]), 'the audit plans tomorrow\'s stay-over cleaning');
    $frontDesk->postCharge($res, true, '50', 'Late room service', '', $desk);
    db_check(db_refuses(fn () => $frontDesk->postCharge($res, true, '99999', 'Too much', '', $desk)), 'a discount cannot be more than the balance');

    // 5. Check-out early: nothing leaves with a balance; after paying, the room goes to housekeeping.
    $result = $frontDesk->checkOut($res, $today);
    $balance = hotel_folio_balance($resId);
    db_check(isset($result['balance']) && $balance > 0 && hotel_reservation($resId)['status'] === 'Checked in', 'with a balance left the guest stays in house');
    db_check(abs($balance - ($rate + 300 - 50 - 500)) < 0.01, 'balance = one night + minibar - discount - deposit');
    $frontDesk->payment($res, (string) $balance, 'Cash', '', '1000');
    $result = $frontDesk->checkOut(hotel_reservation($resId), $today);
    db_check(isset($result['link']) && hotel_reservation($resId)['status'] === 'Checked out', 'paid in full: checked out, with a feedback link');
    db_check(hr_val('SELECT housekeeping_status FROM hotel_rooms WHERE room_id = ?', [$room['room_id']]) === 'Dirty', 'the room is dirty after check-out');
    db_check((bool) hr_val("SELECT 1 FROM hotel_hk_tasks WHERE room_id = ? AND task_date = ? AND status = 'Pending'", [$room['room_id'], $today]), 'a check-out clean is planned for today');
    db_check(db_refuses(fn () => $frontDesk->checkOut(hotel_reservation($resId), $today)), 'a guest cannot check out twice');

    db_check(db_journal_balanced($since), 'every journal entry of the stay balances');
    db_check((int) hr_val('SELECT COUNT(*) FROM fin_journal WHERE created_at >= ?', [$since]) >= 5, 'deposit, charges, room night and payment posted to the ledger');
});
