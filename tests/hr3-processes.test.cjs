// HR3 process rules (docs/hr3-processes.md): the arithmetic of a worked day, pay periods, and that every page
// uses the shared rules in app/Support/hr3/*.php instead of its own copy. Database checks: tests/hr3-processes-database.php.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const test = require('node:test');
const { readPage } = require('./support/page-source.cjs');

const root = path.resolve(__dirname, '..');
const xampp = '/Applications/XAMPP/xamppfiles/bin/php';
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

test('a worked day: paid time inside the shift, late and undertime separate, overtime after the shift', t => {
    const out = runPhp(t, `
        require getenv('HR_TEST_ROOT') . '/app/Support/hr3/time.php';
        $rules = ['grace' => 5, 'ot_min' => 30];
        $office = ['work_date' => '2027-01-04', 'start_time' => '08:00:00', 'end_time' => '17:00:00', 'break_minutes' => 60, 'is_overnight' => 0];
        $hotel = ['work_date' => '2027-01-04', 'start_time' => '07:00:00', 'end_time' => '15:00:00', 'break_minutes' => 20, 'is_overnight' => 0];
        $night = ['work_date' => '2027-01-04', 'start_time' => '23:00:00', 'end_time' => '07:00:00', 'break_minutes' => 20, 'is_overnight' => 1];
        $day = fn ($shift, $in, $out = null, $bin = null, $bout = null) => hr3_day_result($shift, ['clock_in' => $in, 'clock_out' => $out, 'break_in' => $bin, 'break_out' => $bout], $rules);
        echo json_encode([
            'exact office day' => $day($office, '2027-01-04 08:00:00', '2027-01-04 17:00:00'),
            'early arrival' => $day($office, '2027-01-04 07:30:00', '2027-01-04 17:00:00'),
            'within grace' => $day($office, '2027-01-04 08:04:00', '2027-01-04 17:00:00'),
            'late and stayed longer' => $day($office, '2027-01-04 08:30:00', '2027-01-04 17:30:00'),
            'left early' => $day($office, '2027-01-04 08:00:00', '2027-01-04 16:00:00'),
            'overtime' => $day($office, '2027-01-04 08:00:00', '2027-01-04 19:00:00'),
            'under 30 minutes after' => $day($office, '2027-01-04 08:00:00', '2027-01-04 17:20:00'),
            'hotel shift, paid short meal' => $day($hotel, '2027-01-04 07:00:00', '2027-01-04 15:00:00'),
            'long break' => $day($hotel, '2027-01-04 07:00:00', '2027-01-04 15:00:00', '2027-01-04 11:00:00', '2027-01-04 11:50:00'),
            'night shift' => $day($night, '2027-01-04 22:55:00', '2027-01-05 07:00:00'),
            'still in' => $day($office, '2027-01-04 08:20:00'),
            'paid hours' => [hr3_shift_hours($office), hr3_shift_hours($hotel), hr3_shift_hours($night)],
            'unpaid break' => [hr3_unpaid_break(20), hr3_unpaid_break(30), hr3_unpaid_break(60)],
        ]);
    `);
    if (!out) return;
    const pick = d => [d.total_hours, d.late_minutes, d.undertime_hours, d.overtime_hours, d.break_hours];
    assert.deepEqual(pick(out['exact office day']), [8, 0, 0, 0, 1], 'the unpaid lunch hour is taken off: 8 paid hours, no overtime');
    assert.deepEqual(pick(out['early arrival']), [8, 0, 0, 0, 1], 'arriving early is not overtime');
    assert.deepEqual(pick(out['within grace']), [7.93, 0, 0, 0, 1], 'within the grace minutes: not late');
    assert.deepEqual(pick(out['late and stayed longer']), [7.5, 30, 0, 0, 1], 'staying 30 minutes longer does not cancel being late (and is under the overtime minimum)');
    assert.deepEqual(pick(out['left early']), [7, 0, 1, 0, 1], 'leaving an hour early is 1 h undertime');
    assert.deepEqual(pick(out.overtime), [10, 0, 0, 2, 1], 'two hours after the shift are overtime');
    assert.deepEqual(pick(out['under 30 minutes after']), [8, 0, 0, 0, 1], '20 minutes after the shift is not overtime');
    assert.deepEqual(pick(out['hotel shift, paid short meal']), [8, 0, 0, 0, 0], 'a 20-minute meal in a non-stop hotel shift is paid');
    assert.deepEqual(pick(out['long break']), [7.5, 0, 0.5, 0, 0], 'a 50-minute break where 20 are allowed: 30 minutes undertime');
    assert.deepEqual(pick(out['night shift']), [8, 0, 0, 0, 0], 'an overnight shift ends the next morning');
    assert.equal(out['still in'].complete, false);
    assert.equal(out['still in'].late_minutes, 20);
    assert.deepEqual(out['paid hours'], [8, 8, 8]);
    assert.deepEqual(out['unpaid break'], [0, 0, 60]);
});

