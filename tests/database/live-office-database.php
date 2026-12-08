<?php

/**
 * Database checks for the Live Office "viewing" (app/Shared/Executive/presence.php, lo_viewing() in app/Shared/Executive/live-office.php).
 * Everything runs in one transaction that is rolled back, so it leaves nothing behind. CI runs it after the demo data
 * is loaded; locally use a copy of the database, never the live one:
 *
 *   HR3_OPERATIONS_DB_TEST=1 php tests/database/live-office-database.php
 */
if (PHP_SAPI !== 'cli' || getenv('HR3_OPERATIONS_DB_TEST') !== '1') {
    fwrite(STDERR, "Set HR3_OPERATIONS_DB_TEST=1 (and point .env or LOCAL_DB_NAME at a test copy of the database).\n");
    exit(1);
}
putenv('HR3_AUDIT_DISABLED=1');
require_once dirname(__DIR__, 2) . '/app/System/hr.php';
require_once dirname(__DIR__, 2) . '/app/Shared/Executive/live-office.php';
require_once dirname(__DIR__, 2) . '/app/Shared/Executive/presence.php';

$checks = 0;
$failed = 0;
$check = static function (bool $pass, string $message) use (&$checks, &$failed): void {
    $checks++;
    if (!$pass) {
        $failed++;
        fwrite(STDERR, "FAIL $message\n");
    }
};

$db = hr_db();
$staff = lo_staff();
// Someone outside HR1 and CORE2, so both pages are "another department" for them.
$person = null;
foreach ($staff as $row) {
    if ($row['user'] && !in_array($row['zone'], ['hr1', 'core2'], true)) {
        $person = $row;
        break;
    }
}
$check($person !== null, 'there is an employee with an account outside HR1 and CORE2 (demo data)');
if ($person === null) {
    fwrite(STDERR, "$failed of $checks checks failed\n");
    exit(1);
}
$user = $person['user'];
$id = $person['id'];
$view = static function () use ($staff, $id): ?array {
    lo_presence_rows(true);
    return lo_viewing($staff)[$id] ?? null;
};

$db->begin_transaction();
try {
    // A page of another department: that room, its title, just opened.
    hr_presence_save($db, $user, 'hr1/recognition/wall.php', 'recognition');
    $v = $view();
    $check(($v['zone'] ?? null) === 'hr1' && ($v['text'] ?? null) === 'Recognition wall', 'recognition wall: HR1, "Recognition wall"');
    $check(isset($v['age']) && $v['age'] >= 0 && $v['age'] < 10, 'a page just opened has a small age');
    $check(isset(lo_online_users()[$user]), 'a person with a page open counts as online');

    // The same page again keeps its opening time; another page starts a new one. One row per person throughout.
    hr_exec('UPDATE user_presence SET opened_at = UTC_TIMESTAMP() - INTERVAL 60 SECOND WHERE user_id = ?', [$user]);
    hr_presence_save($db, $user, 'hr1/recognition/wall.php', 'recognition');
    $check(($view()['age'] ?? 0) >= 60, 'reopening the same page keeps when it was opened');
    hr_presence_save($db, $user, 'core2/restaurant/tables.php', 'restaurant');
    $v = $view();
    $check(($v['zone'] ?? null) === 'core2' && ($v['age'] ?? 99) < 10, 'another page: its room, and the time starts again');
    $check((int) hr_val('SELECT COUNT(*) FROM user_presence WHERE user_id = ?', [$user]) === 1, 'one row per person, no history');

    // Everyone's own pages and the person's own department: at their desk.
    hr_presence_save($db, $user, 'hr3/timesheet/dashboard.php', 'timesheet');
    $v = $view();
    $check($v !== null && $v['zone'] === null && $v['text'] === null, 'the dashboard keeps the person at their desk');
    $own = array_search($person['zone'], lo_module_zones(), true);
    if ($own !== false) {
        hr_presence_save($db, $user, $own . '/index.php', (string) $own);
        $v = $view();
        $check($v !== null && $v['zone'] === null, 'a page of their own department keeps the person at their desk');
    }

    // Not seen for 15 minutes, or signed out: gone.
    hr_exec('UPDATE user_presence SET seen_at = UTC_TIMESTAMP() - INTERVAL 16 MINUTE WHERE user_id = ?', [$user]);
    $check($view() === null, 'a page not loaded for 15 minutes is forgotten');
    hr_presence_save($db, $user, 'hr1/recognition/wall.php', 'recognition');
    hr_presence_forget($user, $db);
    $check($view() === null, 'signing out deletes the row');

    // Audit rows without a signed-in person stay off the floor (website guests and applicants excepted).
    $events = lo_events('', array_column(array_filter($staff, static fn ($s) => $s['user']), null, 'user'), 200, true);
    $noise = array_filter($events, static fn ($e) => $e['user'] === null && !$e['online']);
    $check(!$noise, 'no "Not signed in" rows in today\'s activity');
} finally {
    $db->rollback();
}

echo "$checks checks, $failed failed\n";
exit($failed ? 1 : 0);
