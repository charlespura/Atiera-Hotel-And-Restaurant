// Form token (CSRF) guard: app/Support/system/csrf-guard.php, wired into bootstrap/app.php and app/Support/system/audit-request.php.
const assert = require('node:assert/strict');
const { spawnSync, execFileSync } = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { pageEnv } = require('./support/page-env.cjs');
const test = require('node:test');
const { readPage } = require('./support/page-source.cjs');

const root = path.resolve(__dirname, '..');
const xamppCgi = '/Applications/XAMPP/xamppfiles/bin/php-cgi';
const phpCgi = process.env.PHP_CGI_BINARY || (fs.existsSync(xamppCgi) ? xamppCgi : 'php-cgi');
const xamppPhp = '/Applications/XAMPP/xamppfiles/bin/php';
const php = process.env.PHP_BINARY || (fs.existsSync(xamppPhp) ? xamppPhp : 'php');
const TOKEN = 'a'.repeat(64);
const SIGNED_IN = `user_id|s:9:"csrf-test";employee_id|s:9:"csrf-test";hr_csrf|s:64:"${TOKEN}";rbac_loaded|b:1;roles|s:8:"Employee";`;

function request(t, page, { method = 'POST', session = SIGNED_IN, cookie = true, body = '', headers = {}, ini = [], query = '' } = {}) {
    const directory = fs.mkdtempSync(path.join(os.tmpdir(), 'hr-csrf-'));
    try {
        const sessionFile = path.join(directory, 'sess_csrfguardtest');
        fs.writeFileSync(sessionFile, session);
        const extra = Object.fromEntries(Object.entries(headers).map(([k, v]) => ['HTTP_' + k.toUpperCase().replace(/-/g, '_'), v]));
        const response = spawnSync(phpCgi, ['-d', 'session.save_path=' + directory, '-d', 'session.serialize_handler=php', ...ini.flatMap(v => ['-d', v])], {
            encoding: 'utf8',
            input: body,
            env: {
                ...process.env, ...extra,
                HR3_AUDIT_DISABLED: '1',
                REDIRECT_STATUS: '200', GATEWAY_INTERFACE: 'CGI/1.1', SERVER_PROTOCOL: 'HTTP/1.1', REQUEST_METHOD: method,
                ...pageEnv(page),
                REQUEST_URI: '/AtieraHotelAndRestaurant/' + page + (query ? '?' + query : ''), QUERY_STRING: query,
                DOCUMENT_ROOT: path.dirname(root), HTTP_HOST: 'localhost', SERVER_NAME: 'localhost', SERVER_PORT: '80',
                HTTP_COOKIE: cookie ? 'PHPSESSID=csrfguardtest' : '',
                CONTENT_TYPE: 'application/x-www-form-urlencoded', CONTENT_LENGTH: String(Buffer.byteLength(body))
            }
        });
        if (response.error?.code === 'ENOENT') {
            t.skip('PHP CGI is unavailable.');
            return null;
        }
        const split = response.stdout.search(/\r?\n\r?\n/);
        const head = response.stdout.slice(0, split);
        const text = response.stdout.slice(split).replace(/^\r?\n\r?\n/, '');
        return {
            status: Number((head.match(/^Status: (\d+)/m) || [, 200])[1]),
            location: (head.match(/^Location: (.*)$/m) || [, ''])[1].trim(),
            head, text, stderr: response.stderr,
            sessionAfter: fs.existsSync(sessionFile) ? fs.readFileSync(sessionFile, 'utf8') : ''
        };
    } finally {
        fs.rmSync(directory, { recursive: true, force: true });
    }
}

const refusedByGuard = r => /This page expired|"reason":"csrf"/.test(r.text);

test('a signed-in form submit without the token is refused with a page, before the endpoint runs', t => {
    const r = request(t, 'shared/employee/delete-employee.php', { body: 'confirm=yes&id=E-1', headers: { 'Sec-Fetch-Mode': 'navigate' } });
    if (!r) return;
    assert.equal(r.status, 403);
    assert.equal(r.location, '', 'the endpoint must not run');
    assert.match(r.text, /<h1>This page expired<\/h1>/);
    assert.match(r.text, /nothing was saved/);
});

