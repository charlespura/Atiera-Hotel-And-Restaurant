// Ported from legacy/tests/unit (datatables, booking-site, guest-kiosk, live-office, login-security): the browser
// files the Laravel pages still load are shipped here, load nothing from other sites and keep their safety rules.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const root = path.resolve(__dirname, '../..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const files = (dir, pattern) => fs.readdirSync(path.join(root, dir), { recursive: true })
    .map(String).filter(file => pattern.test(file)).map(file => path.join(dir, file));

test('the legacy jQuery and DataTables scripts are gone; the React tables only use the DataTables stylesheet', () => {
    for (const file of ['public/assets/vendor/jquery', 'public/assets/vendor/datatables/js', 'public/assets/js/datatables.js', 'public/assets/js/page-runtime.js']) {
        assert.ok(!fs.existsSync(path.join(root, file)), `${file} was removed`);
    }
    assert.ok(fs.statSync(path.join(root, 'public/assets/vendor/datatables/css/dataTables-2.3.8.min.css')).size > 0);
    const offenders = [...files('resources/views', /\.php$/), ...files('resources/js', /\.(tsx?|jsx?)$/)]
        .filter(file => /code\.jquery\.com\/jquery|cdn\.datatables\.net/.test(read(file)));
    assert.deepEqual(offenders, [], 'no page loads jQuery or DataTables from a CDN');
});

test('the guest website loads nothing from other sites and ships its own fonts and photos', () => {
    const sources = [...files('resources/js/pages/booking', /\.tsx$/), ...files('resources/js/components/booking', /\.tsx$/), 'resources/js/layouts/guest-layout.tsx', 'resources/views/booking/root.blade.php', 'public/assets/css/site.css'].map(read).join('\n');
    assert.doesNotMatch(sources, /fonts\.googleapis|fonts\.gstatic|unsplash\.com|cdn\./, 'no third-party requests when a guest opens the page');
    for (const font of ['fraunces.woff2', 'fraunces-italic.woff2', 'manrope.woff2']) {
        assert.ok(fs.existsSync(path.join(root, 'public/assets/site/fonts', font)), `${font} is self-hosted`);
    }
    for (const set of ['standard', 'deluxe', 'suite']) {
        for (const n of [1, 2]) assert.ok(fs.existsSync(path.join(root, `public/assets/site/photos/room-${set}-${n}.jpg`)), `sample ${set} photo ${n}`);
    }
    for (const asset of read('database/migrations/20261129_booking_site.sql').matchAll(/'asset:([a-z0-9-]+\.jpg)'/g)) {
        assert.ok(fs.existsSync(path.join(root, 'public/assets/site/photos', asset[1])), `${asset[1]} is shipped`);
    }
});

test('the guest kiosk never inserts AI text as HTML', () => {
    assert.ok(!fs.existsSync(path.join(root, 'public/assets/js/kiosk.js')), 'the old kiosk script is gone');
    for (const file of [...files('resources/js/components/kiosk', /\.tsx?$/), 'resources/js/pages/kiosk/guest.tsx']) {
        assert.doesNotMatch(read(file), /dangerouslySetInnerHTML|innerHTML/, `${file} renders text, not HTML`);
    }
    assert.match(read('resources/js/components/kiosk/assistant.tsx'), /\{m\.text\}/, 'chat bubbles are React text');
});

test('the live office floor waits 12 seconds and keeps viewing out of the activity list', () => {
    const js = read('resources/js/lib/live-office.js');
    assert.match(js, /const VIEW_SETTLE = 12;/);
    assert.match(js, /const PRIORITY = \{ idle: 0, demo: 1, view: 1\.2, exit: 1\.5, live: 2 \};/);
    assert.match(js, /if \(v && v\.age < VIEW_SETTLE\) continue;/, 'a quick click-through moves nobody');
    const viewing = js.slice(js.indexOf('function startViewing'), js.indexOf('let pollTimer'));
    assert.doesNotMatch(viewing, /\blog\(/, 'viewing is not written to the activity list');
    assert.doesNotMatch(viewing, /liveCount|liveToday/, 'viewing does not count as a live action');
});

test('QR sign-in codes are drawn and read on the page, never by an outside service', () => {
    assert.ok(fs.existsSync(path.join(root, 'public/assets/vendor/qrcode/qrcode-generator.js')));
    assert.ok(fs.existsSync(path.join(root, 'public/assets/vendor/jsqr/jsQR.js')));
    const offenders = [...files('resources', /\.(php|tsx?|jsx?)$/), ...files('app', /\.php$/), ...files('public/assets/js', /\.js$/)]
        .filter(file => /api\.qrserver\.com|chart\.googleapis\.com/.test(read(file)));
    assert.deepEqual(offenders, []);
});
