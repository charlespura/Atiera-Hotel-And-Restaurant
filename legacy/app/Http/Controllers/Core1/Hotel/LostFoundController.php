<?php

/**
 * CORE1 Lost & Found.
 *   lostfound.report (own): any employee logs an item they found (with a photo) and follows it in "My reports".
 *   lostfound.manage:       the desk (Housekeeping, Front Desk): receive items into storage, guest inquiries
 *                           (also from /booking/lost-found.php), match an item to its owner, release it (pickup with
 *                           the claim code, or courier COD), propose a disposal.
 *   lostfound.dispose:      approve the disposal of unclaimed items (also listed in My approvals); not the proposer.
 * Unclaimed items are proposed for disposal by tools/cron/lost-found-expiry.php after 180 days (perishables: 1 day).
 * (/core1/hotel/lost-found.php through public/router.php, which signs the user in first.)
 * The rules are in app/Core1/Hotel/LostFoundService.php; the page is resources/views/core1/hotel/lost-found.php.
 */

use Atiera\Core1\Hotel\LostFoundService;
use Atiera\Exceptions\ValidationException;

require_once APP_ROOT . '/app/Core1/core1.php';
hr_require_any('lostfound.report', 'lostfound.manage', 'lostfound.dispose');

$me = hr_me();
$canManage = hr_can('lostfound.manage');
$canDispose = hr_can('lostfound.dispose');
$canReport = hr_can('lostfound.report');

$lostFound = new LostFoundService();

