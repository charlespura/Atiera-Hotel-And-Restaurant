<?php

/**
 * Settings > Security alerts: the alerts for people with security.alerts.receive, newest High first, and
 * marking one as checked. (public/settings/security_alerts.php, which signs the user in first.)
 * The queries are in app/Settings/SecurityAlertService.php; the page is resources/views/settings/security-alerts.php.
 */

use Atiera\Settings\SecurityAlertService;

require_once APP_ROOT . '/app/Support/hr.php';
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

require APP_ROOT . '/resources/views/settings/security-alerts.php';
