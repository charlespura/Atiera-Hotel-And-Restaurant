<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
// Bell notifications for the signed-in user. Which rows are visible is decided in one place,
// app/Support/notification_scope.php (own + department for managers + shared admin rows for admins),
// and so is the page each notification opens (hr_notification_link()).
if (session_status() === PHP_SESSION_NONE) session_start();
header('Content-Type: application/json');
require_once __DIR__ . '/../../bootstrap/paths.php';
require_once HR3_ROOT . '/app/Support/notification_scope.php';

if (empty($_SESSION['user_id'])) {
    echo json_encode([]);
    exit;
}

include __DIR__ . '/../../config/database/main.php';
$Main = $conn;

try {
    // Older sessions may not have the department yet (it is loaded with the RBAC access).
    if (empty($_SESSION['department_id'])) {
        $employeeDb = hr_rbac_employee_db_name();
        $dept = $Main->prepare("SELECT department_id FROM `$employeeDb`.employees WHERE user_id = ? LIMIT 1");
        $dept->bind_param('s', $_SESSION['user_id']);
        $dept->execute();
        $_SESSION['department_id'] = $dept->get_result()->fetch_column() ?: null;
        $dept->close();
    }
    // Links depend on the viewer's permissions; load them if this session has not yet.
    if (empty($_SESSION['rbac_loaded'])) {
        hr_refresh_session_access($Main);
    }
    [$where, $types, $params] = hr_notification_scope($Main);
    // The bell shows the latest 20; the notifications page asks for up to 100.
    $limit = min(max((int) ($_GET['limit'] ?? 20), 1), 100);
    $stmt = $Main->prepare("SELECT notification_id, recipient_role, recipient_id, department_id, source_table, source_id,
                                   title, message, is_read, is_enabled, created_at
                              FROM notifications WHERE $where ORDER BY created_at DESC LIMIT $limit");
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    foreach ($rows as &$row) {
        // Where a click goes, decided on the server for this viewer (never a page they cannot open).
        $row['link'] = hr_notification_link($row);
        // Department tag, icon and colour (the browser shows title and message as plain text only).
        $row += hr_notification_meta((string) $row['source_table']);
    }
    unset($row);
    echo json_encode($rows);
    $stmt->close();
} catch (Throwable $e) {
    error_log('Error in getNotifications.php: ' . $e->getMessage());
    echo json_encode(['error' => 'Notifications are unavailable right now.']);
}
