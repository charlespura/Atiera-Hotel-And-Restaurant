// Notification emails (public/shared/settings/email-notification.php) link to pages that exist, use BASE_URL,
// and open the same page as the bell through public/include/open-notification.php.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { pageExists } = require('./support/page-source.cjs');
const { spawnSync } = require('node:child_process');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const xampp = '/Applications/XAMPP/bin/php';
const php = process.env.PHP_BINARY || (fs.existsSync(xampp) ? xampp : 'php');
// A page under public/ is read with its controller, services and views (tests/support/page-source.cjs).
const { readSource: read } = require('./support/page-source.cjs');

test('notification emails only link to pages that exist, built from BASE_URL', () => {
    const source = read('public/shared/settings/email-notification.php');
    assert.doesNotMatch(source, /APP_URL|leaveManagement\.php|shiftManagement\.php|employeeManagement\.php|scheduleManagement\.php|['"\/]notifications\.php/,
        'the old links pointed to pages that never existed');
    assert.doesNotMatch(source, /HTTP_HOST/, 'email links never use the request host');
    assert.match(source, /return app_app_origin\(\) \. app_url\('\/include\/open-notification\.php\?id=' \. \(int\) \$notificationId\);/);
    assert.match(source, /\$allUrl = app_app_origin\(\) \. app_url\('\/shared\/settings\/view-notification\.php'\);/);
    assert.match(source, /href="' \. htmlspecialchars\(\$openUrl\) \. '"/);
    assert.match(source, /href="' \. htmlspecialchars\(\$allUrl\) \. '"/);
    for (const page of ['public/include/open-notification.php', 'public/shared/settings/view-notification.php']) {
        assert.ok(pageExists(page), `${page} exists`);
    }
});

test('the email link carries only the numeric notification id', (t) => {
    const source = read('public/shared/settings/email-notification.php');
    const fn = source.match(/function notification_email_open_url\(\$notificationId\): string\n\{[\s\S]*?\n\}/);
    assert.ok(fn, 'notification_email_open_url() is defined');
    const result = spawnSync(php, ['-r', `
        require getenv('HR_TEST_ROOT') . '/app/Support/system/env.php';
        require getenv('HR_TEST_ROOT') . '/app/Support/system/navigation.php';
        ${fn[0]}
        echo json_encode([notification_email_open_url(42), notification_email_open_url('7"><script>')]);`], {
        encoding: 'utf8', env: { ...process.env, HR_TEST_ROOT: root, BASE_URL: 'https://hotel.example.com', APP_ENV: 'production' },
    });
    if (result.error && result.error.code === 'ENOENT') return t.skip('PHP is not installed');
    assert.equal(result.status, 0, result.stderr || result.stdout);
    const [plain, hostile] = JSON.parse(result.stdout);
    assert.match(plain, /^https:\/\/hotel\.example\.com(\/[A-Za-z0-9_-]+)?\/include\/open-notification\.php\?id=42$/);
    assert.match(hostile, /\/include\/open-notification\.php\?id=7$/);
});

test('opening a notification from an email follows the bell: sign-in, visibility and page per viewer', () => {
    const page = read('public/include/open-notification.php');
    assert.match(page, /require_once __DIR__ \. '\/\.\.\/\.\.\/bootstrap\/app\.php';/, 'signed-out visitors are sent to sign in');
    assert.match(page, /FILTER_VALIDATE_INT/, 'the id must be a whole number');
    assert.match(page, /\[\$where, \$types, \$params\] = hr_notification_scope\(\$Main\);/, 'only notifications this viewer may see');
    assert.match(page, /WHERE notification_id = \? AND \$where LIMIT 1/);
    assert.match(page, /\$target = hr_notification_link\(\$notification\) \?\? \$target;/, 'the same page the bell would open');
    assert.match(page, /\$target = '\/shared\/settings\/view-notification\.php';/, 'anything else opens the notification list');
    assert.match(page, /header\('Location: ' \. app_url\(\$target\), true, 302\);/, 'always a page inside this app');
});
