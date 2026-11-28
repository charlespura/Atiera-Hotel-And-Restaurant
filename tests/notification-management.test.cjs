// Settings → Notification Management (public/settings/notificationManagement.php) and the group alert switches
// (database/migrations/20261201_notification_role_alerts.sql, applied by app/Support/notification_writer.php).
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const page = read('public/settings/notificationManagement.php');

test('alert switches need an administrator and the form token, and one switch changes one notification', () => {
    assert.match(page, /hr_forbidden\('Only administrators can manage notification alerts\.'\);/, 'a proper "no permission" page, not a bare "Access denied"');
    assert.match(page, /if \(hr_is_post\(\)\) \{\s*hr_csrf_check\(\);/, 'every change checks the form token first');
    assert.equal((page.match(/<\?= hr_csrf_field\(\) \?>/g) || []).length, 2, 'both forms carry the token');
    assert.match(page, /UPDATE notifications SET is_enabled = \? WHERE notification_id = \?/);
    assert.doesNotMatch(page, /WHERE source_table = \? AND source_id = \?/, 'turning off one row used to turn off every row with the same source');
    assert.match(page, /ON DUPLICATE KEY UPDATE is_enabled = VALUES\(is_enabled\)/, 'the group switch is saved even if its row was missing');
});

test('rows are labelled for people: no table names or raw IDs, and every notification type has a name', () => {
    assert.doesNotMatch(page, /<th[^>]*>(Source Table|Source ID|ID)<\/th>/);
    const labels = page.slice(page.indexOf('const NOTIFICATION_TYPES = ['), page.indexOf('];', page.indexOf('const NOTIFICATION_TYPES = [')));
    const scope = read('app/Support/notification_scope.php');
    const targets = scope.slice(scope.indexOf('function hr_notification_targets'), scope.indexOf('function hr_notification_page_allowed'));
    const sources = [...targets.matchAll(/^\s*'([a-z_]+)' =>/gm)].map(match => match[1]);
    assert.ok(sources.length > 20, 'found the notification sources');
    for (const source of sources) {
        assert.match(labels, new RegExp(`'${source}' => '`), `${source} has a readable name`);
    }
    assert.match(page, /'admin' => 'Admins',\s*'manager' => 'Managers'/, '"Sent to" names the group or the person');
});

test('filters run in SQL and names are looked up once per table, not once per row', () => {
    assert.match(page, /\$where\[\] = 'source_table = \?'/);
    assert.match(page, /\$where\[\] = 'recipient_role = \?'/);
    assert.match(page, /LIMIT ' \. \(NOTIFICATION_PAGE_LIMIT \+ 1\)/, 'a very long history is capped and the page says so');
    assert.match(page, /function notification_lookup\(mysqli \$db, string \$sql, array \$ids\): array/);
    const loop = page.slice(page.indexOf('<?php foreach ($notifications as $n):'), page.indexOf('<?php endforeach; ?>', page.indexOf('<?php foreach ($notifications as $n):')));
    assert.doesNotMatch(loop, /->prepare\(|->query\(|hr_one\(|hr_all\(/, 'no database query inside the table loop');
});

test('turning a group off also covers new notifications: every notification is saved by one writer that checks the switch', () => {
    const migration = read('database/migrations/20261201_notification_role_alerts.sql');
    assert.match(migration, /USE hr3_maindbhr3;/);
    assert.match(migration, /INSERT IGNORE INTO notification_role_status \(recipient_role, is_enabled\) VALUES \('admin', 1\), \('manager', 1\), \('employee', 1\);/);
    assert.doesNotMatch(migration, /CREATE TRIGGER/, 'the writer applies the switch, so no trigger is needed');
    assert.match(read('database/migrations/20261203_leave_notifications_in_php.sql'), /DROP TRIGGER IF EXISTS notifications_role_alerts;/,
        'databases that imported the earlier version of 20261201 lose the trigger through a new migration');

    const writer = read('app/Support/notification_writer.php');
    assert.match(writer, /\$isEnabled = \$alerts && app_notification_group_alerts_enabled\(/, 'alerts off when the group is off');
    assert.match(writer, /\$row \? \(bool\) \$row\['is_enabled'\] : true/, 'a group without a saved switch keeps alerts on');
    assert.match(read('app/Support/hr.php'), /app_notification_write\(hr_db\(\), hr_main\(\),/, 'hr_notify() uses the writer');
    assert.match(read('app/Support/hr3_notifications.php'), /return app_notification_write\(/, 'hr3_notify() uses the writer');

    const insertsElsewhere = [];
    const walk = dir => {
        for (const entry of fs.readdirSync(path.join(root, dir), { withFileTypes: true })) {
            const file = path.join(dir, entry.name);
            if (entry.isDirectory()) {
                if (!['vendor', 'node_modules', 'uploads'].includes(entry.name)) walk(file);
            } else if (file.endsWith('.php') && file !== path.join('app', 'Support', 'notification_writer.php')
                && /INSERT\s+INTO[\s\S]{0,60}?\bnotifications\s*\(/i.test(read(file))) {
                insertsElsewhere.push(file);
            }
        }
    };
    walk('app');
    walk('public');
    assert.deepEqual(insertsElsewhere, [], 'no code saves a notification without the writer (it would ignore the group switch)');

    assert.doesNotMatch(page, /notifications_role_alerts/, 'the page no longer asks for the trigger');
    assert.match(read('README.md'), /20261201_notification_role_alerts\.sql/, 'the README lists the migration');
});
