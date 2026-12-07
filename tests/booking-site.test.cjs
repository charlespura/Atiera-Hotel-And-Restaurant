// Guest website (/booking/): public forms, photo safety, table times, staff pages and registration (offline, no database).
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

test('every guest form is protected: form token, bot trap, rate limit, no staff login', () => {
    const page = read('public/booking/index.php');
    assert.doesNotMatch(page, /bootstrap\/app\.php/, 'guests never need a staff login');
    assert.match(page, /app\/Support\/system\/audit-request\.php/, 'the guest pages are in the audit trail');
    assert.match(page, /if \(hr_is_post\(\)\) \{\s*hr_csrf_check\(\);/, 'the form token is checked first');
    for (const key of ['booking_request', 'table_request', 'booking_lookup']) {
        assert.match(page, new RegExp(`booking_rate_limited\\('${key}'`), `${key} is rate-limited`);
    }
    assert.equal((page.match(/name="website"/g) || []).length, 2, 'both request forms have the hidden bot field');
    assert.equal((page.match(/hr_in\('website'\) !== ''/g) || []).length, 2, 'both request handlers refuse a filled bot field');
    assert.match(page, /'Online', 'Request'/, 'room requests wait for the front desk');
    assert.match(page, /'Requested', 'Online'/, 'table requests wait for the restaurant');
    assert.match(page, /in_array\(\$time, site_table_slots\(\$outlet\), true\)/, 'only the outlet\'s own half-hour times are accepted');
    assert.match(page, /takes_bookings = 1/, 'only outlets that take bookings accept table requests');
    assert.match(page, /WHERE b\.booking_no = \? AND b\.email = \?/, 'a table request is looked up with its reference and email together');
});

test('uploaded photos are re-encoded and only registered photos are served', () => {
    const site = read('app/Support/core1/site.php');
    assert.match(site, /hr_store_upload\(\$upload, 'site', \['jpg', 'jpeg', 'png'\]/, 'only JPG and PNG uploads, through the shared upload checks');
    assert.match(site, /imagejpeg\(\$image, hr_private_path\(\$target\), 82\)/, 'every upload is re-encoded, which drops camera data such as GPS');
    assert.match(site, /\$size\[0\] < 800 \|\| \$size\[1\] < 500/, 'tiny images are refused');
    assert.match(site, /unlink\(\$file\); \/\/ rejected: keep nothing/, 'a refused upload leaves no file behind');
    const sender = read('public/booking/photo.php');
    assert.match(sender, /preg_match\('~\^site\/\\d\{4\}\/\[a-f0-9\]\{32\}\\\.jpg\$~', \$file\)/, 'the photo name must be a stored site photo');
    assert.match(sender, /SELECT 1 FROM site_photos WHERE file = \?/, 'and registered in site_photos');
    assert.match(sender, /X-Content-Type-Options: nosniff/);
    for (const [file, owner] of [['public/core1/hotel/rooms.php', 'room_type'], ['public/core2/restaurant/menu.php', 'outlet'], ['public/core1/hotel/website.php', 'site']]) {
        const source = read(file);
        assert.match(source, new RegExp(`site_photo_action\\('${owner}'`), `${file} handles its own photos`);
        assert.ok(source.indexOf('hr_require') < source.indexOf('site_photo_action('), `${file} checks the permission before changing photos`);
    }
});

test('table times run from opening to an hour before closing, in half hours', (t) => {
    const out = runPhp(t, `
        define('APP_ROOT', getenv('HR_TEST_ROOT'));
        require APP_ROOT . '/bootstrap/paths.php';
        require APP_ROOT . '/app/Support/core1/site.php';
        $main = ['opens_at' => '06:30:00', 'closes_at' => '22:00:00'];
        $bar = ['opens_at' => '10:15:00', 'closes_at' => '23:59:00'];
        $allDay = ['opens_at' => '00:00:00', 'closes_at' => '23:59:00'];
        echo json_encode(['main' => site_table_slots($main), 'bar' => site_table_slots($bar), 'none' => site_table_slots(['opens_at' => null, 'closes_at' => null]),
            'hours' => [site_hours($main), site_hours($bar), site_hours($allDay)], 'url' => site_photo_url('asset:room-suite-1.jpg'), 'upload' => site_photo_url('site/2026/' . str_repeat('a', 32) . '.jpg')]);`);
    if (!out) return;
    assert.equal(out.main[0], '06:30');
    assert.equal(out.main.at(-1), '21:00', 'last table an hour before closing');
    assert.equal(out.bar[0], '10:30', 'the first time is rounded up to the next half hour');
    assert.equal(out.bar.at(-1), '22:30');
    assert.deepEqual(out.none, []);
    assert.deepEqual(out.hours, ['6:30 AM – 10:00 PM', '10:15 AM – midnight', 'Open 24 hours']);
    assert.match(out.url, /\/assets\/site\/photos\/room-suite-1\.jpg$/);
    assert.match(out.upload, /\/booking\/photo\.php\?f=site%2F2026%2Fa{32}\.jpg$/);
});

test('staff review online table requests in CORE2 and edit the website in CORE1', () => {
    const tables = read('public/core2/restaurant/tables.php');
    assert.match(tables, /hr_require\('table\.manage'\);/);
    assert.match(tables, /WHERE b\.booking_id = \? AND b\.status = 'Requested'/, 'only waiting requests can be confirmed or declined');
    assert.match(tables, /Write a short note for the guest/, 'a decline needs a note for the guest');
    assert.match(tables, /ABS\(TIMESTAMPDIFF\(MINUTE, reserved_at, \?\)\) < 120/, 'a confirmed table is checked for clashes');
    const website = read('public/core1/hotel/website.php');
    assert.match(website, /hr_require\('room\.manage'\);/);
    assert.match(website, /'site_info_is_sample' => '0'/, 'saving the details clears the sample flag');
    assert.match(website, /FILTER_VALIDATE_EMAIL/);
    const migration = read('database/migrations/20261129_booking_site.sql');
    assert.match(migration, /CREATE TABLE IF NOT EXISTS site_photos/);
    assert.match(migration, /MODIFY status enum\('Requested','Booked','Seated','Cancelled','No-show'\)/);
    for (const column of ['email', 'source', 'review_note']) assert.match(migration, new RegExp(`ADD COLUMN IF NOT EXISTS ${column}\\b`));
    for (const column of ['description', 'opens_at', 'closes_at', 'show_online', 'takes_bookings']) assert.match(migration, new RegExp(`ADD COLUMN IF NOT EXISTS ${column}\\b`));
    for (const asset of migration.matchAll(/'asset:([a-z0-9-]+\.jpg)'/g)) {
        assert.ok(fs.existsSync(path.join(root, 'public/assets/site/photos', asset[1])), `${asset[1]} is shipped`);
    }
});

test('the guest website loads nothing from other sites and ships its own fonts and photos', () => {
    const sources = ['public/booking/index.php', 'app/Support/core1/booking.php', 'public/assets/css/site.css', 'public/assets/js/site.js'].map(read).join('\n');
    assert.doesNotMatch(sources, /fonts\.googleapis|fonts\.gstatic|unsplash\.com|cdn\./, 'no third-party requests when a guest opens the page');
    for (const font of ['fraunces.woff2', 'fraunces-italic.woff2', 'manrope.woff2']) {
        assert.ok(fs.existsSync(path.join(root, 'public/assets/site/fonts', font)), `${font} is self-hosted`);
    }
    for (const set of ['standard', 'deluxe', 'suite']) {
        for (const n of [1, 2]) assert.ok(fs.existsSync(path.join(root, `public/assets/site/photos/room-${set}-${n}.jpg`)), `sample ${set} photo ${n}`);
    }
    assert.match(read('docs/booking-site.md'), /Unsplash License/, 'photo sources and licence are recorded');
});

test('the Website page is in the sidebar, the module tabs, the bookmarks and search', (t) => {
    const out = runPhp(t, `
        define('APP_ROOT', getenv('HR_TEST_ROOT'));
        require APP_ROOT . '/bootstrap/paths.php';
        require APP_ROOT . '/app/Support/system/hr.php';
        require_once APP_ROOT . '/app/Support/system/hr-pages.php';
        echo json_encode(['tabs' => array_column(hr_module_tabs_config()['hotel'][1], 0), 'bookmarks' => app_navigation_pages()['core1/hotel'], 'search' => hr_module_pages()['website'] ?? null]);`);
    if (!out) return;
    assert.ok(out.tabs.includes('/core1/hotel/website.php'));
    assert.ok(out.bookmarks.includes('website'));
    assert.ok(out.search);
    assert.ok(read('resources/views/layouts/navigation.php').includes("'/core1/hotel/website.php'"));
    assert.ok(read('app/Support/shared/notification-scope.php').includes("'rest_table_bookings' => ['/core2/restaurant/tables.php']"), 'table request notifications open CORE2 Tables');
});

test('guest mobile numbers accept Philippine and international formats and are saved as +63…', (t) => {
    const out = runPhp(t, `
        define('APP_ROOT', getenv('HR_TEST_ROOT'));
        require APP_ROOT . '/bootstrap/paths.php';
        require APP_ROOT . '/app/Support/core1/booking.php';
        $cases = ['09171234567', '+639171234567', '+63 917-123-4567', '(0917) 123 4567', '+14155550123', '+447911123456',
                  '+12345678901', '+0917123456', '0917123456', '091712345678', '+63917123456', '+6328123456', '+1234567', 'abc', ''];
        echo json_encode(array_map('booking_mobile_normalize', array_combine($cases, $cases)));`);
    if (!out) return;
    assert.equal(out['09171234567'], '+639171234567', 'a local 09… number is saved in international format');
    assert.equal(out['+639171234567'], '+639171234567');
    assert.equal(out['+63 917-123-4567'], '+639171234567', 'spaces and dashes are ignored');
    assert.equal(out['(0917) 123 4567'], '+639171234567');
    assert.equal(out['+14155550123'], '+14155550123', 'a number abroad keeps its country code');
    assert.equal(out['+447911123456'], '+447911123456');
    for (const bad of ['+0917123456', '0917123456', '091712345678', '+63917123456', '+6328123456', '+1234567', 'abc', '']) {
        assert.equal(out[bad], null, `${JSON.stringify(bad)} is rejected`);
    }
    const page = read('public/booking/index.php');
    assert.equal((page.match(/booking_mobile_attrs\(\)/g) || []).length, 2, 'both request forms use the shared mobile field');
    assert.doesNotMatch(page, /exactly 11 digits/);
});

test('a reset link verifies the email, so an account made with someone else\'s address cannot be kept', () => {
    const page = read('public/booking/account.php');
    const forgot = page.slice(page.indexOf("if ($action === 'forgot')"), page.indexOf("if ($action === 'reset')"));
    assert.doesNotMatch(forgot, /booking_customer_send_verification/, 'forgot password sends a reset link even for an unverified account');
    assert.doesNotMatch(page, /reset_expires_at > NOW\(\) AND email_verified_at IS NOT NULL/, 'unverified accounts can use a reset link');
    assert.match(page, /email_verified_at = COALESCE\(email_verified_at, NOW\(\)\)/, 'choosing a password from the emailed link verifies the account');
    assert.match(page, /\$row\['end_time'\] = strtotime\(\$row\['departure'\]\)/, 'a stay in progress is listed with upcoming bookings');
});
