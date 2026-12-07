// Emailed links (password reset, verification, careers and guest accounts) never use the request's Host header,
// so a faked header cannot point a real email at an attacker's site. See docs/security-audit.md H5.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const xampp = '/Applications/XAMPP/bin/php';
const php = process.env.PHP_BINARY || (fs.existsSync(xampp) ? xampp : 'php');
// A page under public/ is read with its controller, services and views (tests/support/page-source.cjs).
const { readSource: read } = require('./support/page-source.cjs');

// Runs app_app_origin() in a folder without a .env, so only the given settings apply.
function origin(t, settings, host) {
    const empty = fs.mkdtempSync(path.join(os.tmpdir(), 'hr-email-links-'));
    try {
        const result = spawnSync(php, ['-r', `
            define('APP_ROOT', getenv('HR_TEST_EMPTY_ROOT'));
            require getenv('HR_TEST_ROOT') . '/app/Support/system/env.php';
            $_SERVER['HTTP_HOST'] = getenv('HR_TEST_HOST');
            echo app_app_origin();`], {
            encoding: 'utf8',
            env: { PATH: process.env.PATH, HR_TEST_ROOT: root, HR_TEST_EMPTY_ROOT: empty, HR_TEST_HOST: host, ...settings },
        });
        if (result.error && result.error.code === 'ENOENT') {
            t.skip('PHP is not installed');
            return null;
        }
        assert.equal(result.status, 0, result.stderr || result.stdout);
        return result.stdout;
    } finally {
        fs.rmSync(empty, { recursive: true, force: true });
    }
}

test('a faked Host header cannot change the address in emailed links', (t) => {
    const configured = origin(t, { APP_ENV: 'production', BASE_URL: 'https://hotel.example.com/ignored/path' }, 'evil.test');
    if (configured === null) return;
    assert.equal(configured, 'https://hotel.example.com', 'BASE_URL wins; its path is dropped because app_url() adds the folder');
    assert.equal(origin(t, { APP_ENV: 'production' }, 'evil.test'), 'http://localhost',
        'production without BASE_URL uses a harmless placeholder, never the request or a real domain');
    assert.equal(origin(t, { APP_ENV: 'production', BASE_URL: 'javascript:alert(1)' }, 'evil.test'), 'http://localhost',
        'an invalid BASE_URL is not used');
    assert.equal(origin(t, { APP_ENV: 'production', BASE_URL: 'https://evil.test@hotel.example.com:8443' }, 'evil.test'), 'https://hotel.example.com:8443',
        'only the scheme, host and port of BASE_URL are used');
    assert.equal(origin(t, { APP_ENV: 'local' }, 'localhost:8080'), 'http://localhost:8080', 'local development keeps working on localhost');
});

test('careers and guest-account links use BASE_URL', (t) => {
    const result = spawnSync(php, ['-r', `
        require getenv('HR_TEST_ROOT') . '/app/Support/system/hr.php';
        $_SERVER['HTTP_HOST'] = 'evil.test';
        echo hr_absolute_url('/booking/account.php?action=reset&token=abc');`], {
        encoding: 'utf8', env: { ...process.env, HR_TEST_ROOT: root, BASE_URL: 'https://hotel.example.com', APP_ENV: 'production' },
    });
    if (result.error && result.error.code === 'ENOENT') return t.skip('PHP is not installed');
    assert.equal(result.status, 0, result.stderr || result.stdout);
    assert.match(result.stdout, /^https:\/\/hotel\.example\.com\/(.*\/)?booking\/account\.php\?action=reset&token=abc$/);
    assert.doesNotMatch(result.stdout, /evil/);
});

test('no emailed link is built from the Host header', () => {
    for (const file of ['app/Support/system/hr.php', 'public/shared/user/forgot-password.php', 'public/shared/user/create-user.php',
        'app/Http/Controllers/Auth/LoginController.php']) {
        assert.doesNotMatch(read(file), /\$_SERVER\['HTTP_HOST'\]/, `${file} must not read the Host header`);
    }
    assert.match(read('public/shared/user/forgot-password.php'), /\$resetLink = app_app_origin\(\) \. app_url\('\/shared\/user\/forgot-password\.php\?token=/);
    // New accounts get an invite link built from BASE_URL (hr_absolute_url → app_app_origin()).
    assert.match(read('app/Support/shared/user-accounts.php'), /\$url = hr_absolute_url\('\/shared\/user\/reset-password\.php\?token=' \. \$token/);
    assert.doesNotMatch(read('app/Support/shared/user-accounts.php'), /HTTP_HOST/);
    assert.match(read('app/Http/Controllers/Auth/LoginController.php'), /\$verification_link = app_app_origin\(\) \. app_url\('\/shared\/user\/verify-email\.php\?token=/);
    assert.match(read('app/Support/system/hr.php'), /return app_app_origin\(\) \. app_url\(\$path\);/);
});

test('the staff reset form gives the same answer for known and unknown emails', () => {
    const page = read('public/shared/user/forgot-password.php');
    assert.doesNotMatch(page, /No active user found/, 'the form must not reveal which emails have accounts');
    assert.equal((page.match(/If that email has an account, we sent a reset link/g) || []).length, 2);
});
