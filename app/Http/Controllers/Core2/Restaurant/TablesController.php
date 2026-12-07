<?php

/**
 * CORE2 Tables and table reservations.
 *   table.manage: book tables for a date and time, seat the party (opens the order in the POS), cancel or
 *   mark no-show; set up each outlet's tables and seats. A table cannot be booked twice within 2 hours.
 *   Online requests from the guest website (/booking/) wait here: confirm them (optionally on a table) or decline
 *   them with a note; the guest is emailed either way.
 * (/core2/restaurant/tables.php through public/router.php, which signs the user in first.)
 * The rules are in app/Core2/Restaurant/TableService.php; the page is resources/views/core2/restaurant/tables.php.
 */

use Atiera\Core2\Restaurant\TableService;

require_once APP_ROOT . '/app/Support/core2/core2.php';
hr_require('table.manage');

$me = hr_me();
$day = hr_date_in('day') ?: date('Y-m-d');
$tableService = new TableService();
$outlets = $tableService->outlets();
$outletId = hr_in('outlet') ?: ($outlets[0]['outlet_id'] ?? '');

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = ['outlet' => $outletId, 'day' => $day, 'tab' => hr_in('tab') ?: 'bookings'];
    try {
        if ($action === 'book') {
            $name = mb_substr(hr_in('guest_name'), 0, 120);
            $at = $tableService->book($outletId, $day, ['time' => hr_in('time'), 'guest_name' => hr_in('guest_name'), 'party_size' => hr_in('party_size', '2'),
                'table_id' => hr_in('table_id'), 'phone' => hr_in('phone'), 'notes' => hr_in('notes')], $me['user_id']);
            hr_flash('success', "Table booked for $name at " . date('g:i A', strtotime($at)) . '.');
        }
        if (in_array($action, ['confirm', 'decline'], true)) {
            $back['tab'] = 'requests';
            $b = $tableService->request(hr_in('booking_id'));
            if ($action === 'confirm') {
                $table = $tableService->confirm($b, hr_in('table_id'), $me['user_id']);
                hr_flash('success', $b['booking_no'] . ' confirmed' . ($table ? ' on table ' . $table['name'] : '') . '. The guest is emailed.');
            } else {
                $tableService->decline($b, hr_in('note'), $me['user_id']);
                hr_flash('info', $b['booking_no'] . ' declined. The guest is emailed with your note.');
            }
        }
        if (in_array($action, ['seat', 'cancel', 'no_show'], true)) {
            $b = $tableService->booked(hr_in('booking_id'));
            if ($action === 'seat') {
                $orderId = $tableService->seat($b, hr_in('table_id'), $me);
                hr_redirect(app_url('/core2/restaurant/pos.php?outlet=' . rawurlencode($b['outlet_id']) . '&order=' . rawurlencode($orderId)));
            }
            $tableService->close($b, $action === 'cancel' ? 'Cancelled' : 'No-show');
            hr_flash('info', 'Booking ' . ($action === 'cancel' ? 'cancelled.' : 'marked no-show.'));
        }
        if ($action === 'table_save') {
            $name = $tableService->saveTable($outletId, ['table_id' => hr_in('table_id'), 'name' => hr_in('name'), 'seats' => hr_in('seats', '4'), 'is_active' => hr_in('is_active')]);
            hr_flash('success', "Table $name saved.");
            $back['tab'] = 'setup';
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($back));
}

$waiting = $tableService->waiting();
$tabs = ['bookings' => ['Bookings', null], 'requests' => ['Online requests', $waiting], 'setup' => ['Tables', null], 'new' => ['New booking', null]];
$tab = hr_get('tab') === '' && $waiting ? 'requests' : erp_current_tab($tabs);
$tables = $tableService->tables($outletId);
$tableOptions = hr_options_map(array_column(array_map(static fn ($t) => ['id' => $t['table_id'], 'label' => $t['name'] . ' · ' . $t['seats'] . ' seats'], array_filter($tables, static fn ($t) => $t['is_active'])), 'label', 'id'), null, true, 'Any table');

require APP_ROOT . '/resources/views/core2/restaurant/tables.php';
