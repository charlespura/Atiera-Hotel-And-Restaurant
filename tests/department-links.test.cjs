// Links between the 10 departments (offline, no database):
//   HR3 leave and shifts → LOG2 dispatch, CORE1 housekeeping, LOG1 work orders, HR2 training participants
//   HR2 training → ADM room booking and FIN training budget / trainer's bill
//   CORE1 occupancy and CORE2 banquets → HR3 staffing planner
//   LOG1 / FIN / CORE1 / CORE2 / LOG2 → ATIERAbot datasets (business amounts only)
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

test('people on approved leave cannot be given work in other departments; a missing shift only warns', () => {
    const workforce = read('app/Support/hr3/workforce.php');
    assert.match(workforce, /l\.status = 'Approved'/, 'only approved leave counts');
    assert.match(workforce, /if \(\$leave && !\$leave\['half_day'\]\) \{\s*return \['block' =>/, 'whole-day leave blocks the assignment');
    assert.match(workforce, /'state' => 'no_shift'/, 'no HR3 shift is a warning (overtime), not a block');
    assert.match(workforce, /'on_leave' \? ' disabled'/, 'people on leave cannot be picked in the lists');
    const assignments = {
        'public/log2/fleet/trips.php': 'driver dispatch',
        'public/core1/hotel/housekeeping.php': 'room attendant assignment',
        'public/log1/logistics/assets.php': 'work order technician',
        'public/hr2/training/sessions.php': 'training participants',
    };
    for (const [file, what] of Object.entries(assignments)) {
        const source = read(file);
        assert.match(source, /app\/Support\/hr3\/workforce\.php/, `${file} loads the HR3 availability helper`);
        assert.match(source, /wf_check\(/, `${what} checks HR3 leave and shifts`);
        assert.match(source, /\['block'\]/, `${what} refuses people on approved leave`);
    }
    for (const file of ['public/log2/fleet/trips.php', 'public/core1/hotel/housekeeping.php', 'public/log1/logistics/assets.php']) {
        assert.match(read(file), /wf_options\(/, `${file} shows who is on shift or on leave in the picker`);
    }
});

test('HR2 training books its room in ADM and commits its cost to the FIN training budget', () => {
    const sessions = read('public/hr2/training/sessions.php');
    assert.match(sessions, /INSERT INTO facility_reservations/, 'a session books an ADM room or hall');
    assert.match(sessions, /\$approved = hr_can\('facility\.manage'\);/, 'facility managers book at once');
    assert.match(sessions, /\$approved \? 'Approved' : 'Pending'/, 'the Administrative office approves bookings by others');
    assert.match(sessions, /hr_notify_permission\('facility\.manage', null, 'facility_reservations', \$reservationId,/, 'the Administrative office is told about the booking itself');
    assert.match(sessions, /FROM facility_reservations WHERE facility_id = \? AND status = 'Approved' AND start_at < \? AND end_at > \?/, 'room clashes are checked against approved bookings');
    assert.match(sessions, /fin_budget_check\(/, 'the estimated cost is checked against the budget');
    assert.match(sessions, /hr_can\('budget\.override'\)/, 'going over budget needs a budget override');
    assert.match(sessions, /fin_budget_record\('training_sessions', \$id, 'Committed'/, 'the cost is committed');
    assert.match(sessions, /fin_budget_release\('training_sessions'/, 'cancelling releases the commitment');
    const payables = read('public/fin/financials/payables.php');
    assert.match(payables, /name="training_session_id"/, 'Finance can link a trainer\'s bill to the session');
    assert.match(payables, /\['training_sessions', \$session\['session_id'\]\]/, 'the bill\'s budget check excludes the session\'s own commitment');
    assert.match(payables, /fin_budget_release\('training_sessions', \$session\['session_id'\]\)/, 'the bill replaces the commitment with the actual cost');
    const migration = read('database/migrations/20261128_department_links.sql');
    for (const column of ['facility_id', 'facility_reservation_id', 'department_id', 'estimated_cost', 'budget_override_reason']) {
        assert.match(migration, new RegExp(`ADD COLUMN IF NOT EXISTS ${column}\\b`), `training_sessions.${column} is added`);
    }
    assert.match(migration, /ALTER TABLE fin_bills ADD COLUMN IF NOT EXISTS training_session_id/);
});

test('the HR3 staffing planner needs schedule.manage, protects its forms and limits managers to their department', () => {
    const planner = read('public/hr3/staffing/planner.php');
    const head = planner.slice(0, planner.indexOf('if (hr_is_post())'));
    assert.match(head, /require_once (?:__DIR__ \. '(?:\/\.\.)+|APP_ROOT \. ')\/bootstrap\/app\.php';/);
    assert.match(head, /hr_require\('schedule\.manage'\);/, 'only schedulers open the planner');
    assert.match(planner, /if \(hr_is_post\(\)\) \{\s*hr_csrf_check\(\);/, 'the form token is checked first');
    assert.match(planner, /if \(!\$all\) \{\s*hr_forbidden\(/, 'only all-department schedulers change the settings');
    assert.match(planner, /if \(!\$mayPlan\(\$department\)\) \{\s*hr_forbidden\(/, 'a department manager plans only their department');
    assert.match(planner, /wf_free_employees\(\$department, \$date\)/, 'assignments are re-checked against who is free on the server');
    assert.match(planner, /\$date < date\('Y-m-d'\)/, 'past days cannot be filled');
    assert.doesNotMatch(planner, /INSERT INTO [^;]*employee_schedules[^;]*SELECT/, 'the planner never creates shifts on its own');
    const workforce = read('app/Support/hr3/workforce.php');
    assert.match(workforce, /FROM hotel_reservations/, 'needs come from CORE1 reservations');
    assert.match(workforce, /FROM rest_events WHERE status = 'Confirmed'/, 'and confirmed CORE2 banquets');
    const migration = read('database/migrations/20261128_department_links.sql');
    for (const key of ['staffing_rooms_per_attendant', 'staffing_arrivals_per_agent', 'staffing_guests_per_server', 'staffing_dept_housekeeping', 'staffing_dept_frontoffice', 'staffing_dept_fnb']) {
        assert.ok(migration.includes(`'${key}'`), `${key} setting is created`);
    }
});

test('the staffing planner is in the sidebar, the module tabs, the bookmarks and search', (t) => {
    const out = runPhp(t, `
        define('APP_ROOT', getenv('HR_TEST_ROOT'));
        require APP_ROOT . '/bootstrap/paths.php';
        require APP_ROOT . '/app/Support/system/hr.php';
        require_once APP_ROOT . '/app/Support/system/hr-pages.php';
        $tabs = hr_module_tabs_config();
        echo json_encode(['tabs' => array_column($tabs['shift'][1] ?? [], 0), 'bookmarks' => app_navigation_pages()['hr3/staffing'] ?? [],
            'search' => hr_module_pages()['staffing_planner'] ?? null]);`);
    if (!out) return;
    assert.equal(out.tabs[0], '/hr3/staffing/planner.php', 'the first Shift & Schedule tab: plan, then build and publish the roster');
    assert.deepEqual(out.bookmarks, ['planner']);
    assert.ok(out.search, 'search and chatbot link');
    assert.match(read('resources/views/layouts/navigation.php'), /\['Shift & Schedule', '\/hr3\/shift\/assign-shift\.php', 'calendar', '\/hr3\/shift\/\|\/hr3\/staffing\/'/,
        'the planner opens under Shift & Schedule in the sidebar');
    assert.match(read('app/Support/shared/dashboard.php'), /'\/hr3\/staffing\/planner\.php'/, 'the dashboard staffing card opens the planner');
});

test('ATIERAbot reads the five new departments with business amounts only, inside the token budget', (t) => {
    const out = runPhp(t, `
        define('APP_ROOT', getenv('HR_TEST_ROOT'));
        require APP_ROOT . '/app/Services/Chatbot/HrModuleDataTools.php';
        $names = ['purchase_requests', 'purchase_orders', 'stock_levels', 'suppliers', 'work_orders', 'budgets', 'payments', 'supplier_bills', 'receivables',
            'cash_position', 'hotel_rooms', 'occupancy', 'reservations', 'housekeeping_tasks', 'guest_feedback', 'restaurant_sales', 'open_orders', 'menu_items',
            'banquets', 'trips', 'vehicles', 'fuel_logs'];
        $class = new ReflectionClass(HrModuleDataTools::class);
        $all = [];
        foreach ($class->getConstant('DATASETS') as $name => [, , $permissions]) foreach ($permissions as $p) $all[$p] = 'all';
        $build = static function (array $permissions) use ($class) {
            $tools = $class->newInstanceWithoutConstructor();
            foreach (['identity' => ['employee_id' => 'e1', 'department_id' => 'd1'], 'access' => ChatbotAccess::fromIdentity(['permissions' => $permissions, 'roles' => ['X'], 'department_id' => 'd1'])] as $k => $v) {
                $prop = $class->getProperty($k); $prop->setAccessible(true); $prop->setValue($tools, $v);
            }
            return $tools;
        };
        $admin = $build($all);
        $spec = $class->getMethod('spec'); $spec->setAccessible(true);
        $fields = [];
        foreach ($names as $name) $fields[$name] = $spec->invoke($admin, $name, false)['fields'];
        $attendant = $spec->invoke($build(['housekeeping.view' => 'own']), 'housekeeping_tasks', false);
        $requester = $spec->invoke($build(['trip.request' => 'own']), 'trips', false);
        echo json_encode(['available' => $admin->available(), 'bytes' => strlen(json_encode($admin->definition(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
            'fields' => $fields, 'attendant' => [$attendant['scope'], $attendant['where'], $attendant['params']], 'requester' => [$requester['scope'], $requester['where'], $requester['params']],
            'employee' => $build(['trip.request' => 'own', 'maintenance.request' => 'own'])->available()]);`);
    if (!out) return;
    const names = Object.keys(out.fields);
    for (const name of names) assert.ok(out.available.includes(name), `${name} is offered when the role has its permission`);
    assert.ok(out.bytes < 3600, `the module tool for a full-access role stays small (${out.bytes} bytes)`);
    const forbidden = /\b(phone|email|address|id_number|id_type|tin|contact_person|contact_phone|contact_name|bank|salary|gross_pay|net_pay)\b/;
    for (const [name, sql] of Object.entries(out.fields)) {
        const selected = sql.replace(/\bv\.payee_type\b/g, '');
        assert.doesNotMatch(selected, forbidden, `${name} returns no contact details, IDs, bank details or pay`);
    }
    assert.match(out.fields.payments, /IF\(v\.payee_type IN \('Payroll', 'Employee claim', 'Final pay'\), NULL, v\.net_amount\)/, 'payroll, claim and final pay amounts are hidden');
    assert.match(out.fields.payments, /'Employee \(hidden\)'/, 'the employee behind a claim or final pay is hidden');
    assert.equal(out.attendant[0], 'self', 'a room attendant sees only the rooms assigned to them');
    assert.deepEqual(out.attendant[2], ['e1']);
    assert.equal(out.requester[0], 'self');
    assert.match(out.requester[1].join(' '), /t\.employee_id = \? OR t\.driver_id = \?/, 'staff see their own trip requests and the trips they drive');
    assert.deepEqual(out.employee.filter(n => names.includes(n)).sort(), ['trips', 'work_orders'], 'a plain employee gets only their own trips and work orders');
});
