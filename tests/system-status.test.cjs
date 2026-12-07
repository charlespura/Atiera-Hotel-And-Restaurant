// Settings → System status (public/shared/settings/module-name.php, app/Support/system/system-status.php) and the department
// summary on Monitoring & Maintenance: real setup checks for every department, ages worked out by MySQL.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const xampp = '/Applications/XAMPP/bin/php';
const php = process.env.PHP_BINARY || (fs.existsSync(xampp) ? xampp : 'php');
// A page under public/ is read with its controller, services and views (tests/support/page-source.cjs).
const { readSource: read } = require('./support/page-source.cjs');

function runPhp(t, code) {
    const result = spawnSync(php, ['-r', code], { encoding: 'utf8', env: { ...process.env, HR_TEST_ROOT: root } });
    if (result.error && result.error.code === 'ENOENT') {
        t.skip('PHP is not installed');
        return null;
    }
    assert.equal(result.status, 0, result.stderr || result.stdout);
    return JSON.parse(result.stdout);
}

test('every department check is a table or column that a SQL file in the repository creates', (t) => {
    const out = runPhp(t, `
        require getenv('HR_TEST_ROOT') . '/app/Support/system/system-status.php';
        $files = app_system_install_files();
        $rows = [];
        foreach (app_system_departments() as $code => [$name, $page, $checks, $modules]) {
            foreach ($checks as $check) {
                $key = preg_replace('/^main:/', '', $check);
                $rows[] = [$code, $key, $files[$key] ?? null];
            }
            $rows[] = [$code, $page, app_page_exists($page) ? 'page' : null];
        }
        echo json_encode(['rows' => $rows, 'codes' => array_keys(app_system_departments())]);`);
    if (!out) return;
    assert.deepEqual(out.codes, ['HR1', 'HR2', 'HR3', 'HR4', 'ADM', 'CORE1', 'CORE2', 'LOG1', 'LOG2', 'FIN', 'WEB', 'AUTH'], 'all ten departments, the guest website and sign-in security');
    for (const [code, check, source] of out.rows) {
        assert.ok(source, `${code}: ${check} must be created by a SQL file (or be an existing page)`);
    }
    const byCheck = Object.fromEntries(out.rows.map(([, check, source]) => [check, source]));
    assert.equal(byCheck['training_sessions.facility_id'], 'database/migrations/20261128_department_links.sql', 'a column check names the migration that adds it');
    assert.equal(byCheck.attendance, 'database/schema/atiera_db.sql');
});

test('ages read as plain words', (t) => {
    const out = runPhp(t, `
        require getenv('HR_TEST_ROOT') . '/app/Support/system/system-status.php';
        echo json_encode(array_map('app_status_ago', [null, -40, 0, 59, 60, 119, 3600, 7200, 86400, 2592000 * 3, 31536000 * 2]));`);
    if (!out) return;
    assert.deepEqual(out, ['Never', 'Just now', 'Just now', 'Just now', '1 minute ago', '1 minute ago', '1 hour ago', '2 hours ago',
        '1 day ago', '3 months ago', '2 years ago']);
});

test('status ages come from MySQL, never from comparing a MySQL time with PHP time()', () => {
    const helper = read('app/Support/system/system-status.php');
    const health = read('public/shared/settings/system-health.php');
    for (const [name, source] of [['system-status.php', helper], ['system-health.php', health]]) {
        assert.doesNotMatch(source, /strtotime\(\$row\['(last_heartbeat|last_called)'\]\)/, `${name} must not compare heartbeat times with PHP time()`);
    }
    // System Health reads its ages through the helper (its own API panels were removed with those APIs).
    assert.match(helper, /TIMESTAMPDIFF\(SECOND, /, 'system-status.php lets MySQL work out the age');
    assert.match(helper, /\$status\['stuck'\] = \$status\['oldest_waiting'\] !== null && \$status\['oldest_waiting'\] > 3600;/,
        'emails waiting over an hour are reported, the scheduled job is probably not running');
});

test('the system status page has no delete action and the settings tabs match what each role can open', () => {
    const page = read('public/shared/settings/module-name.php');
    assert.doesNotMatch(page, /DELETE FROM module_heartbeat|\$_GET\['delete'\]/, 'deleting a heartbeat row was unsafe (GET, no token) and pointless');
    assert.match(page, /require_once APP_ROOT \. '\/app\/Support\/system\/system-status\.php';/);
    // The settings tabs are the shared module tabs (hr_module_tabs_config()['settings'] in app/Support/system/hr.php).
    assert.match(page, /hr_shell_open\('Settings \| System status', 'settings'\)/);
    const hr = read('app/Support/system/hr.php');
    const tabs = hr.slice(hr.indexOf("'settings' => ['Settings', ["), hr.indexOf('\n        ]],', hr.indexOf("'settings' => ['Settings', [")));
    for (const tab of ['notification-management.php', 'email-notification.php', 'system-health.php', 'module-name.php']) {
        const line = tabs.split('\n').find((l) => l.includes(tab)) || '';
        assert.match(line, /hr_admin_menu_scope\(\) === 'all'/, `${tab} is only shown to administrators (user.manage, hr_admin_menu_scope())`);
    }
    assert.match(tabs, /'System status'/);
    assert.doesNotMatch(tabs, /module-name\.php'[^\n]*'configure' => true/, 'System status is a tab, not a one-item Configure menu');
    assert.match(read('public/shared/settings/system-health.php'), /\$departments = getDepartmentStatus\(\);/, 'Monitoring shows the department summary');
});
