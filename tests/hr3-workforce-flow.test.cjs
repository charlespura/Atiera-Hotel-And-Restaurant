// The HR3 flow (docs/hr3-processes.md, "The HR3 flow"): plan and publish the roster → clock in → exceptions and
// requests → close the cut-off → payroll. The rules of one day without a database, and that every page, menu and
// job is wired to the shared rules. Database checks: tests/hr3-workforce-flow-database.php.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const xampp = '/Applications/XAMPP/xamppfiles/bin/php';
const php = process.env.PHP_BINARY || (fs.existsSync(xampp) ? xampp : 'php');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');

function runPhp(t, code) {
    const result = spawnSync(php, ['-r', code], { encoding: 'utf8', env: { ...process.env, HR_TEST_ROOT: root } });
    if (result.error && result.error.code === 'ENOENT') {
        t.skip('PHP is not installed');
        return null;
    }
    assert.equal(result.status, 0, result.stderr || result.stdout);
    return JSON.parse(result.stdout);
}

test('attendance exceptions compare a day with its schedule, and each goes to the person who acts first', t => {
    const out = runPhp(t, `
        require getenv('HR_TEST_ROOT') . '/app/Support/hr3_exceptions.php';
        $rules = ['grace' => 5, 'ot_min' => 30, 'clock_out_hours' => 6, 'face_below' => 50, 'ot_needs_approval' => true, 'late_pattern' => 3, 'absence_pattern' => 2];
        $day = ['work_date' => '2027-01-04', 'start_time' => '08:00:00', 'end_time' => '17:00:00', 'is_overnight' => 0, 'shift_name' => 'Day',
                'clock_in' => '2027-01-04 08:00:00', 'clock_out' => '2027-01-04 17:00:00', 'clock_in_match' => 80, 'clock_out_match' => 82];
        $night = ['work_date' => '2027-01-04', 'start_time' => '23:00:00', 'end_time' => '07:00:00', 'is_overnight' => 1, 'shift_name' => 'Night',
                  'clock_in' => '2027-01-04 22:58:00', 'clock_out' => null, 'clock_in_match' => 80, 'clock_out_match' => null];
        $next = strtotime('2027-01-05 08:00:00');
        $r = fn (array $change, ?array $rulesChange = null, int $now = 0) => hr3_exception_rules($change + $day, ($rulesChange ?? []) + $rules, $now ?: $next);
        echo json_encode([
            'normal' => $r([]),
            'no break punch' => $r(['break_in' => null, 'break_out' => null]),
            'early 60' => $r(['clock_out' => '2027-01-04 16:00:00']),
            'early 10' => $r(['clock_out' => '2027-01-04 16:50:00']),
            'early with OB' => $r(['clock_out' => '2027-01-04 16:00:00', 'ob_hours' => 2]),
            'early with half-day leave' => $r(['clock_out' => '2027-01-04 12:00:00', 'leave' => ['half_day' => 'PM', 'leave_name' => 'Vacation']]),
            'overtime' => $r(['clock_out' => '2027-01-04 19:10:00']),
            'overtime filed' => $r(['clock_out' => '2027-01-04 19:10:00', 'ot_hours' => 2.17]),
            'overtime, pay all' => $r(['clock_out' => '2027-01-04 19:10:00'], ['ot_needs_approval' => false]),
            '20 min after' => $r(['clock_out' => '2027-01-04 17:20:00']),
            'still open' => $r(['clock_out' => null], null, strtotime('2027-01-04 21:00:00')),
            'missing out' => $r(['clock_out' => null]),
            'night still open' => hr3_exception_rules($night, $rules, strtotime('2027-01-05 12:00:00')),
            'night missing' => hr3_exception_rules($night, $rules, strtotime('2027-01-05 13:30:00')),
            'weak' => $r(['clock_out_match' => 41.5]),
            'on leave' => $r(['leave' => ['half_day' => null, 'leave_name' => 'Sick Leave']]),
            'absent' => hr3_exception_rules(['clock_in' => null, 'clock_out' => null, 'absence' => ['status' => 'Recorded', 'absence_type' => 'Unexcused', 'days' => 1,
                'reviewed_at' => null, 'payroll_period_id' => null]] + $day, $rules, $next),
            'absent decided' => hr3_exception_rules(['clock_in' => null, 'clock_out' => null, 'absence' => ['status' => 'Recorded', 'absence_type' => 'Unexcused', 'days' => 1,
                'reviewed_at' => '2027-01-05 09:00:00', 'payroll_period_id' => null]] + $day, $rules, $next),
            'patterns' => hr3_exception_patterns(['2027-01-04' => ['late' => 12], '2027-01-05' => ['late' => 30], '2027-01-06' => ['late' => 6, 'absent' => false],
                '2027-01-07' => ['absent' => true, 'next_to_off' => true], '2027-01-11' => ['absent' => true, 'next_to_off' => true], '2027-01-12' => ['absent' => true, 'next_to_off' => false]],
                $rules, hr3_period_label('2027-01-01', '2027-01-15')),
            'two lates' => hr3_exception_patterns(['2027-01-04' => ['late' => 12], '2027-01-05' => ['late' => 30]], $rules, 'x'),
            'words' => [hr3_minutes_text(45), hr3_minutes_text(60), hr3_minutes_text(130), hr3_period_label('2027-01-16', '2027-01-31'), hr3_period_label('2026-12-16', '2027-01-02')],
            'absent choices' => array_keys(hr3_exception_resolutions('absent')),
            'early choices' => array_keys(hr3_exception_resolutions('early_out')),
        ]);
    `);
    if (!out) return;
    const kinds = r => Object.keys(r);
    assert.deepEqual(out.normal, [], 'a normal day is fine');
    assert.deepEqual(out['no break punch'], [], 'no "missing break" alarm for every kiosk day (the kiosk does not record breaks)');
    assert.deepEqual(out['early 60'].early_out.slice(0, 2), ['action', 'manager']);
    assert.equal(out['early 60'].early_out[3], 60);
    assert.equal(out['early 10'].early_out[0], 'info', 'a few minutes early is for information only');
    assert.deepEqual(out['early with OB'], [], 'approved official business excuses it');
    assert.deepEqual(out['early with half-day leave'], [], 'half-day leave excuses it');
    assert.deepEqual(kinds(out.overtime), ['unapproved_overtime']);
    assert.equal(out.overtime.unapproved_overtime[3], 130);
    assert.deepEqual(out['overtime filed'], [], 'filed overtime (approved or pending) covers it');
    assert.deepEqual(out['overtime, pay all'], [], 'when payroll pays all overtime, nothing to approve');
    assert.deepEqual(out['20 min after'], [], 'under the overtime minimum');
    assert.deepEqual(out['still open'], [], 'clock-out is still open a few hours after the shift');
    assert.deepEqual(out['missing out'].missing_clock_out.slice(0, 2), ['action', 'employee'], 'a missing clock-out is the employee\'s to fix');
    assert.deepEqual(out['night still open'], [], 'a night shift ends the next morning');
    assert.deepEqual(kinds(out['night missing']), ['missing_clock_out']);
    assert.deepEqual(out.weak.weak_face_match.slice(0, 2), ['serious', 'hr']);
    assert.match(out.weak.weak_face_match[2], /41\.5% at clock-out/);
    assert.deepEqual(kinds(out['on leave']), ['worked_on_leave']);
    assert.deepEqual(out.absent.absent.slice(0, 2), ['action', 'hr'], 'absences are HR\'s');
    assert.deepEqual(out['absent decided'], [], 'a decided absence is no longer open');
    assert.deepEqual(kinds(out.patterns).sort(), ['absence_pattern', 'late_pattern']);
    assert.match(out.patterns.late_pattern[2], /^Late 3 times in Jan 1–15 \(48 min in all\)$/);
    assert.match(out.patterns.absence_pattern[2], /^2 unexcused absences next to a rest day or holiday in Jan 1–15 \(Jan 7, Jan 11\)$/);
    assert.deepEqual(out['two lates'], []);
    assert.deepEqual(out.words, ['45 min', '1 h', '2 h 10 min', 'Jan 16–31', 'Dec 16–Jan 2']);
    assert.deepEqual(out['absent choices'], ['unexcused', 'excused', 'covered_by_leave'], 'an absence is always decided, never just dismissed');
    assert.deepEqual(out['early choices'], ['confirmed', 'dismissed']);
});

