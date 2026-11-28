// Settings → Notification Management (public/settings/notificationManagement.php) and the group alerts trigger
// (database/migrations/20261201_notification_role_alerts.sql).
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

test('turning a group off also covers new notifications, through a trigger the page checks for', () => {
    const migration = read('database/migrations/20261201_notification_role_alerts.sql');
    assert.match(migration, /USE hr3_maindbhr3;/);
    assert.match(migration, /INSERT IGNORE INTO notification_role_status \(recipient_role, is_enabled\) VALUES \('admin', 1\), \('manager', 1\), \('employee', 1\);/);
    assert.match(migration, /DROP TRIGGER IF EXISTS notifications_role_alerts;\s*CREATE TRIGGER notifications_role_alerts BEFORE INSERT ON notifications FOR EACH ROW\s*SET NEW\.is_enabled = IF\(EXISTS \(SELECT 1 FROM notification_role_status s WHERE s\.recipient_role = NEW\.recipient_role AND s\.is_enabled = 0\), 0, NEW\.is_enabled\);/,
        'one statement, so it imports without DELIMITER in phpMyAdmin and the mysql client');
    assert.match(page, /trigger_name = 'notifications_role_alerts'/, 'the page says when the migration is still missing');
    assert.match(read('README.md'), /20261201_notification_role_alerts\.sql/, 'the README lists the migration');
});
