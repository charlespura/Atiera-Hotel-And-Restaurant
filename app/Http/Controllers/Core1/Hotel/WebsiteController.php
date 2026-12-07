<?php

/**
 * CORE1 Website: what the guest website (/booking/) says about the hotel.
 *   room.manage: headline, introduction, highlights, events text, address, phone and email, the largest party
 *   that can request a table online, and the landing-page and events photos. Room-type photos are on
 *   Rooms → Room types; restaurant details and photos on CORE2 Menu → Outlets.
 * The details start as samples (site_info_is_sample = 1) until they are saved here.
 * (/core1/hotel/website.php through public/router.php, which signs the user in first.)
 * Saving the details is in app/Core1/Hotel/WebsiteService.php; the page is resources/views/core1/hotel/website.php.
 */

use Atiera\Core1\Hotel\WebsiteService;

require_once APP_ROOT . '/app/Support/core1/site.php';
hr_require('room.manage');

$website = new WebsiteService();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = [];
    try {
        if (str_starts_with($action, 'photo_')) {
            $slot = hr_in('slot');
            if (!isset(SITE_PHOTO_SLOTS[$slot])) {
                throw new RuntimeException('Choose where the photo goes.');
            }
            site_photo_action('site', $slot);
            $back = ['slot' => $slot];
        }
        if ($action === 'details') {
            $website->saveDetails(['tagline' => hr_in('tagline'), 'intro' => hr_in('intro'), 'highlights' => hr_in('highlights'), 'events_text' => hr_in('events_text'),
                'address' => hr_in('address'), 'phone' => hr_in('phone'), 'email' => hr_in('email'), 'max_party' => hr_in('max_party')]);
            hr_flash('success', 'Website details saved. They show on the guest website now.');
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($back));
}

$info = site_info();
$site = app_url('/booking/index.php');
$outlets = $website->outlets();
$waiting = $website->waiting();

require APP_ROOT . '/resources/views/core1/hotel/website.php';
