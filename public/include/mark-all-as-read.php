<?php

require_once __DIR__ . '/../../app/Support/system/audit-request.php'; // audit trail
// Marks as read every notification the signed-in user sees in the bell (their own, minus departments they hid).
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

require_once __DIR__ . '/../../app/Support/system/db.php';
$Main = hr_db(); // the shared connection: the notification scope helpers take a mysqli
try {
    [$where, $types, $params] = hr_notification_scope($Main);
    [$bell, $bellTypes, $bellParams] = hr_notification_bell_filter($Main);
    $stmt = $Main->prepare("UPDATE notifications SET is_read = 1 WHERE is_read = 0 AND $where AND $bell");
    $stmt->bind_param($types . $bellTypes, ...$params, ...$bellParams);
    $stmt->execute();
    echo json_encode(['status' => 'success', 'count' => $stmt->affected_rows]);
    $stmt->close();
} catch (Throwable $e) {
    error_log('markAllAsRead failed: ' . $e->getMessage());
    echo json_encode(['status' => 'error', 'message' => 'Update failed']);
}
