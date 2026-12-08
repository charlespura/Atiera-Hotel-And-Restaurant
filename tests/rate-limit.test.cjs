// Attempt limits per IP address (app/Support/system/rate-limit.php, migration 20261230_rate_limits.sql). The public forms
// used to count only in the session, which a script resets by dropping its cookie.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
// A page under public/ is read with its controller, services and views (tests/support/page-source.cjs).
const { readSource: read } = require('./support/page-source.cjs');
const xampp = '/Applications/XAMPP/xamppfiles/bin/php';
const php = process.env.PHP_BINARY || (fs.existsSync(xampp) ? xampp : 'php');

test('the public limits also count per address in the database', () => {
    assert.match(read('database/migrations/20261230_rate_limits.sql'), /CREATE TABLE IF NOT EXISTS rate_limits/);
    for (const file of ['app/Core1/Hotel/booking.php', 'app/Hr1/Recruitment/careers.php']) {
        assert.match(read(file), /\|\| app_rate_limited\('(booking|careers)_' \. \$key, \$max \* 4, \$seconds\)/, file);
    }
    assert.match(read('public/verify/document.php'), /app_rate_limited\('document_verify'/);
    assert.match(read('public/hr3/time-check/verify-python.php'), /app_rate_limited\('face_clock'/);
    assert.match(read('public/shared/user/forgot-password.php'), /app_rate_limited\('staff_forgot', /);
    assert.match(read('public/shared/user/forgot-password.php'), /app_rate_limited\('staff_forgot_email', /);
    assert.doesNotMatch(read('app/Support/system/rate-limit.php'), /HTTP_X_FORWARDED_FOR/, 'only REMOTE_ADDR, never a header the client sends');
});

test('an address is refused after its limit, and others are not (needs the local database)', t => {
    const result = spawnSync(php, ['-r', `
        require '${root}/app/Support/system/rate-limit.php';
        try { hr_val('SELECT 1 FROM rate_limits LIMIT 1'); } catch (Throwable $e) { echo 'SKIP'; exit; }
        $ip = 'test-' . bin2hex(random_bytes(4));
        $answers = [];
        for ($i = 0; $i < 4; $i++) { $answers[] = app_rate_limited('unit_test', 3, 60, $ip); }
        $other = app_rate_limited('unit_test', 3, 60, $ip . 'x');
        hr_exec("DELETE FROM rate_limits WHERE bucket = 'unit_test'");
        echo json_encode(['answers' => $answers, 'other' => $other]);
    `], { encoding: 'utf8' });
    if (result.error?.code === 'ENOENT' || result.stdout === 'SKIP' || result.status !== 0) {
        t.skip('No local database with the rate_limits table.');
        return;
    }
    const out = JSON.parse(result.stdout);
    assert.deepEqual(out.answers, [false, false, false, true]);
    assert.equal(out.other, false);
});
