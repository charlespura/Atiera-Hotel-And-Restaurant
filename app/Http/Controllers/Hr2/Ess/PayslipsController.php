<?php

/**
 * Self-Service payslips: the employee's released payslips, and one payslip (payroll staff may preview one
 * before release).
 * (/hr2/ess/payslips.php through public/router.php, which signs the user in first.)
 * The list is in app/Hr2/Ess/HomeService.php; the page is resources/views/hr2/ess/payslips.php.
 */

use Atiera\Hr2\Ess\HomeService;

require_once APP_ROOT . '/app/Support/hr4/hr4.php';
hr_require('payslip.view');

$me = hr_me();
$payslip = hr_get('id') !== '' ? hr4_payslip(hr_get('id')) : null;
if ($payslip) {
    hr_require('payslip.view', hr_target($payslip));
    // Employees only see payslips after payroll is released; payroll staff can preview earlier.
    if ($payslip['period_status'] !== 'Released' && !hr_scope_at_least('payslip.view', 'all')) {
        hr_forbidden('This payslip is not released yet.');
    }
}
$list = (new HomeService())->releasedPayslips($me['employee_id'] ?? '');

require APP_ROOT . '/resources/views/hr2/ess/payslips.php';
