<?php

/**
 * Settings > Notifications: the signed-in person's notifications (the list loads from include/getNotifications.php).
 * (public/settings/viewNotification.php, which signs the user in first.) The page is resources/views/settings/view-notification.php.
 */
require_once APP_ROOT . '/app/Support/hr.php'; // page shell (hr_head, hr_shell_open)

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require APP_ROOT . '/resources/views/settings/view-notification.php';
