const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const root = path.resolve(__dirname, '../..');
// The checkout folder name is the URL base (GitHub Actions uses the repository name).
const base = '/' + path.basename(root);
const xampp = '/Applications/XAMPP/xamppfiles/bin/php';
const php = fs.existsSync(xampp) ? xampp : 'php';
function prepare(html, documentRoot = path.dirname(root), query = {}, requestPath = base + '/shared/employee/employee.php') {
    return execFileSync(php, ['-r', `
        require getenv('HR_RESPONSE_ROOT') . '/bootstrap/paths.php';
        require APP_ROOT . '/app/System/navigation.php';
        require APP_ROOT . '/app/System/page-response.php';
        $_SERVER = ['DOCUMENT_ROOT'=>getenv('HR_RESPONSE_DOCUMENT_ROOT'), 'REQUEST_URI'=>getenv('HR_RESPONSE_REQUEST_PATH')];
        $_GET = json_decode(getenv('HR_RESPONSE_QUERY'), true);
        echo app_prepare_page_response(base64_decode(getenv('HR_RESPONSE_HTML')));
    `], { encoding: 'utf8', env: { ...process.env, HR_RESPONSE_ROOT: root, HR_RESPONSE_DOCUMENT_ROOT: documentRoot, HR_RESPONSE_HTML: Buffer.from(html).toString('base64'), HR_RESPONSE_QUERY: JSON.stringify(query), HR_RESPONSE_REQUEST_PATH: requestPath } });
}
function shell(head = '', content = '') {
    return '<!doctype html><html><head>' + head + '</head><body class="app-page">' +
        '<!-- hr-persistent-shell:start --><aside id="sidebar">Sidebar</aside>' +
        '<script src="persistent-search.js"></script><script>window.assistantReady = true;</script>' +
        '<style>.persistent-assistant {display:block}</style><!-- hr-persistent-shell:end -->' + content + '</body></html>';
}

test('page response leaves persistent shell scripts and styles executable once', () => {
    const output = prepare(shell('<script src="page-library.js"></script>', '<script>const page = 1;</script>'));
    assert.ok(output.includes('<script src="persistent-search.js"></script>'));
    assert.ok(output.includes('<script>window.assistantReady = true;</script>'));
    assert.ok(output.includes('<style>.persistent-assistant {display:block}</style>'));
    assert.match(output, /<body\b[^>]*\bdata-hr-navigation\b/);
    assert.equal((output.match(/type="application\/x-hr-page"/g) || []).length, 2);
    assert.ok(output.includes('data-hr-src="page-library.js"'));
    assert.ok(output.includes('const page = 1;'));
});

test('page response retains shared scripts and styles while marking page-owned assets', () => {
    const output = prepare(shell('<script src="/AtieraHotelAndRestaurant/assets/js/theme.js?v=5"></script><script src="/AtieraHotelAndRestaurant/assets/js/navigation.js?v=6" defer></script><link rel="stylesheet" href="/AtieraHotelAndRestaurant/assets/css/app.css?v=3"><link rel="stylesheet" href="page.css"><style>.page {color:red}</style>', '<script defer src="local-controller.js"></script>'));
    assert.ok(output.includes('<script src="/AtieraHotelAndRestaurant/assets/js/theme.js?v=5"></script>'));
    assert.ok(output.includes('<script src="/AtieraHotelAndRestaurant/assets/js/navigation.js?v=6" defer></script>'));
    assert.ok(output.includes('<link rel="stylesheet" href="/AtieraHotelAndRestaurant/assets/css/app.css?v=3">'));
    assert.match(output, /<link\b[^>]*\bdata-hr-page-style\b[^>]*href="page\.css"/);
    assert.ok(output.includes('<style data-hr-page-style>.page {color:red}</style>'));
    assert.match(output, /<script type="application\/x-hr-page"[^>]*defer[^>]*data-hr-src="local-controller\.js"/);
});

