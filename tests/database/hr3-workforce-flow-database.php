<?php

/**
 * Database checks for the HR3 flow (docs/hr3-processes.md, "The HR3 flow"): attendance exceptions, corrections,
 * absences decided from the inbox, the cut-off lock, roster publishing, leave blackouts and coverage.
 * The rules use their own transactions, so this cannot be rolled back: it makes its own sample rows (ids starting
 * with "hr3w-") and deletes them at the end. Use a copy of the database, never the live one:
 *
 *   LOCAL_DB_NAME=atiera_db_copy HR3_OPERATIONS_DB_TEST=1 php tests/database/hr3-workforce-flow-database.php
 */
if (PHP_SAPI !== 'cli' || getenv('HR3_OPERATIONS_DB_TEST') !== '1') {
    fwrite(STDERR, "Set HR3_OPERATIONS_DB_TEST=1 (and point .env or LOCAL_DB_NAME at a test copy of the database).\n");
    exit(1);
}
putenv('HR3_AUDIT_DISABLED=1');
$_SESSION = [];
require_once dirname(__DIR__, 2) . '/app/Hr3/Timesheet/cutoff.php';
require_once dirname(__DIR__, 2) . '/app/Hr3/Shift/roster.php';
require_once dirname(__DIR__, 2) . '/app/Hr3/Leave/leave.php';
require_once dirname(__DIR__, 2) . '/app/Shared/Approvals/approvals.php';

$checks = 0;
$failed = 0;
$check = static function (bool $pass, string $message) use (&$checks, &$failed): void {
    $checks++;
    if (!$pass) {
        $failed++;
        fwrite(STDERR, "FAIL $message\n");
    }
};
$dept = 'hr3w-dept';
[$emp, $mgr, $hr] = ['hr3w-emp', 'hr3w-mgr', 'hr3w-hr'];
$as = static function (string $id, array $permissions) use ($dept): void {
    $_SESSION = ['employee_id' => $id, 'department_id' => $dept, 'user_id' => $id, 'permissions' => $permissions, 'rbac_loaded' => true];
};
$empPerms = ['attendance.view' => 'own', 'attendance.correction.request' => 'own', 'leave.request' => 'own', 'schedule.view' => 'own'];
$mgrPerms = ['attendance.view' => 'department', 'attendance.correction.approve' => 'department', 'overtime.approve' => 'department', 'schedule.manage' => 'department',
    'leave.approve' => 'department', 'timesheet.approve' => 'department'];
$hrPerms = ['attendance.view' => 'all', 'attendance.correction.approve' => 'all', 'schedule.manage' => 'all', 'timesheet.approve' => 'all', 'leave.approve' => 'all'];

// Settings the checks depend on, put back at the end.
$settings = ['overtime_requires_approval' => 1, 'attendance_late_pattern' => 3, 'attendance_face_review_below' => 50, 'leave_max_off_percent' => 30,
    'attendance_correction_days' => 7, 'attendance_clock_out_hours' => 6, 'attendance_grace_minutes' => 5, 'overtime_min_minutes' => 30];
