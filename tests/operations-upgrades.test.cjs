// Loans, service charge, remittances, My approvals and the GM dashboard: page guards, permissions, registration
// and rules that can be checked without a database. The database behavior is checked by
// tests/operations-database.php against the operations demo (CI database job).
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
// A public page that only keeps its URL hands over to a controller (app/Http/Controllers): check both, in order.
const controllerOf = source => (source.match(/'\/(app\/Http\/Controllers\/[\w/]+\.php)'/) || [])[1];
const readPage = page => {
    const source = read(`public/${page}`);
    const controller = controllerOf(source);
    return controller ? source + '\n' + read(controller) : source;
};
const pages = ['hr4/loans/my-loans.php', 'hr4/loans/requests.php', 'hr4/payroll/service-charge.php', 'hr4/payroll/remittances.php', 'shared/approvals/inbox.php', 'shared/executive/dashboard.php'];
const migrations = fs.readdirSync(path.join(root, 'database/migrations')).map(f => read(`database/migrations/${f}`)).join('\n');
const newMigrations = ['20261209_payroll_employer_shares.sql', '20261210_loans_cash_advances.sql', '20261211_service_charge.sql',
    '20261212_remittances_year_end.sql', '20261213_approvals_inbox.sql', '20261214_general_manager.sql'];

