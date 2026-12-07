<?php

/**
 * LOG2 Trips (/log2/fleet/trips.php through public/router.php, which signs the user in first): request → approve with a vehicle and
 * driver → dispatch → complete.
 *   trip.request (own / department / all): ask for a vehicle (staff trips, guest airport transfers from the
 *                  front desk, supplier pickups for LOG1 purchase orders, deliveries).
 *   trip.dispatch: approve or reject; the vehicle must have the seats, be free, registered and insured; the
 *                  driver must be registered, licensed and free.
 *   trip.drive (own): the driver starts the trip and finishes it with the odometer (and fuel, if bought).
 * The rules are in app/Log2/Fleet/TripService.php; the page is resources/views/log2/fleet/trips.php.
 */

use Atiera\Log2\Fleet\TripService;

require_once APP_ROOT . '/app/Support/log2/log2.php';
require_once APP_ROOT . '/app/Support/hr3/workforce.php'; // HR3 leave and shift check for drivers
hr_require_any('trip.request', 'trip.dispatch', 'trip.drive');

$me = hr_me();
$canDispatch = hr_can('trip.dispatch');
$trips = new TripService();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = ['tab' => hr_in('tab') ?: ''];
    try {
        if ($action === 'request') {
            hr_require('trip.request');
            [$departmentId] = erp_department_for('trip.request');
            $in = ['passengers' => hr_in('passengers', '1')];
            foreach (['trip_type', 'purpose', 'reservation_id', 'po_id', 'depart_date', 'depart_time', 'return_date', 'return_time', 'pickup', 'destination'] as $field) {
                $in[$field] = hr_in($field);
            }
            [$id, $no] = $trips->request($me, $departmentId, $in, is_numeric(hr_in('charge_amount')) ? (float) hr_in('charge_amount') : null);
            hr_flash('success', "$no sent to the dispatcher.");
            $back = ['id' => $id];
        } else {
            $trip = fleet_trip(hr_in('trip_id'));
            if (!$trip) {
                throw new RuntimeException('Trip not found.');
            }
            $back = ['id' => $trip['trip_id']];
            $mine = $trip['employee_id'] === $me['employee_id'];
            $driving = $trip['driver_id'] && $trip['driver_id'] === $me['employee_id'];
            switch ($action) {
                case 'approve':
                    hr_require('trip.dispatch');
                    foreach ($trips->approve($trip, hr_in('vehicle_id'), hr_in('driver_id'), hr_in('note'), $me['user_id']) as [$type, $message]) {
                        hr_flash($type, $message);
                    }
                    break;
                case 'reject':
                    hr_require('trip.dispatch');
                    $trips->reject($trip, hr_in('note'), $me['user_id']);
                    hr_flash('info', $trip['trip_no'] . ' rejected.');
                    break;
                case 'start':
                    if (!$driving && !$canDispatch) {
                        hr_forbidden('Only the assigned driver or the dispatcher can start this trip.');
                    }
                    $trips->start($trip, is_string($_POST['odometer_start'] ?? null) ? hr_in('odometer_start') : null);
                    hr_flash('success', $trip['trip_no'] . ' started. Drive safely.');
                    break;
                case 'finish':
                    if (!$driving && !$canDispatch) {
                        hr_forbidden('Only the assigned driver or the dispatcher can finish this trip.');
                    }
                    hr_flash('success', $trips->finish($trip, (int) hr_in('odometer_end'), ['liters' => erp_number(hr_in('liters')), 'amount' => erp_number(hr_in('fuel_amount')),
                        'station' => hr_in('station'), 'receipt_no' => hr_in('receipt_no'), 'paid_from' => hr_in('paid_from')]));
                    break;
                case 'cancel':
                    if (!$mine && !$canDispatch) {
                        hr_forbidden();
                    }
                    $trips->cancel($trip, hr_in('note'));
                    hr_flash('info', $trip['trip_no'] . ' cancelled.');
                    break;
            }
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
        if (hr_in('action') === 'request') {
            $back = ['new' => 1] + (hr_in('reservation_id') !== '' ? ['reservation' => hr_in('reservation_id')] : []);
        }
    }
    hr_redirect(hr_self($back));
}

$tabs = $trips->tabs($me, $canDispatch);
$tab = erp_current_tab($tabs);
$view = hr_get('id') !== '' ? fleet_trip(hr_get('id')) : null;
if ($view && !$canDispatch && $view['employee_id'] !== $me['employee_id'] && $view['driver_id'] !== $me['employee_id'] && !hr_can('trip.request', hr_target($view))) {
    hr_forbidden();
}
$prefill = hr_get('reservation') !== '' ? hotel_reservation(hr_get('reservation')) : null;
$showForm = hr_can('trip.request') && (hr_get('new') !== '' || $prefill);

require APP_ROOT . '/resources/views/log2/fleet/trips.php';
