<?php

/**
 * Settings > Notifications: the signed-in person's notifications (the list loads from include/get-notifications.php).
 * (/shared/settings/view-notification.php through public/router.php, which signs the user in first.) The page is resources/views/shared/settings/view-notification.php.
 */
require_once APP_ROOT . '/app/Support/system/hr.php'; // page shell (hr_head, hr_shell_open)

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require APP_ROOT . '/resources/views/shared/settings/view-notification.php';
