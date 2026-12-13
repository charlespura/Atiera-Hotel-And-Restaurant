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

test('jQuery and DataTables come from the shared vendored copies, never a CDN tag in a page', () => {
    for (const file of ['public/assets/vendor/jquery/jquery-3.7.1.min.js', 'public/assets/vendor/datatables/js/dataTables-2.3.8.min.js',
        'public/assets/vendor/datatables/css/dataTables-2.3.8.min.css', 'public/assets/js/datatables.js']) {
        assert.ok(fs.statSync(path.join(root, file)).size > 0, file);
    }
    const offenders = [...files('resources/views', /\.php$/), ...files('resources/js', /\.(tsx?|jsx?)$/)]
        .filter(file => /code\.jquery\.com\/jquery|cdn\.datatables\.net/.test(read(file)));
    assert.deepEqual(offenders, [], 'a second jQuery would replace the shared one and drop the DataTables plugin');
});

test('the DataTables setup script keeps the rules that protect forms, grids and page-owned tables', () => {
    const script = read('public/assets/js/datatables.js');
    assert.match(script, /data-no-datatable/);
    assert.match(script, /destroy: true/, "a page's own init replaces the automatic one");
    assert.match(script, /order: \[\]/, "the server's order is kept until a column is clicked");
    assert.match(script, /closest\('form'\)/, 'tables inside one big form stay plain');
    assert.match(script, /hr:page-dispose/, 'tables are released when the page is left');
});

test('the guest website loads nothing from other sites and ships its own fonts and photos', () => {
    const sources = [...files('resources/views/booking', /\.php$/), 'public/assets/css/site.css', 'public/assets/js/site.js'].map(read).join('\n');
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
    const js = read('public/assets/js/kiosk.js');
    assert.doesNotMatch(js, /json\.reply\s*\+|innerHTML\s*=\s*json/);
    assert.match(js, /esc\(m\.text\)/, 'chat bubbles are escaped');
});

test('the live office floor waits 12 seconds and keeps viewing out of the activity list', () => {
    const js = read('public/assets/js/live-office.js');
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
