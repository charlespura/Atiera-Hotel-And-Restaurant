<?php

/**
 * HR4 Payroll → Rates (public/payroll/contributions.php, which signs the user in first): payroll settings and tax
 * brackets. Only approvers (HR admin) change them, so the person running payroll cannot change rates. The rules
 * are in app/Payroll/PayrollRateService.php; the page is resources/views/payroll/contributions.php.
 */

use Atiera\Payroll\PayrollRateService;

require_once APP_ROOT . '/app/Support/hr4.php';
require_once APP_ROOT . '/app/Payroll/PayrollRateService.php';
hr_require_any('payroll.run', 'payroll.approve');

$rates = new PayrollRateService();
$canEdit = hr_can('payroll.approve');

if (hr_is_post()) {
    hr_csrf_check();
    if (!$canEdit) {
        hr_forbidden();
    }
    $rates->save((array) ($_POST['setting'] ?? []), (array) ($_POST['bracket'] ?? []), (array) ($_POST['annual'] ?? []));
    hr_flash('success', 'Rates saved. Recompute open payroll periods to apply them.');
    hr_redirect(hr_self());
}

$settings = $rates->settings();
$brackets = $rates->taxBrackets();
$annual = $rates->annualTaxBrackets();
$example = PayrollRateService::EXAMPLE_SALARY;
['statutory' => $gov, 'employer' => $employer, 'tax' => $exampleTax] = $rates->example($example);

require APP_ROOT . '/resources/views/payroll/contributions.php';
