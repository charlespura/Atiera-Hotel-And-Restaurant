<?php

use Atiera\Shared\Helpdesk\TicketService;
use Atiera\Core1\Hotel\LostFoundService;

require_once APP_ROOT . '/app/System/hr.php';
hr_require('helpdesk.create');
$me = hr_me();
$helpdesk = new TicketService();
$foundItem = null;
$lostItemId = hr_get('lost_item_id') ?: (is_string($_POST['lost_item_id'] ?? null) ? $_POST['lost_item_id'] : '');
if ($lostItemId !== '') {
    hr_require('lostfound.manage');
    $foundItem = (new LostFoundService())->find($lostItemId);
    if (!$foundItem) {
        http_response_code(404);
        exit('Lost & Found item not found.');
    }
}
$form = ['lost_item_id' => $foundItem['item_id'] ?? '', 'title' => '', 'description' => '', 'location' => ''];
if ($foundItem) {
    $form['title'] = 'Lost & Found follow-up: ' . $foundItem['tag_no'];
    $form['description'] = $foundItem['category'] . ' item ' . $foundItem['tag_no'] . ' was found at ' . LostFoundService::placeLabel($foundItem)
        . ' on ' . $foundItem['found_at'] . '. Details: ' . $foundItem['description'] . ' Current item status: ' . $foundItem['status'] . '.';
    $form['location'] = LostFoundService::placeLabel($foundItem);
}
if (hr_is_post()) {
    hr_csrf_check();
    try {
        $id = $helpdesk->create($_POST, $_FILES['photo'] ?? null, $me);
        hr_flash('success', 'Your request was submitted.');
        hr_redirect(app_url('/shared/helpdesk/ticket.php?id=' . rawurlencode($id)));
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
        hr_redirect(hr_self());
    }
}
$departments = $helpdesk->departments();
$categories = $helpdesk->categories();
$rooms = $helpdesk->rooms();
$canMarkRoom = TicketService::canMarkRoomOutOfOrder();
require APP_ROOT . '/resources/views/shared/helpdesk/new.php';
