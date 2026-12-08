// Self-service guest kiosk with the AI helper (docs/kiosk.md): endpoint safety, staff page, AI limits (offline, no database).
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

test('the kiosk endpoint needs a registered kiosk and its own form token, never a staff login', () => {
    const api = read('public/kiosk/api.php');
    assert.doesNotMatch(api, /bootstrap\/app\.php/, 'guests never need a staff login');
    assert.match(api, /guest_kiosk_device\(\(string\) \(\$_SERVER\['HTTP_X_KIOSK_KEY'\]/, 'every request carries the kiosk key');
    assert.match(api, /hash_equals\(hr_csrf_token\(\), \$sent\)/, 'every change carries the form token');
    assert.match(api, /booking_rate_limited\('kiosk_order'/, 'orders are rate-limited');
    assert.match(api, /booking_rate_limited\('kiosk_room'/, 'room requests are rate-limited');
    assert.match(api, /booking_rate_limited\('kiosk_ai'/, 'AI questions are rate-limited');
    assert.match(api, /hr_in\('website'\) !== ''/, 'a filled bot field is refused');
    assert.match(api, /catch \(mysqli_sql_exception \$error\)/, 'database errors are not shown to guests');
    assert.match(read('app/Support/system/csrf-guard.php'), /'kiosk\/' =>/, 'the kiosk folder checks its own token');
    for (const file of ['public/kiosk/api.php', 'public/kiosk/index.php', 'public/kiosk/status.php']) {
        assert.match(read(file), /audit-request\.php/, `${file} is in the audit trail`);
    }
});

test('kiosk orders use the QR queue and the POS, and nothing is paid at the kiosk', () => {
    const helper = read('app/Support/core1/guest-kiosk.php');
    assert.match(helper, /qr_cart_lines\(/, 'dishes and prices are checked against today\'s menu');
    assert.match(helper, /INSERT INTO rest_qr_orders \(qr_order_id, ref_no, outlet_id, order_type, kiosk_id/, 'orders wait for staff in the QR queue');
    assert.match(helper, /qr_outlet_open\(\$outlet\)/, 'orders are refused outside opening hours');
    assert.match(helper, /GUEST_KIOSK_MAX_PENDING/, 'a kiosk cannot pile up waiting orders');
    assert.match(helper, /hotel_available\(\$type\['type_id'\], \$arrival, \$departure\) < 1/, 'a room is checked again before the request is saved');
    assert.match(helper, /'Kiosk', 'Request'/, 'room requests wait for the front desk');
    assert.doesNotMatch(helper, /rest_close_sale|fin_post|hotel_folio_post/, 'the kiosk never bills by itself');
    const qr = read('app/Core2/Restaurant/qr-ordering.php');
    assert.match(qr, /\$kiosk = \$q\['table_id'\] === null && \$q\['room_id'\] === null;/, 'a kiosk order opens its own POS bill');
    assert.match(qr, /\$kiosk \? 'Kiosk' : 'QR'/, 'the bill is marked as a kiosk order');
    const sql = read('database/migrations/20261222_kiosk.sql');
    assert.match(sql, /CREATE TABLE IF NOT EXISTS guest_kiosks/);
    assert.doesNotMatch(sql, /kiosk_devices/, 'the staff clock-in kiosk table is left alone');
    assert.match(read('app/Support/hr3/kiosk.php'), /Where clock-in may happen/, 'the clock-in kiosk helper is unchanged');
});

test('only staff who manage QR codes manage kiosks', () => {
    const staff = read('public/core2/restaurant/qr.php');
    assert.match(staff, /str_starts_with\(\$action, 'kiosk_'\)\) \{\s*if \(!\$canCodes\) \{\s*hr_require\('pos\.supervise'\);/);
    assert.match(staff, /\$tabs\['kiosks'\] = \['Kiosks', null\];/);
});

test('the AI helper can only change the cart and the room form, and its text is plain', (t) => {
    const out = runPhp(t, `
        define('APP_ROOT', getenv('HR_TEST_ROOT'));
        require APP_ROOT . '/bootstrap/paths.php';
        require APP_ROOT . '/app/Support/core1/guest-kiosk.php';
        require APP_ROOT . '/app/Services/Chatbot/GroqClient.php';
        require APP_ROOT . '/app/Services/Kiosk/KioskAssistant.php';
        $stay = [];
        foreach ([['2000-01-01', '2000-01-02', 2], [date('Y-m-d'), date('Y-m-d'), 2], [date('Y-m-d'), date('Y-m-d', strtotime('+40 day')), 2], [date('Y-m-d'), date('Y-m-d', strtotime('+1 day')), 13], ['soon', 'later', 2]] as $s) {
            try { guest_kiosk_stay(...$s); $stay[] = 'ok'; } catch (RuntimeException $e) { $stay[] = 'refused'; }
        }
        $stay[] = guest_kiosk_stay(date('Y-m-d'), date('Y-m-d', strtotime('+1 day')), 2)[2];
        echo json_encode([
            'tools' => array_map(fn ($t) => $t['function']['name'], KioskAssistant::tools()),
            'clean' => KioskAssistant::clean("**Hi!** See [menu](https://x.example) at https://evil.example now"),
            'stay' => $stay,
            'types' => [guest_kiosk_order_type('Dine-in'), guest_kiosk_order_type('Room service'), guest_kiosk_order_type('')],
        ]);
    `);
    if (!out) return;
    assert.deepEqual(out.tools.sort(), ['add_to_cart', 'choose_room', 'clear_cart', 'find_rooms', 'set_order_type', 'set_quantity', 'show_cart'],
        'no tool sends an order, a request or a payment');
    assert.equal(out.clean, 'Hi! See menu at now');
    assert.deepEqual(out.stay, ['refused', 'refused', 'refused', 'refused', 'refused', 2]);
    assert.deepEqual(out.types, ['Dine-in', 'Take-out', 'Take-out'], 'a kiosk cannot send room service');

    const js = read('public/assets/js/kiosk.js');
    assert.doesNotMatch(js, /json\.reply\s*\+|innerHTML\s*=\s*json/, 'AI text is never inserted as HTML');
    assert.match(js, /esc\(m\.text\)/, 'chat bubbles are escaped');
});
