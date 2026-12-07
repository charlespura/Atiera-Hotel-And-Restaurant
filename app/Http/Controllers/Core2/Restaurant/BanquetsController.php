<?php

/**
 * CORE2 Banquets and events (weddings, birthdays, debuts, corporate events, seminars).
 *   banquet.manage
 * Inquiry → Confirmed: books the hall in ADM Facilities (the same booking list staff use, so a hall is never
 * double-booked). Deposit: a FIN official receipt held in 2300 Guest deposits. Completed: a FIN invoice for the
 * final headcount (Dr 1110, Cr 4200 Banquet revenue + 2200 VAT), with the deposit applied (Dr 2300, Cr 1110).
 * Cancelled: the hall is released; the deposit is refunded or kept as a fee (Cr 4900).
 * (/core2/restaurant/banquets.php through public/router.php, which signs the user in first.)
 * The rules are in app/Core2/Restaurant/BanquetService.php; the page is resources/views/core2/restaurant/banquets.php.
 */

use Atiera\Core2\Restaurant\BanquetService;

require_once APP_ROOT . '/app/Support/core2/core2.php';
hr_require('banquet.manage');

$me = hr_me();

$banquets = new BanquetService();
$eventFields = static function (): array {
    $in = [];
    foreach (['event_id', 'event_name', 'event_type', 'facility_id', 'event_date', 'start_time', 'end_time', 'package', 'price_per_head', 'other_charges', 'deposit_required'] as $key) {
        $in[$key] = hr_in($key);
    }
    $in['pax'] = hr_in('pax', '1');
    return $in;
};

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = [];
    try {
        if ($action === 'create') {
            $f = $banquets->fields($eventFields());
            [$id, $no, $clash] = $banquets->create($f, ['customer_id' => hr_in('customer_id'), 'new_customer' => hr_in('new_customer'), 'contact_name' => hr_in('contact_name'),
                'contact_email' => hr_in('contact_email'), 'contact_phone' => hr_in('contact_phone'), 'notes' => hr_in('notes')], $me);
            hr_flash('success', "$no saved as an inquiry (" . hr_money($f['total']) . '). Confirm it to book ' . $f['hall'] . '.');
            if ($clash) {
                hr_flash('warning', $f['hall'] . ' is already booked then: ' . $clash['purpose'] . '. Change the time or hall before confirming.');
            }
            $back = ['id' => $id];
        } else {
            $evt = $banquets->find(hr_in('event_id'));
            if (!$evt) {
                throw new RuntimeException('Event not found.');
            }
            $back = ['id' => $evt['event_id']];
            switch ($action) {
                case 'update':
                    $banquets->checkOpen($evt);
                    $f = $banquets->fields($eventFields());
                    $banquets->update($evt, $f);
                    hr_flash('success', 'Event updated: ' . hr_money($f['total']) . '.');
                    break;
                case 'confirm':
                    $banquets->confirm($evt, $me);
                    hr_flash('success', $evt['event_no'] . ' confirmed and ' . $evt['hall'] . ' is booked in ADM Facilities.');
                    break;
                case 'deposit':
                    [$receipt, $amount] = $banquets->deposit($evt, hr_in('amount'), hr_in('method'), hr_in('cash_account'), hr_in('reference'), $me);
                    hr_flash('success', "Official receipt $receipt: deposit of " . hr_money($amount) . ' (held in 2300 until the event is billed).');
                    break;
                case 'complete':
                    [$invoiceNo, $total] = $banquets->complete($evt, hr_in('final_pax', (string) $evt['pax']), hr_in('final_other'), $me);
                    hr_flash('success', "Billed as FIN invoice $invoiceNo: " . hr_money($total) . ', less the deposit of ' . hr_money(min((float) $evt['deposit_paid'], $total)) . '.');
                    if ((float) $evt['deposit_paid'] > $total) {
                        hr_flash('warning', 'The deposit is more than the final bill. Refund the difference of ' . hr_money((float) $evt['deposit_paid'] - $total) . ' from FIN.');
                    }
                    break;
                case 'cancel':
                    $keep = $banquets->cancel($evt, hr_in('reason'), hr_in('deposit') === 'refund', hr_in('cash_account'), $me);
                    hr_flash('info', $evt['event_no'] . ' cancelled and the hall released.' . ((float) $evt['deposit_paid'] > 0 ? ($keep ? ' The deposit was kept as a fee.' : ' The deposit was refunded.') : ''));
                    break;
            }
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($back));
}

$view = hr_get('id') !== '' ? $banquets->find(hr_get('id')) : null;
$halls = $banquets->halls();
$customers = $banquets->customers();
$tabs = ['upcoming' => ['Upcoming', $banquets->upcomingCount()], 'tobill' => ['To bill', $banquets->toBillCount()],
    'all' => ['All events', null], 'new' => ['New event inquiry', null]];
$tab = erp_current_tab($tabs);

require APP_ROOT . '/resources/views/core2/restaurant/banquets.php';