test('the HR3 sidebar and tabs follow the flow; CCTV and the old anomaly check are gone', t => {
    const nav = read('resources/views/layouts/navigation.php');
    const hr3 = nav.slice(nav.indexOf('$hr3Links = ['), nav.indexOf("'HR4 · Payroll & HCM'"));
    const order = ['Shift & Schedule', 'Time & Attendance', 'Leave Management', 'Timesheet & Cut-off', 'Claims & Reimbursement'].map(label => hr3.indexOf(`'${label}'`));
    assert.ok(order.every((at, i) => at > 0 && (i === 0 || at > order[i - 1])), 'plan → clock → leave → cut-off → claims');
    assert.match(hr3, /\$hr3Links\[2\],\s*\['Overtime & OB'[\s\S]*?\],\s*\$hr3Links\[3\], \$hr3Links\[4\]/, 'overtime sits between leave and the cut-off');
    assert.doesNotMatch(nav, /'Staffing Planner'/, 'the planner is the first Shift & Schedule tab, not its own sidebar item');

    const out = runPhp(t, `
        define('HR3_ROOT', getenv('HR_TEST_ROOT'));
        require HR3_ROOT . '/bootstrap/paths.php';
        require HR3_ROOT . '/app/Support/hr.php';
        $tabs = hr_module_tabs_config();
        $pick = fn (string $module) => array_map(fn ($tab) => [$tab[0], $tab[1], !empty($tab[5]['configure'])], $tabs[$module][1]);
        echo json_encode(['shift' => $pick('shift'), 'attendance' => $pick('attendance'), 'leave' => $pick('leave'), 'claims' => $pick('claims'),
            'timesheet' => $pick('timesheet'), 'staffing' => isset($tabs['staffing'])]);`);
    if (!out) return;
    assert.equal(out.shift[0][0], '/staffing/planner.php', 'plan first');
    assert.ok(out.shift.some(([p]) => p === '/shift/publish.php'), 'publish the roster');
    assert.ok(!out.shift.some(([p]) => p === '/shift/noShift.php'), 'people with no schedule show as a warning on Publish roster, not a tab');
    assert.deepEqual(out.attendance.filter(([, , c]) => !c).map(([p]) => p),
        ['/timeAndattendance/time.php', '/timeAndattendance/exceptions.php', '/timeAndattendance/corrections.php', '/timeAndattendance/absenceManagement.php']);
    assert.ok(out.attendance.some(([p, , c]) => p === '/timeCheck/clockinPython.php' && c), 'the kiosk is under Configure, for admins');
    assert.ok(out.attendance.some(([p, , c]) => p === '/timeAndattendance/rules.php' && c), 'HR3 attendance rules in HR3');
    assert.ok(out.leave.some(([p, l]) => p === '/leave/assignLeave.php' && l === 'Leave requests'), '"Assign Leave" is now "Leave requests"');
    assert.ok(out.leave.some(([p]) => p === '/leave/calendar.php') && out.leave.some(([p, , c]) => p === '/leave/blackouts.php' && c));
    assert.ok(out.claims.some(([, l]) => l === 'Claims to review') && !out.claims.some(([, l]) => /Assign/.test(l)), 'claims tabs say what managers do');
    assert.ok(out.claims.some(([p, , c]) => p === '/claims/claimsView.php' && !c), 'the budget summary is a report, not configuration');
    assert.ok(out.timesheet.some(([p]) => p === '/timesheet/cutoff.php'));
    assert.equal(out.staffing, false);

    for (const [file, key] of [['public/timeAndattendance/timenavbar.php', 'attendance'], ['public/shift/shiftnavbar.php', 'shift'], ['public/leave/leavenavbar.php', 'leave'],
        ['public/claims/claimsnavbar.php', 'claims'], ['public/timesheet/timesheetnavbar.php', 'timesheet']]) {
        const bar = read(file);
        assert.match(bar, new RegExp(`hr_module_tabs\\('${key}'\\);`), `${file} shows the shared tabs`);
        assert.doesNotMatch(bar, /\$roles/, `${file} no longer compares role names`);
    }
    assert.ok(!fs.existsSync(path.join(root, 'public/timeAndattendance/cctvMonitoring.php')), 'the CCTV page is removed');
    for (const file of ['public/timeAndattendance/timenavbar.php', 'app/Support/hr.php', 'app/Support/page_access.php', 'app/Support/navigation.php']) {
        assert.doesNotMatch(read(file), /cctv|GithubProject/i, `${file} has no CCTV link`);
    }
    for (const file of ['attendance_anomaly_report_csv', 'attendance_anomaly_report_excel', 'attendance_anomaly_report_pdf']) {
        assert.ok(!fs.existsSync(path.join(root, `public/timeAndattendance/${file}.php`)), `${file} is removed`);
    }
    assert.match(read('public/timeAndattendance/timeAnomaly.php'), /exceptions\.php/, 'old links land on Exceptions');
});

