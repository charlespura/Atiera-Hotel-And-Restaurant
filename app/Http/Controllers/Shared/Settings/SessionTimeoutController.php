<?php

/**
 * Settings > Session Timeout. The Super Admin sets how many minutes without activity sign someone out (5–60).
 * Roles with security.2fa.required (admin and money roles) never get more than 15 minutes. Rules: app/Support/system/session-timeout.php.
 * Every change is in the audit trail (settings.idle_timeout_changed).
 * (/shared/settings/session-timeout.php through public/router.php, which signs the user in first.)
 * The reads and the save are in app/Shared/Settings/SessionTimeoutService.php; the page is resources/views/shared/settings/session-timeout.php.
 */

use Atiera\Shared\Settings\SessionTimeoutService;

require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Support/system/session-timeout.php';

if (!hr_can('system.settings.manage')) {
    hr_forbidden('Only someone with the system.settings.manage permission (Super Admin) can change the session timeout.');
}

$timeout = new SessionTimeoutService($conn);
$ready = $timeout->ready();

if (hr_is_post()) {
    hr_csrf_check();
    try {
        hr_step_up_require('change the session timeout');
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
        hr_redirect(hr_self());
    }
    $minutes = (int) hr_in('minutes');
    if (!$timeout->allowed($minutes)) {
        hr_flash('danger', 'Choose between ' . APP_IDLE_MIN_MINUTES . ' and ' . APP_IDLE_MAX_MINUTES . ' minutes.');
        hr_redirect(hr_self());
    }
    try {
        $before = $timeout->save($minutes, (string) $_SESSION['user_id']);
        if ($before === $minutes) {
            hr_flash('info', 'Nothing changed.');
        } else {
            hr_flash('success', 'Session timeout set to ' . $minutes . ' minutes. It applies from each person\'s next page.');
        }
    } catch (Throwable $error) {
        error_log('Session timeout page: ' . $error->getMessage());
        hr_flash('danger', 'Could not save. Import database/migrations/20261219_session_timeout.sql first.');
    }
    hr_redirect(hr_self());
}

$current = $timeout->current();
$strictRoles = $timeout->strictRoles(); // roles with security.2fa.required, for the explanation below
$choices = [5, 10, 15, 20, 30, 45, 60];
if (!in_array($current, $choices, true)) {
    $choices[] = $current;
    sort($choices);
}

require APP_ROOT . '/resources/views/shared/settings/session-timeout.php';
