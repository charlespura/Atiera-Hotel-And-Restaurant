<?php

/**
 * ADM Facilities reservation: rooms, halls and equipment. Vehicles moved to LOG2 Fleet on 2026-11-28 (trip
 * requests with a driver); halls are shared with CORE2 banquets, whose bookings appear here as approved.
 *   facility.reserve: book a facility (pending until approved). A booking that overlaps an
 *                     approved one is refused; attendees cannot exceed the capacity.
 *   facility.manage:  approve or reject bookings (re-checked for clashes), manage the facility list.
 *                     Their own bookings are approved at once when there is no clash.
 * (/adm/administrative/facilities.php through public/router.php, which signs the user in first.)
 * The rules are in app/Adm/Administrative/FacilityService.php; the page is resources/views/adm/administrative/facilities.php.
 */

use Atiera\Adm\Administrative\FacilityService;
use Atiera\Exceptions\ValidationException;

require_once APP_ROOT . '/app/Support/system/hr.php';
hr_require_any('facility.reserve', 'facility.manage');

$me = hr_me();
$canManage = hr_can('facility.manage');

$formError = '';
$formValues = [];
$formFacilityId = '';
$facilityService = new FacilityService();

/** "Mon, Dec 21 · 9:00 AM – 10:00 AM" for a booking (used by the page). */
function facility_span(array $r): string
{
    return FacilityService::span($r);
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    if ($action === 'facility_save') {
        $formFacilityId = hr_in('facility_id');
        foreach (['name', 'type', 'location', 'capacity', 'description', 'is_active'] as $field) {
            $formValues[$field] = isset($_POST[$field]) && is_string($_POST[$field]) ? $_POST[$field] : '';
        }
    }

    try {
        if ($action === 'reserve') {
            hr_require('facility.reserve');
            // Facility managers' own bookings need no second approval.
            hr_flash('success', $facilityService->reserve($me, $canManage, hr_in('facility_id'), hr_date_in('date'), hr_in('start_time'), hr_in('end_time'), hr_in('attendees'), hr_in('purpose')));
        }

        if ($action === 'cancel') {
            $facilityService->cancel(hr_in('reservation_id'), $me['employee_id'], $canManage);
            hr_flash('info', 'Booking cancelled.');
        }

        if (in_array($action, ['approve', 'reject'], true)) {
            hr_require('facility.manage');
            $status = $facilityService->review(hr_in('reservation_id'), $action === 'approve', hr_in('review_note'), $me['user_id']);
            hr_flash('success', 'Booking ' . strtolower($status) . '.');
        }
    } catch (ValidationException $error) {
        hr_flash($error->getCode() === 1 ? 'warning' : 'danger', $error->getMessage());
    }

    if ($action === 'facility_save') {
        hr_require('facility.manage');
        try {
            $facilityService->save(hr_in('facility_id'), ['name' => hr_in('name'), 'type' => hr_in('type'), 'location' => hr_in('location'), 'capacity' => hr_in('capacity'),
                'description' => hr_in('description'), 'is_active' => hr_in('is_active')]);
            hr_flash('success', 'Facility saved.');
        } catch (ValidationException $error) {
            $formError = $error->getMessage(); // shown on the form, which keeps what was typed
        }
    }
    if ($action !== 'facility_save' || $formError === '') {
        hr_redirect(hr_self());
    }
}

$facilities = $facilityService->all();
$active = array_filter($facilities, static fn ($f) => (int) $f['is_active'] === 1);
$from = hr_date_in('from') ?: date('Y-m-d');
$byDay = $facilityService->week($from);
$mine = $facilityService->mine($me['employee_id'] ?? '');
$queue = $canManage ? $facilityService->queue() : [];
$editing = $canManage && $formFacilityId !== '' ? $facilityService->find($formFacilityId) : ($canManage && !hr_is_post() && hr_get('edit') !== '' ? $facilityService->find(hr_get('edit')) : null);
$facilityForm = $formValues ?: ($editing ?? []);
$activeFacilityTypes = hr_configurable_type_values('facility_type');
// Values for the edit modal (hr_edit_attrs): Add and Edit fill the same form.
$facilityValues = static fn (array $f): array => ['facility_id' => $f['facility_id'] ?? '', 'name' => $f['name'] ?? '',
    'type' => $f['type'] ?? (in_array('Room', $activeFacilityTypes, true) ? 'Room' : ($activeFacilityTypes[0] ?? '')), 'location' => $f['location'] ?? '',
    'capacity' => (string) ($f['capacity'] ?? ''), 'description' => $f['description'] ?? '', 'is_active' => (string) (int) ($f['is_active'] ?? 1)];

require APP_ROOT . '/resources/views/adm/administrative/facilities.php';
