<?php

/**
 * CORE1 Front desk: arrivals, in-house guests and departures, the guest folio, and the night audit.
 *   frontdesk.manage
 * Check-in needs a clean (or inspected) room that is free; deposits are applied to the stay. Each folio
 * line posts to FIN (see app/Support/core1/core1.php). Check-out posts any room nights not charged yet, needs a
 * zero balance (paid, or moved to the company's city-ledger account as a FIN invoice), sends the room to
 * housekeeping and gives the guest a feedback link. The night audit posts tonight's room charges for every
 * in-house guest and plans tomorrow's stay-over cleaning.
 * (/core1/hotel/frontdesk.php through public/router.php, which signs the user in first.)
 * The rules are in app/Core1/Hotel/FrontDeskService.php; the page is resources/views/core1/hotel/frontdesk.php.
 */

use Atiera\Core1\Hotel\FrontDeskService;
use Atiera\Core1\Hotel\GuestService;

require_once APP_ROOT . '/app/Support/core1/core1.php';
require_once APP_ROOT . '/app/Support/system/manager-approval.php';
hr_require('frontdesk.manage');

$me = hr_me();
$today = date('Y-m-d');

$frontDesk = new FrontDeskService();

/** Discounts and refunds approved by a manager on one day; used by the page. */
function hotel_manager_action_report(string $day): array
{
    return (new FrontDeskService())->managerActionReport($day);
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = ['tab' => hr_in('tab') ?: 'arrivals'];
    try {
        if ($action === 'night_audit') {
            $date = hr_date_in('date') ?: $today;
            [$nights, $value] = $frontDesk->nightAudit($date, $today);
            hr_flash('success', 'Night audit for ' . hr_date($date) . ': ' . $nights . ' room night(s) posted (' . hr_money($value) . '). Tomorrow\'s stay-over cleaning is planned.');
            $back = ['tab' => 'audit'];
        } else {
            $res = hotel_reservation(hr_in('reservation_id'));
            if (!$res) {
                throw new RuntimeException('Reservation not found.');
            }
            $back = ['id' => $res['reservation_id']];
            switch ($action) {
                case 'checkin':
                    $room = $frontDesk->checkIn($res, hr_in('room_id'), ['id_type' => hr_in('id_type'), 'id_number' => hr_in('id_number'), 'nationality' => hr_in('nationality'),
                        'address' => hr_in('address')], $today);
                    hr_flash('success', $res['guest_name'] . ' checked in to room ' . $room['room_no'] . '.');
                    break;

                case 'charge':
                case 'discount':
                    $amount = $frontDesk->postCharge($res, $action === 'discount', hr_in('amount'), hr_in('description'), hr_in('kind'), $me);
                    hr_flash('success', ($action === 'discount' ? 'Discount of ' : 'Charge of ') . hr_money($amount) . ' posted.');
                    break;

                case 'payment':
                    $amount = $frontDesk->payment($res, hr_in('amount'), hr_in('method'), hr_in('reference'), hr_in('cash_account'));
                    hr_flash('success', 'Payment of ' . hr_money($amount) . ' recorded. Official receipt: issue from FIN if the guest asks.');
                    break;

                case 'city_ledger':
                    [$balance, $customer, $invoiceNo] = $frontDesk->moveToCityLedger($res, hr_in('customer_id'), $me);
                    hr_flash('success', hr_money($balance) . ' moved to ' . $customer['name'] . " as FIN invoice $invoiceNo.");
                    break;

                case 'checkout':
                    $out = $frontDesk->checkOut($res, $today);
                    if (!isset($out['link'])) {
                        [$posted, $balance] = [$out['posted'], $out['balance']];
                        hr_flash($posted ? 'info' : 'warning', ($posted ? "$posted room night(s) were posted. " : '') . 'Balance ' . hr_money($balance) . ': record the payment'
                            . ($balance < 0 ? ' refund' : '') . ' or move it to the city ledger, then check out.');
                        break;
                    }
                    hr_flash('success', $res['guest_name'] . ' checked out. Room ' . $res['room_no'] . ' is sent to housekeeping.');
                    hr_flash('info', 'Guest feedback link:', $out['link']);
                    break;

                case 'refund_balance':
                    $refunded = $frontDesk->refundBalance($res, hr_in('cash_account'), $me);
                    hr_flash('success', hr_money($refunded) . ' refunded to the guest.');
                    break;
            }
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($back));
}

$view = hr_get('id') !== '' ? hotel_reservation(hr_get('id')) : null;
$counts = $frontDesk->counts();
$tabs = [
    'arrivals' => ['Arrivals', $counts['arrivals']],
    'inhouse' => ['In house', $counts['inhouse']],
    'departures' => ['Departures', $counts['departures']],
    'audit' => ['Night audit', null],
    'reports' => ['Voids, discounts and refunds', null],
];
$tab = erp_current_tab($tabs);
$customers = (new GuestService())->customers();

require APP_ROOT . '/resources/views/core1/hotel/frontdesk.php';
