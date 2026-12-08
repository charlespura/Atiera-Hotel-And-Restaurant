// Notification upgrade of 2026-11-28 (docs/hr3-notifications.md): real unread count, protected Discord job,
// indexes, cleanup, personal copies of shared notifications, per-department switches and preferences.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const xampp = '/Applications/XAMPP/bin/php';
const php = process.env.PHP_BINARY || (fs.existsSync(xampp) ? xampp : 'php');
// A page under public/ is read with its controller, services and views (tests/support/page-source.cjs).
const { readSource: read } = require('./support/page-source.cjs');

test('the bell endpoint counts every unread notification and frees the session before its queries', () => {
    const endpoint = read('public/include/get-notifications.php');
    assert.match(endpoint, /SELECT COUNT\(\*\) AS n FROM notifications WHERE \$where AND is_read = 0/, 'the badge is not limited to the 20 listed');
    assert.match(endpoint, /\$response = \['items' => \[\], 'unread' => \$unread, 'has_more' => false\];/);
    const release = endpoint.indexOf('session_write_close();');
    assert.ok(release > 0 && release < endpoint.indexOf('hr_notification_scope($Main)'), 'the session is released before the notification queries');
    assert.match(endpoint, /\(created_at < \? OR \(created_at = \? AND notification_id < \?\)\)/, '"Load more" continues after the last one shown');
    assert.match(endpoint, /ORDER BY created_at DESC, notification_id DESC LIMIT " \. \(\$limit \+ 1\)/, 'one extra row tells whether there is more');
    assert.match(endpoint, /\[\$bell, \$bellTypes, \$bellParams\] = hr_notification_bell_filter\(\$Main\);/);
});

test('the notifications page loads 50 at a time with day headings and filters on the server', () => {
    const page = read('public/shared/settings/view-notification.php');
    assert.match(page, /id="notifLoadMore"/);
    assert.match(page, /params\.set\('before', String\(items\[items\.length - 1\]\.notification_id\)\)/);
    assert.match(page, /if \(department !== 'all'\) params\.set\('department', department\);/);
    assert.match(page, /if \(unreadOnly\) params\.set\('unread', '1'\);/);
    assert.match(page, /if \(days === 0\) return 'Today';\s*if \(days === 1\) return 'Yesterday';/);
    assert.doesNotMatch(page, /latest 100/);
});

test('the Discord job runs from the server cron or for an HR administrator, never for anyone with the address', () => {
    const job = read('public/shared/settings/process-discord-notifications-cron.php');
    const guard = job.indexOf("if (PHP_SAPI !== 'cli') {");
    assert.ok(guard > 0 && guard < job.indexOf('$Main->query('), 'the check comes before any work');
    assert.match(job, /hr_forbidden\('Only HR administrators can run the Discord job\.'\);/);
    assert.match(job, /\$discordJobAllowed = hr_can\('user\.manage'\);/, 'same rule as the email job');
    assert.match(read('public/shared/settings/email-notification.php'), /\$emailPageAllowed = hr_can\('user\.manage'\);/);
    const cron = read('tools/cron/discord-notifications.php');
    assert.match(cron, /if \(PHP_SAPI !== 'cli'\) \{\s*http_response_code\(404\);/);
    assert.match(cron, /require dirname\(__DIR__, 2\) \. '\/public\/shared\/settings\/process-discord-notifications-cron\.php';/);
    assert.match(job, /app_notification_channel_on\(\$Main, \(string\) \$notification\['recipient_id'\], \(string\) \$notification\['source_table'\], 'discord'\)/,
        'Discord follows the per-department switch');
    assert.match(job, /VALUES \(\?, NOW\(\), 'skipped'\)/, 'a skipped one is recorded, so it is not looked at again');
});

test('the migration adds indexes, the work flag and the department tables, and turns shared rows into personal copies', () => {
    const migration = read('database/migrations/20261206_notification_upgrade.sql');
    assert.doesNotMatch(migration, /^USE /m, 'migrations import into whichever database is selected (atiera_db)');
    for (const index of ['idx_notifications_recipient (recipient_id, created_at)', 'idx_notifications_unread (recipient_id, is_read)',
        'idx_notifications_source (source_table, source_id)', 'idx_notifications_created (created_at)']) {
        assert.ok(migration.includes(`ADD INDEX IF NOT EXISTS ${index}`), index);
    }
    assert.match(migration, /ADD COLUMN IF NOT EXISTS needs_action tinyint\(1\) NOT NULL DEFAULT 0/);
    assert.match(migration, /CREATE TABLE IF NOT EXISTS notification_department_status/);
    assert.match(migration, /CREATE TABLE IF NOT EXISTS notification_department_preferences/);
    assert.match(migration, /r\.name IN \('Super Admin', 'Admin', 'HR3 Admin'\)/, 'admin copies go to everyone who saw admin notifications');
    assert.match(migration, /JOIN employees e ON e\.user_id = ur\.user_id\) m ON m\.department_id = n\.department_id/, 'manager copies go to that department\'s managers');
    assert.match(migration, /n\.is_read, 0, 1, n\.created_at/, 'copies keep read state and date, are bell only and open the work page');
    assert.match(migration, /START TRANSACTION;[\s\S]*DELETE FROM notifications WHERE recipient_role IN \('admin', 'manager'\);\s*COMMIT;/);
    // Department codes in the migration match the code.
    const result = spawnSync(php, ['-r', `require getenv('HR_TEST_ROOT') . '/app/Shared/Notifications/notification-meta.php'; echo json_encode(array_keys(hr_notification_departments()));`],
        { encoding: 'utf8', env: { ...process.env, HR_TEST_ROOT: root } });
    if (!(result.error && result.error.code === 'ENOENT')) {
        assert.equal(result.status, 0, result.stderr);
        for (const code of JSON.parse(result.stdout)) assert.ok(migration.includes(`'${code}'`), `migration seeds ${code}`);
    }
});

test('the writer saves only personal notifications, with the department switch and the work flag', () => {
    const writer = read('app/Shared/Notifications/notification-writer.php');
    assert.match(writer, /if \(\$recipientRole !== 'employee' \|\| \$recipientId === null \|\| \$recipientId === ''\)/);
    assert.match(writer, /\(recipient_role, recipient_id, department_id, source_table, source_id, title, message, is_enabled, needs_action\)/);
    assert.match(writer, /if \(\$error->getCode\(\) !== 1054\)/, 'before the migration it still saves, without the flag');
    assert.match(read('app/Support/system/hr.php'), /\$needsAction = \(bool\) \(\$options\['action'\] \?\? true\);/, 'people chosen by permission get work');
    assert.match(read('app/Support/hr3/notifications.php'), /\['department' => \$departmentId, 'action' => true\]/, 'HR3 approvers get work');
    assert.match(read('app/Hr1/Onboarding/onboarding-notifications.php'), /\['alerts' => false, 'action' => false\]/, '"onboarding finished" is news');
});

test('the bell hides departments the person turned off, but never work waiting for them', () => {
    const scope = read('app/Shared/Notifications/notification-scope.php');
    assert.match(scope, /return \["\(recipient_role = 'employee' AND recipient_id = \?\)", 's', \[\$userId\]\];/, 'only their own notifications');
    assert.doesNotMatch(scope, /recipient_role = 'admin'|recipient_role = 'manager'/, 'no shared rows any more');
    assert.match(scope, /\$work = hr_notification_has_action_column\(\$mainConn\) \? 'needs_action = 1 OR ' : '';/);
    assert.match(scope, /return \["\(\$work NOT \$sql\)"/);
    assert.match(read('public/include/mark-all-as-read.php'), /WHERE is_read = 0 AND \$where AND \$bell/, '"Mark all read" covers what the bell shows');
});

test('email looks back one day like Discord, sends only personal notifications and follows the department switch', () => {
    const email = read('public/shared/settings/email-notification.php');
    assert.match(email, /AND n\.created_at >= DATE_SUB\(NOW\(\), INTERVAL 1 DAY\)/);
    assert.doesNotMatch(email, /case 'admin':|case 'manager':/);
    assert.equal((email.match(/app_notification_channel_on\(\$Main, /g) || []).length, 2, 'both recipient lookups check the department switch');
    assert.match(read('app/Support/system/system-status.php'), /WHERE n\.is_enabled = 1 AND n\.created_at >= NOW\(\) - INTERVAL 1 DAY/, 'the status panel counts the same queue');
});

test('the morning job deletes read notifications after 180 days and unread after a year, never on a test run', () => {
    const cleanup = read('app/Shared/Notifications/notification-cleanup.php');
    assert.match(cleanup, /const APP_NOTIFICATION_KEEP_READ_DAYS = 180;/);
    assert.match(cleanup, /const APP_NOTIFICATION_KEEP_UNREAD_DAYS = 365;/);
    assert.match(cleanup, /DELETE FROM notifications WHERE is_read = 1 AND created_at < \?/);
    assert.match(cleanup, /DELETE FROM notifications WHERE is_read = 0 AND created_at < \?/);
    assert.match(cleanup, /\$stmt = \$db->prepare\(\$sql \. ' LIMIT 5000'\);/, 'in batches');
    for (const table of ['email_log', 'discord_notification_log', 'discord_log']) assert.ok(cleanup.includes(`'${table}' =>`), `${table} rows follow their notification`);
    const job = read('tools/cron/notification-reminders.php');
    assert.match(job, /if \(\$today !== null\) \{[\s\S]*?Cleanup skipped/, '--date never deletes real data');
    assert.match(job, /\$cleaned = app_notification_cleanup\(hr_db\(\)\);/);
});

test('preferences: everything plus a grid per department, saved with the form token', () => {
    const page = read('public/shared/settings/notification-preferences.php');
    assert.match(page, /if \(hr_is_post\(\) && isset\(\$_POST\['update_preferences'\]\)\) \{\s*hr_csrf_check\(\);/);
    assert.match(page, /<\?= hr_csrf_field\(\) \?>/);
    assert.match(page, /name="dept\[<\?= \$e\(\$code\) \?>\]\[<\?= \$e\(\$channel\) \?>\]"/);
    assert.match(page, /INSERT INTO notification_department_preferences \(user_id, department, is_in_app_enabled, is_email_enabled, is_discord_enabled\)/);
    assert.match(page, /Work waiting for you, such as requests to approve and tasks assigned to you, always shows in the bell/);
    assert.match(page, /\$discordConnected \? \$checked\(\$values, 'discord'\) : \(int\) \$saved/, 'saving without Discord connected keeps the Discord choice');
    assert.doesNotMatch(page, /ALTER TABLE/, 'the page no longer changes the database structure');
});
