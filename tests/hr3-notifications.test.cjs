// HR3 notifications sent from PHP (app/Support/hr3/notifications.php) instead of database triggers.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const test = require('node:test');
const { readPage } = require('./support/page-source.cjs');

const root = path.resolve(__dirname, '..');
const xampp = '/Applications/XAMPP/bin/php';
const php = process.env.PHP_BINARY || (fs.existsSync(xampp) ? xampp : 'php');
// A page under public/ is read with its controller, services and views (tests/support/page-source.cjs).
const { readSource: read } = require('./support/page-source.cjs');
const helper = read('app/Support/hr3/notifications.php');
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
    assert.doesNotMatch(helper, /require[^;]*Support\/system\/hr\.php/, 'old HR3 pages include it: loading hr.php would change their time zone');
    assert.match(helper, /function hr3_notify\(\?string \$userId,[\s\S]*?if \(!\$userId \|\| \$userId === \(\$options\['actor'\] \?\? null\)\) \{\s*return false;/,
        'nobody is told about their own action');
    for (const fn of ['hr3_notify', 'hr3_notify_approvers', 'hr3_notify_schedule_week', 'hr3_notify_shift_request_submitted', 'hr3_notify_shift_request_decided',
        'hr3_notify_leave_requested', 'hr3_notify_leave_decided', 'hr3_notify_leave_balance', 'hr3_notify_claim_submitted', 'hr3_notify_claim_decided',
        'hr3_notify_timesheets_waiting', 'hr3_notify_timesheets_decided', 'hr3_notify_attendance_exceptions']) {
        const body = helper.slice(helper.indexOf(`function ${fn}(`), helper.indexOf('\n}\n', helper.indexOf(`function ${fn}(`)));
        assert.match(body, /catch \(Throwable \$error\)/, `${fn} logs failures instead of throwing`);
    }
    assert.match(helper, /\$row\['scope'\] === 'all' \|\| \(\$row\['scope'\] === 'department' && \$departmentId !== null && \$row\['department_id'\] === \$departmentId\)/,
        'approvers are chosen by permission scope and department');
});

