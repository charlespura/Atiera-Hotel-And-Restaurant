// Weekly team roster (hr3/shift/assign-shift.php + resources/views/partials/shift-assignment-roster.php).
// Replaces schedule-zoom.test.cjs: the old zoom dialog became a full-screen button on the roster table.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
// A page under public/ is read with its controller, services and views (tests/support/page-source.cjs).
const { readSource: read } = require('./support/page-source.cjs');

test('only schedule managers see and save a roster, and department managers only their own department', () => {
    const page = read('public/hr3/shift/assign-shift.php');
    assert.match(page, /\$isManager = hr_scope_at_least\('schedule\.manage', 'department'\);/, 'access comes from the schedule.manage permission');
    assert.match(page, /if \(hr_is_post\(\)\) \{\s*hr_csrf_check\(\);\s*if \(!\$isManager\) \{\s*hr_forbidden/, 'everyone else is refused before anything is saved');
    assert.match(page, /\$department = \$ownDepartment \? \$userDepartment : hr_in\('department'\);/, 'department scope is locked to the own department');
    assert.match(page, /if \(!\$person \|\| !hr_can\('schedule\.manage', hr_target\(\$person\)\)\) \{/, 'each employee is checked before a cell is saved');
    assert.match(page, /createFromFormat\('!Y-m-d', \$date\)/, 'the week is a real date before it reaches SQL');
    assert.match(page, /hr3_schedule_save\(\$employeeId, \$date,/, 'cells are saved through the HR3 schedule rules');
    assert.match(page, /hr3_schedule_changed\(\$employeeId, \$date\);/, 'and the employee is told');
});

test('the old AJAX save endpoints are gone: the roster page saves cells itself', () => {
    const access = read('app/Support/system/page-access.php');
    for (const file of ['save_schedule.php', 'save_note.php', 'get_shifts.php', 'get_request_types.php', 'get_calendar_events.php', 'schedule_table_content.php']) {
        assert.ok(!fs.existsSync(path.join(root, 'public/shift', file)), `${file} is removed (not used)`);
        assert.doesNotMatch(access, new RegExp(`'hr3/shift/${file.replace('.', '\\.')}'`), `${file} has no page rule left`);
    }
});

test('locked cells (approved leave, unpaid holidays) and unchanged cells are never saved', () => {
    const page = read('public/hr3/shift/assign-shift.php');
    assert.match(page, /public static function locked\(/);
    assert.match(page, /self::locked\(\$week, \$employeeId, \$date\)\s*\|\| \$value === \(string\) \(\$week\['cells'\]\[\$employeeId\]\[\$date\] \?\? ''\)\) \{\s*continue;/);
    assert.doesNotMatch(page, /<script/, 'no page script: the grid is a plain form');
});
