// LOG1 Logistics 1 and FIN Financials: page guards, permissions and the money/stock helpers (offline, no database).
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { pageExists } = require('./support/page-source.cjs');
const { spawnSync } = require('node:child_process');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const xampp = '/Applications/XAMPP/bin/php';
const php = process.env.PHP_BINARY || (fs.existsSync(xampp) ? xampp : 'php');
const pages = [
    ...['suppliers', 'requests', 'orders', 'inventory', 'assets', 'documents'].map(name => `log1/logistics/${name}.php`),
    ...['payables', 'receivables', 'ledger', 'budgets', 'reports'].map(name => `fin/financials/${name}.php`),
];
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

test('every LOG1 and FIN page signs the user in, checks a permission and protects its forms', () => {
    for (const page of pages) {
        const source = read(`public/${page}`);
        const head = source.slice(0, source.indexOf('?>'));
        assert.match(source, /require_once (?:__DIR__ \. '(?:\/\.\.)+|APP_ROOT \. ')\/bootstrap\/app\.php';/, `${page} loads the login bootstrap`);
        assert.match(head, /\bhr_require(_any)?\(/, `${page} checks a permission before doing anything`);
        if (source.includes('hr_is_post()')) {
            assert.ok(source.indexOf('hr_require') < source.indexOf('hr_is_post()'), `${page} checks the permission before handling a form`);
            assert.match(source, /if \(hr_is_post\(\)\) \{\s*hr_csrf_check\(\);/, `${page} checks the form token first`);
        }
        assert.doesNotMatch(source, /\$_(GET|POST)\[[^\]]+\]\s*\.\s*['"]?\s*(FROM|WHERE)/i, `${page} never puts request values straight into SQL`);
    }
});

test('every permission used by LOG1 and FIN exists in a migration', () => {
    const migrations = fs.readdirSync(path.join(root, 'database/migrations')).map(f => read(`database/migrations/${f}`)).join('\n');
    const used = new Set();
    const sources = [...pages.map(p => `public/${p}`), 'app/Support/fin/fin.php', 'app/Support/log1/log1.php', 'resources/views/layouts/navigation.php', 'app/Support/system/hr.php'];
    for (const file of sources) {
        for (const match of read(file).matchAll(/\b(?:hr_require|hr_require_any|hr_can|hr_can_any|hr_scope|\$canSee|hr_notify_permission|erp_department_for|erp_scope_where)\(([^)]*)\)/g)) {
            for (const name of match[1].matchAll(/'([a-z]+(?:\.[a-z]+)+)'/g)) used.add(name[1]);
        }
    }
    const log1Fin = [...used].filter(name => /^(supplier|purchase|inventory|asset|maintenance|logistics|ledger|receivables|payables|disbursement|budget|fin)\./.test(name));
    assert.ok(log1Fin.length >= 25, `found ${log1Fin.length} LOG1/FIN permissions`);
    for (const name of log1Fin) {
        assert.ok(migrations.includes(`'${name}'`), `${name} is used but no migration creates it`);
    }
});

test('stock and money helpers: item accounts, journal lines and repeated form rows', (t) => {
    const out = runPhp(t, `
        define('APP_ROOT', getenv('HR_TEST_ROOT'));
        require APP_ROOT . '/bootstrap/paths.php';
        require APP_ROOT . '/app/Support/log1/log1.php';
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['lines' => [['item_id' => ' a ', 'qty' => '2'], ['item_id' => '', 'qty' => ''], 'junk', ['item_id' => ['x'], 'qty' => '1']]];
        echo json_encode([
            'food' => log_item_accounts('Food'), 'linen' => log_item_accounts('Linen'), 'parts' => log_item_accounts('Engineering parts'), 'other' => log_item_accounts('Other'),
            'dr' => fin_dr('5100', 1234.567, 'd1'), 'cr' => fin_cr('1010', '99.994'),
            'rows' => erp_rows('lines', ['item_id', 'qty']),
            'qty' => [log_qty(12), log_qty(2.5), log_qty(0.125)],
            'number' => [erp_number('5'), erp_number('-1'), erp_number('abc')],
            'doc' => erp_doc_url('purchase_orders', 'a b'),
        ]);`);
    if (!out) return;
    assert.deepEqual(out.food, ['1200', '5000']);
    assert.deepEqual(out.linen, ['1220', '5210']);
    assert.deepEqual(out.parts, ['1230', '5310']);
    assert.deepEqual(out.other, ['1230', '5900']);
    assert.equal(out.dr.debit, 1234.57);
    assert.equal(out.dr.credit, 0);
    assert.equal(out.dr.department_id, 'd1');
    assert.equal(out.cr.credit, 99.99);
    assert.deepEqual(out.rows, [{ item_id: 'a', qty: '2' }, { item_id: '', qty: '1' }]);
    assert.deepEqual(out.qty, ['12', '2.5', '0.125']);
    assert.deepEqual(out.number, [5, 0, 0]);
    assert.match(out.doc, /\/log1\/logistics\/orders\.php\?id=a%20b$/);
});

test('LOG1 and FIN pages are in the sidebar, the module tabs, search and the bookmark list', (t) => {
    const out = runPhp(t, `
        define('APP_ROOT', getenv('HR_TEST_ROOT'));
        require APP_ROOT . '/bootstrap/paths.php';
        require APP_ROOT . '/app/Support/system/hr.php';
        require APP_ROOT . '/app/Support/system/hr-pages.php';
        $tabs = hr_module_tabs_config();
        echo json_encode([
            'tabs' => array_merge(array_column($tabs['logistics'][1], 0), array_column($tabs['financials'][1], 0)),
            'bookmarks' => app_navigation_pages(),
            'search' => array_column(hr_module_pages(), 2),
        ]);`);
    if (!out) return;
    const sidebar = read('resources/views/layouts/navigation.php');
    for (const page of pages) {
        assert.ok(out.tabs.includes(`/${page}`), `${page} has a module tab`);
        assert.ok(sidebar.includes(`'/${page}'`), `${page} is in the sidebar`);
        const folder = page.slice(0, page.lastIndexOf('/')), file = page.slice(page.lastIndexOf('/') + 1, -4);
        assert.ok(out.bookmarks[folder].includes(file), `${page} is a known page`);
    }
    for (const searchPath of out.search) {
        assert.ok(pageExists(searchPath), `search entry ${searchPath} points to a real page`);
    }
});

test('the cross-team APIs and HR1 importers stay removed', () => {
    for (const file of ['core1ApiShift', 'core2ApiShift', 'hr4ApiLeave', 'leaveApihr2', 'timesheetApi', 'claimsApi', 'claimsApprove', 'employeesApi',
        'scheduleApi', 'scheduleManagerApi', 'leaveApi', 'leaveReqApi', 'TimeandAttendance', 'timetable']) {
        assert.equal(fs.existsSync(path.join(root, 'public/api', `${file}.php`)), false, `api/${file}.php was removed`);
    }
    assert.equal(fs.existsSync(path.join(root, 'public/shared/employee/syncEmployee.php')), false);
    assert.equal(fs.existsSync(path.join(root, 'public/shared/employee/employeeNewhired.php')), false);
    assert.ok(!fs.existsSync(path.join(root, 'public/hr3/time-attendance/anomaly_checker.php')), 'the old anomaly checker is only a redirect (app/Http/redirects.php)');
});
