<?php

/**
 * HR4 My benefits (/hr4/benefits/my-benefits.php through public/router.php, which signs the user in first): the employee asks to join a
 * benefit plan or cancels one. The rules are in app/Hr4/Benefits/EnrollmentService.php; the page is
 * resources/views/hr4/benefits/my-benefits.php.
 */

use Atiera\Hr4\Benefits\EnrollmentService;

require_once APP_ROOT . '/app/Support/system/hr.php';
hr_require('benefits.enroll');

$me = hr_me();
$enrollments = new EnrollmentService();

if (hr_is_post()) {
    hr_csrf_check();
    $planId = hr_in('plan_id');
    if (hr_in('action') === 'request') {
        $affected = $enrollments->request($me, $planId, (int) hr_in('dependents'));
        if ($affected !== null) {
            hr_flash($affected ? 'success' : 'info', 'Enrollment requested. HR will review it.');
        }
    }
    if (hr_in('action') === 'cancel') {
        $enrollments->cancelOwn($me['employee_id'], $planId);
        hr_flash('info', 'Enrollment cancelled. The deduction stops from the next payroll.');
    }
    hr_redirect(hr_self());
}

$plans = $enrollments->plansFor($me['employee_id'] ?? '');

require APP_ROOT . '/resources/views/hr4/benefits/my-benefits.php';