// The item's photo or authorization letter: the desk, or the person who reported the item (photo only).
if (hr_get('file') !== '') {
    $item = $lostFound->find(hr_get('item'));
    $kind = hr_get('file') === 'letter' ? 'authorization_path' : 'photo_path';
    if (!$item || !$item[$kind] || !($canManage || $canDispose || ($kind === 'photo_path' && $item['reported_by'] === $me['user_id']))) {
        hr_forbidden('You cannot open this file.');
    }
    hr_send_private_file($item[$kind], $item['tag_no'] . ($kind === 'photo_path' ? '-photo' : '-authorization'));
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = array_filter(['tab' => hr_in('tab'), 'item' => hr_in('item_id'), 'inquiry' => hr_in('back_inquiry')]);
    try {
        $item = in_array($action, ['receive', 'move', 'inquiry_from_stay', 'match', 'unmatch', 'resend_code', 'release', 'propose_disposal', 'dispose'], true)
            ? $lostFound->find(hr_in('item_id')) : null;

        if ($action === 'report') {
            hr_require('lostfound.report');
            $new = $lostFound->report($me, $canManage, [
                'category' => hr_in('category'), 'description' => hr_in('description'), 'found_area' => hr_in('found_area'), 'room_id' => hr_in('room_id'),
                'outlet_id' => hr_in('outlet_id'), 'found_place' => hr_in('found_place'), 'found_at' => hr_in('found_at'),
                'found_by_employee_id' => hr_in('found_by_employee_id'), 'notes' => hr_in('notes'),
            ], $_FILES['photo'] ?? null);
            hr_flash('success', 'Logged as ' . $new['tag_no'] . '. Write ' . $new['tag_no'] . ' on a tag, attach it to the item and bring it to the Lost & Found desk.');
            $back = $canManage ? ['item' => $new['item_id']] : ['tab' => 'mine'];
        }
        if ($action === 'receive') {
            hr_require('lostfound.manage');
            $lostFound->receive($item, $me, ['storage_location' => hr_in('storage_location'), 'seal_no' => hr_in('seal_no'), 'second_custodian' => hr_in('second_custodian'),
                'cash_amount' => hr_in('cash_amount'), 'fin_receipt_no' => hr_in('fin_receipt_no')]);
            hr_flash('success', $item['tag_no'] . ' is in storage.');
        }
        if ($action === 'move') {
            hr_require('lostfound.manage');
            $lostFound->move($item, $me, hr_in('storage_location'));
            hr_flash('success', $item['tag_no'] . ' moved.');
        }
        if ($action === 'inquiry_create') {
            hr_require('lostfound.manage');
            $source = in_array(hr_in('source'), LostFoundService::INQUIRY_SOURCES, true) ? hr_in('source') : 'Front desk';
            $inquiry = $lostFound->createInquiry(['guest_name' => hr_in('guest_name'), 'email' => hr_in('email'), 'phone' => hr_in('phone'), 'res_no' => hr_in('res_no'),
                'category' => hr_in('category'), 'description' => hr_in('description'), 'lost_place' => hr_in('lost_place'), 'lost_on' => hr_in('lost_on')], $source, $me);
            hr_flash('success', 'Inquiry ' . $inquiry['ref_no'] . ' saved. Possible matches are listed below.');
            $back = ['inquiry' => $inquiry['inquiry_id']];
        }
        if ($action === 'inquiry_from_stay') {
            hr_require('lostfound.manage');
            $inquiry = $lostFound->inquiryFromStay($item, $me, hr_in('reservation_id'));
            hr_flash('info', 'Inquiry ' . $inquiry['ref_no'] . ' for ' . $inquiry['guest_name'] . '. ' . ($item['status'] === 'In storage' ? 'Match it to send the guest a claim code.' : 'Receive the item first, then match it.'));
        }
        if ($action === 'match') {
            hr_require('lostfound.manage');
            $inquiry = $lostFound->findInquiry(hr_in('inquiry_id'));
            $code = $lostFound->match($item, $inquiry, $me);
            hr_flash('success', $item['tag_no'] . ' matched to ' . $inquiry['guest_name'] . ' (' . $inquiry['ref_no'] . ').');
            if ($code !== null) {
                hr_flash('warning', 'The guest has no email. Tell them their claim code by phone now; it is not shown again: ' . $code);
            }
            $back = ['item' => $item['item_id']];
        }
        if ($action === 'unmatch') {
            hr_require('lostfound.manage');
            $lostFound->unmatch($item, $me, hr_in('reason'));
            hr_flash('info', $item['tag_no'] . ' is back in storage; the inquiry is open again.');
        }
        if ($action === 'resend_code') {
            hr_require('lostfound.manage');
            $code = $lostFound->resendCode($item, $me);
            hr_flash($code === null ? 'success' : 'warning', $code === null ? 'A new claim code was emailed to the guest.' : 'Tell the guest their new claim code by phone; it is not shown again: ' . $code);
        }
        if ($action === 'release') {
            hr_require('lostfound.manage');
            $note = $lostFound->release(
                $item,
                $me,
                ['method' => hr_in('method'), 'claim_code' => hr_in('claim_code'), 'claimant_name' => hr_in('claimant_name'),
                'claimant_id_type' => hr_in('claimant_id_type'), 'ship_address' => hr_in('ship_address'), 'courier' => hr_in('courier'), 'tracking_no' => hr_in('tracking_no')],
                $_FILES['authorization'] ?? null
            );
            hr_flash('success', $item['tag_no'] . ': ' . $note);
        }
        if ($action === 'propose_disposal') {
            hr_require('lostfound.manage');
            $lostFound->proposeDisposal($item, $me, hr_in('reason'));
            hr_flash('info', $item['tag_no'] . ' is waiting for disposal approval.');
        }
        if ($action === 'dispose') {
            hr_require('lostfound.dispose');
            $result = $lostFound->decideDisposal($item, $me, hr_in('decision') === 'keep', hr_in('method'), hr_in('witness'), hr_in('note'));
            hr_flash('success', $item['tag_no'] . ': ' . $result . '.');
        }
        if ($action === 'inquiry_close') {
            hr_require('lostfound.manage');
            $lostFound->closeInquiry($lostFound->findInquiry(hr_in('inquiry_id')), $me, hr_in('note'));
            hr_flash('info', 'Inquiry closed as not found. The guest was told.');
            $back = ['tab' => 'inquiries'];
        }
    } catch (ValidationException $error) {
        hr_flash('danger', $error->getMessage());
        if ($action === 'report') {
            $_SESSION['lostfound_form'] = array_intersect_key($_POST, array_flip(['category', 'description', 'found_area', 'room_id', 'outlet_id', 'found_place', 'found_at', 'found_by_employee_id', 'notes']));
            $back = ['tab' => 'report'];
        }
    } catch (RuntimeException $error) { // upload errors
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($back));
}

