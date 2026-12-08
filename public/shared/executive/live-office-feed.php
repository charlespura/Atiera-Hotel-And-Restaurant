<?php

/**
 * Live Office feed (JSON) for public/shared/executive/live-office.php, polled every few seconds.
 *   ?cursor=<created_at|audit_id>  new scenes after the cursor (app/Shared/Executive/live-office.php)
 *   no cursor                      who is in the office today, the latest activity and a fresh cursor
 * Both answers carry "viewing": the page each person has open now (lo_viewing(), from user_presence).
 * Same permission as the GM dashboard (executive.dashboard.view). Read only.
 *
 * Polling is not "activity": the request restores the session's last-activity time, so a person who
 * leaves the page open is still signed out after 15 minutes without real use (bootstrap/app.php).
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$loLastActivity = $_SESSION['last_activity'] ?? null;
require_once __DIR__ . '/../../../bootstrap/app.php';
if ($loLastActivity !== null) {
    $_SESSION['last_activity'] = $loLastActivity;
}
require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Shared/Executive/live-office.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (!hr_can('executive.dashboard.view')) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => 'You do not have access to the Live Office.']);
    exit;
}

try {
    $staff = lo_staff();
    $byUser = [];
    foreach ($staff as $person) {
        if ($person['user']) {
            $byUser[$person['user']] = $person;
        }
    }
    $cursor = hr_get('cursor');
    if ($cursor === '') {
        $out = [
            'ok' => true,
            'cursor' => lo_cursor_now(),
            'staff' => $staff,
            'recent' => lo_events('', $byUser, 25, true),
            'counts' => lo_today_counts(),
            'viewing' => lo_viewing($staff),
        ];
    } else {
        $nextCursor = $cursor;
        $events = lo_events($cursor, $byUser, 40, false, $nextCursor);
        $out = [
            'ok' => true,
            'cursor' => $nextCursor,
            'events' => $events,
            // Attendance changes without an audit row (e.g. the kiosk) still update who is present.
            'status' => array_column($staff, 'status', 'id'),
            'viewing' => lo_viewing($staff),
        ];
    }
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $error) {
    error_log('Live Office feed failed: ' . $error->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'The Live Office feed could not be loaded.']);
}