test('page response preserves JSON data and non-JavaScript script elements byte for byte', () => {
    const json = '<script type="application/json" id="record-data">{"name":"Alexandra","symbols":"<>&"}</script>';
    const template = '<script type="text/template" id="row-template"><button>{{label}}</button></script>';
    const output = prepare(shell(json + template));
    assert.ok(output.includes(json));
    assert.ok(output.includes(template));
    assert.equal((output.match(/id="hr-navigation-options"/g) || []).length, 1);
});

test('page response provides only approved page routes with the correct deployment prefix', () => {
    // The project folder's own name is the prefix (AtieraHotelAndRestaurant under XAMPP, the repository name in CI).
    for (const [documentRoot, prefix] of [[path.dirname(root), '/' + path.basename(root)], [path.join(root, 'public'), '']]) {
        const output = prepare(shell(), documentRoot, {}, prefix + '/shared/employee/employee.php');
        const match = output.match(/<script type="application\/json" id="hr-navigation-options">(.*?)<\/script>/s);
        assert.ok(match);
        const { routes } = JSON.parse(match[1]);
        assert.ok(routes.includes(prefix + '/shared/employee/employee.php'));
        assert.ok(routes.includes(prefix + '/hr3/timesheet/dashboard.php'));
        assert.ok(routes.includes(prefix + '/shared/user/profile.php'));
        assert.ok(!routes.some(route => /delete|api\/|logout|index\.php/.test(route)));
        assert.ok(routes.every(route => route.startsWith(prefix + '/')));
        assert.equal(new Set(routes).size, routes.length);
    }
});

test('standalone pages, JSON responses, and module-script pages retain native document behavior', () => {
    for (const html of ['{"success":true}', '<!doctype html><html><head><title>Login</title></head><body>Login</body></html>', shell('<script type="module" src="special.js"></script>', '<p>Special page</p>')]) {
        assert.equal(prepare(html), html);
    }
});

test('ordinary classic script types and inline handler markup survive response preparation', () => {
    const output = prepare(shell('<script type="text/javascript">const first=1;</script>', '<button onclick="editRecord(\'sample\')" data-ui-action="edit">Edit</button><script type="application/javascript">function editRecord(id) { return first + id; }</script>'));
    assert.equal((output.match(/type="application\/x-hr-page"/g) || []).length, 2);
    assert.ok(output.includes('const first=1;'));
    assert.ok(output.includes('function editRecord(id) { return first + id; }'));
    assert.ok(output.includes('onclick="editRecord(\'sample\')"'));
});

test('action and single-use token responses stay native on their first request', () => {
    const html = shell('<script>window.actionCompleted = true;</script>');
    for (const key of ['delete', 'delete_id', 'action', 'token', 'reset', 'export', 'download_pdf', 'trigger', 'disconnect']) {
        assert.equal(prepare(html, path.dirname(root), { [key]: 'sample' }), html, key);
    }
    assert.match(prepare(html, path.dirname(root), { employee_id: 'sample', department: 'HR3', date_from: '2026-10-01' }), /data-hr-navigation/);
});

test('standalone clock and sign-in routes execute natively even if they include shared navigation', () => {
    const html = shell('<script>window.standaloneReady = true;</script>');
    for (const route of ['/hr3/time-check/clock.php', '/hr3/time-check/clockin.php', '/hr3/time-check/clockin-python.php', '/shared/user/quick-signin.php']) {
        assert.equal(prepare(html, path.dirname(root), {}, base + route), html, route);
    }
});

test('a page outside the navigation routes is sent native, so the browser never loads it a second time', () => {
    // navigation.js would reload such a page natively; that second load ran the page twice and lost its flash messages.
    const html = shell('', '<p>Shift PDF</p>');
    assert.equal(prepare(html, path.dirname(root), {}, base + '/hr3/shift/exportpdf.php'), html); // a real file under public/, not a routed page
    assert.match(prepare(html, path.dirname(root), {}, base + '/shared/employee/employee.php'), /<body\b[^>]*\bdata-hr-navigation\b/);
});
