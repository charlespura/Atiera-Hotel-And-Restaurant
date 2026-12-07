// Staff sign-in security (docs/login-security.md). Source checks and PHP helpers that need no database.
// The full flows (password, email code, 2FA, remember me, passkeys, Quick/QR, "wasn't me") are checked against
// the local database by tests/e2e/login-security-e2e.cjs.
const assert = require('node:assert/strict');
const { spawnSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
// A page under public/ is read with its controller, services and views (tests/support/page-source.cjs).
const { readSource: read } = require('./support/page-source.cjs');
const xamppPhp = '/Applications/XAMPP/xamppfiles/bin/php';
const phpBinary = process.env.PHP_BINARY || (fs.existsSync(xamppPhp) ? xamppPhp : 'php');

function runPhp(t, code) {
    const result = spawnSync(phpBinary, ['-r', `require '${root}/app/Support/system/login-security.php'; ${code}`], { encoding: 'utf8' });
    if (result.error?.code === 'ENOENT') {
        t.skip('PHP is unavailable.');
        return null;
    }
    assert.equal(result.status, 0, result.stderr || result.stdout);
    return JSON.parse(result.stdout);
}

test('every sign-in method finishes in one place that gives the browser a new session ID', () => {
    const service = read('app/Support/system/login-security.php');
    const finish = service.slice(service.indexOf('function app_auth_complete_login'), service.indexOf('function app_auth_cleanup'));
    assert.match(finish, /\$_SESSION = \[\];\s*session_regenerate_id\(true\);/, 'old session data is dropped and the ID replaced');
    for (const [file, method] of [
        ['app/Http/Controllers/Auth/LoginController.php', "'password'"], ['app/Http/Controllers/Auth/LoginController.php', "'email code'"],
        ['app/Http/Controllers/Auth/LoginController.php', "'remember me'"], ['public/shared/user/passkey-login.php', "'passkey'"],
        ['public/shared/user/quick-login-redirect.php', "'Quick sign-in'"], ['public/shared/user/qr-login-redirect.php', "'QR code'"],
    ]) {
        assert.match(read(file), new RegExp(`app_auth_complete_login\\([^;]*${method}`), `${file} signs in through app_auth_complete_login with ${method}`);
    }
    assert.equal(fs.existsSync(path.join(root, 'app/Support/auth_helpers.php')), false, 'the second finalizeLogin() is gone');
    assert.doesNotMatch(read('app/Http/Controllers/Auth/LoginController.php'), /function finalizeLogin/);
});

test('2FA is asked on every password sign-in when it is on, including on new browsers', () => {
    const controller = read('app/Http/Controllers/Auth/LoginController.php');
    const after = controller.slice(controller.indexOf('function app_login_after_password'), controller.indexOf('try {'));
    assert.ok(after.indexOf("two_factor_enabled") < after.indexOf('app_auth_current_device'), 'the 2FA check comes before the trusted-browser shortcut');
    assert.match(controller, /app_auth_check_second_factor\(/);
    assert.doesNotMatch(controller, /echo "<script>[^"]*twoFAModal/, 'the window is opened by the view, not by a script printed before <html>');
    assert.match(read('resources/views/auth/login.php'), /id="twoFAModal" class="<\?= \$loginStep === '2fa'/);
});

test('codes and tokens are never logged or stored in plain text', () => {
    for (const file of ['app/Http/Controllers/Auth/LoginController.php', 'app/Support/system/login-security.php', 'app/Services/Mail/device-verification.php']) {
        const source = read(file);
        assert.doesNotMatch(source, /error_log\([^)]*\$(verificationCode|code|enteredCode|hashedCode|token|secret)\b/i, `${file} logs no codes`);
        assert.doesNotMatch(source, /debug_verification_code|DEBUG:/, `${file} has no debug code output`);
    }
    const service = read('app/Support/system/login-security.php');
    assert.match(service, /hash\('sha256', \$secret\)/, 'cookie secrets are stored as SHA-256');
    assert.doesNotMatch(service + read('app/Http/Controllers/Auth/LoginController.php'), /remember_token|device_token\b/, 'the old plain-text columns are not used');
});

test('locks: the account and the IP address are checked separately, and wrong codes count', () => {
    const controller = read('app/Http/Controllers/Auth/LoginController.php');
    assert.match(controller, /app_auth_ip_locked\(\$mainConn, \$ip\)/);
    assert.match(controller, /app_auth_account_locked\(\$mainConn, \$userId, \$postedUsername\)/);
    assert.equal((controller.match(/app_auth_record_attempt\(\$mainConn, \$pending\['user_id'\], \$pending\['username'\], 'FAILED'\)/g) || []).length, 3,
        'a wrong authenticator code, a wrong email code and a cancelled email code count toward the account lock');
    const password = controller.indexOf('password_verify($password');
    assert.ok(password > 0 && password < controller.indexOf("This account is turned off"), 'account state is only told after the right password');
    assert.match(controller, /\$user\['password_hash'\] \?\? APP_AUTH_DUMMY_HASH/, 'unknown names cost a password check too');
});

test('every sign-in form and endpoint checks a form token', () => {
    const view = read('resources/views/auth/login.php');
    assert.equal((view.match(/app_form_token_field\(\)/g) || []).length, 6, 'password, email code, resend, cancel, 2FA and its cancel');
    assert.match(read('app/Http/Controllers/Auth/LoginController.php'), /if \(\$action !== '' && !app_form_token_valid\(\)\)/);
    for (const file of ['public/shared/user/passkey-login.php', 'public/shared/user/passkey-register.php']) {
        assert.match(read(file), /hash_equals\(app_form_token\(\), \$token\)/, file);
    }
    for (const file of ['public/shared/user/quick-signin.php', 'public/shared/user/security.php']) {
        assert.match(read(file), /hr_csrf_check\(\);/, file);
    }
    assert.equal(fs.existsSync(path.join(root, 'public/shared/user/approve_qr_login.php')), false, 'the GET-able QR approval endpoint is gone');
});

test('Quick and QR sign-in links work once and only after approval on "Is this you?"', () => {
    for (const [file, table] of [['public/shared/user/quick-login-redirect.php', 'quick_login_codes'], ['public/shared/user/qr-login-redirect.php', 'qr_login_tokens']]) {
        const source = read(file);
        assert.match(source, new RegExp(`UPDATE ${table} SET consumed_at = NOW\\(\\)[\\s\\S]*?consumed_at IS NULL AND denied_at IS NULL`), `${file} uses the link up`);
        assert.match(source, /=== 1;/, `${file} signs in only when this request used it`);
    }
    const page = read('public/shared/user/quick-signin.php');
    assert.match(page, /Is this you\?/);
    assert.match(page, /jsQR\.js/, 'iPhone Safari has no BarcodeDetector: jsQR reads the camera instead');
    assert.match(page, /const QUICK_LOOKUP_LIMIT = 10;/, 'codes cannot be guessed from the approval page');
    assert.doesNotMatch(read('public/shared/user/generate-quick-code.php'), /'token' =>/, 'the sign-in token is not handed out before approval');
});

test('QR codes are drawn in the browser: no secret or token goes to a QR website', () => {
    for (const dir of ['public', 'resources', 'app']) {
        const files = fs.readdirSync(path.join(root, dir), { recursive: true }).filter(f => /\.(php|js)$/.test(f) && !String(f).includes('vendor'));
        for (const file of files) {
            assert.doesNotMatch(fs.readFileSync(path.join(root, dir, file), 'utf8'), /api\.qrserver\.com|chart\.googleapis\.com/, `${dir}/${file}`);
        }
    }
    assert.ok(fs.existsSync(path.join(root, 'public/assets/vendor/qrcode/qrcode-generator.js')));
    assert.ok(fs.existsSync(path.join(root, 'public/assets/vendor/jsqr/jsQR.js')));
});

test('signed-in pages end sessions signed out elsewhere and hold 2FA roles on the setup page', () => {
    const bootstrap = read('bootstrap/app.php');
    assert.match(bootstrap, /app_auth_check_session\(\$conn, \(string\) \$_SESSION\['user_id'\]\)/);
    assert.match(bootstrap, /index\.php\?signedout=1/);
    assert.match(bootstrap, /\['shared\/user\/security\.php', 'shared\/user\/keepalive\.php'\]/);
    assert.match(read('bootstrap/paths.php'), /session-security\.php/, 'cookie settings are applied before any session starts');
    const settings = read('app/Support/system/session-security.php');
    for (const setting of ['use_strict_mode', 'cookie_httponly', 'cookie_samesite', 'use_only_cookies']) {
        assert.match(settings, new RegExp(`session\\.${setting}`));
    }
    assert.match(read('public/shared/user/change-password.php'), /app_auth_after_password_change\(hr_db\(\), \$userId, true\)/);
    assert.match(read('public/shared/user/reset-password.php'), /app_auth_after_password_change\(hr_db\(\), \$user_id, false\)/);
});

test('the retired mobile app API is gone', () => {
    assert.equal(fs.existsSync(path.join(root, 'public/mobileAppApi')), false);
    assert.doesNotMatch(read('public/.htaccess'), /mobileAppApi/);
});

test('browser names read naturally', (t) => {
    const out = runPhp(t, `echo json_encode(array_map('app_auth_device_label', [
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36',
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36 Edg/131.0',
        'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1',
        'Mozilla/5.0 (Linux; Android 14; SM-S918B) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36',
        'Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0', '',
    ]));`);
    if (!out) return;
    assert.deepEqual(out, ['Chrome on macOS', 'Edge on Windows', 'Safari on iPhone', 'Chrome on Android', 'Firefox on Linux', 'Browser on an unknown system']);
});

test('an authenticator code works once, within one step either side', (t) => {
    const out = runPhp(t, `require_once APP_ROOT . '/lib/google-authenticator/PHPGangsta/GoogleAuthenticator.php';
        $ga = new PHPGangsta_GoogleAuthenticator(); $secret = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'; $now = intdiv(time(), 30);
        echo json_encode([
            'now' => app_auth_totp_step($secret, $ga->getCode($secret, $now)) === $now,
            'previous' => app_auth_totp_step($secret, $ga->getCode($secret, $now - 1)) === $now - 1,
            'too_old' => app_auth_totp_step($secret, $ga->getCode($secret, $now - 3)),
            'replayed' => app_auth_totp_step($secret, $ga->getCode($secret, $now), $now),
            'later_after_use' => app_auth_totp_step($secret, $ga->getCode($secret, $now + 1), $now) === $now + 1,
            'garbage' => app_auth_totp_step($secret, '12ab'),
        ]);`);
    if (!out) return;
    assert.deepEqual(out, { now: true, previous: true, too_old: null, replayed: null, later_after_use: true, garbage: null });
});

test('shared demo accounts are recognised by their "demo." username', (t) => {
    const out = runPhp(t, `echo json_encode(array_map('app_auth_is_demo_account', ['demo.finmanager', 'Demo.Admin', ' demo.payroll', 'demoadmin', 'admin.demo', '', null]));`);
    if (!out) return;
    assert.deepEqual(out, [true, true, true, false, false, false, false]);
    const service = read('app/Support/system/login-security.php');
    assert.match(service.slice(service.indexOf('function app_auth_2fa_required_roles')), /app_auth_is_demo_account\(\$user\['username'\]\)/);
    assert.match(read('public/shared/user/security.php'), /case '2fa_start':\s*if \(\$isDemo\)/);
});

test('cookie values must have the exact "<id>.<secret>" shape', (t) => {
    const out = runPhp(t, `echo json_encode([
        app_auth_split_cookie(str_repeat('a', 32) . '.' . str_repeat('b', 64)),
        app_auth_split_cookie(str_repeat('a', 64)),
        app_auth_split_cookie(str_repeat('A', 32) . '.' . str_repeat('b', 64)),
        app_auth_split_cookie(['x']),
    ]);`);
    if (!out) return;
    assert.deepEqual(out, [['a'.repeat(32), 'b'.repeat(64)], [null, null], [null, null], [null, null]]);
});

test('the migration can be imported twice', () => {
    const sql = read('database/migrations/20261207_login_security.sql');
    assert.doesNotMatch(sql, /CREATE TABLE (?!IF NOT EXISTS)/);
    assert.doesNotMatch(sql, /ADD COLUMN (?!IF NOT EXISTS)/);
    assert.doesNotMatch(sql, /ADD INDEX (?!IF NOT EXISTS)/);
    for (const table of ['user_devices', 'user_sessions', 'user_passkeys', 'login_alerts']) {
        assert.match(sql, new RegExp(`CREATE TABLE IF NOT EXISTS ${table} \\(`));
    }
});

test('both password-reset pages sign out other sessions, and reset links are stored only as hashes', () => {
    const forgot = read('public/shared/user/forgot-password.php');
    assert.match(forgot, /app_auth_after_password_change\(\$conn, \(string\) \$resetUser\['user_id'\], false\)/, 'forgot-password.php ends other sessions');
    assert.match(read('public/shared/user/reset-password.php'), /app_auth_after_password_change\(/, 'reset-password.php ends other sessions');
    assert.doesNotMatch(forgot, /\.\.\/\.\.\/\.\.\/\.env/, 'no .env outside the project');
    // Every place that writes or reads a link token uses its SHA-256.
    assert.match(forgot, /\$tokenHash = hash\('sha256', \$token\)/);
    assert.match(forgot, /\$token = hash\('sha256', \(string\) \$token\)/);
    assert.match(read('public/shared/user/verify-email.php'), /hash\('sha256', \(string\) \$token\)/);
    assert.match(read('app/Support/shared/user-accounts.php'), /INSERT INTO password_resets .*hash\('sha256', \$token\)/, 'account invites keep only the hash');
    assert.match(read('app/Http/Controllers/Auth/LoginController.php'), /verification_token = \?.*hash\('sha256', \$token\)/);
    assert.match(read('app/Support/hr1/hr1.php'), /INSERT INTO password_resets .*hash\('sha256', \$token\)/);
    assert.match(read('public/shared/user/reset-password.php'), /FROM password_resets WHERE token=\?", \[hash\('sha256'/);
});

test('signed-in endpoints without the bootstrap refuse sessions signed out elsewhere', () => {
    for (const file of ['public/include/get-notifications.php', 'public/include/mark-as-read.php', 'public/include/mark-all-as-read.php',
        'public/include/update-fullscreen-pref.php', 'public/include/clock-info.php',
        'app/Http/Controllers/Chat/GetHistoryController.php', 'app/Http/Controllers/Chat/SaveHistoryController.php']) {
        const source = read(file);
        const check = source.indexOf('app_auth_session_still_valid();');
        assert.ok(check > 0, file + ' checks the session');
        assert.ok(check < source.search(/empty\(\$_SESSION\['user_id'\]\)|\$employeeId = \$_SESSION/), file + ' checks before its login check');
    }
});

test('authenticator secrets are stored encrypted and still give working codes; old plain secrets keep working', t => {
    const php = process.env.PHP_BINARY || (fs.existsSync('/Applications/XAMPP/xamppfiles/bin/php') ? '/Applications/XAMPP/xamppfiles/bin/php' : 'php');
    const result = spawnSync(php, ['-r', `
        $_SERVER['HTTP_HOST'] = 'localhost';
        putenv('HR_DATA_KEY=base64:' . base64_encode(random_bytes(32)));
        require '${root}/app/Support/system/login-security.php';
        require_once APP_ROOT . '/lib/google-authenticator/PHPGangsta/GoogleAuthenticator.php';
        $ga = new PHPGangsta_GoogleAuthenticator(); $secret = $ga->createSecret(32);
        $stored = app_auth_secret_store($secret);
        echo json_encode(['encrypted' => str_starts_with($stored, 'enc:v1:') && strlen($stored) <= 255,
            'code' => app_auth_totp_step(app_auth_secret_read($stored), $ga->getCode($secret)) !== null,
            'plain' => app_auth_secret_read($secret) === $secret]);
    `], { encoding: 'utf8' });
    if (result.error?.code === 'ENOENT') { t.skip('PHP is not installed'); return; }
    assert.equal(result.status, 0, result.stderr);
    assert.deepEqual(JSON.parse(result.stdout), { encrypted: true, code: true, plain: true });
    assert.match(read('public/shared/user/security.php'), /app_auth_secret_store\(\$secret\)/);
    assert.match(read('tools/encrypt-sensitive-data.php'), /\['users', 'user_id', \['two_factor_secret'\]\]/);
});