test('every place that changes or shows attendance uses the shared rules', () => {
    const face = read('app/Support/face_attendance.php');
    assert.match(face, /clock_in_match/, 'the kiosk saves the face match at clock-in');
    assert.match(face, /clock_out_match = \?/, 'and at clock-out');
    assert.match(face, /hr3_exceptions_scan\(\(string\) \$open\['work_date'\]/, 'the day is checked at clock-out');
    assert.match(face, /File an attendance correction/, 'a missed clock-out points to Corrections');
    assert.match(read('public/timeCheck/verifyPython.php'), /fa_record\([\s\S]*?\$check\['confidence'\]/);
    assert.match(read('app/Support/hr3_time.php'), /\|\| hr3_cutoff_closed_on\(\$date\)/, 'a closed cut-off locks HR3 records like an approved payroll');
    assert.match(read('app/Support/hr3_time.php'), /if \(hr3_locked\(\$date\)\) \{\s*continue; \/\/ the cut-off or payroll is closed/, 'no new absences on closed dates');
    assert.match(read('app/Support/hr3_requests.php'), /return hr3_locked\(\$date\);/, 'overtime and official business follow the cut-off too');
    assert.match(read('app/Support/hr3_time.php'), /DELETE FROM absences WHERE schedule_id = \? AND payroll_period_id IS NULL/, 'adding attendance removes an absence not yet deducted');
    for (const file of ['app/Support/dashboard.php', 'public/ess/home.php', 'public/shift/assignShift.php', 'app/Services/Chatbot/HrDataTools.php']) {
        assert.match(read(file), /hr3_roster_published_sql\(/, `${file}: staff see only published weeks`);
    }
    assert.match(read('app/Support/hr3_notifications.php'), /if \(hr3n_week_published\(\$employeeId, \$monday\)\) \{/, 'draft weeks send no change messages');
    assert.match(read('app/Support/hr3_leave.php'), /empty\(\$type\['ignores_blackout'\]\)/, 'blackout dates refuse planned leave only');
    assert.match(read('public/leave/assignLeave.php'), /hr3_leave_coverage\(\$r\)/, 'the approver sees coverage before deciding');
    assert.match(read('public/payroll/periods.php'), /hr3_cutoff_payroll_status\(/, 'payroll shows whether HR3 closed the cut-off');
    assert.match(read('public/overtime/requests.php'), /hr3_clocked_overtime\(/, 'overtime approvers see the clocked overtime');
    assert.match(read('app/Support/hr1.php'), /FROM attendance_exceptions WHERE employee_id = \? AND work_date >= \? AND severity <> 'info'/, 'probation reviews count real exceptions only');
    const cron = read('tools/cron/attendance_exceptions.php');
    for (const step of ['hr3_detect_absences(', 'hr3_timesheet_sync(', 'hr3_exceptions_scan(']) {
        assert.ok(cron.includes(step), `the night job runs ${step}`);
    }
});

test('the migration is safe to import twice', () => {
    const sql = read('database/migrations/20261218_hr3_workforce_flow.sql');
    for (const table of ['attendance_exceptions', 'attendance_corrections', 'timesheet_cutoffs', 'schedule_publications', 'leave_blackouts']) {
        assert.match(sql, new RegExp(`CREATE TABLE IF NOT EXISTS ${table} \\(`));
    }
    assert.equal((sql.match(/ADD COLUMN IF NOT EXISTS/g) || []).length, 3);
    assert.doesNotMatch(sql, /INSERT INTO (?!.*IGNORE)/, 'settings use INSERT IGNORE');
    assert.match(sql, /UNIQUE KEY one_per_day \(employee_id, work_date, type\)/, 'one exception per person, day and type');
    assert.match(read('README.md'), /20261218_hr3_workforce_flow\.sql/, 'the install list names it');
});
