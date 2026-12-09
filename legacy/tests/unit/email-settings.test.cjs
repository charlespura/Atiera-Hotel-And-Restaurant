// Settings → Email Settings (public/shared/settings/email-notification.php, browser part).
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const page = fs.readFileSync(path.join(__dirname, '../../public/shared/settings/email-notification.php'), 'utf8');
const web = page.slice(page.indexOf('<!DOCTYPE html>'));

test('sending waiting emails is a POST with the form token, and the result is a message, not JSON', () => {
    assert.doesNotMatch(page, /\$_GET\['trigger'\]|\?trigger=send/, 'a GET link let any page make an administrator send every waiting email');
    assert.match(page, /\$_SERVER\['REQUEST_METHOD'\] \?\? ''\) === 'POST' && \(\$_POST\['action'\] \?\? ''\) === 'send_pending'\) \{\s*hr_csrf_check\(\);/);
    assert.match(page, /hr_flash\(\s*\$results\['failed'\] \|\| \$results\['errors'\] \? 'warning' : 'success',/);
    assert.match(web, /<input type="hidden" name="action" value="send_pending">/);
    assert.match(web, /<\?= hr_csrf_field\(\) \?>/);
    assert.match(page, /PHP_SAPI !== 'cli' && \(\$_SERVER\['REQUEST_METHOD'\]/, 'the cron job never runs the browser handler');
});

test('the page shows the delivery numbers once and each action once', () => {
    assert.match(web, /\$delivery = app_system_email_status\(\$Main\);/, 'same numbers as System status, worked out by MySQL');
    for (const label of ['Mail settings', 'Waiting to send', 'Sent this week', 'Failed this week']) {
        assert.ok(web.includes(`>${label}</div>`), `${label} tile`);
    }
    for (const action of ['Email logs', 'Send pending emails', 'Diagnose', 'Email dashboard']) {
        assert.equal(web.split(`'${action}'`).length - 1, 1, `${action} appears once (the old button row repeated the cards)`);
    }
    assert.doesNotMatch(web, /JSON stats/, 'raw JSON statistics moved under Diagnose');
    assert.match(page, /<a href="\?stats=1" target="_blank" rel="noopener">Raw statistics \(JSON\)<\/a>/);
    assert.match(web, /\$delivery\['stuck'\] && !\$delivery\['missing'\]/, 'warns when the scheduled job is not running');
});

test('the email diagnostic page never prints user rows or unescaped values', () => {
    const page = require('node:fs').readFileSync(require('node:path').join(__dirname, '../../public/shared/settings/email-notification.php'), 'utf8');
    const diagnose = page.slice(page.indexOf("if (isset($_GET['diagnose']))"), page.indexOf('"Send now" on the Email Settings page'));
    assert.ok(diagnose.length > 100, 'the diagnostic block is found');
    assert.doesNotMatch(diagnose, /SELECT \*/, 'no whole rows');
    assert.doesNotMatch(diagnose, /FROM users/, 'no users table');
    assert.doesNotMatch(diagnose, /->error\b/, 'no database error text');
    assert.doesNotMatch(diagnose, /\. \$row\['(?!notification_id'\]|log_id'\])/, 'every printed value is escaped or an integer');
});
