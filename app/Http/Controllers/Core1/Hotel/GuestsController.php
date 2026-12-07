<?php

/**
 * CORE1 Guests and feedback.
 *   guest.manage: guest profiles (stay history, total spent, preferences), VIP and blacklist (with reason),
 *                 the company that pays for the guest (FIN city ledger), and guest feedback. ID numbers are
 *                 stored encrypted and shown masked.
 * (/core1/hotel/guests.php through public/router.php, which signs the user in first.)
 * The rules are in app/Core1/Hotel/GuestService.php; the page is resources/views/core1/hotel/guests.php.
 */

use Atiera\Core1\Hotel\GuestService;

require_once APP_ROOT . '/app/Support/core1/core1.php';
hr_require('guest.manage');

$guestService = new GuestService();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $guest = $guestService->find(hr_in('guest_id'));
    try {
        if (!$guest) {
            throw new RuntimeException('Guest not found.');
        }
        if ($action === 'save') {
            $guestService->save($guest, ['first_name' => hr_in('first_name'), 'last_name' => hr_in('last_name'), 'email' => hr_in('email'), 'phone' => hr_in('phone'),
                'address' => hr_in('address'), 'nationality' => hr_in('nationality'), 'vip' => hr_in('vip'), 'blacklisted' => hr_in('blacklisted'),
                'blacklist_reason' => hr_in('blacklist_reason'), 'notes' => hr_in('notes'), 'customer_id' => hr_in('customer_id')]);
            hr_flash('success', 'Guest profile saved.');
        }
        if ($action === 'feedback') {
            $guestService->saveFeedback($guest, hr_in('reservation_id'), hr_in('rating'), hr_in('comments'));
            hr_flash('success', 'Feedback saved.');
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($guest ? ['id' => $guest['guest_id']] : []));
}

$tabs = ['guests' => ['Guests', null], 'feedback' => ['Feedback', null]];
$tab = erp_current_tab($tabs);
$view = hr_get('id') !== '' ? $guestService->find(hr_get('id')) : null;
$customers = $guestService->customers();

require APP_ROOT . '/resources/views/core1/hotel/guests.php';
