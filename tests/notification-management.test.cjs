// Settings → Notification Management (public/shared/settings/notification-management.php) and the department alert switches
// (database/migrations/20261206_notification_upgrade.sql, applied by app/Shared/Notifications/notification-writer.php).
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
// A page under public/ is read with its controller, services and views (tests/support/page-source.cjs).
const { readSource: read } = require('./support/page-source.cjs');
const page = read('public/shared/settings/notification-management.php');

test('alert switches need an administrator and the form token, and one switch changes one notification', () => {
    assert.match(page, /hr_forbidden\('Only administrators can manage notification alerts\.'\);/, 'a proper "no permission" page, not a bare "Access denied"');
    assert.match(page, /if \(hr_is_post\(\)\) \{\s*hr_csrf_check\(\);/, 'every change checks the form token first');
    assert.equal((page.match(/<\?= hr_csrf_field\(\) \?>/g) || []).length, 1, 'the department switch carries the token');
    assert.match(page, /'<form method="post">' \. hr_csrf_field\(\)/, 'each row\'s switch (built for the server-side table) carries the token');
    assert.match(page, /UPDATE notifications SET is_enabled = \? WHERE notification_id = \?/);
    assert.doesNotMatch(page, /WHERE source_table = \? AND source_id = \?/, 'turning off one row used to turn off every row with the same source');
    assert.match(page, /ON DUPLICATE KEY UPDATE is_enabled = VALUES\(is_enabled\)/, 'the department switch is saved even if its row was missing');
});

test('rows are labelled for people: no table names or raw IDs, and every notification type has a name', () => {
    assert.doesNotMatch(page, /<th[^>]*>(Source Table|Source ID|ID)<\/th>/);
    const labels = page.slice(page.indexOf('public const TYPES = ['), page.indexOf('];', page.indexOf('public const TYPES = [')));
    const scope = read('app/Shared/Notifications/notification-scope.php');
    const targets = scope.slice(scope.indexOf('function hr_notification_targets'), scope.indexOf('function hr_notification_page_allowed'));
    const sources = [...targets.matchAll(/^\s*'([a-z_]+)' =>/gm)].map(match => match[1]);
    assert.ok(sources.length > 20, 'found the notification sources');
    for (const source of sources) {
        assert.match(labels, new RegExp(`'${source}' => '`), `${source} has a readable name`);
    }
    assert.doesNotMatch(page, /'admin' => 'Admins'|NOTIFICATION_GROUPS/, 'every notification is personal: no Admins / Managers groups');
    assert.match(page, /\$sentTo = static fn \(array \$n\): string => \$peopleByUser\[\$n\['recipient_id'\]\]\[0\]/, '"Sent to" names the person');
    assert.match(page, /\$departments\[hr_notification_department\(\$n\['source_table'\]\)\]/, 'each row shows its department');
});

test('filters run in SQL and names are looked up once per table, not once per row', () => {
    assert.match(page, /\$where\[\] = 'source_table = \?'/);
    assert.match(page, /\$where\[\] = \$departmentSql;/, 'the department filter runs in SQL');
    assert.match(page, /data-dt-server=/, 'a long history loads one page at a time (server-side DataTables), not all at once');
    assert.match(page, /hr_dt_query\(\s*'\*',\s*'notifications',\s*\$where \? implode\(\s*' AND ',\s*\$where\) : '',\s*\$params,/, 'the page filters apply to the server-side rows');
    assert.match(page, /function lookup\(mysqli \$db, string \$sql, array \$ids\): array/);
    const render = page.slice(page.indexOf('$render = static function (array $n)'), page.indexOf('hr_dt_send(hr_dt_query('));
    assert.ok(render.length > 100, 'found the row renderer');
    assert.doesNotMatch(render, /->prepare\(|->query\(|hr_one\(|hr_all\(|lookup\(|recipients\(/, 'no database query per row: names are looked up once per page');
});

test('turning a department off also covers new notifications: every notification is saved by one writer that checks the switch', () => {
    const migration = read('database/migrations/20261201_notification_role_alerts.sql');
    assert.doesNotMatch(migration, /^USE /m, 'migrations import into whichever database is selected (atiera_db)');
    assert.match(migration, /INSERT IGNORE INTO notification_role_status \(recipient_role, is_enabled\) VALUES \('admin', 1\), \('manager', 1\), \('employee', 1\);/);
    assert.doesNotMatch(migration, /CREATE TRIGGER/, 'the writer applies the switch, so no trigger is needed');
    assert.match(read('database/migrations/20261203_leave_notifications_in_php.sql'), /DROP TRIGGER IF EXISTS notifications_role_alerts;/,
        'databases that imported the earlier version of 20261201 lose the trigger through a new migration');

    const writer = read('app/Shared/Notifications/notification-writer.php');
    assert.match(writer, /\$isEnabled = \$alerts && app_notification_department_alerts_enabled\(/, 'alerts off when the department is off');
    const prefs = read('app/Shared/Notifications/notification-preferences.php');
    assert.match(prefs, /\$on = array_fill_keys\(array_keys\(hr_notification_departments\(\)\), true\);/, 'a department without a saved switch keeps alerts on');
    assert.match(page, /INSERT INTO notification_department_status \(department, is_enabled, updated_by\)/);
    assert.match(page, /UPDATE notifications SET is_enabled = \? WHERE \$departmentSql/, 'turning a department off also covers its existing notifications');
    assert.match(read('app/Support/system/hr.php'), /app_notification_write\(hr_db\(\), \$role,/, 'hr_notify() uses the writer');
    assert.match(read('app/Support/hr3/notifications.php'), /return app_notification_write\(/, 'hr3_notify() uses the writer');

    const insertsElsewhere = [];
    const walk = dir => {
        for (const entry of fs.readdirSync(path.join(root, dir), { withFileTypes: true })) {
            const file = path.join(dir, entry.name);
            if (entry.isDirectory()) {
                if (!['vendor', 'node_modules', 'uploads'].includes(entry.name)) walk(file);
            } else if (file.endsWith('.php') && file !== path.join('app', 'Shared', 'Notifications', 'notification-writer.php')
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
