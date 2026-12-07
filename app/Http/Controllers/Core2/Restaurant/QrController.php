<?php

/**
 * CORE2 QR orders: digital room service and QR table ordering (docs/qr-ordering.md).
 *   pos.use:                    Incoming orders from the guests' phones. Accept adds the dishes to the table's
 *                               (or the room's) POS order and sends them to the kitchen display; reject needs a
 *                               reason the guest reads on their phone. The list refreshes every 20 seconds.
 *   table.manage, pos.supervise: QR codes to print for every table and hotel room, and a new code for one that
 *                               was lost or copied (the old printed code stops working).
 *                               Kiosks: the self-service touch screens (docs/kiosk.md). Each has a secret link;
 *                               its food orders arrive under Incoming like QR orders, paid at the counter.
 * (/core2/restaurant/qr.php through public/router.php, which signs the user in first.)
 * The rules are in app/Core2/Restaurant/QrService.php; the page is resources/views/core2/restaurant/qr.php.
 */

use Atiera\Core2\Restaurant\QrService;

require_once APP_ROOT . '/app/Support/core1/guest-kiosk.php'; // loads qr-ordering.php
hr_require_any('pos.use', 'table.manage', 'pos.supervise');

$me = hr_me();
$canTake = hr_can('pos.use');
$canCodes = hr_can('table.manage') || hr_can('pos.supervise');

$qrService = new QrService();
if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = ['tab' => hr_in('tab') ?: 'incoming'];
    try {
        if ($action === 'accept' || $action === 'reject') {
            hr_require('pos.use');
            $q = $qrService->find(hr_in('qr_order_id'));
            if ($action === 'accept') {
                $orderId = $qrService->accept($q, $me, hr_in('covers', '1'));
                hr_flash('success', $q['ref_no'] . ' accepted for ' . $q['place'] . ' and sent to the kitchen.');
                if (hr_in('open') === '1') {
                    hr_redirect(app_url('/core2/restaurant/pos.php?outlet=' . rawurlencode($q['outlet_id']) . '&order=' . rawurlencode($orderId)));
                }
            } else {
                $qrService->reject($q, $me, hr_in('reason'));
                hr_flash('info', $q['ref_no'] . ' rejected. The guest sees your reason on their phone.');
            }
        } elseif ($action === 'new_code') {
            if (!$canCodes) {
                hr_require('table.manage');
            }
            $qrService->newCode(hr_in('kind') === 'room' ? 'room' : 'table', hr_in('id'));
            hr_flash('success', 'New QR code made. Print it and replace the old one: the old code no longer works.');
            $back = ['tab' => 'codes', 'outlet' => hr_in('outlet')];
        } elseif (str_starts_with($action, 'kiosk_')) {
            if (!$canCodes) {
                hr_require('pos.supervise');
            }
            $back = ['tab' => 'kiosks'];
            $kioskId = hr_in('kiosk_id');
            $outletId = hr_in('outlet_id');
            $qrService->checkOutlet($outletId);
            if ($action === 'kiosk_add' || $action === 'kiosk_edit') {
                $name = $qrService->saveKiosk($kioskId, $action === 'kiosk_add', hr_in('name'), $outletId, hr_in('takes_rooms') === '1', $me['user_id']);
                hr_flash('success', $action === 'kiosk_add' ? $name . ' added. Open its link on the kiosk screen.' : $name . ' saved.');
            } elseif ($action === 'kiosk_key') {
                $qrService->newKioskLink($kioskId);
                hr_flash('success', 'New link made. Open it on the kiosk: the old link no longer works.');
            } elseif ($action === 'kiosk_active') {
                $on = hr_in('on') === '1';
                $qrService->setKioskActive($kioskId, $on);
                hr_flash('info', $on ? 'Kiosk turned on.' : 'Kiosk turned off: its screen asks guests to see our staff.');
            } elseif ($action === 'kiosk_setting') {
                $on = hr_in('on') === '1';
                $setting = $qrService->setKioskSetting(hr_in('setting'), $on);
                hr_flash('info', ($setting === 'kiosk_enabled' ? 'Kiosks are ' : 'The AI helper is ') . ($on ? 'on.' : 'off.'));
            }
        } elseif ($action === 'toggle') {
            if (!$canCodes) {
                hr_require('pos.supervise');
            }
            $on = hr_in('on') === '1';
            $qrService->setQrOrdering($on);
            hr_flash($on ? 'success' : 'info', $on ? 'Guests can order by QR code again.' : 'QR ordering is off. Guests who scan a code are asked to call the staff.');
            $back = ['tab' => 'codes'];
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($back));
}

$pending = $qrService->pendingCount();
$tabs = [];
if ($canTake) {
    $tabs['incoming'] = ['Incoming', $pending];
}
if ($canCodes) {
    $tabs['codes'] = ['QR codes', null];
    $tabs['kiosks'] = ['Kiosks', null];
}
$tab = erp_current_tab($tabs);
$enabled = qr_enabled();

require APP_ROOT . '/resources/views/core2/restaurant/qr.php';