test('every new page signs the user in, checks access before doing anything, and checks the form token first', () => {
    for (const page of pages) {
        const source = readPage(page);
        assert.match(source, /require_once (?:__DIR__ \. '(?:\/\.\.)+|APP_ROOT \. ')\/bootstrap\/app\.php';/, `${page} loads the login bootstrap`);
        if (page !== 'shared/approvals/inbox.php') { // the inbox is everyone's own list; its POSTs check approval.delegate.manage for others
            const head = source.slice(0, source.indexOf('if (hr_is_post())') > 0 ? source.indexOf('if (hr_is_post())') : source.indexOf('?>'));
            assert.match(head, /\bhr_require(_any)?\(/, `${page} checks a permission before anything else`);
        }
        if (source.includes('hr_is_post()')) {
            assert.match(source, /if \(hr_is_post\(\)\) \{\s*hr_csrf_check\(\);/, `${page} checks the form token first`);
        }
        assert.doesNotMatch(source, /\$_(GET|POST)\[[^\]]+\]\s*\.\s*['"]?\s*(FROM|WHERE)/i, `${page} never puts request values into SQL`);
    }
    const inbox = readPage('shared/approvals/inbox.php');
    assert.match(inbox, /if \(\$approver !== \$me\['user_id'\] && !\$canManage\) \{\s*hr_forbidden\(\);/, 'only HR sets someone else\'s backup');
});

test('every permission the new code uses is created by a migration', () => {
    const used = new Set();
    const files = [...pages.map(p => `public/${p}`), ...pages.map(p => controllerOf(read(`public/${p}`))).filter(Boolean), 'app/Hr4/Loans/loans.php', 'app/Shared/Approvals/approvals.php', 'app/Shared/Executive/executive.php', 'app/Hr4/Payroll/remittances.php',
        'app/Hr4/Payroll/service-charge.php', 'resources/views/layouts/navigation.php', 'resources/views/partials/hr-overview.php'];
    for (const file of files) {
        for (const match of read(file).matchAll(/\b(?:hr_require|hr_require_any|hr_can|hr_can_any|hr_scope|\$canSee|hr_notify_permission)\(([^)]*)\)/g)) {
            for (const name of match[1].matchAll(/'([a-z]+(?:\.[a-z]+)+)'/g)) used.add(name[1]);
        }
    }
    for (const name of ['loan.request', 'loan.approve', 'loan.manage', 'approval.delegate.manage', 'executive.dashboard.view']) {
        assert.ok(used.has(name), `${name} is used`);
    }
    for (const name of used) {
        assert.ok(migrations.includes(`'${name}'`) || read('database/schema/atiera_db.sql').includes(`'${name}'`), `${name} is created by a migration`);
    }
});

test('the approval sources only use approval permissions, and every one of those exists', () => {
    const rbac = read('app/Support/system/rbac.php');
    const list = rbac.slice(rbac.indexOf('const HR_APPROVAL_PERMISSIONS = ['), rbac.indexOf('];', rbac.indexOf('const HR_APPROVAL_PERMISSIONS = [')));
    const approvalPermissions = [...list.matchAll(/'([a-z.]+)'/g)].map(m => m[1]);
    assert.ok(approvalPermissions.length >= 25);
    for (const name of approvalPermissions) {
        assert.ok(migrations.includes(`'${name}'`) || read('database/schema/atiera_db.sql').includes(`'${name}'`), `${name} exists`);
    }
    const sources = read('app/Shared/Approvals/approvals.php');
    const body = sources.slice(sources.indexOf('function approval_sources()'), sources.indexOf('function approvals_for_me('));
    const used = [...body.matchAll(/^\s*'[a-z_]+' => \['[^']+', '([a-z.]+)', '([a-z_]+)'/gm)];
    assert.ok(used.length >= 28, `found ${used.length} sources`);
    const targets = read('app/Shared/Notifications/notification-scope.php');
    for (const [, permission, source] of used) {
        assert.ok(approvalPermissions.includes(permission), `${permission} is in HR_APPROVAL_PERMISSIONS (so a backup receives it)`);
        assert.ok(targets.includes(`'${source}' =>`), `${source} has a page to open`);
    }
    assert.match(sources, /\(q\.employee_id IS NULL OR q\.employee_id <> \?\) AND \(q\.requester IS NULL OR q\.requester <> \?\)/, 'nobody sees their own requests');
});

test('a backup gets department approvals only inside the approver\'s department, and only while covering', () => {
    const rbac = read('app/Support/system/rbac.php');
    assert.match(rbac, /if \(\$scope === 'department' && \(string\) \$approver\['department_id'\] !== \(string\) \$departmentId\) \{\s*continue;/);
    assert.match(rbac, /lr\.status = 'Approved'\s*AND CURDATE\(\) BETWEEN lr\.start_date AND lr\.end_date/, 'covering = approved leave today');
    assert.match(rbac, /array_intersect_key\(\$granted, array_flip\(HR_APPROVAL_PERMISSIONS\)\)/, 'only approval permissions pass to a backup');
});

test('the General Manager role only views', () => {
    const gm = read('database/migrations/20261214_general_manager.sql');
    const grant = gm.slice(gm.indexOf("p.name IN ("), gm.indexOf("WHERE r.name = 'General Manager'"));
    const granted = [...grant.matchAll(/'([a-z.]+)'/g)].map(m => m[1]);
    assert.ok(granted.length >= 15);
    for (const name of granted) {
        assert.doesNotMatch(name, /\.(approve|manage|run|release|post|request|edit|change|move|hire|create|assign|pay|check|order|dispatch|bill|setup|submit|reserve|register)$/, `${name} is a view permission`);
    }
});

test('the new pages are in the navigation list, the search, the sidebar and the exports', () => {
    const nav = read('app/Support/system/navigation.php');
    assert.match(nav, /'hr4\/loans' => \['requests', 'my-loans'\]/);
    assert.match(nav, /'hr4\/payroll' => \['periods', 'contributions', 'service-charge', 'remittances'\]/);
    assert.match(nav, /'shared\/approvals' => \['inbox'\]/);
    assert.match(nav, /'shared\/executive' => \['dashboard', 'live-office'\]/);
    const search = read('app/Support/system/hr-pages.php');
    for (const page of pages) assert.ok(search.includes(`'/${page}'`), `${page} is in the search`);
    const sidebar = read('resources/views/layouts/navigation.php');
    for (const page of ['/hr4/loans/requests.php', '/shared/approvals/inbox.php', '/shared/executive/dashboard.php', '/hr4/payroll/remittances.php']) assert.ok(sidebar.includes(`'${page}'`), `${page} is in the sidebar`);
    const exports = read('app/Support/system/export.php');
    for (const page of ['hr4/payroll/remittances.php', 'hr4/loans/requests.php', 'hr4/payroll/service-charge.php', 'shared/executive/dashboard.php']) assert.ok(exports.includes(`'${page}'`), `${page} has protected exports`);
    assert.match(exports, /'remittances' => \['[^']+', 'HR4', 'confirm'/, 'remittance files ask to confirm identity');
});

test('the new migrations are safe to import more than once', () => {
    for (const file of newMigrations) {
        const sql = read(`database/migrations/${file}`);
        assert.doesNotMatch(sql, /^\s*USE\s/im, `${file} has no USE line`);
        assert.doesNotMatch(sql, /CREATE TABLE (?!IF NOT EXISTS)/i, `${file}: CREATE TABLE IF NOT EXISTS`);
        assert.doesNotMatch(sql, /ADD COLUMN (?!IF NOT EXISTS)/i, `${file}: ADD COLUMN IF NOT EXISTS`);
        assert.doesNotMatch(sql, /INSERT INTO (?!.*ON DUPLICATE)/i, `${file}: INSERT IGNORE`);
    }
});

test('loan installments repay the amount in the number of payrolls chosen', (t) => {
    const result = spawnSync(php, ['-r', `
        define('APP_ROOT', getenv('HR_TEST_ROOT'));
        require APP_ROOT . '/app/Hr4/Loans/loans.php';
        $out = [];
        foreach ([[6000, 4], [5000, 3], [1000, 7], [16500, 12]] as [$amount, $n]) {
            $i = loan_installment($amount, $n);
            $rows = loan_schedule(['installment' => $i], $amount);
            $out[] = [$i, count($rows), round(array_sum(array_column($rows, 1)), 2), end($rows)[2]];
        }
        // The built-in rules for a type missing from hr_loan_types; the configured types are checked in tests/operations-database.php.
        echo json_encode([$out, loan_default_account('Cash advance'), loan_default_account('SSS calamity loan'), loan_default_account('Pag-IBIG multi-purpose loan'), loan_default_is_company('Salary loan')]);
    `], { encoding: 'utf8', env: { ...process.env, HR_TEST_ROOT: root } });
    if (result.error && result.error.code === 'ENOENT') return t.skip('PHP is not installed');
    assert.equal(result.status, 0, result.stderr || result.stdout);
    const [schedules, company, sss, pagibig, isCompany] = JSON.parse(result.stdout);
    const amounts = [6000, 5000, 1000, 16500];
    const counts = [4, 3, 7, 12];
    schedules.forEach(([installment, count, total, last], i) => {
        assert.equal(count, counts[i], `${amounts[i]} is repaid in ${counts[i]} payrolls`);
        assert.equal(total, amounts[i], 'the schedule adds up to the loan');
        assert.equal(last, 0, 'nothing is left');
        assert.ok(installment * counts[i] >= amounts[i]);
    });
    assert.deepEqual([company, sss, pagibig, isCompany], ['1120', '2115', '2135', true]);
});
