<?php

require_once __DIR__ . '/../../app/Support/system/audit-request.php'; // audit trail
// Bell notifications for the signed-in user. Which rows are visible is decided in one place,
// app/Shared/Notifications/notification-scope.php (their own, minus departments they turned the bell off for, but never
// work waiting for them), and so is the page each notification opens (hr_notification_link()).
//
// GET limit=20 (1–100), before=<notification_id> (the next page, older than that one), department=HR3,
//     unread=1, summary=1 (per-department totals for the notifications page filter)
// → {"items": [...], "unread": 49, "has_more": true, "departments": {"HR3": {"label": "…", "total": 9, "unread": 2}}}
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');
require_once __DIR__ . '/../../bootstrap/paths.php';
require_once APP_ROOT . '/app/Shared/Notifications/notification-scope.php';

// Signed out from another browser, by "Wasn't me" or a password change: empties the session, so the check below refuses it.
require_once __DIR__ . '/../../app/Support/system/login-security.php';
app_auth_session_still_valid();
if (empty($_SESSION['user_id'])) {
    echo json_encode(['items' => [], 'unread' => 0, 'has_more' => false]);
    exit;
}

require_once __DIR__ . '/../../app/Support/system/db.php';
$Main = hr_db(); // the shared connection: the notification scope helpers take a mysqli

/** Run a prepared query with string/int parameters and return its rows. */
function notifications_rows(mysqli $db, string $sql, string $types, array $params): array
{
    $stmt = $db->prepare($sql);
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

try {
    // Links depend on the viewer's permissions; load them if this session has not yet.
    if (empty($_SESSION['rbac_loaded'])) {
        hr_refresh_session_access($Main);
    }
    // Everything below only reads the session: release it, so the 30-second bell check never makes the
    // person's other requests (a save, a page load in another tab) wait for it.
    session_write_close();

    [$scope, $scopeTypes, $scopeParams] = hr_notification_scope($Main);
    [$bell, $bellTypes, $bellParams] = hr_notification_bell_filter($Main);
    $where = "$scope AND $bell";
    $types = $scopeTypes . $bellTypes;
    $params = array_merge($scopeParams, $bellParams);

    // The badge counts every unread notification, not only the ones in this list.
    $unread = (int) (notifications_rows($Main, "SELECT COUNT(*) AS n FROM notifications WHERE $where AND is_read = 0", $types, $params)[0]['n'] ?? 0);

    $response = ['items' => [], 'unread' => $unread, 'has_more' => false];

    if (!empty($_GET['summary'])) {
        $departments = [];
        foreach (hr_notification_departments() as $code => $label) {
            $departments[$code] = ['label' => $label, 'total' => 0, 'unread' => 0];
        }
        $bySource = notifications_rows($Main, "SELECT source_table, COUNT(*) AS total, SUM(is_read = 0) AS unread
                                                 FROM notifications WHERE $where GROUP BY source_table", $types, $params);
        foreach ($bySource as $row) {
            $code = hr_notification_department((string) $row['source_table']);
            $departments[$code]['total'] += (int) $row['total'];
            $departments[$code]['unread'] += (int) $row['unread'];
        }
        $response['departments'] = array_filter($departments, static fn (array $department) => $department['total'] > 0);
    }

    $listWhere = $where;
    $listTypes = $types;
    $listParams = $params;
    $department = (string) ($_GET['department'] ?? '');
    if ($department !== '' && isset(hr_notification_departments()[$department])) {
        [$departmentSql, $departmentParams] = hr_notification_departments_sql([$department]);
        $listWhere .= " AND $departmentSql";
        $listTypes .= str_repeat('s', count($departmentParams));
        array_push($listParams, ...$departmentParams);
    }
    if (!empty($_GET['unread'])) {
        $listWhere .= ' AND is_read = 0';
    }
    // "Load more": everything older than the last one shown (same order as the list: newest first, then by ID).
    $before = filter_var($_GET['before'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($before) {
        $cursor = notifications_rows(
            $Main,
            "SELECT created_at FROM notifications WHERE notification_id = ? AND $scope",
            'i' . $scopeTypes,
            array_merge([$before], $scopeParams)
        )[0]['created_at'] ?? null;
        if ($cursor !== null) {
            $listWhere .= ' AND (created_at < ? OR (created_at = ? AND notification_id < ?))';
            $listTypes .= 'ssi';
            array_push($listParams, $cursor, $cursor, $before);
        }
    }

    // The bell shows the latest 20; the notifications page asks for 50 at a time.
    $limit = min(max((int) ($_GET['limit'] ?? 20), 1), 100);
    $rows = notifications_rows($Main, "SELECT * FROM notifications WHERE $listWhere
                                        ORDER BY created_at DESC, notification_id DESC LIMIT " . ($limit + 1), $listTypes, $listParams);
    $response['has_more'] = count($rows) > $limit;
    foreach (array_slice($rows, 0, $limit) as $row) {
        $item = [
            'notification_id' => (int) $row['notification_id'],
            'source_table' => $row['source_table'],
            'source_id' => $row['source_id'],
            'title' => $row['title'],
            'message' => $row['message'],
            'is_read' => (int) $row['is_read'],
            'is_enabled' => (int) $row['is_enabled'],
            'needs_action' => (int) ($row['needs_action'] ?? 0),
            'created_at' => $row['created_at'],
            // Where a click goes, decided on the server for this viewer (never a page they cannot open).
            'link' => hr_notification_link($row),
        ];
        // Department tag, icon and colour (the browser shows title and message as plain text only).
        $item += hr_notification_meta((string) $row['source_table']);
        $response['items'][] = $item;
    }
    echo json_encode($response);
} catch (Throwable $e) {
    error_log('Error in get-notifications.php: ' . $e->getMessage());
    echo json_encode(['error' => 'Notifications are unavailable right now.']);
}
