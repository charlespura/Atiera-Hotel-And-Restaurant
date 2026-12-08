// HR4 Diagnostic Scheduling: page guards, permissions, the Ref # / package / signatory rules, private files and
// registration in navigation, notifications, exports and system status (offline, no database).
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const xampp = '/Applications/XAMPP/bin/php';
const php = process.env.PHP_BINARY || (fs.existsSync(xampp) ? xampp : 'php');
const pages = ['requests', 'new', 'setup', 'reports', 'file'].map(name => `hr4/diagnostics/${name}.php`);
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

test('every Diagnostic Scheduling page signs the user in, checks a permission and protects its forms', () => {
    for (const page of pages) {
        const source = read(`public/${page}`);
        const head = source.slice(0, source.indexOf('?>') === -1 ? undefined : source.indexOf('?>'));
        assert.match(source, /require_once (?:__DIR__ \. '(?:\/\.\.)+|APP_ROOT \. ')\/bootstrap\/app\.php';/, `${page} loads the login bootstrap`);
        assert.match(head, /\bhr_require(_any)?\(/, `${page} checks a permission`);
        if (source.includes('hr_is_post()')) {
            assert.ok(source.indexOf('hr_require') < source.indexOf('hr_is_post()'), `${page} checks the permission before handling a form`);
            assert.match(source, /if \(hr_is_post\(\)\) \{\s*hr_csrf_check\(\);/, `${page} checks the form token first`);
        }
    }
    assert.match(read('public/hr4/diagnostics/setup.php'), /hr_require\('diagnostic\.setup'\);/, 'clinic setup is for HR only');
    assert.match(read('public/hr4/diagnostics/reports.php'), /hr_require\('diagnostic\.bill'\);/, 'billing reports are for HR only');
});

test('every permission the module uses is created by its migration, with the Employee role filing its own', () => {
    const migration = read('database/migrations/20261208_diagnostic_scheduling.sql');
    const used = new Set();
    for (const file of [...pages.map(p => `public/${p}`), 'app/Hr4/Diagnostics/diagnostics.php', 'app/Support/system/hr.php', 'resources/views/layouts/navigation.php', 'resources/views/partials/hr-overview.php', 'app/Shared/dashboard.php']) {
        for (const match of read(file).matchAll(/'(diagnostic\.[a-z]+)'/g)) used.add(match[1]);
    }
    assert.deepEqual([...used].sort(), ['diagnostic.approve', 'diagnostic.bill', 'diagnostic.request', 'diagnostic.setup']);
    for (const name of used) assert.ok(migration.includes(`'${name}'`), `${name} is used but the migration does not create it`);
    assert.match(migration, /'own' FROM roles r JOIN permissions p ON p\.name = 'diagnostic\.request'\s+WHERE r\.name = 'Employee'/, 'every employee may file their own request');
});

test('Ref #, patient name, age, package tier, tracker step and email lists follow the rules', (t) => {
    const out = runPhp(t, `
        define('APP_ROOT', getenv('HR_TEST_ROOT'));
        require APP_ROOT . '/bootstrap/paths.php';
        require APP_ROOT . '/app/Hr4/Diagnostics/diagnostics.php';
        echo json_encode([
            'refs' => [diag_ref_no(1, 'DEMO-KIT', '2026-01-01'), diag_ref_no(1234567, 'HR3', '2026-11-29'), diag_ref_no(42, null, '2026-12-31'), diag_ref_no(7, 'FOOD-&-BEV', '2026-05-05')],
            'names' => [diag_patient_name(['first_name' => 'Juan', 'middle_name' => 'andres', 'last_name' => 'Dela Cruz']), diag_patient_name(['first_name' => 'Ana', 'middle_name' => '', 'last_name' => 'Reyes'])],
            'ages' => [diag_age('1990-12-01', '2026-11-30'), diag_age('1990-12-01', '2026-12-01'), diag_age(null), diag_age('0000-00-00')],
            'tiers' => [diag_tier('SG-4', 'Finance Manager'), diag_tier('SG-3', 'Sous Chef'), diag_tier('SG-1', 'Line Cook'), diag_tier(null, 'HR3 Manager'),
                        diag_tier(null, 'Warehouse Supervisor'), diag_tier('SG-2', 'Head Chef'), diag_tier('SG-5', 'Clerk'), diag_tier('', 'Server')],
            'steps' => array_map('diag_step', DIAG_STATUSES),
            'emails' => diag_email_list('HR@Atiera.example; bad, hr@atiera.example,  clinic@x.example'),
            'tests' => diag_tests("CBC\\r\\n  \\nUrinalysis \\n"),
        ]);`);
    if (!out) return;
    assert.deepEqual(out.refs, ['DS260101KIT0000001', 'DS261129HR31234567', 'DS261231GEN0000042', 'DS260505BEV0000007']);
    assert.deepEqual(out.names, ['Dela Cruz, Juan A.', 'Reyes, Ana']);
    assert.deepEqual(out.ages, [35, 36, null, null]);
    assert.deepEqual(out.tiers, ['Manager', 'Supervisor', 'Staff', 'Manager', 'Supervisor', 'Manager', 'Manager', 'Staff']);
    assert.deepEqual(out.steps, [1, 2, 3, 4, 5, 1, 1], 'For Approval → Billed are steps 1–5; Returned and Cancelled stay on step 1');
    assert.deepEqual(out.emails, ['hr@atiera.example', 'clinic@x.example']);
    assert.deepEqual(out.tests, ['CBC', 'Urinalysis']);
});

test('the request page enforces the process: no self-approval, remarks to return, owner-only completion, date order', () => {
    const page = read('public/hr4/diagnostics/requests.php');
    // The controller checks who may act; the service (app/Hr4/Diagnostics/RequestService.php) holds each step's rules.
    const controller = fs.readFileSync(path.join(root, 'app/Http/Controllers/Hr4/Diagnostics/RequestsController.php'), 'utf8');
    const service = fs.readFileSync(path.join(root, 'app/Hr4/Diagnostics/RequestService.php'), 'utf8');
    const step = name => service.slice(service.indexOf(`public function ${name}(`), service.indexOf('public function', service.indexOf(`public function ${name}(`) + 1));
    const action = name => controller.slice(controller.indexOf(`case '${name}':`), controller.indexOf('break;', controller.indexOf(`case '${name}':`)));
    assert.match(action('approve'), /hr_require\('diagnostic\.approve', \$target\)/);
    const approve = step('approve');
    assert.match(approve, /diag_is_mine\(\$request\)/, 'nobody approves their own check-up');
    assert.match(approve, /diag_make_referral\(/, 'approval makes the referral slip');
    assert.match(approve, /diag_email_referral\(\$draft, \$file, 'new'\)/, 'approval emails the clinic');
    assert.match(step('returnToEmployee'), /Add remarks/, 'a return needs remarks');
    for (const [name, method] of [['confirm', 'confirm'], ['reschedule', 'reschedule'], ['change_branch', 'changeBranch']]) {
        assert.match(action(name), /hr_require\('diagnostic\.approve', \$target\)/, `${name} is an HR action`);
        assert.match(step(method).slice(0, 400), /DIAG_PENDING/, `${name} works only while the clinic has not confirmed`);
    }
    assert.match(step('complete'), /!diag_is_mine\(\$request\)/, 'only the employee completes their own check-up');
    assert.match(action('complete'), /\$_FILES\['routing_slip'\] \?\? null/);
    assert.match(step('complete'), /hr_store_upload\(\$upload, 'diagnostics', DIAG_ROUTING_TYPES/, 'the routing slip goes to private storage');
    assert.match(action('bill'), /hr_require\('diagnostic\.bill', \$target\)/);
    assert.match(step('bill'), /\$due < \$soaDate/, 'the due date cannot be before the SOA date');
    // Every status change is conditional on the status it expects, so two people cannot both act on it.
    for (const match of page.matchAll(/hr_exec\('UPDATE diag_requests SET[\s\S]*?\);/g)) {
        if (match[0].includes('SET ref_no = ?')) {
            continue; // numbering the row just inserted, in the same transaction
        }
        assert.match(match[0], /AND status = \?/, 'status updates check the current status: ' + match[0].slice(0, 80));
    }
    const form = read('public/hr4/diagnostics/new.php');
    assert.match(form, /\$date < \$today/, 'past dates are refused on the server');
    assert.match(form, /min="<\?= date\('Y-m-d'\) \?>"/, 'past dates are disabled in the calendar');
    assert.match(form, /DIAG_OPEN_STATUSES/, 'one open request per employee');
});

test('files are private and served only after an access check', () => {
    const file = read('public/hr4/diagnostics/file.php');
    assert.ok(file.indexOf('diag_can_view($request)') < file.indexOf('hr_send_private_file($relative, $name)'), 'request files check access first');
    assert.match(file, /hr_require\('diagnostic\.setup'\);\s+\$relative = diag_setting/, 'signatures are for Clinic setup only');
    assert.match(read('app/Hr4/Diagnostics/diagnostics.php'), /hr_private_path\(\$relative\)/, 'referral slips are written under storage/private');
    assert.ok(!fs.existsSync(path.join(root, 'public/uploads/diagnostics')), 'nothing is stored under public/');
});

test('the module is in the sidebar, tabs, bookmarks, notifications, audit, exports and system status', (t) => {
    const out = runPhp(t, `
        define('APP_ROOT', getenv('HR_TEST_ROOT'));
        require APP_ROOT . '/bootstrap/paths.php';
        require APP_ROOT . '/app/Support/system/hr.php';
        require_once APP_ROOT . '/app/Shared/Notifications/notification-meta.php';
        require_once APP_ROOT . '/app/Shared/Notifications/notification-scope.php';
        require_once APP_ROOT . '/app/Support/system/audit.php';
        require_once APP_ROOT . '/app/Support/system/export.php';
        require_once APP_ROOT . '/app/Support/system/system-status.php';
        $_SESSION = ['user_id' => 'u1', 'employee_id' => 'e1', 'permissions' => ['diagnostic.request' => 'own']];
        $id = '0b7c2e1a-1111-4222-8333-444455556666';
        echo json_encode([
            'tabs' => array_column(hr_module_tabs_config()['diagnostics'][1], 0),
            'ess' => array_column(hr_module_tabs_config()['ess'][1], 0),
            'bookmarks' => app_navigation_pages()['hr4/diagnostics'] ?? [],
            'meta' => hr_notification_meta('diag_requests'),
            'link' => hr_notification_link(['source_table' => 'diag_requests', 'source_id' => $id, 'recipient_role' => 'employee', 'recipient_id' => 'u1']),
            'audit' => app_audit_module_label('diagnostics'),
            'export' => hr_export_reports()['diagnostics'] ?? null,
            'status' => app_system_departments()['HR4'],
            'badges' => [hr_badge('For Approval'), hr_badge('Approved - Pending Confirmation'), hr_badge('Billed / Closed')],
        ]);`);
    if (!out) return;
    assert.deepEqual(out.tabs, ['/hr4/diagnostics/requests.php', '/hr4/diagnostics/new.php', '/hr4/diagnostics/setup.php', '/hr4/diagnostics/reports.php']);
    assert.ok(out.ess.includes('/hr4/diagnostics/requests.php'), 'employees find it in Self-Service');
    assert.deepEqual(out.bookmarks, ['requests', 'new', 'setup', 'reports']);
    assert.equal(out.meta.department, 'HR4');
    assert.equal(out.link, '/hr4/diagnostics/requests.php?id=0b7c2e1a-1111-4222-8333-444455556666', 'a notification opens that request');
    assert.equal(out.audit, 'Diagnostic scheduling');
    assert.equal(out.export[2], 'password', 'medical and billing exports are password-protected by default');
    assert.ok(out.status[2].includes('diag_requests') && out.status[3].includes('diagnostics'));
    assert.match(out.badges[0], /hr-badge-warning/); assert.match(out.badges[1], /hr-badge-info/); assert.match(out.badges[2], /hr-badge-success/);
    assert.match(read('resources/views/layouts/navigation.php'), /\['Diagnostic Scheduling', '\/hr4\/diagnostics\/requests\.php', 'stethoscope'/);
    assert.match(read('app/Support/system/navigation.php'), /'benefits', 'diagnostics', 'separation'/, 'the folder is a known module for base paths');
});

test('the demo seed and its remove script go together', () => {
    const seed = read('database/seeds/20261208_diagnostic_seed.sql');
    const remove = read('database/seeds/20261208_diagnostic_seed_remove.sql');
    assert.match(seed, /WHERE employee_id LIKE 'emp-%' AND dob IS NULL/, 'only seeded people without a birth date get one');
    for (const status of ['For Approval', 'Approved - Pending Confirmation', 'Confirmed / Endorsed', 'Completed', 'Billed / Closed', 'Returned']) {
        assert.ok(seed.includes(`'${status}'`), `the demo has a ${status} request`);
    }
    assert.match(remove, /DELETE FROM diag_requests WHERE request_id LIKE 'diag-%'/);
});
