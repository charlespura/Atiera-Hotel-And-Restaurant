const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { pageEnv } = require('../support/page-env.cjs');
const { spawnSync } = require('node:child_process');
const test = require('node:test');

const root = path.resolve(__dirname, '../..');
const xampp = '/Applications/XAMPP/bin/php';
const php = process.env.PHP_BINARY || (fs.existsSync(xampp) ? xampp : 'php');
const cgi = process.env.PHP_CGI_BINARY || (fs.existsSync(xampp + '-cgi') ? xampp + '-cgi' : 'php-cgi');

test('native navigation preserves filters and rejects untrusted legacy destinations offline', () => {
    const result = spawnSync(php, [path.join(__dirname, '../php/navigation-offline.php')], { encoding: 'utf8' });
    assert.equal(result.status, 0, result.stderr || result.stdout);
    assert.equal(result.stderr, '');
    assert.match(result.stdout, /Offline navigation checks passed: \d+/);
});

function request(t, { method = 'GET', page, prefix = '/AtieraHotelAndRestaurant' } = {}) {
    const result = spawnSync(cgi, [], {
        encoding: 'utf8',
        input: method === 'POST' ? 'action=approve' : '',
        env: {
            ...process.env,
            REDIRECT_STATUS: '200', GATEWAY_INTERFACE: 'CGI/1.1', SERVER_PROTOCOL: 'HTTP/1.1',
            REQUEST_METHOD: method, ...pageEnv('app-shell.php', prefix, page === undefined ? '' : new URLSearchParams({ page }).toString()),
            DOCUMENT_ROOT: prefix ? path.dirname(root) : path.join(root, 'public'),
            QUERY_STRING: page === undefined ? '' : new URLSearchParams({ page }).toString(),
            CONTENT_TYPE: 'application/x-www-form-urlencoded', CONTENT_LENGTH: method === 'POST' ? '14' : '0'
        }
    });
    if (result.error?.code === 'ENOENT') {
        t.skip('PHP CGI is unavailable; standalone resolver tests still run.');
        return null;
    }
    assert.equal(result.status, 0, result.stderr || result.stdout);
    assert.equal(result.stderr, '');
    const [headers, ...body] = result.stdout.split(/\r?\n\r?\n/);
    return { headers, body: body.join('\n\n') };
}

test('legacy shell sends an HTTP 302 to the native page without rendering a document', t => {
    const response = request(t, { page: '/AtieraHotelAndRestaurant/hr3/claims/claims.php?status=pending&embed=1#requests' });
    if (!response) return;
    assert.match(response.headers, /^Status: 302/m);
    assert.match(response.headers, /^Location: \/AtieraHotelAndRestaurant\/hr3\/claims\/claims.php\?status=pending#requests\r?$/m);
    assert.equal(response.body, '');
});

test('legacy shell defaults to the dashboard when hosted at the document root', t => {
    const response = request(t, { prefix: '' });
    if (!response) return;
    assert.match(response.headers, /^Status: 302/m);
    assert.match(response.headers, /^Location: \/hr3\/timesheet\/dashboard.php\r?$/m);
    assert.equal(response.body, '');
});

test('legacy shell handles standalone clock-in bookmarks directly', t => {
    // The kiosk is clockin-python.php (the old Face++ clockin.php only redirects there).
    const response = request(t, { page: '/AtieraHotelAndRestaurant/hr3/time-check/clockinPython?embed=1&station=lobby' });
    if (!response) return;
    assert.match(response.headers, /^Location: \/AtieraHotelAndRestaurant\/hr3\/time-check\/clockin-python.php\?station=lobby\r?$/m);
    assert.equal(response.body, '');
});

test('legacy shell rejects POST without converting or redirecting form data', t => {
    const response = request(t, { method: 'POST', page: '/hr3/claims/claims.php' });
    if (!response) return;
    assert.match(response.headers, /^Status: 405/m);
    assert.match(response.headers, /^Allow: GET, HEAD\r?$/m);
    assert.doesNotMatch(response.headers, /^Location:/m);
    assert.equal(response.body, 'Open the module page directly before submitting this form.');
});
