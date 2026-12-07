// Home dashboard (public/hr3/timesheet/dashboard.php, app/Support/shared/dashboard.php): page guard, safe SQL, permissions,
// and the attendance rules that can be checked without a database. tests/dashboard-database.php checks the figures
// against the demo data (CI database job).
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const xampp = '/Applications/XAMPP/xamppfiles/bin/php';
const php = process.env.PHP_BINARY || (fs.existsSync(xampp) ? xampp : 'php');
// A page under public/ is read with its controller, services and views (tests/support/page-source.cjs).
const { readSource: read } = require('./support/page-source.cjs');
const page = read('public/hr3/timesheet/dashboard.php');
const support = read('app/Support/shared/dashboard.php');
const snapshot = read('resources/views/partials/hr-overview.php');

function runPhp(t, code) {
    const result = spawnSync(php, ['-r', code], { encoding: 'utf8', env: { ...process.env, HR_TEST_ROOT: root } });
    if (result.error && result.error.code === 'ENOENT') {
        t.skip('PHP is not installed');
        return null;
    }
    assert.equal(result.status, 0, result.stderr || result.stdout);
    return JSON.parse(result.stdout);
}
const boot = `
    define('APP_ROOT', getenv('HR_TEST_ROOT'));
    require APP_ROOT . '/bootstrap/paths.php';
    require APP_ROOT . '/app/Support/shared/dashboard.php';
`;

