// Live Office "viewing" (which page each person has open) and the room of every page: rules that can be checked
// without a database. The saving and reading against a database are checked by tests/database/live-office-database.php (CI).
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const test = require('node:test');

const root = path.resolve(__dirname, '../..');
const xampp = '/Applications/XAMPP/bin/php';
const php = process.env.PHP_BINARY || (fs.existsSync(xampp) ? xampp : 'php');
// A page under public/ is read with its controller, services and views (tests/support/page-source.cjs).
const { readSource: read } = require('../support/page-source.cjs');

function runPhp(t, code) {
    const result = spawnSync(php, ['-r', code], { encoding: 'utf8', env: { ...process.env, HR_TEST_ROOT: root } });
    if (result.error && result.error.code === 'ENOENT') {
        t.skip('PHP is not installed');
        return null;
    }
    assert.equal(result.status, 0, result.stderr || result.stdout);
    return JSON.parse(result.stdout);
}

test('every page with the sidebar notes the page it shows, and only the script path is kept', () => {
    const sidebar = read('resources/views/layouts/sidebar.php');
    assert.match(sidebar, /require_once [^;]*app\/Shared\/Executive\/presence\.php';\s*hr_presence_touch\(\);/);
    const presence = read('app/Shared/Executive/presence.php');
    assert.match(presence, /\$page = app_audit_page\(\);/, 'the page comes from the script path');
    assert.doesNotMatch(presence, /REQUEST_URI|QUERY_STRING|\$_GET|\$_POST/, 'the ?query part (record IDs) is never stored');
    assert.match(presence, /const HR_PRESENCE_RESAVE = 300;/, 'the same page is saved at most every 5 minutes');
    assert.match(presence, /catch \(Throwable \$error\)/, 'a failed save never stops the page');
    assert.match(presence, /UTC_TIMESTAMP\(\)/, 'times are UTC, whatever the connection time zone');
});

test('signing out deletes the row, and the table keeps one row per person', () => {
    const logout = read('app/Http/Controllers/Auth/LogoutController.php');
    const forget = logout.indexOf('hr_presence_forget($userId)');
    assert.ok(forget > 0, 'logout clears the presence row');
    assert.ok(forget < logout.indexOf('session_destroy()'), 'while the session still says who it is');
    const migration = read('database/migrations/20261215_live_office_presence.sql');
    assert.match(migration, /CREATE TABLE IF NOT EXISTS user_presence/, 'safe to import twice');
    assert.match(migration, /PRIMARY KEY \(user_id\)/, 'one row per person: no history');
    assert.doesNotMatch(migration, /^\s*USE\s/im, 'no database name in migrations');
});

test('pages go to the room of their sidebar group; everyone\'s own pages keep the person at their desk', t => {
    const out = runPhp(t, `
        require getenv('HR_TEST_ROOT') . '/app/Shared/Executive/live-office.php';
        $pages = ['hr1/recognition/wall.php', 'hr1/performance/appraisals.php', 'hr1/applicants/pipeline.php', 'hr2/learning/courses.php',
            'core2/restaurant/tables.php', 'core1/hotel/frontdesk.php', 'hr4/payroll/periods.php', 'hr4/payroll/remittances.php', 'fin/financials/ledger.php',
            'hr3/leave/leave.php', 'shared/user/create-user.php', 'hr3/timesheet/dashboard.php', 'hr3/timesheet/employee_dashboard.php', 'shared/approvals/inbox.php',
            'shared/announcements/board.php', 'hr2/ess/home.php', 'shared/executive/live-office.php', 'hr4/loans/my-loans.php', 'hr1/performance/my-appraisal.php',
            'shared/user/profile.php', 'shared/settings/notification-preferences.php', 'include/system-help.php'];
        $zones = [];
        foreach ($pages as $page) {
            $zones[$page] = lo_page_zone($page, app_audit_page_module($page));
        }
        echo json_encode([
            'zones' => $zones,
            'titles' => [lo_page_title('hr1/recognition/wall.php', 'recognition'), lo_page_title('core2/restaurant/tables.php', 'restaurant'),
                lo_page_title('hr3/leave/leave-type.php', 'leave')],
            'scene' => lo_scene(['action' => 'recognition.wall.post', 'module' => 'recognition', 'action_group' => 'create'], 'hr3')['zone'],
        ]);
    `);
    if (!out) return;
    assert.deepEqual(out.zones, {
        'hr1/recognition/wall.php': 'hr1', 'hr1/performance/appraisals.php': 'hr1', 'hr1/applicants/pipeline.php': 'hr1', 'hr2/learning/courses.php': 'hr2',
        'core2/restaurant/tables.php': 'core2', 'core1/hotel/frontdesk.php': 'core1', 'hr4/payroll/periods.php': 'hr4', 'hr4/payroll/remittances.php': 'fin',
        'fin/financials/ledger.php': 'fin', 'hr3/leave/leave.php': 'hr3', 'shared/user/create-user.php': 'adm',
        'hr3/timesheet/dashboard.php': null, 'hr3/timesheet/employee_dashboard.php': null, 'shared/approvals/inbox.php': null, 'shared/announcements/board.php': null,
        'hr2/ess/home.php': null, 'shared/executive/live-office.php': null, 'hr4/loans/my-loans.php': null, 'hr1/performance/my-appraisal.php': null,
        'shared/user/profile.php': null, 'shared/settings/notification-preferences.php': null, 'include/system-help.php': null,
    });
    // Titles from app/System/hr-pages.php; pages without one get their file name and module.
    assert.deepEqual(out.titles, ['Recognition wall', 'Restaurant tables and bookings', 'Leave type · Leave']);
    assert.equal(out.scene, 'hr1', 'a save on the recognition wall plays in HR1, as in the sidebar');
});

test('the floor waits 12 seconds, ranks viewing between demo and live, and keeps it out of the activity list', () => {
    const js = read('public/assets/js/live-office.js');
    assert.match(js, /const VIEW_SETTLE = 12;/);
    assert.match(js, /const PRIORITY = \{ idle: 0, demo: 1, view: 1\.2, exit: 1\.5, live: 2 \};/);
    assert.match(js, /if \(v && v\.age < VIEW_SETTLE\) continue;/, 'a quick click-through moves nobody');
    const viewing = js.slice(js.indexOf('function startViewing'), js.indexOf('let pollTimer'));
    assert.doesNotMatch(viewing, /\blog\(/, 'viewing is not written to the activity list');
    assert.doesNotMatch(viewing, /liveCount|liveToday/, 'viewing does not count as a live action');
    const feed = read('public/shared/executive/live-office-feed.php');
    assert.equal((feed.match(/'viewing' => lo_viewing\(\$staff\)/g) || []).length, 2, 'first load and every poll');
});

test('audit rows without a signed-in person stay off the floor, except website guests and applicants', () => {
    const source = read('app/Shared/Executive/live-office.php');
    assert.match(source, /if \(!\$row\['actor_user_id'\] && !in_array\(\$row\['module'\], \['booking', 'careers'\], true\)\) \{\s*continue;/);
});
