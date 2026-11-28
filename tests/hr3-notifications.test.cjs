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
    for (const fn of ['hr3_notify', 'hr3_notify_approvers', 'hr3_notify_schedule_week', 'hr3_notify_shift_request_submitted', 'hr3_notify_shift_request_decided',
        'hr3_notify_leave_requested', 'hr3_notify_leave_decided', 'hr3_notify_leave_balance', 'hr3_notify_claim_submitted', 'hr3_notify_claim_decided']) {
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

test('leave messages read naturally', (t) => {
    const out = runPhp(t, `
        require getenv('HR_TEST_ROOT') . '/app/Support/hr3_notifications.php';
        $leave = ['leave_name' => 'Vacation Leave', 'start_date' => '2026-12-01', 'end_date' => '2026-12-03', 'total_days' => '3.00', 'days_left' => '12.00'];
        echo json_encode([
            hr3n_leave_text($leave),
            hr3n_leave_text(['leave_name' => 'Sick', 'start_date' => '2026-12-30', 'end_date' => '2027-01-02', 'total_days' => '4.00']),
            hr3n_leave_text(['leave_name' => 'Sick', 'start_date' => '2026-12-30', 'end_date' => null, 'total_days' => '0.50']),
            hr3n_days_left($leave),
            hr3n_days_left(['days_left' => '1.50'] + $leave),
            hr3n_days_left(['days_left' => '0.00'] + $leave),
            hr3n_days_left(['days_left' => null] + $leave),
            hr3n_days('1.00'),
        ]);`);
    if (!out) return;
    assert.deepEqual(out, [
        'Vacation Leave for Dec 1–3 (3 days)',
        'Sick leave for Dec 30 – Jan 2 (4 days)',
        'Sick leave for Dec 30 (half a day)',
        ' You have 12 days of Vacation Leave left.',
        ' You have only 1.5 days of Vacation Leave left.',
        ' You have no Vacation Leave left.',
        '',
        '1 day',
    ]);
});

test('leave requests go to leave approvers, and decisions and balances to the employee, from every channel', () => {
    const calls = {
        // file: [requests filed, decisions, balances given or changed]
        'public/leave/assignLeave.php': [2, 1, 0],
        'public/leave/leaveBalance.php': [0, 0, 2],
        'public/leave/employeeLeaveBalance.php': [0, 0, 1],
        'public/api/chatbotApi.php': [2, 4, 3],
        'public/mobileAppApi/mobile_leaveApi.php': [2, 4, 3],
        'app/Services/Chatbot/HrActionTools.php': [0, 1, 0],
        'app/Services/Chatbot/HrWorkflowTools.php': [1, 1, 0],
    };
    const count = (source, pattern) => (source.match(pattern) || []).length;
    for (const [file, [requested, decided, balance]] of Object.entries(calls)) {
        const source = read(file);
        assert.match(source, /hr3_notifications\.php/, `${file} loads the helper`);
        assert.equal(count(source, /hr3_leave_requested\(/g), requested, `${file}: new requests`);
        assert.equal(count(source, /hr3_leave_decided\(/g), decided, `${file}: approvals, rejections and cancellations`);
        assert.equal(count(source, /hr3_notify_leave_balance\(/g), balance, `${file}: balances`);
    }
    assert.match(helper, /hr3_notify_approvers\('leave\.approve', \$info\[1\], 'leave_requests'/);
    assert.match(helper, /'actor' => \$actor \?\? hr3_actor\(\), 'alerts' => false/, 'balance messages are bell only');
    assert.match(helper, /function hr3_later\([\s\S]*?register_shutdown_function\(/,
        'requests and decisions are sent at the end of the request, after the balance is updated and the transaction is committed');
});

test('claim messages read naturally', (t) => {
    const out = runPhp(t, `
        require getenv('HR_TEST_ROOT') . '/app/Support/hr3_notifications.php';
        $claim = ['reference_id' => '20261128093012', 'total_amount' => '1250.00', 'currency_code' => 'PHP', 'event_name' => 'Transportation'];
        echo json_encode([
            hr3n_claim_text($claim),
            hr3n_claim_text(['currency_code' => 'usd', 'total_amount' => '40.5', 'event_name' => null] + $claim),
            hr3n_claim_paid_in_fin($claim),
            hr3n_claim_paid_in_fin(['currency_code' => 'USD'] + $claim),
            hr3n_claim_paid_in_fin(['total_amount' => '0.00'] + $claim),
            hr3n_note('Reason', "No official   receipt"),
            hr3n_note('Purpose', 'Taxi to the supplier!'),
            hr3n_note('Reason', '  '),
        ]);`);
    if (!out) return;
    assert.deepEqual(out, [
        'claim 20261128093012 for ₱1,250.00 (Transportation)',
        'claim 20261128093012 for USD 40.50',
        true,
        false,
        false,
        ' Reason: No official receipt.',
        ' Purpose: Taxi to the supplier!',
        '',
    ]);
});

test('submitted claims go to claim approvers, and decisions to the employee, from every channel', () => {
    const calls = {
        // file: [submitted, decided]
        'public/claims/claims.php': [1, 3],
        'public/claims/viewAssignClaim.php': [1, 3],
        'public/api/chatbotApi.php': [1, 5],
        'public/mobileAppApi/mobile_claimsApi.php': [1, 5],
    };
    for (const [file, [submitted, decided]] of Object.entries(calls)) {
        const source = read(file);
        assert.match(source, /hr3_notifications\.php/, `${file} loads the helper`);
        assert.equal((source.match(/hr3_claim_submitted\(/g) || []).length, submitted, `${file}: submitted claims`);
        assert.equal((source.match(/hr3_claim_decided\(/g) || []).length, decided, `${file}: approvals, rejections, payments and cancellations`);
    }
    for (const file of ['public/api/chatbotApi.php', 'public/mobileAppApi/mobile_claimsApi.php']) {
        assert.match(read(file), /\$changing = \$\w+->query\("SELECT claim_id FROM claims WHERE claim_id IN \(\$idsList\) AND \$statusFilter"\)[\s\S]*?foreach \(\$changing as \$row\) \{\s*hr3_claim_decided\(\$row\['claim_id'\]/,
            `${file}: a bulk action tells only the employees whose claims it changed`);
    }
    assert.match(helper, /hr3_notify_approvers\('claims\.approve', \$info\[1\], 'claims'/);
    assert.match(helper, /hr3_notify_approvers\('disbursement\.release', null, 'fin_vouchers'/, 'approved peso claims go to FIN → Payments, like approved payroll');
    assert.match(helper, /hr3_notify_approvers\('claims\.pay', /, 'other currencies go to whoever marks claims paid');
    assert.match(helper, /if \(!\$claim \|\| \$claim\['status'\] !== 'Submitted'\) \{\s*return 0;/, 'a draft tells nobody');
    const fin = read('app/Support/fin.php');
    assert.match(fin, /'Claim paid',/, 'FIN → Payments sends its own message with the payment method');
    assert.doesNotMatch(fin, /hr3_claim_decided|hr3_notifications/, 'so it does not send a second one');
});

test('the migrations remove only the triggers the code replaces, and an imported migration is never edited', () => {
    for (const trigger of ['trg_employee_schedule_notify', 'trg_employee_schedule_update_notify', 'trg_shift_request_notify']) {
        assert.match(migration, new RegExp(`DROP TRIGGER IF EXISTS ${trigger};`));
    }
    assert.doesNotMatch(migration, /trg_leave|notifications_role_alerts/,
        '20261202 was already imported: new removals go in a new migration, or they never run on those databases');
    const leave = read('database/migrations/20261203_leave_notifications_in_php.sql');
    for (const trigger of ['trg_leave_request_notify', 'trg_leave_balance_notify', 'trg_leave_balance_initial_notify', 'notifications_role_alerts']) {
        assert.match(leave, new RegExp(`DROP TRIGGER IF EXISTS ${trigger};`));
    }
    for (const sql of [migration, leave]) {
        assert.doesNotMatch(sql, /DROP TRIGGER IF EXISTS trg_(claim|timesheet|attendance)/, 'claims, timesheet and attendance triggers stay until their code is moved');
    }
    const claims = read('database/migrations/20261204_claim_notifications_in_php.sql');
    for (const trigger of ['trg_claim_notify', 'trg_claim_status_update_notify']) {
        assert.match(claims, new RegExp(`DROP TRIGGER IF EXISTS ${trigger};`));
    }
    assert.doesNotMatch(claims, /DROP TRIGGER IF EXISTS trg_(claim_expense|timesheet|attendance)/, 'claim totals are a data rule; timesheet and attendance move later');
    const readme = read('README.md');
    assert.match(readme, /20261202_hr3_notifications_in_php\.sql/);
    assert.match(readme, /20261203_leave_notifications_in_php\.sql/);
    assert.match(readme, /20261204_claim_notifications_in_php\.sql/);
});
