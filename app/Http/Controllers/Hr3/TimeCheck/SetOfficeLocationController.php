<?php

/**
 * HR3 Office location and kiosks (/hr3/time-check/set-office-location.php through public/router.php, which signs the user in first;
 * administrators): where clock-in may happen. The rules are in app/Hr3/TimeCheck/OfficeLocationService.php and
 * app/Hr3/TimeCheck/kiosk.php; the page is resources/views/hr3/time-check/set-office-location.php.
 *   - Office locations: a point and an allowed radius in meters. Clock-in checked by location (geo-location.php)
 *     is accepted inside one of them (office_locations).
 *   - Kiosk devices: once one browser is registered, clock-in works only on registered kiosks (app/Hr3/TimeCheck/kiosk.php).
 *   - Office network: clock-in only from these IP addresses or CIDR ranges (empty = any network).
 */

use Atiera\Exceptions\ValidationException;
use Atiera\Hr3\TimeCheck\OfficeLocationService;

require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Hr3/TimeCheck/kiosk.php';

$offices = new OfficeLocationService();

if (hr_is_post()) {
    hr_csrf_check();
    try {
        hr_step_up_require('change office locations, kiosks or clock-in network settings');
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
        hr_redirect(hr_self());
    }
    $action = hr_in('action');
    $id = (int) hr_in('id');
    if ($action === 'save') {
        $input = [];
        foreach (['office_name', 'latitude', 'longitude', 'allowed_radius'] as $key) {
            $input[$key] = hr_in($key);
        }
        try {
            hr_flash('success', $offices->save($id, $input));
        } catch (ValidationException $e) {
            hr_flash('danger', $e->getMessage());
            hr_redirect(hr_self(['edit' => $id ?: 'new']));
        }
    }
    if ($action === 'delete') {
        if ($offices->delete($id)) {
            hr_flash('success', 'Office location deleted.');
        } else {
            hr_flash('danger', 'Office location not found.');
        }
    }
    if ($action === 'register_kiosk') {
        $officeId = (int) hr_in('kiosk_office_id');
        kiosk_register(hr_in('kiosk_name') ?: 'Kiosk', $officeId > 0 ? $officeId : null);
        hr_flash('success', 'This browser is now a registered kiosk. From now on, clock-in works only on registered kiosks.');
    }
    if ($action === 'revoke_kiosk') {
        kiosk_revoke(hr_in('device_id')) ? hr_flash('success', 'Kiosk removed: it can no longer clock anyone in.') : hr_flash('danger', 'Kiosk not found.');
    }
    if ($action === 'save_office_ips') {
        $offices->saveNetwork(hr_in('office_ips'));
        hr_flash('success', 'Office network saved.');
    }
    hr_redirect(hr_self());
}

$locations = $offices->all();
$kioskDevices = $offices->kiosks();
$thisKiosk = kiosk_current();
$edit = hr_get('edit');
$editing = $edit !== '' ? ($edit === 'new' ? [] : $offices->find((int) $edit)) : null;
$mapPoint = $editing ?: ($locations[0] ?? OfficeLocationService::DEFAULT_POINT);

require APP_ROOT . '/resources/views/hr3/time-check/set-office-location.php';