$saved = array_column(hr_all('SELECT setting_key, value FROM payroll_settings'), 'value', 'setting_key');
$cleanup = static function () use ($saved, $settings) {
    foreach ([
        "DELETE FROM attendance_exceptions WHERE employee_id LIKE 'hr3w-%'", "DELETE FROM attendance_corrections WHERE employee_id LIKE 'hr3w-%'",
        "DELETE FROM overtime_requests WHERE employee_id LIKE 'hr3w-%'", "DELETE FROM ob_requests WHERE employee_id LIKE 'hr3w-%'", "DELETE FROM absences WHERE employee_id LIKE 'hr3w-%'",
        "DELETE FROM timesheet WHERE user_id LIKE 'hr3w-%'", "DELETE FROM attendance WHERE user_id LIKE 'hr3w-%'",
        "DELETE FROM employee_schedules WHERE employee_id LIKE 'hr3w-%'", "DELETE FROM leave_requests WHERE employee_id LIKE 'hr3w-%'",
        "DELETE FROM employee_leave_balance WHERE employee_id LIKE 'hr3w-%'", "DELETE FROM leave_types WHERE leave_name LIKE 'HR3W %'",
        "DELETE FROM leave_blackouts WHERE name LIKE 'HR3W %'", "DELETE FROM schedule_publications WHERE department_id = 'hr3w-dept'",
        "DELETE FROM timesheet_cutoffs WHERE period_start = '2025-02-01'", "DELETE FROM shifts WHERE shift_id LIKE 'hr3w-%'",
        "DELETE FROM notifications WHERE recipient_id LIKE 'hr3w-%'", "DELETE FROM employees WHERE employee_id LIKE 'hr3w-%'",
        "DELETE FROM departments WHERE department_id = 'hr3w-dept'", "DELETE FROM users WHERE user_id LIKE 'hr3w-%'"] as $sql) {
        try {
            hr_exec($sql);
        } catch (Throwable $error) {
            fwrite(STDERR, "cleanup: {$error->getMessage()}\n");
        }
    }
    foreach (array_keys($settings) as $key) {
        if (isset($saved[$key])) {
            hr_exec('UPDATE payroll_settings SET value = ? WHERE setting_key = ?', [$saved[$key], $key]);
        } else {
            hr_exec('DELETE FROM payroll_settings WHERE setting_key = ?', [$key]);
        }
    }
};
$cleanup();

