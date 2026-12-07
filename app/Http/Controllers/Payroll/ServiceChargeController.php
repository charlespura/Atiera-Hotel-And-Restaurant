<?php

/**
 * HR4 Payroll → Service charge (public/payroll/serviceCharge.php, which signs the user in first): what CORE2
 * collected, what each payroll shared and with whom, and who is covered. The HR head (payroll.approve) sets the
 * rate, which bills carry it, and which positions are managerial. Rules: app/Payroll/ServiceChargeService.php and
 * app/Support/service_charge.php; page: resources/views/payroll/service-charge.php.
 */

use Atiera\Payroll\ServiceChargeService;

require_once APP_ROOT . '/app/Support/hr4.php';
require_once APP_ROOT . '/app/Payroll/ServiceChargeService.php';
hr_require_any('payroll.run', 'payroll.approve');

$serviceCharge = new ServiceChargeService();
$canEdit = hr_can('payroll.approve');

if (hr_is_post()) {
    hr_csrf_check();
    if (!$canEdit) {
        hr_forbidden();
    }
    if (hr_in('action') === 'settings') {
        $serviceCharge->saveSettings(hr_num('rate_percent'), (array) ($_POST['order_types'] ?? []), !empty($_POST['banquets']));
        hr_flash('success', 'Service charge settings saved. Open restaurant bills use them the next time they change; closed bills keep theirs.');
    }
    if (hr_in('action') === 'positions') {
        $changed = $serviceCharge->saveManagerialPositions(array_keys(array_filter((array) ($_POST['managerial'] ?? []))));
        hr_flash('success', $changed . ' position(s) changed. Recompute open payrolls to apply it.');
    }
    hr_redirect(hr_self());
}

$pools = $serviceCharge->pools();
if (hr_get('period') !== '') {
    $selected = $serviceCharge->pool(hr_get('period'));
} else {
    $selected = $pools ? $serviceCharge->pool($pools[0]['period_id']) : null;
}
$shares = $selected ? $serviceCharge->shares($selected['period_id']) : [];
$positions = $serviceCharge->positions();
$ratePercent = $serviceCharge->ratePercent();
$allOrderTypes = ServiceChargeService::ORDER_TYPES;
$orderTypes = sc_order_types();
$banquets = sc_applies_to_banquets();
$collectedThisMonth = sc_collected(date('Y-m-01'), date('Y-m-d'));
$waiting = sc_waiting();

require APP_ROOT . '/resources/views/payroll/service-charge.php';
