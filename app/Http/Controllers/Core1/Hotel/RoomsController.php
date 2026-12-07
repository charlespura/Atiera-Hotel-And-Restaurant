<?php

/**
 * CORE1 Rooms and rates.
 *   room.view:   room status board (occupancy from reservations, cleaning status from housekeeping).
 *   room.manage: room types and base rates (VAT included), rooms, seasonal rates, the department that
 *                earns room revenue in FIN, and each room type's photos on the guest website (/booking/).
 * (/core1/hotel/rooms.php through public/router.php, which signs the user in first.)
 * The rules are in app/Core1/Hotel/RoomService.php; the page is resources/views/core1/hotel/rooms.php.
 */

use Atiera\Core1\Hotel\RoomService;

require_once APP_ROOT . '/app/Support/core1/site.php'; // CORE1 helpers + website photos
hr_require_any('room.view', 'room.manage');

$canManage = hr_can('room.manage');
const ROOM_STATUSES = ['Inspected', 'Clean', 'Dirty', 'Out of order'];
$formError = '';
$formValues = [];
$formRoomId = '';
$roomService = new RoomService();

if (hr_is_post()) {
    hr_csrf_check();
    hr_require('room.manage');
    $action = hr_in('action');
    $back = ['tab' => hr_in('tab') ?: 'board'];
    if ($action === 'room_save') {
        $formRoomId = hr_in('room_id');
        foreach (['room_no', 'floor', 'type_id', 'is_active'] as $field) {
            $formValues[$field] = isset($_POST[$field]) && is_string($_POST[$field]) ? $_POST[$field] : '';
        }
    }
    try {
        if (str_starts_with($action, 'photo_')) {
            $photoType = $roomService->findType(hr_in('type_id'));
            if (!$photoType) {
                throw new RuntimeException('Room type not found.');
            }
            $back = ['tab' => 'types', 'type' => $photoType['type_id']];
            site_photo_action('room_type', $photoType['type_id']);
        }
        if ($action === 'type_save') {
            $name = $roomService->saveType(hr_in('type_id'), ['code' => hr_in('code'), 'name' => hr_in('name'), 'description' => hr_in('description'), 'max_guests' => hr_in('max_guests', '2'),
                'base_rate' => hr_in('base_rate'), 'extra_person_rate' => hr_num('extra_person_rate'), 'amenities' => hr_in('amenities'), 'sort_order' => hr_in('sort_order', '0'), 'is_active' => hr_in('is_active')]);
            hr_flash('success', "Room type $name saved.");
            $back = ['tab' => 'types'];
        }
        if ($action === 'room_save') {
            $no = $roomService->saveRoom(hr_in('room_id'), ['room_no' => hr_in('room_no'), 'type_id' => hr_in('type_id'), 'floor' => hr_in('floor', '1'), 'is_active' => hr_in('is_active')]);
            hr_flash('success', "Room $no saved.");
            $back = ['tab' => 'types'];
        }
        if ($action === 'rate_save') {
            $name = mb_substr(hr_in('name'), 0, 80);
            $roomService->addRate(hr_in('type_id'), $name, hr_date_in('start_date'), hr_date_in('end_date'), hr_in('rate'));
            hr_flash('success', "Seasonal rate $name saved.");
            $back = ['tab' => 'rates'];
        }
        if ($action === 'rate_delete') {
            $roomService->deleteRate(hr_in('rate_id'));
            hr_flash('info', 'Seasonal rate removed. Reservations already made keep their agreed rate.');
            $back = ['tab' => 'rates'];
        }
        if ($action === 'department') {
            $roomService->setRevenueDepartment(hr_in('department_id'));
            hr_flash('success', 'Room revenue now goes to the chosen department in FIN.');
            $back = ['tab' => 'types'];
        }
    } catch (RuntimeException $error) {
        if ($action === 'room_save') {
            $formError = $error->getMessage(); // shown on the form, which keeps what was typed
        } else {
            hr_flash('danger', $error->getMessage());
        }
    }
    if ($action !== 'room_save' || $formError === '') {
        hr_redirect(hr_self($back));
    }
}

$tabs = ['board' => ['Room status', null]];
if ($canManage) {
    $tabs['types'] = ['Room types and rooms', null];
    $tabs['rates'] = ['Seasonal rates', null];
}
$tab = erp_current_tab($tabs);
$today = date('Y-m-d');
$types = $roomService->types();
// Values for the edit modal (hr_edit_attrs): Add and Edit fill the same form.
$roomValues = static fn (array $r): array => ['room_id' => $r['room_id'] ?? '', 'room_no' => $r['room_no'] ?? '', 'floor' => (string) ($r['floor'] ?? '1'),
    'type_id' => $r['type_id'] ?? '', 'is_active' => (string) (int) ($r['is_active'] ?? 1), '__labels' => ['type_id' => $r['type_name'] ?? '']];

require APP_ROOT . '/resources/views/core1/hotel/rooms.php';