test('pay periods and rest between shifts', t => {
    const out = runPhp(t, `
        require getenv('HR_TEST_ROOT') . '/app/Support/hr3/time.php';
        echo json_encode([
            hr3_half_month('2027-01-15'), hr3_half_month('2027-01-16'), hr3_half_month('2027-01-31'), hr3_half_month('2028-02-20'),
            hr3_rest_hours(hr3_window('2027-01-04', '23:00:00', '07:00:00', true), hr3_window('2027-01-05', '07:00:00', '15:00:00')),
            hr3_rest_hours(hr3_window('2027-01-04', '15:00:00', '23:00:00'), hr3_window('2027-01-05', '07:00:00', '15:00:00')),
        ]);
    `);
    if (!out) return;
    assert.deepEqual(out.slice(0, 4), [['2027-01-01', '2027-01-15'], ['2027-01-16', '2027-01-31'], ['2027-01-16', '2027-01-31'], ['2028-02-16', '2028-02-29']],
        '1-15 and 16 to the last day of the month (the 31st is not its own period)');
    assert.equal(out[4], 0, 'night shift then morning shift: no rest');
    assert.equal(out[5], 8, 'afternoon then morning: 8 hours');
});

test('every HR3 page uses the shared rules', () => {
    const uses = {
        'public/hr3/time-check/verify-python.php': /fa_record\(/,
        'public/hr3/timesheet/timesheet.php': /hr3_timesheet_sync\(/,
        'public/hr3/timesheet/timesheet15day.php': /hr3_timesheet_decide\(/,
        'public/hr3/leave/assign-leave.php': /hr3_leave_file\(/,
        'public/hr3/leave/leave-balance.php': /hr3_leave_year_close\(/,
        'public/hr3/time-attendance/cronjob-absence.php': /hr3_detect_absences\(/,
        'public/hr3/time-attendance/absence-management.php': /hr3_absence_decide\(/,
        'app/Support/hr3/exceptions.php': /hr3_leave_file\(/,
        'public/hr3/time-attendance/correction-days.php': /hr3_correction_days\(/,
        'app/Support/hr3/time.php': /hr3_timesheet_reopen\(\(string\) \$person\['user_id'\], \$workDate\)/,
        'public/hr3/time-attendance/exceptions.php': /hr3_exception_resolve\(/,
        'public/hr3/time-attendance/corrections.php': /hr3_correction_approve\(/,
        'public/hr3/shift/assign-shift.php': /hr3_schedule_save\(/,
        'public/hr3/shift/shift-auto-balance.php': /hr3_schedule_save\(/,
        'public/hr3/staffing/planner.php': /hr3_schedule_save\(/,
        'public/hr3/shift/req-shift.php': /hr3sr_decide\(/,
        'public/hr3/claims/claims.php': /hr3c_handle_post\(/,
        // The password check and the hidden amounts: one copy for every claims page.
        'public/hr3/claims/view-assign-claim.php': /hr3c_lock\(\)/,
        'public/hr3/claims/employee-claims-detail.php': /hr3c_lock\(\)/,
        'public/hr3/claims/claims-view.php': /hr3c_lock\(\)/,
    };
    for (const [file, pattern] of Object.entries(uses)) {
        assert.match(file.startsWith('public/') ? readPage(file) : read(file), pattern, file);
    }
    assert.match(read('public/hr3/claims/claims.php'), /hr3c_lock\(\)/, 'claims.php keeps the password check');
    assert.doesNotMatch(read('public/hr3/claims/view-assign-claim.php'), /UPDATE claims|INSERT INTO claim/, 'decisions are made in claims.php only');
    // The old copies of the rules are gone.
    assert.doesNotMatch(read('public/hr3/timesheet/timesheet.php'), /INSERT INTO timesheet|date\('N', \$date\) >= 6/, 'no own timesheet SQL, no "skip weekends"');
    assert.doesNotMatch(read('public/hr3/timesheet/timesheet15day.php'), /FLOOR\(\(DAY\(t\.period_start\)-1\)\/15\)/, 'no 15-day arithmetic that made the 31st its own period');
    assert.doesNotMatch(readPage('hr3/leave/assign-leave.php'), /\(\$end_ts - \$start_ts\) \/ \(60\*60\*24\) \+ 1|DELETE FROM leave_requests/, 'no calendar-day count, no delete');
    assert.doesNotMatch(read('public/hr3/time-attendance/cronjob-absence.php'), /class AbsenceCronJob/);
    assert.match(read('public/hr3/time-attendance/cronjob-absence.php'), /Only attendance approvers can run absence detection/, 'a visitor cannot run it with ?run_cron=1');
    assert.ok(!fs.existsSync(path.join(root, 'public/hr3/shift/autoBalance.php')));
    assert.doesNotMatch(read('public/hr3/shift/shift-auto-balance.php'), /array_rand|die\("Discord bot token missing/, 'no random shifts; Discord is optional');
});

test('payroll reads HR3 the way HR3 records it', () => {
    const hr4 = read('app/Support/hr4/hr4.php');
    assert.match(hr4, /t\.pay_rule IN \('regular', 'special'\)/, 'holiday premiums by pay rule, not by the type name');
    assert.doesNotMatch(hr4, /stripos\(\$row\['type_name'\], 'Regular'\)/);
    assert.match(hr4, /status = 'Recorded' AND absence_type = 'Unexcused'/, 'unexcused absences are deducted');
    assert.match(hr4, /regular_holiday_rest_day_premium/, 'rest-day premium, also on holidays');
    assert.match(hr4, /hr3_leave_dates_of\(\$leave\)/, 'unpaid leave by the work days it counts');
    assert.match(hr4, /\$taxable = \$gross - \$conversionPay/, 'converted SIL is not taxed');
});

test('the migration covers every new column and is safe to run twice', () => {
    const sql = read('database/migrations/20261216_hr3_process_fixes.sql');
    for (const column of ['rest_day_work', 'balance_rule', 'count_rule', 'counted_dates', 'converted_days', 'pay_rule', 'endorsed_by', 'approved_by',
        'swap_employee_id', 'peer_status', 'max_amount', 'receipt_required', 'calc_version', 'absence_deduction', 'rest_day_pay', 'leave_conversion_pay']) {
        assert.match(sql, new RegExp(`ADD COLUMN IF NOT EXISTS ${column}\\b`), column);
    }
    assert.match(sql, /ADD UNIQUE KEY IF NOT EXISTS uniq_balance_year \(employee_id, leave_type_id, year\)/);
    assert.match(sql, /WHERE h\.holiday_name IN \('Maundy Thursday', 'Good Friday', 'Eid''l Fitr', 'Eid''l Adha'\)/, 'the four regular holidays');
    assert.doesNotMatch(sql, /^\s*USE\s/m, 'no database name (atiera_db or a copy)');
});

test('security and clean-up: no unused outside connections, no SQL built from input, private files', () => {
    for (const file of ['public/hr3/time-check/verify.php', 'public/hr3/timesheet/timesheet_sync_api.php', 'public/hr3/timesheet/timesheetSync.php',
        'public/hr3/timesheet/timesheetSyncOnline.php', 'public/api/timesheetApiOnline.php', 'public/syncOnlineToLocal', 'public/shared/settings/syncToCloud.php',
        'public/api/discord', 'public/hr3/shift/autoBalance.php', 'public/hr3/time-check/models']) {
        assert.ok(!fs.existsSync(path.join(root, file)), `${file} is removed (not used)`);
    }
    // Values from the address, the form or the session never go into the SQL text of these pages.
    for (const [file, pattern] of Object.entries({
        'public/hr3/claims/claims.php': /WHERE claim_id='\$claimId'/,
        'public/hr3/shift/download-calendar.php': /'\{\$employee_id\}'/,
        'public/hr3/shift/exportpdf.php': /'\{\$selected_(department|role)\}'/,
        'public/hr3/shift/pdfreport.php': /'\{\$selected_(department|role)\}'/,
        'public/hr3/shift/assign-shift.php': /'\{\$loggedInUserId\}'/,
        'public/hr3/leave/assign-leave.php': /'\{\$employeeId\}'/,
    })) {
        assert.doesNotMatch(read(file), pattern, file);
    }
    assert.match(read('public/hr3/shift/download-calendar.php'), /hr_can\('schedule\.view', hr_target\(\$owner\)\)/, 'only your own calendar or one in your scope');

    // Medical certificates, receipts, clock-in photos and face photos: private, shown only after a permission check.
    const files = read('app/Support/hr3/files.php');
    assert.match(files, /hr_private_path\('faces'\)/);
    const page = read('public/include/hr3-file.php');
    for (const kind of ["case 'leave'", "case 'claim'", "case 'clock_in'", "case 'face'"]) {
        assert.ok(page.includes(kind), kind);
    }
    assert.match(page, /hr3c_can_view\(\$claim\)/);
    assert.match(read('public/.htaccess'), /uploads\/\(\?:leave_attachments\|reference_image\|attenance\|attendance\)\|\(\?:hr3\/\)\?claims\/uploads\|\(\?:hr3\/\)\?timeCheck\/AtieraHr3\|\(\?:hr3\/\)\?timeCheck\/uploads\)\(\?:\/\|\$\) - \[R=404/);
    assert.match(read('python/face_service/atiera_face/settings.py'), /reference_root=PROJECT_ROOT \/ "storage" \/ "private" \/ "hr" \/ "faces"/);
    for (const file of ['public/hr3/leave/assign-leave.php', 'public/hr3/claims/claims.php', 'public/hr3/time-attendance/time.php', 'public/shared/user/user-profile.php']) {
        assert.doesNotMatch(read(file), /app_url\(\) \?>\/<\?= htmlspecialchars\(\$(r|row)\['(attachment|file_path|reference_image)'\]\)|imageUrl\(/, `${file} links files through include/hr3-file.php`);
    }
});

test('process gaps: unscheduled staff in payroll, worked shift times, Manila time, lighter pages', () => {
    const hr4 = read('app/Support/hr4/hr4.php');
    assert.match(hr4, /const HR4_NO_HR3_RECORD = /);
    assert.match(read('app/Hr4/Payroll/PayrollPeriodService.php'), /if \(\$unscheduled && !\$confirmedUnscheduled\)/, 'approval needs the confirmation');
    assert.match(read('app/Http/Controllers/Hr4/Payroll/PeriodsController.php'), /->approve\(\$period, \$me\['user_id'\], !empty\(\$_POST\['confirm_unscheduled'\]\)/, 'the confirmation comes from the form');
    assert.match(hr4, /WHERE \(employee_id = \? OR \(employee_id IS NULL AND user_id = \?\)\) AND status = 'Approved' AND period_start BETWEEN/, 'payroll reads timesheets by employee');
    assert.match(read('app/Support/hr3/face-attendance.php'), /INSERT INTO attendance \(attendance_id, schedule_id, user_id, employee_id,/);
    assert.match(read('public/hr3/shift/add-shift.php'), /This shift was already worked, so its times cannot change/);
    assert.match(read('app/Support/system/db.php'), /SET time_zone = '\+08:00'/, 'app/Support/system/db.php');
    assert.match(read('public/hr3/timesheet/timesheet.php'), /\$_GET\['start_date'\] = date\('Y-m-d', strtotime\('-31 days'\)\)/, 'the timesheet page shows 31 days by default');
    assert.match(read('public/hr3/time-attendance/time.php'), /\$dtWhere = 's\.work_date BETWEEN \? AND \?'/, 'the attendance list is limited to a date range (and paged by the server)');
    assert.match(read('public/hr3/time-attendance/time.php'), /attendance_insights_cached\('insights'/, 'the insights are cached');
    assert.match(read('config/heartbeat.php'), /filemtime\(\$cacheFile\) > time\(\) - 60/, 'one heartbeat a minute, not one per page view');
    for (const file of ['public/hr3/shift/assign-shift.php', 'public/hr3/shift/shift-auto-balance.php']) {
        assert.doesNotMatch(read(file), /function sendDiscordDM|function loadEnv/, `${file}: Discord through the notification queue, .env through app_env()`);
    }
    const leavePage = readPage('hr3/leave/assign-leave.php');
    assert.doesNotMatch(leavePage, /<script/, 'no page script: the server lists the leave types and balances (the employee script used to declare leaveSelect twice)');
    assert.doesNotMatch(leavePage + readPage('hr3/leave/leave-balance.php'), /ct\.name = 'Regular'/, 'leave for every active employee');
});

test('the claims lock opens only with the password, and wrong passwords are limited', t => {
    // The old NFC option unlocked claims by just opening include/nfc.php (no tag, no password).
    assert.equal(fs.existsSync(path.join(root, 'public/include/nfc.php')), false, 'include/nfc.php is gone');
    assert.equal(fs.existsSync(path.join(root, 'public/include/check_nfc_status.php')), false, 'check_nfc_status.php is gone');
    const out = runPhp(t, `
        session_id('claimslocktest'); $_SESSION = [];
        // Wrong tries are counted in the database (app/Support/system/step-up.php): a small in-memory stand-in.
        $GLOBALS['tries'] = []; $GLOBALS['lockedUntil'] = 0;
        function hr_one($sql, $params = []) { return ['password_hash' => password_hash('right-pass', PASSWORD_BCRYPT), 'is_active' => 1]; }
        function hr_val($sql, $params = []) {
            if (str_contains($sql, 'stepup_locked_until')) return $GLOBALS['lockedUntil'] > time();
            if (str_contains($sql, 'COUNT(*) FROM security_stepup_attempts')) return count($GLOBALS['tries']);
            return null;
        }
        function hr_exec($sql, $params = []) {
            if (str_starts_with($sql, 'INSERT INTO security_stepup_attempts')) $GLOBALS['tries'][] = time();
            elseif ($sql === 'DELETE FROM security_stepup_attempts WHERE user_id = ?') $GLOBALS['tries'] = [];
            elseif (str_contains($sql, 'stepup_locked_until = NOW() + INTERVAL 15 MINUTE')) $GLOBALS['lockedUntil'] = time() + 900;
            elseif (str_contains($sql, 'stepup_locked_until = NULL')) $GLOBALS['lockedUntil'] = 0;
            return 1;
        }
        function app_audit($action, $options = []) { return true; }
        require getenv('HR_TEST_ROOT') . '/app/Support/hr3/claims-lock.php';
        $_SESSION['user_id'] = 'u1';
        // An NFC session from before the change does not open the lock.
        $_SESSION['nfc_token'] = 'x'; $_SESSION['nfc_verified_at'] = time();
        $nfc = hr3c_lock()['open'];
        $_POST = ['verify_password' => '1', 'user_password' => 'wrong'];
        $errors = [];
        for ($i = 0; $i < 6; $i++) { $errors[] = hr3c_lock()['password_error']; }
        $_POST['user_password'] = 'right-pass';
        $blocked = hr3c_lock();
        $GLOBALS['tries'] = []; $GLOBALS['lockedUntil'] = 0; // 15 minutes later
        $open = hr3c_lock()['open'];
        echo json_encode(['nfc' => $nfc, 'sixth' => $errors[5], 'blocked' => $blocked['open'], 'open' => $open]);
    `);
    if (!out) return;
    assert.equal(out.nfc, false, 'an old NFC session does not open claims');
    assert.match(out.sixth, /Too many wrong passwords/);
    assert.equal(out.blocked, false, 'the right password waits until the limit ends');
    assert.equal(out.open, true, 'the right password opens the lock');
});
