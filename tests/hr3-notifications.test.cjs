// HR3 notifications sent from PHP (app/Support/hr3_notifications.php) instead of database triggers.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const xampp = '/Applications/XAMPP/bin/php';
const php = process.env.PHP_BINARY || (fs.existsSync(xampp) ? xampp : 'php');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const helper = read('app/Support/hr3_notifications.php');
const migration = read('database/migrations/20261202_hr3_notifications_in_php.sql');

function runPhp(t, code) {
    const result = spawnSync(php, ['-r', code], { encoding: 'utf8', env: { ...process.env, HR_TEST_ROOT: root } });
    if (result.error && result.error.code === 'ENOENT') {
        t.skip('PHP is not installed');
        return null;
    }
    assert.equal(result.status, 0, result.stderr || result.stdout);
    return JSON.parse(result.stdout);
}

test('the helper is self-contained and a failing notification never breaks the action', () => {
    assert.doesNotMatch(helper, /require[^;]*Support\/hr\.php/, 'old HR3 pages include it: loading hr.php would change their time zone');
    assert.match(helper, /function hr3_notify\(\?string \$userId,[\s\S]*?if \(!\$userId \|\| \$userId === \(\$options\['actor'\] \?\? null\)\) \{\s*return false;/,
        'nobody is told about their own action');
    for (const fn of ['hr3_notify', 'hr3_notify_approvers', 'hr3_notify_schedule_week', 'hr3_notify_shift_request_submitted', 'hr3_notify_shift_request_decided']) {
        const body = helper.slice(helper.indexOf(`function ${fn}(`), helper.indexOf('\n}\n', helper.indexOf(`function ${fn}(`)));
        assert.match(body, /catch \(Throwable \$error\)/, `${fn} logs failures instead of throwing`);
    }
    assert.match(helper, /\$row\['scope'\] === 'all' \|\| \(\$row\['scope'\] === 'department' && \$departmentId !== null && \$row\['department_id'\] === \$departmentId\)/,
        'approvers are chosen by permission scope and department');
});

test('messages read naturally', (t) => {
    const out = runPhp(t, `
        require getenv('HR_TEST_ROOT') . '/app/Support/hr3_notifications.php';
        echo json_encode([
            hr3n_week_summary('2027-01-04', ['2027-01-04' => 'Morning', '2027-01-05' => 'Morning', '2027-01-06' => 'Morning', '2027-01-08' => 'Night']),
            hr3n_week_summary('2027-01-04', []),
            hr3n_shift('Evening', '16:00:00', '01:00:00'),
            hr3n_shift_request_text(['type_name' => 'extra_shift', 'request_date' => '2026-11-26', 'shift_name' => 'Evening', 'start_time' => '16:00:00', 'end_time' => '01:00:00']),
            hr3n_shift_request_text(['type_name' => 'day_off', 'request_date' => '2026-11-26', 'shift_name' => 'Evening', 'start_time' => '16:00:00', 'end_time' => '01:00:00']),
            hr3n_shift_request_text(['type_name' => 'half day', 'request_date' => '2026-11-26', 'shift_name' => null, 'start_time' => null, 'end_time' => null]),
        ]);`);
    if (!out) return;
    assert.deepEqual(out, [
        'Mon–Wed: Morning. Thu: off. Fri: Night. Sat–Sun: off.',
        'Mon–Sun: off.',
        'Evening (4:00 PM – 1:00 AM)',
        'an extra shift on Thu, Nov 26: Evening (4:00 PM – 1:00 AM)',
        'a day off on Thu, Nov 26',
        'a half day on Thu, Nov 26',
    ]);
});

test('every place that changes a schedule tells the employee once per week', () => {
    const writers = {
        'public/shift/save_schedule.php': 2, 'public/shift/autoBalance.php': 1, 'public/shift/shiftAutoBalance.php': 1,
        'public/staffing/planner.php': 1, 'app/Services/Chatbot/HrActionTools.php': 1, 'public/mobileAppApi/mobile_addShiftApi.php': 2,
        'public/mobileAppApi/mobile_shift_api.php': 2, 'public/api/chatbotApi.php': 2,
    };
    for (const [file, calls] of Object.entries(writers)) {
        const source = read(file);
        assert.match(source, /hr3_notifications\.php/, `${file} loads the helper`);
        assert.equal((source.match(/hr3_schedule_changed\(/g) || []).length, calls, `${file} reports each schedule change`);
    }
    assert.match(helper, /register_shutdown_function\('hr3_flush_schedule_changes'\)/, 'changes are sent once, at the end of the request');
    assert.match(helper, /AND n\.is_read = 0 AND n\.created_at >= NOW\(\) - INTERVAL 30 MINUTE/, 'a recent unsent message for the same week is updated, not repeated');
    assert.doesNotMatch(read('public/shift/save_note.php'), /hr3_schedule_changed|hr3_notifications/, 'saving only a note does not notify');
});

test('shift requests go to schedule managers, and decisions to the employee, from every channel', () => {
    for (const file of ['public/shift/reqShift.php', 'public/mobileAppApi/mobile_shiftApi.php', 'public/api/chatbotApi.php']) {
        const source = read(file);
        assert.match(source, /hr3_notify_shift_request_submitted\(/, `${file}: new requests`);
        assert.equal((source.match(/hr3_notify_shift_request_decided\(\$\w+, true/g) || []).length, 2, `${file}: approved, and filed by an Admin or Manager`);
        assert.match(source, /hr3_notify_shift_request_decided\(\$\w+, false/, `${file}: rejected`);
    }
    for (const file of ['public/api/discord/requestShift.php', 'public/api/discord/process_shift_request.php']) {
        assert.match(read(file), /hr3_notify_shift_request_submitted\(\$request_id, hr3_employee_info\(/, `${file}: requests from Discord`);
    }
    assert.match(helper, /hr3_notify_approvers\('schedule\.manage', \$info\[1\], 'employee_shift_requests'/);
});

test('approved requests are applied once, when approved', () => {
    const page = read('public/shift/reqShift.php');
    assert.doesNotMatch(page, /Sync all approved requests/, 'opening the page re-applied every approved request');
    assert.equal((page.match(/reqshift_apply_to_schedule\(\$shiftConn,/g) || []).length, 2, 'the Approve button and Admin/Manager requests');
    assert.match(page, /str_replace\(' ', '_', strtolower\(trim\(\$reqType\)\)\)/, 'the database spells it "half day"');
    for (const file of ['public/mobileAppApi/mobile_shiftApi.php', 'public/api/chatbotApi.php']) {
        assert.doesNotMatch(read(file), /if \(\$status_id == \$statusRow\['status_id'\]\)/, `${file}: pending requests were applied before approval`);
    }
});

test('the migration removes only the triggers the code replaces', () => {
    for (const trigger of ['trg_employee_schedule_notify', 'trg_employee_schedule_update_notify', 'trg_shift_request_notify']) {
        assert.match(migration, new RegExp(`DROP TRIGGER IF EXISTS ${trigger};`));
    }
    assert.doesNotMatch(migration, /DROP TRIGGER IF EXISTS trg_claim_expense/, 'claim totals are a data rule and stay');
    assert.match(read('README.md'), /20261202_hr3_notifications_in_php\.sql/);
});