test('a script request without the token, or with a wrong one, gets a JSON refusal', t => {
    for (const headers of [{ 'Sec-Fetch-Mode': 'cors' }, { 'Sec-Fetch-Mode': 'cors', 'X-CSRF-Token': 'b'.repeat(64) }, { 'X-Requested-With': 'XMLHttpRequest' }]) {
        const r = request(t, 'shared/employee/delete-employee.php', { body: 'confirm=yes&id=E-1', headers });
        if (!r) return;
        assert.equal(r.status, 403, JSON.stringify(headers));
        assert.match(r.head, /^Content-Type: application\/json/m);
        const json = JSON.parse(r.text);
        assert.equal(json.success, false);
        assert.equal(json.reason, 'csrf');
        assert.match(json.message, /expired/);
    }
});

test('the token is accepted from the _token field or the X-CSRF-Token header, and the old endpoint still starts its session', t => {
    for (const variant of [{ body: `_token=${TOKEN}&confirm=no` }, { body: 'confirm=no', headers: { 'X-CSRF-Token': TOKEN } }]) {
        const r = request(t, 'shared/employee/delete-employee.php', variant);
        if (!r) return;
        assert.ok(!refusedByGuard(r), r.text.slice(0, 300));
        // delete-employee.php calls session_start() itself right after the guard read the session.
        assert.doesNotMatch(r.text + r.stderr, /session_start|session is already active/i);
        // The request reached the endpoint's own checks: this test user has no employee.edit permission.
        assert.match(r.text, /do not have permission/);
    }
});

test('GET requests and requests without a staff session are not checked', t => {
    const get = request(t, 'shared/employee/delete-employee.php', { method: 'GET', query: 'id=E-1&confirm=yes' });
    if (!get) return;
    assert.ok(!refusedByGuard(get));
    assert.match(get.text, /do not have permission|Access denied/, 'GET reaches the endpoint, whose own permission check applies');

    const signedOut = request(t, 'shared/employee/delete-employee.php', { cookie: false, body: 'confirm=yes&id=E-1' });
    assert.ok(!refusedByGuard(signedOut));
    assert.match(signedOut.location, /employee\.php$/);

    const noUser = request(t, 'shared/employee/delete-employee.php', { session: `hr_csrf|s:64:"${TOKEN}";`, body: 'confirm=yes&id=E-1' });
    assert.ok(!refusedByGuard(noUser), 'sign-in flows without a user check their own codes');
});

test('an upload over post_max_size explains the size instead of "expired"', t => {
    const body = 'file=' + 'x'.repeat(4096);
    const r = request(t, 'shared/employee/delete-employee.php', { body, ini: ['post_max_size=1K'], headers: { 'Sec-Fetch-Mode': 'navigate' } });
    if (!r) return;
    assert.equal(r.status, 413);
    assert.match(r.text, /too large/);
});

test('sign-out: a link only asks, and a POST needs the token', t => {
    const ask = request(t, 'logout.php', { method: 'GET' });
    if (!ask) return;
    assert.equal(ask.status, 200);
    assert.match(ask.text, /<h1>Sign out\?<\/h1>/);
    assert.match(ask.text, new RegExp(`<form method="post" action="[^"]*/logout\\.php"><input type="hidden" name="_token" value="${TOKEN}">`));
    assert.match(ask.sessionAfter, /user_id\|s:9:"csrf-test"/, 'opening the link must not sign out');

    const forged = request(t, 'logout.php', { body: '', headers: { 'Sec-Fetch-Mode': 'navigate' } });
    assert.equal(forged.status, 403);
    assert.match(forged.sessionAfter, /user_id\|s:9:"csrf-test"/, 'a POST without the token must not sign out');

    const gone = request(t, 'logout.php', { method: 'GET', session: '', query: 'timeout=1' });
    assert.match(gone.location, /index\.php\?timeout=1$/, 'an ended session goes straight to the sign-in page');
});

