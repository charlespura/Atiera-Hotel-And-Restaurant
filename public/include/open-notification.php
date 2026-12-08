<?php

/**
 * Opens one notification from the link in a notification email (public/shared/settings/email-notification.php).
 * The page is chosen now, for the signed-in viewer, exactly as a click on the bell does
 * (hr_notification_scope() and hr_notification_link() in app/Shared/Notifications/notification-scope.php), so an
 * email never links to a page the person cannot open. Signed-out visitors are sent to sign in first.
 * Anything else (unknown, not theirs, no page for their role) opens the list of all notifications.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Shared/Notifications/notification-scope.php';

$target = '/shared/settings/view-notification.php';
$notificationId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

if ($notificationId) {
    require_once APP_ROOT . '/app/Support/system/db.php';
    $Main = hr_db(); // the shared connection: the notification scope helpers take a mysqli
    try {
        if (empty($_SESSION['rbac_loaded'])) {
            hr_refresh_session_access($Main); // links depend on the viewer's permissions
        }
        [$where, $types, $params] = hr_notification_scope($Main);
        $stmt = $Main->prepare("SELECT * FROM notifications WHERE notification_id = ? AND $where LIMIT 1");
        $stmt->bind_param('i' . $types, $notificationId, ...$params);
        $stmt->execute();
        $notification = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($notification) {
            $read = $Main->prepare("UPDATE notifications SET is_read = 1 WHERE notification_id = ? AND $where");
            $read->bind_param('i' . $types, $notificationId, ...$params);
            $read->execute();
            $read->close();
            $target = hr_notification_link($notification) ?? $target;
        }
    } catch (Throwable $error) {
        error_log('openNotification failed: ' . $error->getMessage());
    }
}

header('Location: ' . app_url($target), true, 302);
exit;
