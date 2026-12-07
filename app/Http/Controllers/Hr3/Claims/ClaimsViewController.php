<?php

/**
 * HR3 Budget summary (/hr3/claims/claims-view.php through public/router.php, which signs the user in first): each department's budget, how much is allocated and how much is spent, per period
 * (department_budget_summary, also served to FIN by claims-summary.php). A report: nothing changes here.
 * Opens after a password check; amounts stay hidden until the password is entered again
 * (app/Support/hr3/claims-lock.php).
 * Data: app/Hr3/Claims/ClaimService.php; page: resources/views/hr3/claims/claims-view.php.
 */

use Atiera\Hr3\Claims\ClaimService;

require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Support/fin/fin.php'; // erp_stat()
require_once APP_ROOT . '/app/Support/hr3/claims-lock.php';

$lock = hr3c_lock();
if ($lock['open'] && hr3c_amounts_post()) {
    hr_redirect(hr_self());
}
if (hr_is_post() && !$lock['open'] && !isset($_POST['verify_password'])) {
    hr_redirect(hr_self());
}

$budgetRows = $lock['open'] ? (new ClaimService())->budgets() : [];
$overSpent = count(array_filter($budgetRows, fn ($r) => (float) $r['total_budget'] > 0 && (float) $r['spent'] / (float) $r['total_budget'] > 0.9));

require APP_ROOT . '/resources/views/hr3/claims/claims-view.php';