test('pages with their own token are the only exemptions', () => {
    const out = execFileSync(php, ['-r', `
        require getenv('HR_ROOT') . '/app/Support/system/csrf-guard.php';
        $pages = ['booking/index.php', 'careers/apply.php', 'api/chatbot.php', 'api/chatbot-api.php',
                  'bookingx.php', 'api/chatbot.php.bak', 'shared/employee/delete-employee.php', 'logout.php', ''];
        echo json_encode(array_map('app_csrf_is_exempt', array_combine($pages, $pages)));
    `], { encoding: 'utf8', env: { ...process.env, HR_ROOT: root } });
    assert.deepEqual(JSON.parse(out), {
        'booking/index.php': true, 'careers/apply.php': true, 'api/chatbot.php': true, 'api/chatbot-api.php': true,
        'bookingx.php': false, 'api/chatbot.php.bak': false, 'shared/employee/delete-employee.php': false, 'logout.php': false, '': false
    });
});

function publicPhpFiles(directory = path.join(root, 'public')) {
    return fs.readdirSync(directory, { withFileTypes: true }).flatMap(entry => {
        const full = path.join(directory, entry.name);
        if (entry.isDirectory()) return publicPhpFiles(full);
        return entry.name.endsWith('.php') ? [full] : [];
    });
}

test('every endpoint that accepts a POST loads the guard', () => {
    const missing = publicPhpFiles().filter(file => {
        const source = fs.readFileSync(file, 'utf8');
        return /\$_POST|REQUEST_METHOD[^;]*POST|php:\/\/input|hr_is_post\(\)/.test(source)
            && !/bootstrap\/app\.php|audit-request\.php/.test(source);
    }).map(file => path.relative(path.join(root, 'public'), file));
    assert.deepEqual(missing, [], 'load bootstrap/app.php or app/Support/system/audit-request.php');
});

test('no page deletes or disconnects from a link (GET) any more', () => {
    // Pages split into controller and view (docs/architecture.md) keep their code outside public/.
    const pageCode = [...publicPhpFiles(), ...publicPhpFiles(path.join(root, 'app/Http/Controllers')), ...publicPhpFiles(path.join(root, 'resources/views'))];
    const offenders = pageCode.flatMap(file => {
        const source = fs.readFileSync(file, 'utf8');
        return /\$_GET\[['"](delete|delete_id|disconnect|ids)['"]\]/.test(source) ? [path.relative(root, file)] : [];
    });
    assert.deepEqual(offenders, []);
    // The confirm buttons post instead: a data-hr-post link, or a POST form carrying the record id
    // (assets/js/csrf.js adds the form token to both).
    const postsDelete = /data-hr-post|<form method="POST"[^>]*>\s*<input type="hidden" name="(delete|delete_id)"|<form method="post"[^>]*><\?= hr_csrf_field\(\) \?><input type="hidden" name="action" value="delete">|<form method="post"[^>]*>[\s\S]*?<\?= hr_csrf_field\(\) \?>[\s\S]*?<input type="hidden" name="action" value="remove">[\s\S]*?<input type="hidden" name="type_id"/;
    for (const page of ['shared/employee/position-type.php', 'shared/employee/department-type.php', 'shared/user/user-profile.php', 'shared/user/role-type.php',
        'hr3/time-check/set-office-location.php', 'hr3/leave/leave-type.php', 'hr3/leave/employee-leave-balance.php',
        'hr3/claims/expenses-type.php', 'shared/settings/configurable-types.php', 'shared/user/setting.php']) {
        assert.match(readPage(page), postsDelete, page);
    }
    assert.match(readPage('hr3/leave/employee-leave-balance.php'),
        /if \(hr_is_post\(\)\) \{\s*hr_csrf_check\(\);[\s\S]*\$action === 'delete'/, 'leave balances are deleted only by POST');
    assert.match(readPage('shared/employee/employee.php'), /HR3Csrf\.post\("delete-employee\.php"/);
});
