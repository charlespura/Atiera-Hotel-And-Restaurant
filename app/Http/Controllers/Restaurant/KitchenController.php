<?php

/**
 * CORE2 Kitchen display. Dishes sent from the POS appear here, oldest first, grouped by order.
 *   kitchen.view: mark dishes Preparing and Ready. Servers see Ready dishes on the POS and mark them served.
 * The page refreshes itself every 20 seconds.
 * (public/restaurant/kitchen.php, which signs the user in first.)
 * The rules are in app/Restaurant/KitchenService.php; the page is resources/views/restaurant/kitchen.php.
 */

use Atiera\Restaurant\KitchenService;

require_once APP_ROOT . '/app/Support/site.php'; // CORE2 helpers + dish photos
hr_require('kitchen.view');

$outletId = hr_in('outlet');
$kitchen = new KitchenService();
if (hr_is_post()) {
    hr_csrf_check();
    $kitchen->move(hr_in('action'), hr_in('line_id'), hr_in('order_id'));
    hr_redirect(hr_self(['outlet' => $outletId]));
}

$lines = $kitchen->lines($outletId);

$photos = site_menu_photo_urls(array_column($lines, 'menu_item_id'));
$tickets = [];
foreach ($lines as $l) {
    $tickets[$l['order_id']]['head'] = $l;
    $tickets[$l['order_id']]['lines'][] = $l;
}

require APP_ROOT . '/resources/views/restaurant/kitchen.php';
