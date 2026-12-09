// public/router.php and app/Http/routes.php: every staff page is an address in the route list, run by one router.
const assert = require('node:assert/strict');
const { spawnSync } = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const test = require('node:test');
const { readSource, routes } = require('../support/page-source.cjs');
const redirectList = Object.fromEntries([...fs.readFileSync(path.join(path.resolve(__dirname, '../..'), 'app/Http/redirects.php'), 'utf8')
    .matchAll(/^\s*'([\w/.-]+\.php)' => '([^']+)',$/gm)].map(m => [m[1], m[2]]));

const root = path.resolve(__dirname, '../..');
const xamppCgi = '/Applications/XAMPP/xamppfiles/bin/php-cgi';
const phpCgi = process.env.PHP_CGI_BINARY || (fs.existsSync(xamppCgi) ? xamppCgi : 'php-cgi');

test('every route is a department page with an existing controller, and no page file is left behind', () => {
    const departments = /^(?:hr[1-4]|adm|core[12]|log[12]|fin|shared)\/[a-z0-9]+(?:-[a-z0-9]+)*\/[a-z0-9]+(?:-[a-z0-9]+)*\.php$/; // kebab-case
    const sitePages = ['logout.php', 'not-found.php', 'app-shell.php', 'fullscreen.php', 'skill-and-technology.php', 'chatbot.php',
        'get-chat-history.php', 'save-chat-history.php', 'api/chatbot.php'];
    assert.ok(Object.keys(routes).length >= 150, 'the route list is read');
    for (const page of sitePages) assert.ok(routes[page], `${page} is routed`);
    for (const [page, controller] of Object.entries(routes)) {
        assert.ok(departments.test(page) || sitePages.includes(page), `${page} sits in a department folder or is a known site page`);
        assert.ok(fs.existsSync(path.join(root, 'app/Http/Controllers', controller)), `${page}: controller ${controller} exists`);
        assert.equal(fs.existsSync(path.join(root, 'public', page)), false, `${page} is routed, so no file may shadow it`);
    }
    const htaccess = fs.readFileSync(path.join(root, 'public/.htaccess'), 'utf8').replace(/\r\n/g, '\n');
    assert.match(htaccess, /RewriteCond %\{REQUEST_FILENAME\} !-f\nRewriteRule \\\.php\$ router\.php \[L\]/);
    assert.ok(fs.existsSync(path.join(root, 'public/index.php')), 'the sign-in page stays a real file (the bare site address)');
    const top = fs.readdirSync(path.join(root, 'public')).filter(name => name.endsWith('.php')).sort();
    assert.deepEqual(top, ['index.php', 'router.php'], 'no other page file at the top of public/');
});

test('every department page keeps the sidebar: it is listed in app_navigation_pages()', () => {
    // A routed page missing from app/System/navigation.php reloads fully, so the sidebar jumps back to the top.
    const source = fs.readFileSync(path.join(root, 'app/System/navigation.php'), 'utf8');
    const body = source.slice(source.indexOf('function app_navigation_pages()'));
    const listed = new Set();
    for (const [, folder, pages] of body.slice(0, body.indexOf('\n}')).matchAll(/'([\w/-]+)' => \[([^\]]*)\]/g)) {
        for (const [, page] of pages.matchAll(/'([\w-]+)'/g)) listed.add(`${folder}/${page}.php`);
    }
    assert.ok(listed.has('core1/hotel/lost-found.php'), 'the list is read');
    const missing = Object.keys(routes).filter(page => page.includes('/') && !page.startsWith('api/') && !listed.has(page));
    assert.deepEqual(missing, [], 'add these pages to app_navigation_pages() in app/System/navigation.php');
});

