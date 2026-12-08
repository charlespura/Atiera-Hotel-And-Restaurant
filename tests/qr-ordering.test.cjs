// CORE2 Digital room service and QR table ordering: guest page safety, staff page, helpers (offline, no database).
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

function runPhp(t, code) {
    const result = spawnSync(php, ['-r', code], { encoding: 'utf8', env: { ...process.env, HR_TEST_ROOT: root } });
    if (result.error && result.error.code === 'ENOENT') {
        t.skip('PHP is not installed');
        return null;
    }
    assert.equal(result.status, 0, result.stderr || result.stdout);
    return JSON.parse(result.stdout);
}

test('the guest ordering page needs no login but is protected against abuse', () => {
    const page = read('public/booking/order.php');
    assert.doesNotMatch(page, /bootstrap\/app\.php/, 'guests never need a staff login');
    assert.match(page, /if \(hr_is_post\(\)\) \{\s*hr_csrf_check\(\);/, 'the form token is checked first');
    assert.match(page, /booking_rate_limited\('qr_order'/, 'orders are rate-limited');
    assert.match(page, /booking_rate_limited\('qr_verify'/, 'last-name tries are rate-limited');
    assert.match(page, /name="website"/, 'the order form has a hidden bot field');
    assert.match(page, /hr_in\('website'\) !== ''/, 'a filled bot field is refused');
    assert.match(page, /qr_same_last_name\(hr_in\('last_name'\), \$stay\['last_name'\]\)/, 'a room asks for the checked-in guest\'s last name');
    assert.match(page, /session_regenerate_id\(true\)/, 'the session id changes once the room is verified');
    assert.match(page, /\$target\['kind'\] === 'room' && !\$stayId/, 'a room cannot order before the last name is confirmed');
    assert.match(page, /AND status = 'Pending'", \[\$token\]/, 'a guest can cancel only while the order waits');
});

test('QR orders only reach the kitchen after staff accept them, and use the normal POS bill', () => {
    const helper = read('app/Core2/Restaurant/qr-ordering.php');
    assert.match(helper, /bin2hex\(random_bytes\(16\)\)/, 'QR keys and status links are random secrets');
    assert.match(helper, /WHERE is_available = 1 AND menu_item_id IN/, 'only available dishes, at today\'s menu price');
    assert.match(helper, /QR_MAX_PENDING/, 'a table or room cannot pile up waiting orders');
    assert.match(helper, /qr_outlet_open\(\$target\['outlet'\]\)/, 'orders are refused outside opening hours');
    assert.match(helper, /FOR UPDATE', \[\$qrOrderId\]/, 'accepting locks the order so it is accepted once');
    assert.match(helper, /\$stay\['reservation_id'\] !== \$q\['reservation_id'\]/, 'a room order is refused once the guest checked out');
    assert.match(helper, /sent_at\) VALUES \(\?, \?, \?, \?, \?, \?, \?, \?, \?, NOW\(\)\)/, 'accepted dishes go straight to the kitchen display');
    assert.match(helper, /rest_recalc\(\$orderId\)/, 'the bill total and service charge are recomputed');
    assert.doesNotMatch(helper, /rest_close_sale|fin_post|hotel_folio_post/, 'QR ordering never bills by itself: the POS closes the sale');

    const staff = read('public/core2/restaurant/qr.php');
    assert.match(staff, /hr_require_any\('pos\.use', 'table\.manage', 'pos\.supervise'\)/);
    assert.match(staff, /if \(hr_is_post\(\)\) \{\s*hr_csrf_check\(\);/);
    assert.match(staff, /hr_require\('pos\.use'\);\s*\$q = \$qrService->find/, 'only servers accept or reject');
    assert.match(staff, /\$q = qr_order\(\$qrOrderId\)/, 'the order is loaded with the QR helper');
    assert.match(read('database/migrations/20261221_qr_ordering.sql'), /CREATE TABLE IF NOT EXISTS rest_qr_orders/);
    assert.match(read('app/Support/system/hr.php'), /'\/core2\/restaurant\/qr\.php', 'QR orders'/, 'the page is in the Restaurant tabs');
    assert.match(read('resources/views/layouts/navigation.php'), /'\/core2\/restaurant\/qr\.php'/, 'and in the sidebar');
});

test('keys, last names, opening hours and totals', (t) => {
    const out = runPhp(t, `
        define('APP_ROOT', getenv('HR_TEST_ROOT'));
        require APP_ROOT . '/bootstrap/paths.php';
        require APP_ROOT . '/app/Core2/Restaurant/qr-ordering.php';
        $o = fn ($a, $b) => ['opens_at' => $a, 'closes_at' => $b];
        echo json_encode([
            'key' => [strlen(qr_new_key()), qr_clean_key('ABCDEF0123456789abcdef0123456789'), qr_clean_key('../etc/passwd'), qr_clean_key('abc')],
            'names' => [qr_same_last_name(' dela cruz ', 'Dela Cruz'), qr_same_last_name('Dela-Cruz', 'Dela Cruz'), qr_same_last_name('Santos', 'Dela Cruz'), qr_same_last_name('', '')],
            'open' => [
                qr_outlet_open($o('06:30:00', '22:00:00'), '12:00:00'), qr_outlet_open($o('06:30:00', '22:00:00'), '22:00:00'), qr_outlet_open($o('06:30:00', '22:00:00'), '05:00:00'),
                qr_outlet_open($o('00:00:00', '23:59:00'), '23:59:30'), qr_outlet_open($o('18:00:00', '02:00:00'), '01:00:00'), qr_outlet_open($o('18:00:00', '02:00:00'), '03:00:00'),
                qr_outlet_open($o(null, null), '03:00:00'),
            ],
        ]);
    `);
    if (!out) return;
    assert.deepEqual(out.key, [32, 'abcdef0123456789abcdef0123456789', '', '']);
    assert.deepEqual(out.names, [true, true, false, false]);
    assert.deepEqual(out.open, [true, false, false, true, true, false, true]);
});
