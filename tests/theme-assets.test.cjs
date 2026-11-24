const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const path = require('node:path');
const test = require('node:test');

const root = path.resolve(__dirname, '..');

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
    assert.equal(urls.length, 12);
    assert.match(urls[0], /^\/assets\/css\/tailwind\.css\?v=\d+$/);
    assert.match(urls[1], /^\/assets\/css\/theme\.css\?v=\d+$/);
    assert.match(urls[2], /^\/assets\/css\/app\.css\?v=\d+$/);
    assert.match(urls[3], /^\/assets\/css\/sidebar\.css\?v=\d+$/);
    assert.match(urls[4], /^\/assets\/css\/components\.css\?v=\d+$/);
    assert.match(urls[5], /^\/assets\/js\/theme\.js\?v=\d+$/);
    assert.match(urls[6], /^\/assets\/js\/page-runtime\.js\?v=\d+$/);
    assert.match(urls[7], /^\/assets\/js\/ui\.js\?v=\d+$/);
    assert.match(urls[8], /^\/assets\/js\/sidebar\.js\?v=\d+$/);
    assert.match(urls[9], /^\/assets\/js\/components\.js\?v=\d+$/);
    assert.match(urls[10], /^\/assets\/js\/table-export\.js\?v=\d+$/);
    assert.match(urls[11], /^\/assets\/js\/navigation\.js\?v=\d+$/);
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
