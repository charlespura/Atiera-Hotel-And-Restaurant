const assert = require('node:assert/strict');
const { spawnSync } = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const xamppCgi = '/Applications/XAMPP/xamppfiles/bin/php-cgi';
const phpCgi = process.env.PHP_CGI_BINARY || (fs.existsSync(xamppCgi) ? xamppCgi : 'php-cgi');

function request(t, page, { session = '', prefix = '/AtieraHotelAndRestaurant', method = 'GET' } = {}) {
    const directory = fs.mkdtempSync(path.join(os.tmpdir(), 'hr-native-auth-'));
    try {
        fs.writeFileSync(path.join(directory, 'sess_nativeauthtest'), session);
        const response = spawnSync(phpCgi, ['-d', 'session.save_path=' + directory, '-d', 'session.serialize_handler=php'], {
            encoding: 'utf8',
            input: method === 'POST' ? 'action=approve' : '',
            env: {
                ...process.env,
                REDIRECT_STATUS: '200', GATEWAY_INTERFACE: 'CGI/1.1', SERVER_PROTOCOL: 'HTTP/1.1',
                REQUEST_METHOD: method, SCRIPT_FILENAME: path.join(root, 'public', page), SCRIPT_NAME: prefix + '/' + page,
                DOCUMENT_ROOT: prefix ? path.dirname(root) : path.join(root, 'public'),
                HTTP_COOKIE: 'PHPSESSID=nativeauthtest',
                CONTENT_TYPE: 'application/x-www-form-urlencoded', CONTENT_LENGTH: method === 'POST' ? '14' : '0'
            }
        });
        if (response.error?.code === 'ENOENT') {
            t.skip('PHP CGI is unavailable.');
            return null;
        }
        assert.equal(response.status, 0, response.stderr || response.stdout);
        assert.equal(response.stderr, '');
        const [headers, ...body] = response.stdout.split(/\r?\n\r?\n/);
        return { headers, body: body.join('\n\n') };
    } finally {
        fs.rmSync(directory, { recursive: true, force: true });
    }
}

test('native module pages redirect guests before database code or document output', t => {
    for (const page of ['timesheet/employee_dashboard.php', 'employee/employee.php', 'claims/viewAssignClaim.php', 'leave/leaveType.php', 'user/profile.php']) {
        const response = request(t, page);
        if (!response) return;
        assert.match(response.headers, /^Status: 302/m);
        assert.match(response.headers, /^Location: \/AtieraHotelAndRestaurant\/index\.php\r?$/m);
        assert.equal(response.body, '', page + ' must not render protected content or database errors');
    }
});

test('a missing employee identity is rejected before a native POST can run', t => {
    const response = request(t, 'claims/claims.php', { method: 'POST', session: 'user_id|s:4:"test";' });
    if (!response) return;
    assert.match(response.headers, /^Location: \/AtieraHotelAndRestaurant\/index\.php\r?$/m);
    assert.equal(response.body, '');
});

test('expired native sessions retain the timeout redirect at document-root installations', t => {
    const expired = Math.floor(Date.now() / 1000) - 4000; // over the 60-minute maximum, whatever the Super Admin set
    const response = request(t, 'timesheet/timesheet.php', {
        prefix: '', session: `user_id|s:4:"test";employee_id|s:4:"test";last_activity|i:${expired};`
    });
    if (!response) return;
    assert.match(response.headers, /^Location: \/index\.php\?timeout=\d+\r?$/m);
    assert.equal(response.body, '');
});
