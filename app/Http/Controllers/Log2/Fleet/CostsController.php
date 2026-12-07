<?php

/**
 * LOG2 Fuel and transport costs (/log2/fleet/costs.php through public/router.php, which signs the user in first).
 *   fuel.manage:   record fuel purchases (Dr 5600 Transportation and fuel for the department, Cr petty cash or
 *                  bank; counted against the department's FIN budget). Fuel bought on a trip can also be
 *                  entered by the driver when finishing it.
 *   fleet.reports: cost per vehicle (fuel + LOG1 repair parts, cost per km, km per liter), per department and
 *                  per trip type, and guest transfer revenue charged to CORE1 folios.
 * Recording fuel is in app/Log2/Fleet/VehicleService.php; the page (with its reports) is resources/views/log2/fleet/costs.php.
 */

use Atiera\Log2\Fleet\VehicleService;

require_once APP_ROOT . '/app/Support/log2/log2.php';
hr_require_any('fuel.manage', 'fleet.reports');

$from = hr_date_in('from') ?: date('Y-m-01');
$to = hr_date_in('to') ?: date('Y-m-d');

if (hr_is_post()) {
    hr_csrf_check();
    hr_require('fuel.manage');
    try {
        $vehicle = (new VehicleService())->recordFuel(hr_in('vehicle_id'), hr_date_in('fuel_date') ?: date('Y-m-d'), ['liters' => hr_in('liters'), 'amount' => hr_in('amount'),
            'odometer' => hr_in('odometer'), 'station' => hr_in('station'), 'receipt_no' => hr_in('receipt_no'), 'paid_from' => hr_in('paid_from'), 'department_id' => hr_in('department_id')]);
        hr_flash('success', 'Fuel for ' . $vehicle['plate_no'] . ' recorded and posted to FIN.');
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self(['tab' => 'fuel']));
}

$tabs = [];
if (hr_can('fuel.manage')) {
    $tabs['fuel'] = ['Fuel log', null];
}
if (hr_can('fleet.reports')) {
    $tabs['costs'] = ['Transport costs', null];
}
$tab = erp_current_tab($tabs);
$period = static fn (string $tab) => '<form method="get" class="hr-filters" style="margin-bottom:12px"><input type="hidden" name="tab" value="' . hr_e($tab) . '">'
    . '<label class="hr-muted">From <input class="hr-input" type="date" name="from" value="' . hr_e($from) . '"></label>'
    . '<label class="hr-muted">To <input class="hr-input" type="date" name="to" value="' . hr_e($to) . '"></label><button class="ui-button ui-button-secondary" type="submit">Show</button></form>';

require APP_ROOT . '/resources/views/log2/fleet/costs.php';
