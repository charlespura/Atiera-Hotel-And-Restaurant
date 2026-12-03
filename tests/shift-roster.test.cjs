// Weekly team roster (shift/assignShift.php + resources/views/partials/shift-assignment-roster.php).
// Replaces schedule-zoom.test.cjs: the old zoom dialog became a full-screen button on the roster table.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');

test('only schedule managers see and save a roster, and department managers only their own department', () => {
    const page = read('public/shift/assignShift.php');
    assert.match(page, /\$isManager = hr_scope_at_least\('schedule\.manage', 'department'\);/, 'access comes from the schedule.manage permission');
    assert.match(page, /if \(hr_is_post\(\)\) \{\s*hr_csrf_check\(\);\s*if \(!\$isManager\) \{\s*hr_forbidden/, 'everyone else is refused before anything is saved');
    assert.match(page, /\$department = \$ownDepartment \? \$userDepartment : hr_in\('department'\);/, 'department scope is locked to the own department');
    assert.match(page, /if \(!\$person \|\| !hr_can\('schedule\.manage', hr_target\(\$person\)\)\) \{/, 'each employee is checked before a cell is saved');
    assert.match(page, /createFromFormat\('!Y-m-d', \$date\)/, 'the week is a real date before it reaches SQL');
    assert.match(page, /hr3_schedule_save\(\$employeeId, \$date,/, 'cells are saved through the HR3 schedule rules');
    assert.match(page, /hr3_schedule_changed\(\$employeeId, \$date\);/, 'and the employee is told');
});

test('saving a shift or a note needs a signed-in user with schedule rights for that employee', () => {
    const access = read('app/Support/page_access.php');
    for (const file of ['save_schedule.php', 'save_note.php']) {
        const source = read(`public/shift/${file}`);
        assert.match(access, new RegExp(`'shift/${file.replace('.', '\\.')}' => \\['schedule\\.manage', 'department'\\]`), `${file} has a page rule`);
        assert.match(source, /if \(empty\(\$_SESSION\['user_id'\]\)\) \{\s*http_response_code\(401\);/, `${file} refuses signed-out requests`);
        assert.match(source, /\['permissions'\]\['schedule\.manage'\] \?\? null\) === 'department'/, `${file} checks a department manager's own staff`);
    }
    assert.match(read('public/shift/save_note.php'), /hr_enforce_page_access\(\);/);
});

test('locked cells (approved leave, unpaid holidays) and unchanged cells are never saved', () => {
    const page = read('public/shift/assignShift.php');
    assert.match(page, /function roster_locked\(/);
    assert.match(page, /roster_locked\(\$week, \$employeeId, \$date\)\s*\|\| \$value === \(string\) \(\$week\['cells'\]\[\$employeeId\]\[\$date\] \?\? ''\)\) \{\s*continue;/);
    assert.doesNotMatch(page, /<script/, 'no page script: the grid is a plain form');
});