test('the router answers 404 for unknown, invented and traversal addresses without signing anyone in', t => {
    for (const uri of ['/AtieraHotelAndRestaurant/router.php', '/AtieraHotelAndRestaurant/hr3/leave/nope.php',
        '/AtieraHotelAndRestaurant/hr3/leave/../../app/System/db.php', '/AtieraHotelAndRestaurant/hr9/leave/assign-leave.php',
        '/AtieraHotelAndRestaurant/hr3/leave/assign-leave.php%00.txt']) {
        const directory = fs.mkdtempSync(path.join(os.tmpdir(), 'hr-router-'));
        try {
            const response = spawnSync(phpCgi, ['-d', 'session.save_path=' + directory], {
                encoding: 'utf8',
                env: {
                    ...process.env, REDIRECT_STATUS: '200', GATEWAY_INTERFACE: 'CGI/1.1', SERVER_PROTOCOL: 'HTTP/1.1',
                    REQUEST_METHOD: 'GET', REQUEST_URI: uri, SCRIPT_FILENAME: path.join(root, 'public/router.php'),
                    SCRIPT_NAME: '/AtieraHotelAndRestaurant/router.php', DOCUMENT_ROOT: path.dirname(root),
                },
            });
            if (response.error?.code === 'ENOENT') return t.skip('PHP CGI is unavailable.');
            assert.match(response.stdout, /^Status: 404/m, uri);
            assert.doesNotMatch(response.stdout, /Location:/, `${uri} must not reach the sign-in redirect`);
        } finally {
            fs.rmSync(directory, { recursive: true, force: true });
        }
    }
});

test('routed pages are named by APP_ROUTE for the page gate, audit trail and form token check', () => {
    const read = file => file === 'public/router.php' ? fs.readFileSync(path.join(root, file), 'utf8') : readSource(file);
    assert.match(read('public/router.php'), /define\('APP_ROUTE', \$appRoute\);/);
    assert.match(read('bootstrap/paths.php'), /if \(defined\('APP_ROUTE'\)\) \{\n\s+return APP_ROUTE;/);
    assert.match(read('app/System/page-access.php'), /\$key = app_current_page\(\);/);
    assert.match(read('app/System/audit.php'), /\$page = app_current_page\(\);/);
    assert.match(read('app/System/csrf-guard.php'), /return app_current_page\(\);/);
    assert.match(read('bootstrap/app.php'), /\$hr3Page = app_current_page\(\);/);
});

test('old addresses redirect with 308 to an existing page and keep their query', t => {
    assert.ok(Object.keys(redirectList).length >= 10, 'the redirect list is read');
    for (const [from, to] of Object.entries(redirectList)) {
        assert.ok(!routes[from], `${from} is a redirect, not a page`);
        assert.ok(routes[to.split('?')[0]] || fs.existsSync(path.join(root, 'public', to.split('?')[0])), `${from} -> ${to} exists`);
    }
    const directory = fs.mkdtempSync(path.join(os.tmpdir(), 'hr-router-'));
    try {
        const response = spawnSync(phpCgi, ['-d', 'session.save_path=' + directory], {
            encoding: 'utf8',
            env: {
                ...process.env, REDIRECT_STATUS: '200', GATEWAY_INTERFACE: 'CGI/1.1', SERVER_PROTOCOL: 'HTTP/1.1',
                REQUEST_METHOD: 'GET', REQUEST_URI: '/AtieraHotelAndRestaurant/hr3/claims/eventType.php?edit=4', QUERY_STRING: 'edit=4',
                SCRIPT_FILENAME: path.join(root, 'public/router.php'), SCRIPT_NAME: '/AtieraHotelAndRestaurant/public/router.php',
                DOCUMENT_ROOT: path.dirname(root),
            },
        });
        if (response.error?.code === 'ENOENT') return t.skip('PHP CGI is unavailable.');
        assert.match(response.stdout, /^Status: 308/m);
        assert.match(response.stdout, /^Location: \/AtieraHotelAndRestaurant\/shared\/settings\/configurable-types\.php\?group=claim_event_type&edit=4\r?$/m);
    } finally {
        fs.rmSync(directory, { recursive: true, force: true });
    }
});