try {
    foreach ($settings as $key => $value) {
        hr_exec("INSERT INTO payroll_settings (setting_key, value, label) VALUES (?, ?, 'HR3W test') ON DUPLICATE KEY UPDATE value = VALUES(value)", [$key, $value]);
    }
    hr_exec("INSERT INTO departments (department_id, code, name) VALUES (?, 'HR3W', 'HR3 flow test')", [$dept]);
    foreach ([$emp => 'Ana', $mgr => 'Mia', $hr => 'Hal'] as $id => $name) {
        hr_exec("INSERT INTO users (user_id, username, email, password_hash, is_active) VALUES (?, ?, ?, 'x', 0)", [$id, $id, $id . '@example.invalid']);
        hr_exec("INSERT INTO employees (employee_id, employee_code, first_name, last_name, gender, hire_date, department_id, status, salary_amount, user_id)
                 VALUES (?, ?, ?, 'Flow', 'Female', '2020-01-06', ?, 1, 22000, ?)", [$id, $id, $name, $dept, $id]);
    }
    hr_exec("INSERT INTO shifts (shift_id, shift_code, name, start_time, end_time, break_minutes, is_overnight) VALUES
             ('hr3w-day', 'HR3W-DAY', 'Flow office day', '08:00:00', '17:00:00', 60, 0)");

    // ---- Pure rules: what one day produces ----
    $rules = hr3_exception_settings();
    $base = ['work_date' => '2025-02-04', 'start_time' => '08:00:00', 'end_time' => '17:00:00', 'is_overnight' => 0, 'shift_name' => 'Day',
        'clock_in' => '2025-02-04 08:00:00', 'clock_out' => '2025-02-04 17:00:00', 'clock_in_match' => 80, 'clock_out_match' => 81];
    $check(hr3_exception_rules($base, $rules, strtotime('2025-02-05')) === [], 'a normal day has no exception (no more "missing break" for everyone)');
    $check(array_keys(hr3_exception_rules(['clock_out' => '2025-02-04 16:00:00'] + $base, $rules, strtotime('2025-02-05'))) === ['early_out'], 'leaving an hour early');
    $check(hr3_exception_rules(['clock_out' => '2025-02-04 16:50:00'] + $base, $rules, strtotime('2025-02-05'))['early_out'][0] === 'info', 'ten minutes early is for information');
    $check(hr3_exception_rules(['clock_out' => '2025-02-04 16:00:00', 'ob_hours' => 1] + $base, $rules, strtotime('2025-02-05')) === [], 'approved official business covers leaving early');
    $check(array_keys(hr3_exception_rules(['clock_out' => '2025-02-04 19:00:00'] + $base, $rules, strtotime('2025-02-05'))) === ['unapproved_overtime'], 'two hours after the shift with no request');
    $check(hr3_exception_rules(['clock_out' => '2025-02-04 19:00:00', 'ot_hours' => 2] + $base, $rules, strtotime('2025-02-05')) === [], 'filed overtime covers it');
    $check(hr3_exception_rules(['clock_out' => null] + $base, $rules, strtotime('2025-02-04 20:00:00')) === [], 'no clock-out yet while clock-out is still open');
    $check(array_keys(hr3_exception_rules(['clock_out' => null] + $base, $rules, strtotime('2025-02-05 08:00:00'))) === ['missing_clock_out'], 'missing clock-out the next morning');
    $check(hr3_exception_rules(['clock_in_match' => 42] + $base, $rules, strtotime('2025-02-05'))['weak_face_match'][1] === 'hr', 'a weak face match goes to HR');
    $check(array_keys(hr3_exception_rules(['leave' => ['half_day' => null, 'leave_name' => 'Vacation']] + $base, $rules, strtotime('2025-02-05'))) === ['worked_on_leave'], 'clocked in on leave');
    $patterns = hr3_exception_patterns(['2025-02-03' => ['late' => 10], '2025-02-04' => ['late' => 20], '2025-02-05' => ['late' => 5],
        '2025-02-06' => ['absent' => true, 'next_to_off' => true], '2025-02-10' => ['absent' => true, 'next_to_off' => true]], ['late_pattern' => 3, 'absence_pattern' => 2], 'Feb 1–15');
    $check(isset($patterns['late_pattern'], $patterns['absence_pattern']) && $patterns['late_pattern'][3] === 35, 'three lates and two bridging absences are patterns');

    // ---- The check on a real fortnight (Feb 1–15, 2025) ----
    $as($hr, $hrPerms);
    foreach (['2025-02-03', '2025-02-04', '2025-02-05', '2025-02-06', '2025-02-07', '2025-02-10', '2025-02-11', '2025-02-12'] as $date) {
        hr3_schedule_save($emp, $date, 'hr3w-day', true);
    }
    hr3_schedule_save($emp, '2025-02-08', 'rest', true);
    $sid = static fn (string $date): string => (string) hr_val('SELECT schedule_id FROM employee_schedules WHERE employee_id = ? AND work_date = ?', ['hr3w-emp', $date]);
    $attend = static function (string $date, string $in, ?string $out, ?float $match = 80) use ($sid, $emp): void {
        hr_exec(
            'INSERT INTO attendance (attendance_id, schedule_id, user_id, employee_id, clock_in, clock_out, clock_in_match) VALUES (UUID(), ?, ?, ?, ?, ?, ?)',
            [$sid($date), $emp, $emp, "$date $in", $out ? "$date $out" : null, $match]
        );
    };
    $attend('2025-02-03', '08:02:00', null);                 // missing clock-out
    $attend('2025-02-04', '08:00:00', '16:00:00');           // left an hour early
    $attend('2025-02-05', '08:00:00', '19:00:00');           // two hours of overtime, not filed
    $attend('2025-02-07', '08:00:00', '17:00:00', 38.5);     // weak face match
    foreach (['2025-02-10', '2025-02-11', '2025-02-12'] as $date) {
        $attend($date, '08:25:00', '17:00:00');              // late three times
    }
    hr3_detect_absences('2025-02-01', '2025-02-15', strtotime('2025-02-16 08:00:00')); // Feb 6: absent
    hr3_timesheet_sync(['user_id' => $emp]);
    $scan = hr3_exceptions_scan('2025-02-01', '2025-02-15', $emp, strtotime('2025-02-16 08:00:00'));
    $types = array_column(hr_all('SELECT type, owner FROM attendance_exceptions WHERE employee_id = ?', [$emp]), 'owner', 'type');
    ksort($types);
    $check(
        $types === ['absent' => 'hr', 'early_out' => 'manager', 'late_pattern' => 'manager', 'missing_clock_out' => 'employee', 'unapproved_overtime' => 'manager', 'weak_face_match' => 'hr'],
        'each problem is found once and goes to the right person: ' . json_encode($types)
    );
    $again = hr3_exceptions_scan('2025-02-01', '2025-02-15', $emp, strtotime('2025-02-16 08:00:00'));
    $check($scan['new'] === 6 && $again['new'] === 0 && $again['fixed'] === 0, 'checking again adds nothing twice');
    $x = static fn (string $type): array => hr_one('SELECT * FROM attendance_exceptions WHERE employee_id = ? AND type = ?', ['hr3w-emp', $type]);

    // ---- Decisions ----
    $as($emp, $empPerms);
    $check(hr3_exception_explain($x('early_out')['exception_id'], 'Dentist appointment')['ok'] && $x('early_out')['status'] === 'Explained', 'the employee explains');
    $check(!hr3_exception_resolve($x('early_out')['exception_id'], 'confirmed')['ok'], 'nobody decides their own exception');
    $as($mgr, $mgrPerms);
    $check(!hr3_exception_resolve($x('absent')['exception_id'], 'unexcused')['ok'], 'a department manager does not decide HR items');
    $check(!hr3_exception_resolve($x('early_out')['exception_id'], 'dismissed')['ok'], 'dismissing needs a note');
    $check(hr3_exception_resolve($x('early_out')['exception_id'], 'confirmed')['ok'] && $x('early_out')['resolved_by'] === $mgr, 'the manager confirms the early leave');
    $groups = approvals_for_me(5);
    $check(isset($groups['attendance_exceptions']) && !isset($groups['attendance_exceptions_hr']), 'the manager sees their items in My approvals, not HR\'s');
    $check(
        hr3_exception_resolve($x('unapproved_overtime')['exception_id'], 'overtime_approved', ['note' => 'Banquet ran late'])['ok']
        && (float) hr_val("SELECT hours FROM overtime_requests WHERE employee_id = ? AND work_date = '2025-02-05' AND status = 'Approved'", [$emp]) === 2.0,
        'approving from the inbox makes an approved 2-hour overtime request'
    );
    $as($hr, $hrPerms);
    $check(!hr3_exception_resolve($x('absent')['exception_id'], 'excused')['ok'], 'excusing an absence needs a reason');
    $check(hr3_exception_resolve($x('absent')['exception_id'], 'excused', ['note' => 'Typhoon signal no. 3'])['ok']
        && hr_val("SELECT status FROM absences WHERE employee_id = ? AND absence_date = '2025-02-06'", [$emp]) === 'Excused', 'HR excuses the absence: no deduction');
    $check(!isset(hr3_exception_resolutions('absent')['dismissed']), 'an absence cannot just be dismissed (payroll would still deduct it)');

    // ---- Cut-off: open items stop it; closed means final; reopen ----
    $blocked = hr3_cutoff_close('2025-02-01', '2025-02-15');
    $check(!$blocked['ok'] && strpos($blocked['message'], 'still open') !== false, 'open items stop the cut-off: ' . $blocked['message']);
    $as($mgr, $mgrPerms);
    $check(!hr3_cutoff_close('2025-02-01', '2025-02-15', 'x')['ok'], 'a department manager cannot close the cut-off');
    $as($hr, $hrPerms);
    $closed = hr3_cutoff_close('2025-02-01', '2025-02-15', 'Test: close with open items');
    $check($closed['ok'] && hr3_locked('2025-02-11'), 'HR closes with a reason; the dates are final');
    $set = hr3_attendance_set($emp, '2025-02-03', null, '2025-02-03 17:00:00', 'late fix');
    $check(!$set['ok'] && strpos((string) $set['error'], 'closed') !== false, 'attendance on a closed cut-off cannot change');
    $check(hr3_exceptions_scan('2025-02-01', '2025-02-15', $emp, strtotime('2025-02-16 08:00:00'))['fixed'] === 0, 'the check skips closed dates');
    $check(hr3_cutoff_reopen('2025-02-01', '2025-02-15', 'Late medical certificate')['ok'] && !hr3_locked('2025-02-11'), 'HR reopens it with a reason');
    $check(hr3_attendance_set($emp, '2025-02-03', null, '2025-02-03 17:05:00', 'HR entered the clock-out')['ok']
        && $x('missing_clock_out')['status'] === 'Resolved' && $x('missing_clock_out')['resolution'] === 'fixed', 'entering the clock-out closes the missing clock-out by itself');

    // ---- Official business filed after the absence (filed on return, or approved after the shift ended) ----
    $ob = static function (string $date, int $wholeDay, string $from, string $to, float $hours, string $status) use ($emp): string {
        $id = 'hr3w-ob-' . $date;
        hr_exec('INSERT INTO ob_requests (request_id, employee_id, work_date, whole_day, start_at, end_at, hours, destination, purpose, filed_late, requested_by, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)', [$id, $emp, $date, $wholeDay, "$date $from", "$date $to", $hours, 'BIR office', 'Filing', $emp, $status]);
        return $id;
    };
    $absence = static fn (string $date): ?array => hr_one('SELECT * FROM absences WHERE employee_id = ? AND absence_date = ?', ['hr3w-emp', $date]);
    hr3_schedule_save($emp, '2025-02-13', 'hr3w-day', true);
    hr3_schedule_save($emp, '2025-02-14', 'hr3w-day', true);
    hr3_detect_absences('2025-02-13', '2025-02-13', strtotime('2025-02-13 18:00:00')); // Feb 13 ended with no clock-in
    hr3_exceptions_scan('2025-02-13', '2025-02-13', $emp, strtotime('2025-02-14 08:00:00'));
    $check(($absence('2025-02-13')['status'] ?? '') === 'Recorded' && $absence('2025-02-13')['absence_type'] === 'Unexcused', 'no clock-in on Feb 13: an unexcused absence');
    $filedLate = $ob('2025-02-13', 1, '08:00:00', '17:00:00', 8, 'Pending'); // filed the next day, then approved
    hr_exec("UPDATE ob_requests SET status = 'Approved', reviewed_by = ?, reviewed_at = NOW() WHERE request_id = ?", [$mgr, $filedLate]);
    $check(
        hr3_absences_cover_ob($filedLate) === 1 && $absence('2025-02-13')['status'] === 'Excused' && $absence('2025-02-13')['absence_type'] === 'Official Business',
        'whole-day official business approved afterwards excuses the absence: no deduction'
    );
    $check(
        hr_val("SELECT status FROM attendance_exceptions WHERE employee_id = ? AND work_date = '2025-02-13' AND type = 'absent'", [$emp]) === 'Resolved',
        'its absent exception is closed'
    );
    $ob('2025-02-14', 0, '08:00:00', '12:00:00', 4, 'Approved'); // half a day of official business, no clock-in at all
    hr3_detect_absences('2025-02-14', '2025-02-14', strtotime('2025-02-14 18:00:00'));
    $check(
        ($absence('2025-02-14')['status'] ?? '') === 'Recorded' && (float) $absence('2025-02-14')['days'] === 0.5,
        'half a day of official business leaves half a day absent: ' . json_encode($absence('2025-02-14'))
    );
    $check(hr3_absences_cover_ob() === 0, 'covering again changes nothing');

    // ---- Correction: the employee files, the manager approves, the timesheet follows ----
    // The two latest past days whose payroll is still open (the demo payrolls can cover the previous cut-off).
    $open = [];
    for ($i = 1; $i <= 7 && count($open) < 2; $i++) {
        $day = date('Y-m-d', strtotime("-$i days"));
        if (!hr3_locked($day)) {
            $open[] = $day;
        }
    }
    $check(count($open) === 2, 'two recent open days exist for the correction checks');
    [$recent, $other] = $open + [date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-2 days'))];
    hr3_schedule_save($emp, $recent, 'hr3w-day', true);
    $attend($recent, '08:00:00', null);
    hr3_exceptions_scan($recent, $recent, $emp);
    $as($emp, $empPerms);
    $bad = hr3_correction_file(['work_date' => $recent, 'clock_out' => $recent . 'T07:00', 'reason_type' => 'kiosk_down']);
    $check(!$bad['ok'], 'a clock-out before the clock-in is refused');
    $check(!hr3_correction_file(['work_date' => $recent, 'clock_out' => '17:10'])['ok'], 'a reason must be chosen');
    $check(!hr3_correction_file(['work_date' => $recent, 'clock_out' => '17:10', 'reason_type' => 'other'])['ok'], '"Other" needs a note');
    $check(!hr3_correction_file(['work_date' => date('Y-m-d', strtotime('+1 day')), 'clock_in' => '08:00', 'reason_type' => 'forgot'])['ok'], 'no future dates');
    $noShift = null;
    for ($i = 1; $i <= 7 && $noShift === null; $i++) {
        $day = date('Y-m-d', strtotime("-$i days"));
        $noShift = in_array($day, $open, true) ? null : $day;
    }
    $check(str_contains(hr3_correction_file(['work_date' => $noShift, 'clock_in' => '08:00', 'reason_type' => 'forgot'])['message'], 'no scheduled shift'), 'no days without a shift');
    $check(
        !hr3_correction_file(['employee_id' => $mgr, 'work_date' => $recent, 'clock_in' => '08:00', 'reason_type' => 'forgot'])['ok'],
        'an employee cannot file for someone else'
    );
    $filed = hr3_correction_file(['work_date' => $recent, 'clock_in' => '08:00', 'clock_out' => '17:10', 'reason_type' => 'kiosk_down', 'reason' => 'The kiosk was down when I left',
        'exception_id' => hr_val("SELECT exception_id FROM attendance_exceptions WHERE employee_id = ? AND work_date = ? AND type = 'missing_clock_out'", [$emp, $recent])]);
    $check($filed['ok'], 'the employee files the missing clock-out: ' . $filed['message']);
    $row = hr_one('SELECT * FROM attendance_corrections WHERE correction_id = ?', [$filed['id'] ?? '']);
    $check(
        ($row['status'] ?? '') === 'Pending' && $row['source'] === 'Employee' && $row['reason_type'] === 'kiosk_down'
        && $row['clock_in'] === null && $row['clock_out'] === "$recent 17:10:00" && $row['old_clock_in'] === "$recent 08:00:00",
        'an employee\'s correction stays Pending, with the old times; an unchanged clock-in is kept: ' . json_encode($row)
    );
    $check(hr_val('SELECT clock_out FROM attendance WHERE schedule_id = ?', [$sid($recent)]) === null, 'attendance does not change while it waits');
    $check(!hr3_correction_file(['work_date' => $recent, 'clock_out' => '17:15', 'reason_type' => 'forgot'])['ok'], 'one pending correction per day');
    $check(str_contains(hr3_correction_approve((string) $filed['id'])['message'], "can't approve your own"), 'nobody can approve their own');
    $as($mgr, $mgrPerms);
    $check(!hr3_correction_reject((string) $filed['id'], '')['ok'], 'rejecting needs a note');
    $check(hr3_correction_approve((string) $filed['id'])['ok'], 'the manager approves');
    $check(
        hr_val('SELECT clock_out FROM attendance WHERE schedule_id = ?', [$sid($recent)]) === "$recent 17:10:00"
        && (float) hr_val('SELECT total_hours FROM timesheet WHERE user_id = ? AND period_start = ?', [$emp, $recent]) === 8.0,
        'the attendance is corrected and the timesheet recalculated (8 paid hours)'
    );
    $check(
        hr_val("SELECT resolution FROM attendance_exceptions WHERE employee_id = ? AND work_date = ? AND type = 'missing_clock_out'", [$emp, $recent]) === 'corrected',
        'its exception is closed as corrected'
    );
    $check((int) hr_val(
        "SELECT COUNT(*) FROM notifications WHERE recipient_id = ? AND source_table = 'attendance_corrections' AND source_id = ? AND message LIKE '%clock-out was corrected to 5:10 PM%'",
        [$emp, $filed['id']]
    ) === 1, 'the employee is told: "Your … clock-out was corrected to 5:10 PM."');

    // The cut-off closes after filing: approving is refused; rejecting still works and changes nothing.
    hr3_schedule_save($emp, $other, 'hr3w-day', true);
    $as($emp, $empPerms);
    $late = hr3_correction_file(['work_date' => $other, 'clock_in' => '08:05', 'clock_out' => '17:00', 'reason_type' => 'forgot']);
    $check($late['ok'], 'filed while the cut-off is open: ' . $late['message']);
    [$cutStart, $cutEnd] = hr3_half_month($other);
    $existingCutoff = hr_one('SELECT cutoff_id, status FROM timesheet_cutoffs WHERE period_start = ? AND period_end = ?', [$cutStart, $cutEnd]);
    if ($existingCutoff) {
        hr_exec("UPDATE timesheet_cutoffs SET status = 'Closed' WHERE cutoff_id = ?", [$existingCutoff['cutoff_id']]);
    } else {
        hr_exec("INSERT INTO timesheet_cutoffs (cutoff_id, period_start, period_end, status, closed_at) VALUES (UUID(), ?, ?, 'Closed', NOW())", [$cutStart, $cutEnd]);
    }
    $GLOBALS['hr3_lock_cache_reset'] = true;
    $as($mgr, $mgrPerms);
    $check(str_contains(hr3_correction_approve((string) $late['id'])['message'], 'closed after this correction was filed'), 'nothing is approved after the cut-off closes');
    $as($emp, $empPerms);
    $check(str_contains(hr3_correction_file(['work_date' => $other, 'clock_in' => '08:00', 'reason_type' => 'forgot'])['message'], 'cut-off'), 'nothing is filed after the cut-off');
    if ($existingCutoff) {
        hr_exec('UPDATE timesheet_cutoffs SET status = ? WHERE cutoff_id = ?', [$existingCutoff['status'], $existingCutoff['cutoff_id']]);
    } else {
        hr_exec('DELETE FROM timesheet_cutoffs WHERE period_start = ? AND period_end = ?', [$cutStart, $cutEnd]);
    }
    $GLOBALS['hr3_lock_cache_reset'] = true;
    $as($mgr, $mgrPerms);
    $check(hr3_correction_reject((string) $late['id'], 'Your badge shows 8:20 AM')['ok'] && hr_val('SELECT status FROM attendance_corrections WHERE correction_id = ?', [$late['id']]) === 'Rejected'
        && !hr_val('SELECT 1 FROM attendance WHERE schedule_id = ?', [$sid($other)]), 'a rejection keeps the attendance as it was');

    // HR enters it for someone else: approved at once, with HR as the approver, and the employee is told.
    $check(
        !hr3_correction_file(['employee_id' => $emp, 'work_date' => $other, 'clock_in' => '08:00', 'reason_type' => 'forgot'])['ok'],
        'a department manager approves corrections but does not enter them for others (HR only)'
    );
    $as($hr, $hrPerms);
    $check(!hr3_correction_file(['employee_id' => $hr, 'work_date' => $other, 'clock_in' => '08:00', 'reason_type' => 'forgot'])['ok'], 'HR cannot enter one for themselves');
    $entry = hr3_correction_file(['employee_id' => $emp, 'work_date' => $other, 'clock_in' => '08:00', 'clock_out' => '17:00', 'reason_type' => 'field_work', 'reason' => 'Supplier visit']);
    $check($entry['ok'], 'HR enters a correction: ' . $entry['message']);
    $row = hr_one('SELECT * FROM attendance_corrections WHERE correction_id = ?', [$entry['id'] ?? '']);
    $check(
        ($row['status'] ?? '') === 'Approved' && $row['source'] === 'HR entry' && $row['reviewed_by'] === $hr && $row['requested_by'] === $hr,
        'HR\'s entry is approved at once: ' . json_encode($row)
    );
    $check(hr_val('SELECT clock_out FROM attendance WHERE schedule_id = ?', [$sid($other)]) === "$other 17:00:00", 'the attendance is entered');
    $check(
        (int) hr_val("SELECT COUNT(*) FROM notifications WHERE recipient_id = ? AND source_table = 'attendance_corrections' AND source_id = ?", [$emp, $entry['id']]) === 1,
        'the employee gets a notice'
    );
    $days = hr3_correction_days($emp, true);
    $check(in_array($other, array_column($days, 'date'), true) && !in_array($noShift, array_column($days, 'date'), true), 'the day picker lists only scheduled work days');

    // ---- Roster publishing: a draft is hidden from staff until published ----
    $monday = date('Y-m-d', strtotime('monday this week +6 weeks'));
    hr3_schedule_save($emp, $monday, 'hr3w-day', true);
    $visible = static fn (): int => (int) hr_val('SELECT COUNT(*) FROM employee_schedules es WHERE es.employee_id = ? AND es.work_date = ? AND ' . hr3_roster_published_sql('es'), ['hr3w-emp', $monday]);
    $draft = $monday >= hr3_roster_publish_from();
    $check(!$draft || $visible() === 0, 'staff do not see a draft week');
    $as($mgr, $mgrPerms);
    $published = hr3_roster_publish($dept, $monday);
    $check(!$draft || ($published['ok'] && $visible() === 1), 'the manager publishes: staff see it (' . $published['message'] . ')');
    $check(!hr3_roster_publish($dept, $monday)['ok'], 'a week is published once');
    $_SESSION['department_id'] = 'another-dept';
    $check(!hr3_roster_publish($dept, date('Y-m-d', strtotime("$monday +7 days")))['ok'], 'a manager cannot publish another department');

    // ---- Leave: blackout dates and coverage ----
    hr_exec("INSERT INTO leave_types (leave_name, max_days_per_year, gender, is_paid, balance_rule, count_rule, ignores_blackout) VALUES
             ('HR3W Vacation', 15, 'Both', 1, 'yearly', 'work_days', 0), ('HR3W Sick', 15, 'Both', 1, 'none', 'work_days', 1)");
    $vl = (int) hr_val("SELECT leave_type_id FROM leave_types WHERE leave_name = 'HR3W Vacation'");
    $sl = (int) hr_val("SELECT leave_type_id FROM leave_types WHERE leave_name = 'HR3W Sick'");
    $peak = date('Y-m-d', strtotime("$monday +1 day"));
    hr_exec(
        "INSERT INTO employee_leave_balance (employee_id, leave_type_id, year, total_days, used_days) VALUES (?, ?, ?, 10, 0), (?, ?, ?, 10, 0)",
        [$emp, $vl, (int) substr($peak, 0, 4), $mgr, $vl, (int) substr($peak, 0, 4)]
    );
    hr_exec("INSERT INTO leave_blackouts (name, start_date, end_date, department_id) VALUES ('HR3W peak', ?, ?, ?)", [$peak, $peak, $dept]);
    $as($emp, $empPerms);
    $refused = hr3_leave_validate(['employee_id' => $emp, 'leave_type_id' => $vl, 'start_date' => $peak, 'end_date' => $peak]);
    $check((bool) array_filter($refused['errors'], static fn ($e) => strpos($e, 'blackout') !== false), 'planned leave on a blackout date is refused');
    $sick = hr3_leave_validate(['employee_id' => $emp, 'leave_type_id' => $sl, 'start_date' => $peak, 'end_date' => $peak]);
    $check(!array_filter($sick['errors'], static fn ($e) => strpos($e, 'blackout') !== false), 'sick leave can still be filed');
    hr_exec('DELETE FROM leave_blackouts WHERE name = ?', ['HR3W peak']);
    $day2 = date('Y-m-d', strtotime("$monday +2 days"));
    hr_exec("INSERT INTO leave_requests (employee_id, leave_type_id, start_date, end_date, total_days, status, reason) VALUES (?, ?, ?, ?, 1, 'Approved', 'x')", [$mgr, $vl, $day2, $day2]);
    $coverage = hr3_leave_coverage(['employee_id' => $emp, 'leave_type_id' => $vl, 'start_date' => $day2, 'end_date' => $day2, 'half_day' => null, 'counted_dates' => null]);
    $check((bool) array_filter($coverage, static fn ($w) => strpos($w, '2 of 3 off') !== false), 'the approver is warned: 2 of 3 would be off: ' . json_encode($coverage));
} catch (Throwable $error) {
    $failed++;
    fwrite(STDERR, 'ERROR ' . $error->getMessage() . ' at ' . $error->getFile() . ':' . $error->getLine() . "\n");
} finally {
    $GLOBALS['hr3_later'] = []; // nothing to send about rows that are deleted
    $GLOBALS['hr3_schedule_changes'] = [];
    $cleanup();
}

echo "$checks HR3 flow database checks, $failed failed.\n";
exit($failed ? 1 : 0);
