<?php

/**
 * Settings > Security alerts: the alerts for people with security.alerts.receive, newest High first, and
 * marking one as checked. (/shared/settings/security-alerts.php through public/router.php, which signs the user in first.)
 * The queries are in app/Shared/Settings/SecurityAlertService.php; the page is resources/views/shared/settings/security-alerts.php.
 */

use Atiera\Shared\Settings\SecurityAlertService;

require_once APP_ROOT . '/app/Support/system/hr.php';
hr_require('security.alerts.receive');

$alertService = new SecurityAlertService();

if (hr_is_post()) {
    hr_csrf_check();
    if (hr_in('action') === 'check') {
        $alertService->check(hr_in('alert_id'), $_SESSION['user_id']);
        hr_flash('success', 'Alert marked as checked.');
    }
    hr_redirect(hr_self());
}

$onlyOpen = hr_get('open') !== '0';
$alerts = $alertService->list($onlyOpen);
$highOpen = $alertService->highOpenCount();

require APP_ROOT . '/resources/views/shared/settings/security-alerts.php';
