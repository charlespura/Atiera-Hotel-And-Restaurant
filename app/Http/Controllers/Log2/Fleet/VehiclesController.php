<?php

/**
 * LOG2 Vehicles and drivers (/log2/fleet/vehicles.php through public/router.php, which signs the user in first).
 *   vehicle.manage: the fleet register (plate, seats, odometer, LTO registration and insurance expiry, the LOG1
 *   asset it belongs to), sending a vehicle to maintenance (a LOG1 work order; finishing it makes the vehicle
 *   available again), and drivers (employees with license number, type and expiry). Expiring documents show
 *   30 days ahead; an expired registration, insurance or license blocks dispatch.
 * The rules are in app/Log2/Fleet/VehicleService.php; the page is resources/views/log2/fleet/vehicles.php.
 */

use Atiera\Log2\Fleet\VehicleService;

require_once APP_ROOT . '/app/Support/log2/log2.php';
hr_require('vehicle.manage');

$me = hr_me();
$vehicles = new VehicleService();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = ['tab' => hr_in('tab') ?: 'vehicles'];
    try {
        if ($action === 'vehicle_save') {
            [$id, $plate] = $vehicles->save(hr_in('vehicle_id'), ['plate_no' => hr_in('plate_no'), 'name' => hr_in('name'), 'type' => hr_in('type'), 'seats' => hr_in('seats', '4'),
                'fuel_type' => hr_in('fuel_type'), 'odometer' => hr_in('odometer', '0'), 'or_cr_expiry' => hr_date_in('or_cr_expiry'), 'insurance_expiry' => hr_date_in('insurance_expiry'),
                'department_id' => hr_in('department_id'), 'asset_id' => hr_in('asset_id'), 'notes' => hr_in('notes'), 'status' => hr_in('status')]);
            hr_flash('success', "$plate saved.");
            $back = ['tab' => 'vehicles', 'id' => $id];
        }
        if ($action === 'maintenance') {
            [$vehicle, $woNo] = $vehicles->sendToMaintenance(hr_in('vehicle_id'), hr_in('issue'), hr_in('type'), hr_in('priority'), $me);
            hr_flash('success', "$woNo sent to LOG1 maintenance. " . $vehicle['plate_no'] . ' is out of the dispatch list until it is done.');
            $back = ['tab' => 'vehicles', 'id' => $vehicle['vehicle_id']];
        }
        if ($action === 'driver_save') {
            hr_flash('success', $vehicles->saveDriver(hr_in('employee_id'), hr_in('license_no'), hr_in('license_type'), hr_date_in('license_expiry'), hr_in('is_active') !== '0', hr_in('notes')));
            $back = ['tab' => 'drivers'];
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($back));
}

$tabs = ['vehicles' => ['Vehicles', null], 'drivers' => ['Drivers', null]];
$tab = erp_current_tab($tabs);
$expiring = fleet_expiring(30);
$view = $tab === 'vehicles' && hr_get('id') !== '' && hr_get('id') !== 'new' ? $vehicles->find(hr_get('id')) : null;
$vehicleTypes = hr_configurable_type_values('vehicle_type', $view['type'] ?? null);
$fuelTypes = hr_configurable_type_values('vehicle_fuel', $view['fuel_type'] ?? null);

require APP_ROOT . '/resources/views/log2/fleet/vehicles.php';