test('messages read naturally', (t) => {
    const out = runPhp(t, `
        require getenv('HR_TEST_ROOT') . '/app/Support/hr3/notifications.php';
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
        // Auto-balance, the staffing planner, approved shift requests (app/Support/hr3/shift-requests.php) and ATIERAbot.
        // The roster grid (hr3/shift/assign-shift.php) is checked in tests/shift-roster.test.cjs.
        'public/hr3/shift/shift-auto-balance.php': 1,
        'public/hr3/staffing/planner.php': 1, 'app/Support/hr3/shift-requests.php': 1, 'app/Services/Chatbot/HrActionTools.php': 1,
    };
    assert.ok(!fs.existsSync(path.join(root, 'public/hr3/shift/autoBalance.php')), 'the old unused auto-balance copy (no login check) is gone');
    for (const [file, calls] of Object.entries(writers)) {
        const source = read(file);
        assert.match(source, /\/notifications\.php/, `${file} loads the helper`);
        assert.equal((source.match(/hr3_schedule_changed\(/g) || []).length, calls, `${file} reports each schedule change`);
    }
    assert.match(helper, /register_shutdown_function\('hr3_flush_schedule_changes'\)/, 'changes are sent once, at the end of the request');
    assert.match(helper, /AND n\.is_read = 0 AND n\.created_at >= NOW\(\) - INTERVAL 30 MINUTE/, 'a recent unsent message for the same week is updated, not repeated');
});

test('shift requests go to schedule managers, and decisions to the employee, from every channel', () => {
    // The page uses the shift request rules; they notify: new requests, a swap the co-worker accepted, and decisions.
    assert.match(read('public/hr3/shift/req-shift.php'), /require_once APP_ROOT \. '\/app\/Support\/hr3\/shift-requests\.php';/);
    const rules = read('app/Support/hr3/shift-requests.php');
    assert.match(rules, /\/notifications\.php/);
    assert.equal((rules.match(/hr3_notify_shift_request_submitted\(\$\w+\)/g) || []).length, 2, 'a new request, and a swap once the co-worker accepted');
    assert.match(rules, /hr3_notify_shift_request_decided\(\$requestId, \$approve\)/, 'approved or rejected');
    assert.match(rules, /hr3_notify_employee\(\s*\(\s*string\) \$swap\['employee_id'\],\s*'employee_shift_requests'/, 'the co-worker is asked to accept a swap');
    // The Discord bot commands (public/api/discord/) were not used and had no signature check: removed. Shift requests
    // are filed in Shift → Request Shift; Discord still delivers the notifications.
    assert.ok(!fs.existsSync(path.join(root, 'public/api/discord')), 'no unsigned Discord request endpoint');
    assert.match(helper, /hr3_notify_approvers\(\s*'schedule\.manage',\s*\$info\[1\],\s*'employee_shift_requests'/);
});

test('approved requests are applied once, when approved', () => {
    const page = read('public/hr3/shift/req-shift.php');
    assert.doesNotMatch(page, /Sync all approved requests/, 'opening the page re-applied every approved request');
    assert.doesNotMatch(page, /INSERT INTO employee_schedules|DELETE FROM employee_schedules/, 'the page never writes schedules itself');
    const rules = read('app/Support/hr3/shift-requests.php');
    assert.equal((rules.match(/hr3sr_apply\(\$changes\)/g) || []).length, 1, 'only an approval applies a request, once, after the status changed');
    assert.match(rules, /function hr3sr_type[\s\S]*?str_replace\(' ', '_', strtolower\(trim\(\$name\)\)\)/, 'the database spells it "half day"');
});

test('leave messages read naturally', (t) => {
    const out = runPhp(t, `
        require getenv('HR_TEST_ROOT') . '/app/Support/hr3/notifications.php';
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
        // The Leave page files, decides and cancels through app/Support/hr3/leave.php, which notifies.
        'public/hr3/leave/assign-leave.php': [0, 0, 0],
        'app/Support/hr3/leave.php': [1, 2, 0],
        // Both balance pages give and change balances through app/Hr3/Leave/LeaveBalanceService.php.
        'app/Hr3/Leave/LeaveBalanceService.php': [0, 0, 3],
        'app/Services/Chatbot/HrActionTools.php': [0, 1, 0],
        'app/Services/Chatbot/HrWorkflowTools.php': [1, 1, 0],
    };
    const count = (source, pattern) => (source.match(pattern) || []).length;
    for (const [file, [requested, decided, balance]] of Object.entries(calls)) {
        const source = file.startsWith('public/') ? readPage(file) : read(file);
        assert.match(source, /\/notifications\.php|hr3\/leave\.php/, `${file} loads the helper (directly or through the leave rules)`);
        assert.equal(count(source, /hr3_leave_requested\(/g), requested, `${file}: new requests`);
        assert.equal(count(source, /hr3_leave_decided\(/g), decided, `${file}: approvals, rejections and cancellations`);
        assert.equal(count(source, /hr3_notify_leave_balance\(/g), balance, `${file}: balances`);
    }
    for (const page of ['hr3/leave/leave-balance.php', 'hr3/leave/employee-leave-balance.php']) {
        assert.match(readPage(page), /new LeaveBalanceService\(\)/, `${page} changes balances through the service`);
    }
    assert.match(helper, /hr3_notify_approvers\(\s*'leave\.approve',\s*\$info\[1\],\s*'leave_requests'/);
    assert.match(helper, /'actor' => \$actor \?\? hr3_actor\(\), 'alerts' => false/, 'balance messages are bell only');
    assert.match(helper, /function hr3_later\([\s\S]*?register_shutdown_function\(/,
        'requests and decisions are sent at the end of the request, after the balance is updated and the transaction is committed');
});

test('claim messages read naturally', (t) => {
    const out = runPhp(t, `
        require getenv('HR_TEST_ROOT') . '/app/Support/hr3/notifications.php';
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
        // The claim page uses app/Support/hr3/claims.php: submitted (to the department), approved, rejected, cancelled.
        'public/hr3/claims/claims.php': [0, 0],
        'app/Support/hr3/claims.php': [1, 3],
    };
    for (const [file, [submitted, decided]] of Object.entries(calls)) {
        const source = read(file);
        assert.match(source, /\/(notifications|claims)\.php/, `${file} loads the helper`);
        assert.equal((source.match(/hr3_claim_submitted\(/g) || []).length, submitted, `${file}: submitted claims`);
        assert.equal((source.match(/hr3_claim_decided\(/g) || []).length, decided, `${file}: approvals, rejections, payments and cancellations`);
    }
    assert.match(helper, /hr3_notify_approvers\(\s*'claims\.approve',\s*\$info\[1\],\s*'claims'/);
    assert.match(helper, /hr3_notify_approvers\(\s*'disbursement\.release',\s*null,\s*'fin_vouchers'/, 'approved peso claims go to FIN → Payments, like approved payroll');
    assert.match(helper, /hr3_notify_approvers\(\s*'claims\.pay',\s*/, 'other currencies go to whoever marks claims paid');
    assert.match(helper, /if \(!\$claim \|\| \$claim\['status'\] !== 'Submitted'\) \{\s*return 0;/, 'a draft tells nobody');
    assert.match(read('app/Support/hr3/claims.php'), /hr3_notify_approvers\(\s*'claims\.approve',\s*null,\s*'claims'/, 'an endorsed claim goes to Finance / Admin');
    const fin = read('app/Support/fin/fin.php');
    assert.match(fin, /'Claim paid',/, 'FIN → Payments sends its own message with the payment method');
    assert.doesNotMatch(fin, /hr3_claim_decided|hr3\/notifications/, 'so it does not send a second one');
});

test('timesheet and attendance messages read naturally', (t) => {
    const out = runPhp(t, `
        require getenv('HR_TEST_ROOT') . '/app/Support/hr3/notifications.php';
        echo json_encode([
            hr3n_list(['A']), hr3n_list(['A', 'B', 'C']), hr3n_list(['A', 'B', 'C', 'D', 'E', 'F'], 4),
            hr3n_hours('8.50'), hr3n_hours(1), hr3n_dates('2027-03-01', '2027-03-03'), hr3n_dates('2027-03-30', '2027-04-02'),
            hr3n_attendance_issue(['work_date' => '2027-03-02', 'summary' => 'Left at 4:10 PM, 50 min before the end of Morning 7:00 AM–3:00 PM']),
        ]);`);
    if (!out) return;
    assert.deepEqual(out, ['A', 'A, B and C', 'A, B, C, D and 2 more', '8.5 hours', '1 hour', 'Mar 1–3', 'Mar 30 – Apr 2',
        'Tue, Mar 2 (left at 4:10 PM, 50 min before the end of Morning 7:00 AM–3:00 PM)']);
});

test('timesheets: new ones go to timesheet approvers once a day, decisions to the employee, from every channel', () => {
    const calls = {
        // file: [timesheets made, decisions]
        'public/hr3/timesheet/timesheet.php': [1, 1],
        'public/hr3/timesheet/timesheet15day.php': [1, 1],
    };
    for (const [file, [made, decided]] of Object.entries(calls)) {
        const source = read(file);
        assert.match(source, /\/notifications\.php/, `${file} loads the helper`);
        assert.equal((source.match(/hr3_timesheets_waiting\(/g) || []).length, made, `${file}: new timesheets`);
        assert.equal((source.match(/hr3_timesheets_decided\(/g) || []).length, decided, `${file}: approvals and rejections`);
    }
    for (const file of ['public/hr3/timesheet/timesheet.php', 'public/hr3/timesheet/timesheet15day.php']) {
        assert.match(read(file), /\$timesheetsSince = \(string\) hr_val\('SELECT NOW\(\)'\);[^\n]*\ntry \{\n    hr3_timesheet_sync\([\s\S]{0,200}hr3_timesheets_waiting\(\$timesheetsSince\);/,
            `${file}: the time is taken on the connection that makes the timesheets (hr_db(), used by hr3_timesheet_sync())`);
    }
    // The timesheet cloud sync was not used, had no key and wrote any status it was sent: removed.
    for (const file of ['public/syncOnlineToLocal', 'public/hr3/timesheet/timesheetSyncOnline.php', 'public/hr3/timesheet/timesheet_sync_api.php',
        'public/hr3/timesheet/timesheetSync.php', 'public/api/timesheetApiOnline.php', 'public/shared/settings/syncToCloud.php']) {
        assert.ok(!fs.existsSync(path.join(root, file)), `${file} is removed`);
    }
    assert.match(helper, /hr3_notify_approvers\(\s*'timesheet\.approve',\s*\$departmentId \?: null,\s*'timesheet',\s*'waiting:'[\s\S]*?'once' => true/, 'at most once a day per department');
    assert.match(helper, /if \(!empty\(\$options\['once'\]\) && hr_all\(/, "'once' skips a notification the person already has");
});

test('attendance exceptions: one message per employee per check, work to the right approvers, only fresh news', () => {
    const rules = read('app/Support/hr3/exceptions.php');
    assert.equal((rules.match(/hr3_attendance_exceptions_found\(\$tell\);/g) || []).length, 1, 'one call after the whole check');
    assert.match(rules, /\$date >= date\('Y-m-d', \$now - 3 \* 86400\)/, 'only the last 3 days are news: the first check after installing stays quiet');
    assert.match(helper, /'alerts' => \$mustAct !== \[\] \|\| \$serious !== \[\]/, 'small issues stay in the bell');
    assert.match(helper, /if \(\$issue\['owner'\] === 'employee' \|\| \$issue\['severity'\] === 'info'/, 'approvers are not told about info items or what the employee fixes');
    assert.match(helper, /hr3_notify_approvers\(\s*'attendance\.correction\.approve',\s*\$departmentId \?: null,\s*'attendance_exceptions'[\s\S]*?\$owner === 'hr' \? \['scope' => 'all'\]/,
        'HR items go to company-wide approvers only');
    assert.match(read('app/Support/shared/notification-scope.php'), /'attendance_exceptions' => \['\/hr3\/time-attendance\/exceptions\.php', '\/hr3\/time-attendance\/time\.php'\]/,
        'everyone opens the Exceptions page (their own scope)');
    assert.match(read('app/Http/redirects.php'), /'hr3\/timeAndattendance\/anomaly_checker\.php' => 'hr3\/time-attendance\/exceptions\.php',/, 'the old checker address only redirects');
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
    const last = read('database/migrations/20261205_timesheet_attendance_notifications_in_php.sql');
    for (const trigger of ['trg_timesheet_status_notify', 'trg_attendance_anomaly_notify', 'trg_attendance_anomaly_update_notify']) {
        assert.match(last, new RegExp(`DROP TRIGGER IF EXISTS ${trigger};`));
    }
    assert.doesNotMatch(last, /DROP TRIGGER IF EXISTS (trg_claim_expense|user_audit_logs)/, 'data rules stay');
    assert.match(readme, /20261205_timesheet_attendance_notifications_in_php\.sql/);
});