$counts = ($canManage || $canDispose) ? $lostFound->counts() : [];
$tabs = [];
if ($canManage) {
    $tabs['storage'] = ['Found items', $counts['stored'] + $counts['to_receive']];
    $tabs['inquiries'] = ['Guest inquiries', $counts['inquiries']];
}
if ($canDispose) {
    $tabs['disposal'] = ['Disposals', $counts['disposal']];
}
if ($canManage) {
    $tabs['history'] = ['History', null];
}
if ($canReport) {
    $tabs['mine'] = ['My reports', null];
    $tabs['report'] = ['Report a found item', null];
}
$tab = erp_current_tab($tabs);

$item = hr_get('item') !== '' ? $lostFound->find(hr_get('item')) : null;
if ($item && !($canManage || $canDispose || $item['reported_by'] === $me['user_id'])) {
    $item = null; // not theirs: show the list
}
$inquiry = $canManage && hr_get('inquiry') !== '' ? $lostFound->findInquiry(hr_get('inquiry')) : null;

$rows = [];
$events = $roomGuests = $suggestions = [];
if ($item) {
    $events = $lostFound->events($item['item_id']);
    if ($canManage && in_array($item['status'], ['Reported', 'In storage'], true)) {
        $roomGuests = $lostFound->roomGuests($item['room_id'], $item['found_at']);
        $suggestions = $lostFound->inquiriesFor($item);
    }
} elseif ($inquiry) {
    $suggestions = $inquiry['status'] === 'Open' ? $lostFound->itemsFor($inquiry) : [];
} elseif ($tab === 'storage') {
    $rows = $lostFound->openItems();
} elseif ($tab === 'disposal') {
    $rows = array_values(array_filter($lostFound->openItems(), static fn ($i) => $i['status'] === 'For disposal'));
} elseif ($tab === 'history') {
    $rows = $lostFound->history();
    $closedInquiries = array_values(array_filter($lostFound->inquiries(false), static fn ($q) => $q['status'] === 'Not found'));
} elseif ($tab === 'inquiries') {
    $rows = $lostFound->inquiries(true);
} elseif ($tab === 'mine') {
    $rows = $lostFound->reportedBy($me['user_id']);
}

$categories = hr_configurable_type_values('lost_item_category');
$form = $_SESSION['lostfound_form'] ?? [];
unset($_SESSION['lostfound_form']);
$form += ['category' => '', 'description' => '', 'found_area' => hr_get('room_id') !== '' ? 'Room' : (hr_get('area') ?: 'Room'), 'room_id' => hr_get('room_id'),
    'outlet_id' => '', 'found_place' => '', 'found_at' => date('Y-m-d\TH:i'), 'found_by_employee_id' => '', 'notes' => ''];
$rooms = $tab === 'report' ? array_column(hr_all('SELECT room_id, room_no FROM hotel_rooms WHERE is_active = 1 ORDER BY floor, room_no'), 'room_no', 'room_id') : [];
$outlets = $tab === 'report' ? array_column(hr_all('SELECT outlet_id, name FROM rest_outlets WHERE is_active = 1 ORDER BY name'), 'name', 'outlet_id') : [];
$idTypes = hr_configurable_type_values('visitor_id_type');
$holdDays = (int) erp_setting('lostfound_hold_days', '180');

require APP_ROOT . '/resources/views/core1/hotel/lost-found.php';
