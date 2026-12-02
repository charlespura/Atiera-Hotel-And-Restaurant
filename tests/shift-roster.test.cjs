// Weekly team roster (shift/assignShift.php + resources/views/partials/shift-assignment-roster.php).
// Replaces schedule-zoom.test.cjs: the old zoom dialog became a full-screen button on the roster table.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');

test('only schedule managers can load a roster, and department managers only their own department', () => {
    const page = read('public/shift/assignShift.php');
    const endpoint = page.slice(page.indexOf("if (isset($_GET['ajax_filter']))"), page.indexOf("include __DIR__ . '/../../config/database/connection.php'"));
    assert.ok(page.indexOf("$accessScope = hr_view_scope('schedule.manage');") < page.indexOf("if (isset($_GET['ajax_filter']))"),
        'access comes from the schedule.manage permission, set for the whole page before the endpoint');
    assert.match(endpoint, /if \(\$accessScope === 'own'\) \{\s*http_response_code\(403\);/,
        'everyone else is refused before any database is opened');
    assert.match(endpoint, /if \(\$accessScope === 'department'\) \{/, 'department scope is locked to the own department');
    assert.match(endpoint, /You can only view your own department/);
    assert.match(endpoint, /\$selected_department = \$user_department_id;/);
    assert.match(endpoint, /createFromFormat\('!Y-m-d', \$requested_week_start\)/, 'the week is a real date before it reaches SQL');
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

test('roster counters count every editable cell, including one that is still saving', () => {
    const roster = read('resources/views/partials/shift-assignment-roster.php');
    const stats = roster.slice(roster.indexOf('function updateRosterStats()'), roster.indexOf('function updateSelectedEmployeeCount()'));
    assert.doesNotMatch(stats, /\.disabled/, 'a cell is disabled while it saves, so :disabled cannot mean "locked"');
    assert.match(roster, /const editable = \(select\) => select\.dataset\.locked !== '1';/);
    assert.match(roster, /data-locked="\$\{locked \? '1' : '0'\}"/, 'leave and unpaid holidays mark the cell as locked');
});

test('roster text from the database is escaped before it is put in the page', () => {
    const roster = read('resources/views/partials/shift-assignment-roster.php');
    assert.match(roster, /const escapeHtml = /);
    for (const field of ['employee.fullname', 'holiday.holiday_name', 'position.title']) {
        assert.match(roster, new RegExp(`escapeHtml\\(${field.replace('.', '\\.')}\\)`), `${field} is escaped`);
    }
    assert.doesNotMatch(roster, /\$\{employee\.fullname\}/, 'no raw employee names in HTML');
    assert.match(roster, /if \(\$accessScope === 'department'\): \?>/, 'the department lock uses the same scope as the rest of the partial');
});
