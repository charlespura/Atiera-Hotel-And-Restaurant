const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const path = require('node:path');
const test = require('node:test');

const root = path.resolve(__dirname, '../..');

function renderAssets(documentRoot) {
    return execFileSync('php', ['-r', `
        $_SERVER['DOCUMENT_ROOT'] = getenv('HR_TEST_DOCUMENT_ROOT');
        require getenv('HR_TEST_PROJECT_ROOT') . '/resources/views/partials/assets.php';
        include getenv('HR_TEST_PROJECT_ROOT') . '/resources/views/partials/assets.php';
    `], {
        encoding: 'utf8',
        env: { ...process.env, HR_TEST_DOCUMENT_ROOT: documentRoot, HR_TEST_PROJECT_ROOT: root }
    });
}

test('a direct document root loads local compiled utilities before theme adapters exactly once', () => {
    const html = renderAssets(path.join(root, 'public'));
    const urls = [...html.matchAll(/(?:href|src)="([^"]+)"/g)].map(match => match[1]);
    assert.equal(urls.length, 22);
    // Installable-app tags come first: manifest, home-screen icon, then the service worker loader.
    assert.match(urls[0], /^\/manifest\.webmanifest\?v=\d+$/);
    assert.match(urls[1], /^\/assets\/pwa\/apple-touch-icon\.png\?v=\d+$/);
    assert.match(urls[2], /^\/assets\/js\/pwa\.js\?v=\d+$/);
    assert.match(urls[3], /^\/assets\/css\/tailwind\.css\?v=\d+$/);
    assert.match(urls[4], /^\/assets\/css\/theme\.css\?v=\d+$/);
    assert.match(urls[5], /^\/assets\/css\/app\.css\?v=\d+$/);
    assert.match(urls[6], /^\/assets\/css\/sidebar\.css\?v=\d+$/);
    assert.match(urls[7], /^\/assets\/vendor\/datatables\/css\/dataTables-2\.3\.8\.min\.css\?v=\d+$/);
    assert.match(urls[8], /^\/assets\/css\/components\.css\?v=\d+$/);
    assert.match(urls[9], /^\/assets\/js\/theme\.js\?v=\d+$/);
    assert.match(urls[10], /^\/assets\/js\/csrf\.js\?v=\d+$/);
    assert.match(urls[11], /^\/assets\/vendor\/jquery\/jquery-3\.7\.1\.min\.js\?v=\d+$/);
    assert.match(urls[12], /^\/assets\/vendor\/datatables\/js\/dataTables-2\.3\.8\.min\.js\?v=\d+$/);
    assert.match(urls[13], /^\/assets\/js\/page-runtime\.js\?v=\d+$/);
    assert.match(urls[14], /^\/assets\/js\/ui\.js\?v=\d+$/);
    assert.match(urls[15], /^\/assets\/js\/sidebar\.js\?v=\d+$/);
    assert.match(urls[16], /^\/assets\/js\/components\.js\?v=\d+$/);
    assert.match(urls[17], /^\/assets\/js\/datatables\.js\?v=\d+$/);
    assert.match(urls[18], /^\/assets\/js\/table-export\.js\?v=\d+$/);
    assert.match(urls[19], /^\/assets\/js\/navigation\.js\?v=\d+$/);
    assert.match(urls[20], /^\/assets\/js\/step-up\.js\?v=\d+$/);
    assert.match(urls[21], /^\/assets\/js\/manager-override\.js\?v=\d+$/);
    // jQuery and DataTables run before the page (older pages call $() inline), the shared scripts after it.
    assert.match(html, /jquery-3\.7\.1\.min\.js\?v=\d+"><\/script>/);
    assert.match(html, /dataTables-2\.3\.8\.min\.js\?v=\d+"><\/script>/);
    assert.match(html, /datatables\.js\?v=\d+" defer/);
    // csrf.js wraps fetch() and XMLHttpRequest before page-runtime.js keeps its own copies, so it is not deferred.
    assert.match(html, /csrf\.js\?v=\d+"><\/script>/);
    assert.doesNotMatch(html, /https?:\/\//);
    assert.match(html, /ui\.js\?v=\d+" defer/);
    assert.match(html, /sidebar\.js\?v=\d+" defer/);
    assert.match(html, /components\.js\?v=\d+" defer/);
});

test('a project served from a subfolder retains the deployment prefix for all shared assets', () => {
    const html = renderAssets(path.dirname(root));
    const prefix = '/' + path.basename(root);
    for (const match of html.matchAll(/(?:href|src)="([^"]+)"/g)) {
        assert.ok(match[1].startsWith(prefix + '/'), match[1]);
    }
});

test('the installable-app service worker never intercepts requests', () => {
    const fs = require('node:fs');
    const worker = fs.readFileSync(path.join(root, 'public/sw.js'), 'utf8');
    assert.doesNotMatch(worker, /addEventListener\(\s*['"]fetch['"]/, 'no fetch handler: CSS, JS, fonts and downloads keep normal browser caching');
    assert.doesNotMatch(worker, /caches\.open|no-store/);
    const manifest = JSON.parse(fs.readFileSync(path.join(root, 'public/manifest.webmanifest'), 'utf8'));
    for (const icon of manifest.icons) {
        assert.ok(fs.existsSync(path.join(root, 'public', icon.src)), `${icon.src} exists`);
    }
    const assets = fs.readFileSync(path.join(root, 'resources/views/partials/assets.php'), 'utf8');
    assert.doesNotMatch(assets, /content="black-translucent"/, 'pages do not use viewport-fit=cover, so the iOS status bar must not overlap them');
});
