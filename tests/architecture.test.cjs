const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { pageExists } = require('./support/page-source.cjs');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const xamppPhp = '/Applications/XAMPP/xamppfiles/bin/php';
const php = process.env.PHP_BINARY || (fs.existsSync(xamppPhp) ? xamppPhp : 'php');

function phpJson(source, { cwd = os.tmpdir(), env = {} } = {}) {
    return JSON.parse(execFileSync(php, ['-r', source], {
        encoding: 'utf8', cwd,
        env: { ...process.env, HR_ARCH_ROOT: root, ...env }
    }));
}

test('filesystem and storage helpers resolve from the project root regardless of working directory', () => {
    const result = phpJson(`
        require getenv('HR_ARCH_ROOT') . '/bootstrap/paths.php';
        echo json_encode([
            'root' => APP_ROOT,
            'empty' => app_path(),
            'database' => app_path('/app/Support/system/db.php'),
            'storage' => app_storage_path(),
            'report' => app_storage_path('/reports/example.pdf')
        ]);
    `);
    assert.deepEqual(result, {
        root, empty: root,
        database: path.join(root, 'app/Support/system/db.php'),
        storage: path.join(root, 'storage'),
        report: path.join(root, 'storage/reports/example.pdf')
    });
});

test('the asset manifest resolves every dependency and loads compiled styles before adapters and scripts', () => {
    const assets = phpJson(`echo json_encode(require getenv('HR_ARCH_ROOT') . '/config/assets.php');`);
    assert.equal(new Set(assets).size, assets.length, 'shared assets must not be duplicated');
    for (const asset of assets) {
        assert.match(asset, /^assets\/(?:css|js|vendor\/[a-z0-9-]+(?:\/(?:css|js))?)\/[a-z0-9.-]+\.(css|js)$/i);
        assert.ok(fs.statSync(path.join(root, 'public', asset)).isFile(), asset);
    }
    assert.equal(assets[0], 'assets/css/tailwind.css');
    const before = (first, second) => {
        assert.ok(assets.indexOf(first) >= 0, first);
        assert.ok(assets.indexOf(second) > assets.indexOf(first), `${first} must precede ${second}`);
    };
    before('assets/css/tailwind.css', 'assets/css/theme.css');
    before('assets/css/theme.css', 'assets/css/app.css');
    before('assets/css/app.css', 'assets/css/components.css');
    before('assets/js/theme.js', 'assets/js/ui.js');
    before('assets/js/theme.js', 'assets/js/page-runtime.js');
    before('assets/js/page-runtime.js', 'assets/js/ui.js');
    before('assets/js/ui.js', 'assets/js/sidebar.js');
    before('assets/js/sidebar.js', 'assets/js/components.js');
    before('assets/js/components.js', 'assets/js/navigation.js');
    before('assets/vendor/jquery/jquery-3.7.1.min.js', 'assets/vendor/datatables/js/dataTables-2.3.8.min.js');
    before('assets/vendor/datatables/js/dataTables-2.3.8.min.js', 'assets/js/datatables.js');
    before('assets/js/components.js', 'assets/js/datatables.js');
    before('assets/js/datatables.js', 'assets/js/table-export.js');
    assert.ok(assets.filter(asset => asset.endsWith('.css')).every(asset => assets.indexOf(asset) < assets.indexOf('assets/js/theme.js')));
});

test('shared views, support code and configuration have a single canonical location', () => {
    const canonical = [
        'bootstrap/app.php', 'bootstrap/paths.php', 'config/assets.php',
        'app/Support/system/db.php',
        'app/Support/system/login-security.php', 'app/Support/system/session-security.php',
        'app/Support/system/navigation.php',
        'app/Http/Middleware/ensure-active-user.php',
        'app/Services/Mail/account-verification.php', 'app/Services/Mail/device-verification.php',
        'resources/views/layouts/header.php', 'resources/views/layouts/sidebar.php',
        'resources/views/components/connection-status.php', 'resources/views/components/chatbot.php',
        'resources/views/partials/global-search.php', 'resources/views/partials/keyboard-shortcuts.php',
        'resources/css/tailwind.css', 'lib/google-authenticator/PHPGangsta/GoogleAuthenticator.php',
        'database/schema/atiera_db.sql'
    ];
    for (const file of canonical) assert.ok(fs.statSync(path.join(root, file)).isFile(), file);
    for (const obsolete of ['profile.php', 'loader.php', 'sidebar.php', 'userDelete.php', 'mailer.php',
        'dbconnection', 'Mailer', 'helpers', 'src', 'css', 'js', 'hr3_databases.sql', 'text', 'config/GoogleAuthenticator-master',
        'app/Support/auth_helpers.php', 'public/mobileAppApi', 'public/include/verify_device.php']) {
        assert.equal(fs.existsSync(path.join(root, obsolete)), false, `${obsolete} must not duplicate canonical source`);
    }
});

