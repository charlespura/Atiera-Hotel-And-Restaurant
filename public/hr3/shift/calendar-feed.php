<?php

/**
 * Private calendar link of one employee (no sign-in): Google Calendar and phones subscribe to
 * /hr3/shift/calendar-feed.php?t=<token>. The token is the employee's random secret (app/Support/hr3/calendar.php);
 * the feed shows published weeks only, from last month to two months ahead. Reset on My schedule.
 */
require_once __DIR__ . '/../../../app/Support/system/audit-request.php'; // audit trail
require_once __DIR__ . '/../../../app/Support/system/hr.php';
require_once APP_ROOT . '/app/Support/hr3/calendar.php';

header('X-Robots-Tag: noindex');
$employeeId = hr3_calendar_feed_employee((string) ($_GET['t'] ?? ''));
if ($employeeId === null) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo "This calendar link is not valid. Open My schedule in ATIERA for the current link.\n";
    exit;
}

$from = date('Y-m-01', strtotime('first day of last month'));
$to = date('Y-m-t', strtotime('last day of +2 months'));
$ics = hr3_calendar_ics($employeeId, $from, $to);

header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: inline; filename="atiera-schedule.ics"');
header('Cache-Control: private, max-age=900');
header('Content-Length: ' . strlen($ics));
echo $ics;
