// CORE1 Hotel, CORE2 Restaurant and LOG2 Fleet: page guards, permissions, navigation and helpers (offline, no database).
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const xampp = '/Applications/XAMPP/bin/php';
const php = process.env.PHP_BINARY || (fs.existsSync(xampp) ? xampp : 'php');
const pages = [
    ...['rooms', 'reservations', 'frontdesk', 'housekeeping', 'guests'].map(name => `core1/hotel/${name}.php`),
    ...['pos', 'kitchen', 'qr', 'tables', 'menu', 'banquets'].map(name => `core2/restaurant/${name}.php`),
    ...['trips', 'vehicles', 'costs'].map(name => `log2/fleet/${name}.php`),
];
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

test('every CORE1, CORE2 and LOG2 staff page signs the user in, checks a permission and protects its forms', () => {
    for (const page of pages) {
        const source = read(`public/${page}`);
        const head = source.slice(0, source.indexOf('?>'));
        assert.match(source, /require_once (?:__DIR__ \. '(?:\/\.\.)+|APP_ROOT \. ')\/bootstrap\/app\.php';/, `${page} loads the login bootstrap`);
        assert.match(head, /\bhr_require(_any)?\(/, `${page} checks a permission`);
        if (source.includes('hr_is_post()')) {
            assert.ok(source.indexOf('hr_require') < source.indexOf('hr_is_post()'), `${page} checks the permission before handling a form`);
            assert.match(source, /if \(hr_is_post\(\)\) \{\s*hr_csrf_check\(\);/, `${page} checks the form token first`);
        }
    }
});

test('the public booking pages need no login but check the form token, rate-limit and catch bots', () => {
    for (const page of ['booking/index.php', 'booking/feedback.php', 'booking/order.php']) {
        const source = read(`public/${page}`);
        assert.doesNotMatch(source, /bootstrap\/app\.php/, `${page} must not require a staff login`);
        assert.match(source, /app\/Support\/system\/audit-request\.php/, `${page} is in the audit trail`);
        assert.match(source, /hr_csrf_check\(\)/, `${page} checks the form token`);
        assert.match(source, /booking_rate_limited\(/, `${page} limits repeated posts`);
    }
    const booking = read('public/booking/index.php');
    assert.match(booking, /name="website"/, 'the booking form has a honeypot field');
    assert.match(booking, /'Request'/, 'online bookings are requests that the front desk confirms');
    assert.doesNotMatch(booking, /Confirmed', 'Online/, 'online bookings are never confirmed automatically');
    assert.match(read('app/Support/core1/booking.php'), /session_name\('ATIERA_BOOKING'\)/, 'guests get their own session, separate from staff');
});

test('every permission used by CORE1, CORE2 and LOG2 exists in a migration', () => {
    const migrations = fs.readdirSync(path.join(root, 'database/migrations')).map(f => read(`database/migrations/${f}`)).join('\n');
    const used = new Set();
    const sources = [...pages.map(p => `public/${p}`), 'app/Support/core1/core1.php', 'app/Support/core2/core2.php', 'app/Support/log2/log2.php', 'public/booking/index.php',
        'public/booking/feedback.php', 'public/booking/order.php', 'app/Support/core2/qr-ordering.php', 'resources/views/layouts/navigation.php', 'app/Support/system/hr.php', 'resources/views/partials/hr-overview.php', 'app/Support/shared/dashboard.php'];
    for (const file of sources) {
        for (const match of read(file).matchAll(/\b(?:hr_require|hr_require_any|hr_can|hr_can_any|hr_scope|\$canSee|hr_notify_permission|erp_department_for|erp_scope_where)\(([^)]*)\)/g)) {
            for (const name of match[1].matchAll(/'([a-z]+(?:\.[a-z]+)+)'/g)) used.add(name[1]);
        }
    }
    const ours = [...used].filter(name => /^(room|reservation|frontdesk|housekeeping|guest|menu|pos|kitchen|table|banquet|vehicle|trip|fuel|fleet)\./.test(name));
    assert.ok(ours.length >= 18, `found ${ours.length} CORE/LOG2 permissions`);
    for (const name of ours) assert.ok(migrations.includes(`'${name}'`), `${name} is used but no migration creates it`);
});

test('stays are counted in nights, order types stay fixed and trip types use configuration', (t) => {
    const out = runPhp(t, `
        define('APP_ROOT', getenv('HR_TEST_ROOT'));
        require APP_ROOT . '/bootstrap/paths.php';
        require APP_ROOT . '/app/Support/core2/core2.php';
        require APP_ROOT . '/app/Support/log2/log2.php';
        echo json_encode([
            'nights' => [hotel_nights('2026-12-30', '2027-01-02'), hotel_nights('2026-03-07', '2026-03-09'), hotel_nights('2026-05-05', '2026-05-05')],
            'charges' => HOTEL_CHARGE_KINDS, 'orderTypes' => REST_ORDER_TYPES,
            'docs' => [erp_doc_url('hotel_reservations', 'r1'), erp_doc_url('rest_events', 'e1'), erp_doc_url('fleet_trips', 't1')],
        ]);`);
    if (!out) return;
    assert.deepEqual(out.nights, [3, 2, 0]);
    assert.equal(out.charges.Restaurant, '4100');
    assert.equal(out.charges.Transport, '4300');
    assert.deepEqual(out.orderTypes, ['Dine-in', 'Take-out', 'Room service']);
    const fleetPage = read('public/log2/fleet/trips.php');
    const typeRegistry = read('app/Support/system/hr.php');
    const typeMigration = read('database/migrations/20261228_configurable_dropdown_types.sql');
    assert.match(fleetPage, /hr_configurable_type_values\('fleet_trip_type'\)/);
    assert.match(fleetPage, /hr_configurable_type_behavior\('fleet_trip_type', \$trip\['trip_type'\]\) === 'guest_transfer'/);
    assert.match(typeRegistry, /'fleet_trip_type'.*'guest_transfer'/s);
    assert.match(typeMigration, /'fleet_trip_type', 'Guest transfer', 'guest_transfer', 'guest_transfer'/);
    assert.match(out.docs[0], /\/core1\/hotel\/reservations\.php\?id=r1$/);
    assert.match(out.docs[1], /\/core2\/restaurant\/banquets\.php\?id=e1$/);
    assert.match(out.docs[2], /\/log2\/fleet\/trips\.php\?id=t1$/);
});

test('CORE1, CORE2 and LOG2 pages are in the sidebar, the module tabs and the bookmark list', (t) => {
    const out = runPhp(t, `
        define('APP_ROOT', getenv('HR_TEST_ROOT'));
        require APP_ROOT . '/bootstrap/paths.php';
        require APP_ROOT . '/app/Support/system/hr.php';
        $tabs = hr_module_tabs_config();
        echo json_encode(['tabs' => array_merge(...array_map(static fn ($m) => array_column($tabs[$m][1], 0), ['hotel', 'restaurant', 'fleet'])), 'bookmarks' => app_navigation_pages()]);`);
    if (!out) return;
    const sidebar = read('resources/views/layouts/navigation.php');
    for (const page of pages) {
        assert.ok(out.tabs.includes(`/${page}`), `${page} has a module tab`);
        assert.ok(sidebar.includes(`'/${page}'`), `${page} is in the sidebar`);
        const folder = page.slice(0, page.lastIndexOf('/')), file = page.slice(page.lastIndexOf('/') + 1, -4);
        assert.ok(out.bookmarks[folder].includes(file), `${page} is a known page`);
    }
    assert.ok(!('booking' in out.bookmarks), 'the public booking pages are not staff bookmark targets');
});

test('vehicles moved from ADM Facilities to LOG2 and halls are shared with banquets', () => {
    const facilities = read('public/adm/administrative/facilities.php');
    assert.doesNotMatch(facilities, /'Vehicle' => 'Vehicle'/, 'ADM no longer offers vehicles as facilities');
    assert.match(facilities, /fleet\/trips\.php/, 'ADM points staff to LOG2 trips');
    const migration = read('database/migrations/20261128_core1_core2_log2.sql');
    assert.match(migration, /INSERT IGNORE INTO fleet_vehicles[\s\S]+FROM facilities WHERE type = 'Vehicle'/, 'existing vehicles are copied to the fleet');
    assert.match(read('public/core2/restaurant/banquets.php'), /INSERT INTO facility_reservations/, 'a confirmed banquet books the hall in ADM Facilities');
    assert.match(read('app/Support/core2/core2.php'), /FROM facility_reservations r WHERE r\.facility_id = \? AND r\.status = 'Approved'/, 'banquets check the same ADM bookings for clashes');
});