test('the dashboard signs the user in and never puts request values into SQL', () => {
    assert.match(page, /require_once (?:__DIR__ \. '(?:\/\.\.)+|APP_ROOT \. ')\/bootstrap\/app\.php';/);
    for (const [name, source] of [['page', page], ['support', support], ['snapshot', snapshot]]) {
        assert.doesNotMatch(source, /\$_(GET|POST|REQUEST)\[/, `${name} reads request values only through hr_get()`);
        assert.doesNotMatch(source, /->query\(/, `${name} uses prepared statements (hr_all / hr_one / hr_val)`);
        assert.doesNotMatch(source, /real_escape_string/, `${name} does not build SQL by escaping strings`);
    }
    // The department filter is a choice from the departments table, and only for company-wide viewers.
    assert.match(page, /\$departments = \$scope === 'all' \? \$dashboardData->departments\(\)/);
    assert.match(page, /function departments\(\): array\s*\{\s*return hr_all\('SELECT department_id, name FROM departments ORDER BY name'\);/);
    assert.match(page, /\$department = in_array\(hr_get\('dept'\), array_column\(\$departments, 'department_id'\), true\)/);
    assert.match(page, /\$days = in_array\(\(int\) hr_get\('days'\), DASH_PERIODS, true\)/);
});

test('salaries are shown only to people who may see them, and every value printed in the snapshot is escaped', () => {
    assert.match(support, /function dash_can_see_pay\(\): bool\s*\{\s*return hr_scope_at_least\('employee\.sensitive\.view', 'department'\);/);
    assert.match(support, /if \(!\$withPay\) \{\s*foreach \(\$hired as &\$row\) \{\s*unset\(\$row\['salary_amount'\]\);/);
    assert.match(support, /'payroll' => \$withPay \? \(float\) \$people\['payroll'\] : null/);
    for (const echo of snapshot.matchAll(/<\?= (.+?) \?>/g)) {
        // escaped, a number, or a choice between two fixed class names
        assert.match(echo[1], /^(hr_e\(|\(int\) |count\()|\? '[a-z -]*' : '[a-z -]*'$/, `escaped: ${echo[1]}`);
    }
});

test('every permission the dashboard checks exists in a migration', () => {
    const migrations = fs.readdirSync(path.join(root, 'database/migrations')).map(f => read(`database/migrations/${f}`)).join('\n') + read('database/schema/atiera_db.sql');
    const used = new Set();
    for (const match of support.matchAll(/\b(?:hr_can|hr_can_any|hr_scope|hr_scope_at_least)\(([^)]*)\)/g)) {
        for (const name of match[1].matchAll(/'([a-z]+(?:\.[a-z]+)+)'/g)) used.add(name[1]);
    }
    assert.ok(used.size >= 40, `found ${used.size} permissions`);
    for (const name of used) assert.ok(migrations.includes(`'${name}'`), `${name} is used but no migration creates it`);
});

test('approvals come only from My approvals, so nothing is counted twice', () => {
    assert.match(support, /approvals_for_me\(1\)/);
    // The old combined "Waiting for your approval" card counted the same requests again.
    assert.doesNotMatch(support, /Waiting for your approval', \$total/);
    for (const permission of ['leave.approve', 'overtime.approve', 'claims.approve', 'facility.manage', 'compensation.approve']) {
        assert.doesNotMatch(support, new RegExp(`hr_can\\('${permission.replace('.', '\\.')}'\\)`), `${permission} is decided in My approvals`);
    }
});

test('late, absent, not in yet and leave follow the attendance grace setting (same rule as face clock-in)', (t) => {
    const out = runPhp(t, boot + `
        $now = strtotime('2026-11-30 09:00:00');
        $g = 7; // passed in, so no database is needed; pages use attendance_grace_minutes (Attendance Rules)
        $s = fn ($date, $starts, $in, $leave = false) => dash_shift_state($date, $starts, $in, $leave, $now, $g);
        $at = fn ($base, $seconds) => date('Y-m-d H:i:s', strtotime($base) + $seconds);
        echo json_encode([
            'graceMinutes' => $g,
            'onTime' => $s('2026-11-30', '2026-11-30 08:00:00', $at('2026-11-30 08:00:00', $g * 60)),
            'late' => $s('2026-11-30', '2026-11-30 08:00:00', $at('2026-11-30 08:00:00', $g * 60 + 1)),
            'leave' => $s('2026-11-30', '2026-11-30 08:00:00', null, true),
            'notIn' => $s('2026-11-30', '2026-11-30 08:00:00', null),
            'grace' => $s('2026-11-30', $at('2026-11-30 09:00:00', -($g * 60) + 60), null),
            'later' => $s('2026-11-30', '2026-11-30 15:00:00', null),
            'absent' => $s('2026-11-29', '2026-11-29 08:00:00', null),
            'noShiftIn' => $s('2026-11-29', null, '2026-11-29 10:30:00'),
            'noShiftToday' => $s('2026-11-30', null, null),
            'noShiftPast' => $s('2026-11-28', null, null),
            'minutes' => dash_minutes_late('2026-11-30 08:00:00', '2026-11-30 08:42:59'),
            'noStart' => dash_minutes_late(null, '2026-11-30 08:42:00'),
        ]);`);
    if (!out) return;
    assert.equal(out.graceMinutes, 7);
    assert.match(support, /\$grace = \(\$graceMinutes \?\? dash_late_grace_minutes\(\)\) \* 60;/, 'without a value the grace comes from the attendance setting');
    assert.match(support, /return hr3_rules\(\)\['grace'\];/, 'the same grace setting as face clock-in');
    assert.equal(out.onTime, 'on_time', 'exactly the grace minutes is still on time');
    assert.equal(out.late, 'late');
    assert.equal(out.leave, 'leave');
    assert.equal(out.notIn, 'not_in', 'started today, no clock-in');
    assert.equal(out.grace, 'upcoming', 'inside the grace period');
    assert.equal(out.later, 'upcoming');
    assert.equal(out.absent, 'absent');
    assert.equal(out.noShiftIn, 'on_time', 'a schedule without a shift cannot be late');
    assert.equal(out.noShiftToday, 'upcoming');
    assert.equal(out.noShiftPast, 'absent');
    assert.equal(out.minutes, 42);
    assert.equal(out.noStart, 0);
});

test('scope filters: all, one department (plus own record), own records, and the department filter for all only', (t) => {
    const out = runPhp(t, boot + `
        $_SESSION = ['employee_id' => 'emp-1', 'department_id' => 'dept-1'];
        echo json_encode([
            'all' => dash_where('all'),
            'allDept' => dash_where('all', 'dept-9'),
            'department' => dash_where('department', 'dept-9'),
            'own' => dash_where('own', 'dept-9', 'x'),
            'groups' => [dash_group_of('HR3'), dash_group_of('CORE1'), dash_group_of('LOG2'), dash_group_of('FIN'), dash_group_of('ME')],
            'initials' => [dash_initials('Gina General Manager (Demo)'), dash_initials('Cher'), dash_initials('  ')],
        ]);`);
    if (!out) return;
    assert.deepEqual(out.all, ['1 = 1', []]);
    assert.deepEqual(out.allDept, ['1 = 1 AND e.department_id = ?', ['dept-9']]);
    assert.deepEqual(out.department, ['(e.department_id = ? OR e.employee_id = ?)', ['dept-1', 'emp-1']], 'a manager cannot pick another department');
    assert.deepEqual(out.own, ['x.employee_id = ?', ['emp-1']]);
    assert.deepEqual(out.groups, ['hr', 'hotel', 'logistics', 'finance', 'other']);
    assert.deepEqual(out.initials, ['GM', 'C', '?']);
});

test('the dashboard view follows attendance.view scope, and pay follows employee.sensitive.view', (t) => {
    const out = runPhp(t, boot + `
        $cases = [];
        foreach ([['attendance.view' => 'all', 'employee.sensitive.view' => 'all'], ['attendance.view' => 'department', 'employee.sensitive.view' => 'own'],
                  ['attendance.view' => 'own'], ['leave.request' => 'own']] as $permissions) {
            $_SESSION = ['permissions' => $permissions];
            $cases[] = [dash_scope(), dash_can_see_pay()];
        }
        foreach (['Admin', 'Manager', 'Employee'] as $role) {
            $_SESSION = ['roles' => $role, 'role_list' => [$role]]; // a role name alone grants nothing
            $cases[] = [dash_scope(), dash_can_see_pay()];
        }
        echo json_encode($cases);`);
    if (!out) return;
    assert.deepEqual(out, [['all', true], ['department', false], ['own', false], ['own', false], ['own', false], ['own', false], ['own', false]]);
});

test('department tests that scan the dashboard cards read the new support file', () => {
    assert.match(support, /'\/hr3\/staffing\/planner\.php'/, 'the staffing card opens the planner');
    assert.ok(read('tests/department-links.test.cjs').includes("read('app/Support/shared/dashboard.php')"));
    assert.ok(read('tests/core-log2.test.cjs').includes("'app/Support/shared/dashboard.php'"));
    assert.ok(read('tests/diagnostics.test.cjs').includes("'app/Support/shared/dashboard.php'"));
});