test('existing public entrypoints remain thin adapters to the organized controllers', () => {
    const routes = {
        'index.php': 'Auth/LoginController.php',
        'logout.php': 'Auth/LogoutController.php',
        'not-found.php': 'Errors/NotFoundController.php',
        'get-chat-history.php': 'Chat/GetHistoryController.php',
        'save-chat-history.php': 'Chat/SaveHistoryController.php',
        'app-shell.php': 'Legacy/LegacyShellController.php',
        'fullscreen.php': 'Legacy/LegacyFullscreenController.php'
    };
    for (const [entrypoint, controller] of Object.entries(routes)) {
        // index.php stays a real file (the bare site address); the others are routed (app/Http/routes.php, public/router.php).
        const target = `app/Http/Controllers/${controller}`;
        const file = path.join(root, 'public', entrypoint);
        const dispatches = fs.existsSync(file) ? fs.readFileSync(file, 'utf8').includes(target)
            : fs.readFileSync(path.join(root, 'app/Http/routes.php'), 'utf8').includes(`'${entrypoint}' => '${controller}',`);
        assert.ok(dispatches, `${entrypoint} must retain its public URL and dispatch to ${target}`);
        assert.ok(fs.statSync(path.join(root, target)).isFile(), target);
        if (fs.existsSync(file)) {
            const source = fs.readFileSync(file, 'utf8');
            assert.match(source, /\brequire(?:_once)?\b/);
            assert.doesNotMatch(source, /\b(?:SELECT|INSERT|UPDATE|DELETE|session_start|mysqli|file_get_contents)\b/);
            assert.ok(source.trim().split(/\r?\n/).length <= 6, `${entrypoint} should only dispatch`);
        }
    }
});

test('module page URLs and legacy bookmark targets still point to existing public documents', () => {
    const pages = phpJson(`
        require getenv('HR_ARCH_ROOT') . '/app/Support/system/navigation.php';
        echo json_encode(app_navigation_pages());
    `);
    for (const [module, names] of Object.entries(pages)) {
        for (const name of names) assert.ok(pageExists(`${module}/${name}.php`), `${module}/${name}.php`);
    }
    for (const endpoint of ['include/get-notifications.php', 'include/update-fullscreen-pref.php',
        'config/heartbeat.php']) {
        assert.ok(fs.statSync(path.join(root, 'public', endpoint)).isFile(), `existing endpoint ${endpoint}`);
    }
});

test('PDF caches use writable storage without opening application databases', () => {
    const fixture = fs.mkdtempSync(path.join(os.tmpdir(), 'hr3-architecture-cache-'));
    try {
        const result = phpJson(`
            define('APP_ROOT', getenv('HR_ARCH_FIXTURE'));
            require getenv('HR_ARCH_ROOT') . '/bootstrap/paths.php';
            $directory = app_mpdf_temp_dir();
            echo json_encode(['path' => $directory, 'directory' => is_dir($directory), 'writable' => is_writable($directory)]);
        `, { env: { HR_ARCH_FIXTURE: fixture } });
        assert.equal(result.path, path.join(fixture, 'storage/cache/mpdf'));
        assert.equal(result.directory, true);
        assert.equal(result.writable, true);
    } finally {
        fs.rmSync(fixture, { recursive: true, force: true });
    }
});

test('PDF caches fall back to the system temp directory when project storage is unavailable', () => {
    const fixture = fs.mkdtempSync(path.join(os.tmpdir(), 'hr3-architecture-cache-'));
    let fallback;
    try {
        // A file blocks cache creation even under a privileged CI account.
        fs.writeFileSync(path.join(fixture, 'storage'), 'unavailable storage');
        const result = phpJson(`
            define('APP_ROOT', getenv('HR_ARCH_FIXTURE'));
            require getenv('HR_ARCH_ROOT') . '/bootstrap/paths.php';
            $directory = app_mpdf_temp_dir();
            echo json_encode(['path' => $directory, 'temp' => sys_get_temp_dir(), 'directory' => is_dir($directory), 'writable' => is_writable($directory)]);
        `, { env: { HR_ARCH_FIXTURE: fixture } });
        fallback = result.path;
        assert.equal(path.dirname(fallback), result.temp);
        assert.match(path.basename(fallback), /^hr3-mpdf-[0-9a-f]{12}$/);
        assert.equal(result.directory, true);
        assert.equal(result.writable, true);
    } finally {
        fs.rmSync(fixture, { recursive: true, force: true });
        if (fallback && path.basename(fallback).startsWith('hr3-mpdf-')) fs.rmSync(fallback, { recursive: true, force: true });
    }
});
