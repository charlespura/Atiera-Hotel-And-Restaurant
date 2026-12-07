<?php

/**
 * HR4 Payroll → Remittances (public/payroll/remittances.php, which signs the user in first; also FIN → Government
 * remittances with ?module=fin): the monthly SSS, PhilHealth, Pag-IBIG and BIR 1601-C reports and the yearly BIR
 * alphalist, in each agency's column layout. Every table has PDF / Excel buttons through the protected exports
 * (report "remittances", identity confirmed). Built from released payslips only. The HR head keeps the employer's
 * registration numbers here. Reports: app/Payroll/RemittanceService.php; page: resources/views/payroll/remittances.php.
 */

use Atiera\Payroll\RemittanceService;

require_once APP_ROOT . '/app/Support/remittances.php';
require_once APP_ROOT . '/app/Payroll/RemittanceService.php';
hr_require_any('payroll.run', 'payroll.approve', 'fin.reports.view');

$remittances = new RemittanceService();
$canEdit = hr_can('payroll.approve');
$isFinContext = hr_get('module') === 'fin';

if (hr_is_post()) {
    hr_csrf_check();
    if (!$canEdit || hr_in('action') !== 'employer') {
        hr_forbidden();
    }
    $values = [];
    foreach (array_keys(RemittanceService::EMPLOYER_FIELDS) as $key) {
        $values[$key] = hr_in($key);
    }
    $remittances->saveEmployer($values);
    hr_flash('success', 'Employer details saved.');
    hr_redirect(hr_self(array_filter(['module' => $isFinContext ? 'fin' : null, 'tab' => hr_get('tab'), 'month' => hr_get('month'), 'year' => hr_get('year')])));
}

$tabs = RemittanceService::TABS;
$tab = erp_current_tab($tabs);
$month = preg_match('/^\d{4}-\d{2}$/', hr_get('month')) ? hr_get('month') : date('Y-m', strtotime('first day of last month'));
[$from, $to] = rem_month_bounds($month);
$year = (int) (preg_match('/^\d{4}$/', hr_get('year')) ? hr_get('year') : date('Y'));
$isYear = $tab === 'alphalist';
$unreleased = $isYear ? $remittances->unreleased("$year-01-01", "$year-12-31") : $remittances->unreleased($from, $to);
$employer = $remittances->employer();
$employerFields = RemittanceService::EMPLOYER_FIELDS;
$period = $isYear ? (string) $year : date('F Y', strtotime($from));
['rows' => $rows, 'bir' => $bir] = $remittances->report($tab, $from, $to, $year);
$due = RemittanceService::DUE[$tab];
$showFullIds = rem_full_ids();

require APP_ROOT . '/resources/views/payroll/remittances.php';
