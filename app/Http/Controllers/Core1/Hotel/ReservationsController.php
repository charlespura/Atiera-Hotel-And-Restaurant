<?php

/**
 * CORE1 Reservations.
 *   reservation.manage: availability, new reservations (walk-in, phone, email, travel agency, corporate),
 *   confirming or declining online booking requests (from /booking/), room assignment, changes, deposits
 *   (Dr cash, Cr 2300 Guest deposits), cancellations and no-shows (deposit refunded, or kept as a fee:
 *   Dr 2300, Cr 4900 Other income). A room type cannot be sold beyond its rooms that are not out of order.
 *   Airport and city transfers are requested from LOG2 Fleet.
 * (/core1/hotel/reservations.php through public/router.php, which signs the user in first.)
 * The rules are in app/Core1/Hotel/ReservationService.php; the page is resources/views/core1/hotel/reservations.php.
 */

use Atiera\Core1\Hotel\GuestService;
use Atiera\Core1\Hotel\ReservationService;

require_once APP_ROOT . '/app/Support/core1/core1.php';
hr_require('reservation.manage');

$me = hr_me();
$today = date('Y-m-d');

$reservations = new ReservationService();

/** Deposits still held for a reservation (2300); used by the page. */
function res_deposits(string $id): float
{
    return ReservationService::deposits($id);
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = [];
    try {
        if ($action === 'create') {
            [$id, $no, $nights, $rate] = $reservations->create(['type_id' => hr_in('type_id'), 'arrival' => hr_date_in('arrival'), 'departure' => hr_date_in('departure'),
                'adults' => hr_in('adults', '1'), 'children' => hr_in('children', '0'), 'first_name' => hr_in('first_name'), 'last_name' => hr_in('last_name'),
                'email' => hr_in('email'), 'phone' => hr_in('phone'), 'source' => hr_in('source'), 'rate' => hr_in('rate'), 'customer_id' => hr_in('customer_id'),
                'special_requests' => hr_in('special_requests')], $me, $today);
            hr_flash('success', "$no confirmed: " . $nights . ' night(s), ' . hr_money($rate * $nights) . '.');
            $back = ['id' => $id];
        } else {
            $res = hotel_reservation(hr_in('reservation_id'));
            if (!$res) {
                throw new RuntimeException('Reservation not found.');
            }
            $back = ['id' => $res['reservation_id']];
            $note = mb_substr(hr_in('note'), 0, 255);
            switch ($action) {
                case 'confirm':
                    $reservations->confirm($res, $me);
                    hr_flash('success', $res['res_no'] . ' confirmed.' . ($res['guest_email'] ? (hr_is_local() ? ' (Local mode: no email sent to the guest.)' : ' The guest is emailed.') : ''));
                    break;
                case 'decline':
                    $reservations->decline($res, $note);
                    hr_flash('info', $res['res_no'] . ' declined.');
                    break;
                case 'assign':
                    $room = $reservations->assign($res, hr_in('room_id'), $today);
                    hr_flash('success', 'Room ' . $room['room_no'] . ' assigned.');
                    break;
                case 'modify':
                    [$nights, $rate, $unassigned] = $reservations->modify($res, hr_date_in('arrival'), hr_date_in('departure'), hr_in('adults', (string) $res['adults']), hr_in('rate'), $today);
                    if ($unassigned) {
                        hr_flash('warning', 'Room ' . $res['room_no'] . ' is not free on the new dates, so it was unassigned.');
                    }
                    hr_flash('success', 'Stay changed: ' . $nights . ' night(s), ' . hr_money($rate * $nights) . '.');
                    break;
                case 'deposit':
                    $amount = $reservations->deposit($res, hr_in('amount'), hr_in('method'), hr_in('reference'), hr_in('cash_account'));
                    hr_flash('success', 'Deposit of ' . hr_money($amount) . ' recorded and held in 2300 Guest deposits until check-in.');
                    break;
                case 'cancel':
                case 'no_show':
                    [$held, $keep] = $reservations->cancel($res, $action === 'no_show', $note, hr_in('deposit') === 'keep', hr_in('cash_account'), $today);
                    hr_flash('info', $res['res_no'] . ($action === 'no_show' ? ' marked no-show.' : ' cancelled.') . ($held > 0 ? ($keep ? ' The deposit of ' . hr_money($held) . ' was kept as a fee.' : ' The deposit of ' . hr_money($held) . ' was refunded.') : ''));
                    break;
            }
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
        if (hr_in('action') === 'create') {
            $back = ['tab' => 'new'];
        }
    }
    hr_redirect(hr_self($back));
}

$view = hr_get('id') !== '' ? hotel_reservation(hr_get('id')) : null;
$counts = $reservations->counts();
$tabs = [
    'upcoming' => ['Arrivals (14 days)', $counts['upcoming']],
    'requests' => ['Online requests', $counts['requests']],
    'availability' => ['Availability', null],
    'all' => ['All reservations', null],
    'new' => ['New reservation', null],
];
$tab = hr_get('new') !== '' ? 'new' : erp_current_tab($tabs);
$types = $reservations->activeTypes();
$customers = (new GuestService())->customers();

require APP_ROOT . '/resources/views/core1/hotel/reservations.php';
