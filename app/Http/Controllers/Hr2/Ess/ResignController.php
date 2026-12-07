<?php

/**
 * Self-Service resignation: file it with the last working day and reason, or withdraw it while pending.
 * (/hr2/ess/resign.php through public/router.php, which signs the user in first.)
 * The rules are in app/Hr2/Ess/ResignationService.php; the page is resources/views/hr2/ess/resign.php.
 */

use Atiera\Hr2\Ess\ResignationService;

require_once APP_ROOT . '/app/Support/system/hr.php';
hr_require('separation.request');

$me = hr_me();
$resignations = new ResignationService();
$open = $resignations->open($me['employee_id'] ?? '');
$resignationType = $resignations->resignationType();

if (hr_is_post()) {
    hr_csrf_check();
    $lastDay = hr_date_in('last_day');
    if (hr_in('action') === 'withdraw' && ResignationService::canWithdraw($open, $me)) {
        $resignations->withdraw($open);
        hr_flash('info', 'Resignation withdrawn.');
    } elseif ($open) {
        hr_flash('warning', 'You already have a separation in progress.');
    } else {
        try {
            $resignations->file($resignationType, $lastDay, hr_in('reason'), $me);
            hr_flash('success', 'Resignation filed. HR will start your clearance.');
        } catch (RuntimeException $error) {
            hr_flash('danger', $error->getMessage());
        }
    }
    hr_redirect(hr_self());
}
$history = $resignations->history($me['employee_id'] ?? '');
$notice = date('Y-m-d', strtotime('+30 days'));

require APP_ROOT . '/resources/views/hr2/ess/resign.php';
