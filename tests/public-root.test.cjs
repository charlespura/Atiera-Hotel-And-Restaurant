const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const publicRoot = path.join(root, 'public');
const xamppPhp = '/Applications/XAMPP/xamppfiles/bin/php';
const php = process.env.PHP_BINARY || (fs.existsSync(xamppPhp) ? xamppPhp : 'php');

function basePath(server) {
    return execFileSync(php, ['-r', `
        require getenv('HR3_TEST_ROOT') . '/app/Support/system/navigation.php';
        echo app_navigation_base_path(json_decode(getenv('HR3_TEST_SERVER'), true), getenv('HR3_TEST_ROOT'));
    `], { encoding: 'utf8', env: { ...process.env, HR3_TEST_ROOT: root, HR3_TEST_SERVER: JSON.stringify(server) } });
}

test('public files and private source use separate filesystem roots', () => {
    const result = JSON.parse(execFileSync(php, ['-r', `
        require getenv('HR3_TEST_ROOT') . '/bootstrap/paths.php';
        echo json_encode([app_public_path(), app_public_path('/assets/css/app.css'), app_path('app/Support/system/db.php')]);
    `], { encoding: 'utf8', env: { ...process.env, HR3_TEST_ROOT: root } }));
    assert.deepEqual(result, [publicRoot, path.join(publicRoot, 'assets/css/app.css'), path.join(root, 'app/Support/system/db.php')]);
    for (const directory of ['app', 'bootstrap', 'resources', 'storage', 'database', 'lib', 'vendor', 'tests', 'tools']) {
        assert.ok(fs.statSync(path.join(root, directory)).isDirectory(), directory);
        assert.equal(fs.existsSync(path.join(publicRoot, directory)), false, `${directory} must remain private`);
    }
    for (const file of ['app/Support/system/db.php', 'HRSuperadmin/config.php', 'hr3/config.php', 'shift/vendor/autoload.php', 'shared/settings/cron_email_notifications.php']) {
        assert.equal(fs.existsSync(path.join(publicRoot, file)), false, file);
    }
});

test('navigation preserves root, alias, direct-public and compatibility-rewritten URLs', () => {
    const filename = path.join(publicRoot, 'shared/user/terms.php'); // a real file (most pages are routed)
    for (const prefix of ['', '/AtieraHotelAndRestaurant', '/AtieraHotelAndRestaurant/public', '/hr/portal']) {
        const documentRoot = prefix ? path.dirname(root) : publicRoot;
        assert.equal(basePath({ DOCUMENT_ROOT: documentRoot, SCRIPT_FILENAME: filename, SCRIPT_NAME: prefix + '/shared/user/terms.php' }), prefix);
        assert.equal(basePath({ DOCUMENT_ROOT: documentRoot, SCRIPT_FILENAME: filename, SCRIPT_NAME: '/AtieraHotelAndRestaurant/public/shared/user/terms.php', REQUEST_URI: prefix + '/shared/user/terms.php?tab=personal' }), prefix);
        assert.equal(basePath({ DOCUMENT_ROOT: documentRoot, SCRIPT_FILENAME: path.join(publicRoot, 'index.php'), SCRIPT_NAME: prefix + '/public/index.php', REQUEST_URI: prefix + '/' }), prefix);
    }
    assert.equal(basePath({ DOCUMENT_ROOT: publicRoot }), '');
    assert.equal(basePath({ DOCUMENT_ROOT: root }), '');
});

test('search and keyboard-shortcut links follow the current installation prefix', () => {
    for (const prefix of ['', '/AtieraHotelAndRestaurant', '/hr/portal']) {
        const links = JSON.parse(execFileSync(php, ['-r', `
            $_SERVER = ['SCRIPT_NAME' => getenv('HR3_TEST_PREFIX') . '/shared/user/profile.php'];
            require getenv('HR3_TEST_ROOT') . '/public/include/search-index.php';
            require getenv('HR3_TEST_ROOT') . '/config/keyboard-shortcuts.php';
            echo json_encode(array_merge(array_column($SEARCH_PAGES, 'url'), array_column(keyboard_shortcut_jumps(), 'url')));
        `], { encoding: 'utf8', env: { ...process.env, HR3_TEST_ROOT: root, HR3_TEST_PREFIX: prefix } }));
        for (const link of links.filter(link => link.startsWith('/'))) {
            assert.ok(link.startsWith(prefix + '/'), link);
            if (!prefix) assert.ok(!link.startsWith('/AtieraHotelAndRestaurant/'), link);
        }
    }
});

const httpBase = process.env.HR3_HTTP_BASE_URL;
test('Apache serves public assets, preserves authentication and blocks private files', { skip: !httpBase && 'Set HR3_HTTP_BASE_URL to a local Apache installation to verify access rules.' }, async () => {
    const base = httpBase.replace(/\/$/, '');
    const request = (route, options = {}) => fetch(base + route, { ...options, redirect: 'manual', signal: AbortSignal.timeout(10000) });
    const prefix = new URL(base).pathname.replace(/\/$/, '');
    for (const method of ['GET', 'POST']) {
        const response = await request('/shared/user/profile.php', { method, ...(method === 'POST' ? { body: 'action=update' } : {}) });
        assert.equal(response.status, 302, method);
        assert.equal(response.headers.get('location'), prefix + '/index.php');
        assert.equal(await response.text(), '');
    }
    const bookmark = await request('/app-shell.php?page=shared/employee/employee.php%3Fdepartment%3DHR');
    assert.equal(bookmark.status, 302);
    assert.equal(bookmark.headers.get('location'), prefix + '/shared/employee/employee.php?department=HR');
    const post = await request('/app-shell.php', { method: 'POST', body: 'action=update' });
    assert.equal(post.status, 405);
    for (const route of ['/assets/css/app.css', '/assets/js/navigation.js', '/picture/logo2.png', '/src/output.css', '/css/styles.css', '/js/qrcode.min.js']) {
        const response = await request(route);
        assert.equal(response.status, 200, route);
        assert.ok((await response.arrayBuffer()).byteLength > 0, route);
    }
    for (const route of ['/.env', '/.git/config', '/composer.json', '/package-lock.json', '/firebase-admin-key.json',
        '/vision-api-sa.json', '/app/Support/system/navigation.php', '/bootstrap/paths.php', '/app/Support/system/db.php',
        '/config/assets.php', '/config/heartbeatApi.php/extra', '/config/heartbeat.php.bak', '/database/schema/atiera_db.sql',
        '/storage/reports/', '/resources/views/auth/login.php', '/tests/public-root.test.cjs', '/tools/cron/email-notifications.php',
        '/vendor/autoload.php', '/lib/shift/vendor/autoload.php', '/hr3/shift/vendor/autoload.php', '/HRSuperadmin/config.php',
        '/hr3/config.php', '/uploads/test.php', '/uploads/test.PHP.jpg', '/hr3/claims/uploads/test.phtml', '/picture/test.phar']) {
        const response = await request(route);
        assert.ok([403, 404].includes(response.status), `${route}: ${response.status}`);
    }
    assert.equal((await request('/missing-public-page')).status, 404);
});
