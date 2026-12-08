<?php

require_once __DIR__ . '/../../app/Support/system/audit-request.php'; // audit trail
// Marks one notification as read, only if it is one the signed-in user can see.
session_start();
header('Content-Type: application/json');
ini_set('display_errors', 0);
require_once __DIR__ . '/../../bootstrap/paths.php';
require_once APP_ROOT . '/app/Shared/Notifications/notification-scope.php';

// Signed out from another browser, by "Wasn't me" or a password change: empties the session, so the check below refuses it.
require_once __DIR__ . '/../../app/Support/system/login-security.php';
app_auth_session_still_valid();
if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Please sign in again.']);
    exit;
}
$notifId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
if (!$notifId) {
    echo json_encode(['status' => 'error', 'message' => 'No ID provided']);
    exit;
}

require_once __DIR__ . '/../../app/Support/system/db.php';
$Main = hr_db(); // the shared connection: the notification scope helpers take a mysqli
try {
    [$where, $types, $params] = hr_notification_scope($Main);
    $stmt = $Main->prepare("UPDATE notifications SET is_read = 1 WHERE notification_id = ? AND $where");
    $stmt->bind_param('i' . $types, $notifId, ...$params);
    $stmt->execute();
    $stmt->close();
    // Already-read notifications are still a success, but only if they are the user's own to see.
    $check = $Main->prepare("SELECT 1 FROM notifications WHERE notification_id = ? AND $where");
    $check->bind_param('i' . $types, $notifId, ...$params);
    $check->execute();
    $visible = (bool) $check->get_result()->fetch_row();
    $check->close();
    echo json_encode($visible ? ['status' => 'success'] : ['status' => 'error', 'message' => 'Notification not found']);
} catch (Throwable $e) {
    error_log('markAsRead failed: ' . $e->getMessage());
    echo json_encode(['status' => 'error', 'message' => 'Update failed']);
}
