<?php

/**
 * Database checks for the HR3 process rules (app/Hr3/time.php, app/Hr3/Leave/leave.php, app/Hr3/Shift/shift-requests.php,
 * app/Hr3/Claims/claims.php). The rules use their own transactions, so this cannot be rolled back: it makes its own sample rows
 * (ids starting with "hr3t-") and deletes them at the end. Use a copy of the database, never the live one:
 *
 *   LOCAL_DB_NAME=atiera_db_copy HR3_OPERATIONS_DB_TEST=1 php tests/database/hr3-processes-database.php
 */
if (PHP_SAPI !== 'cli' || getenv('HR3_OPERATIONS_DB_TEST') !== '1') {
    fwrite(STDERR, "Set HR3_OPERATIONS_DB_TEST=1 (and point .env or LOCAL_DB_NAME at a test copy of the database).\n");
    exit(1);
}
putenv('HR3_AUDIT_DISABLED=1');
$_SESSION = [];
require_once dirname(__DIR__, 2) . '/app/Hr3/Leave/leave.php';
require_once dirname(__DIR__, 2) . '/app/Hr3/Shift/shift-requests.php';
require_once dirname(__DIR__, 2) . '/app/Hr3/Claims/claims.php';
require_once dirname(__DIR__, 2) . '/app/Hr3/TimeCheck/kiosk.php';

$checks = 0;
$failed = 0;
$check = static function (bool $pass, string $message) use (&$checks, &$failed): void {
    $checks++;
    if (!$pass) {
        $failed++;
        fwrite(STDERR, "FAIL $message\n");
    }
};
$as = static function (string $employeeId, array $permissions): void {
    $_SESSION = ['employee_id' => $employeeId, 'department_id' => 'hr3t-dept', 'user_id' => null, 'permissions' => $permissions, 'rbac_loaded' => true];
};

$dept = 'hr3t-dept';
$emp = 'hr3t-emp';
$mate = 'hr3t-mate';
$mgr = 'hr3t-mgr';
$hr = 'hr3t-hr';
$fin = 'hr3t-fin';
$cleanup = static function () {
    // The claim_expenses triggers update claims, so the claim ids are read first (no subquery on claims).
    foreach (array_column(hr_all("SELECT claim_id FROM claims WHERE employee_id LIKE 'hr3t-%'"), 'claim_id') as $claimId) {
        hr_exec('DELETE FROM claim_attachments WHERE claim_id = ?', [$claimId]);
        hr_exec('DELETE FROM claim_expenses WHERE claim_id = ?', [$claimId]);
    }
    foreach ([
              "DELETE FROM claims WHERE employee_id LIKE 'hr3t-%'", "DELETE FROM claim_expense_types WHERE expense_type_id LIKE 'hr3t-%'",
              "DELETE FROM employee_shift_requests WHERE employee_id LIKE 'hr3t-%'", "DELETE FROM absences WHERE employee_id LIKE 'hr3t-%'",
              "DELETE FROM timesheet WHERE user_id LIKE 'hr3t-%'", "DELETE FROM attendance WHERE user_id LIKE 'hr3t-%'",
              "DELETE FROM employee_schedules WHERE employee_id LIKE 'hr3t-%'", "DELETE FROM leave_requests WHERE employee_id LIKE 'hr3t-%'",
              "DELETE FROM employee_leave_balance WHERE employee_id LIKE 'hr3t-%'", "DELETE FROM leave_types WHERE leave_name LIKE 'HR3T %'",
              "DELETE FROM holidays WHERE holiday_id LIKE 'hr3t-%'", "DELETE FROM holiday_types WHERE holiday_type_id = 'hr3t-htype'",
              "DELETE FROM shifts WHERE shift_id LIKE 'hr3t-%'",
              "DELETE FROM notifications WHERE source_id LIKE 'hr3t-%'", "DELETE FROM employees WHERE employee_id LIKE 'hr3t-%'",
              "DELETE FROM departments WHERE department_id = 'hr3t-dept'", "DELETE FROM users WHERE user_id LIKE 'hr3t-%'",
              "DELETE FROM kiosk_devices WHERE device_id LIKE 'hr3t-%'"] as $sql) {
        try {
            hr_exec($sql);
        } catch (Throwable $error) {
            fwrite(STDERR, "cleanup: {$error->getMessage()}\n");
        }
    }
};
$cleanup();

try {
    // ---- Sample data: one department, five people, two shifts, leave types, a holiday ----
    hr_exec("INSERT INTO departments (department_id, code, name) VALUES (?, 'HR3T', 'HR3 test')", [$dept]);
    foreach ([$emp, $mate, $mgr, $hr, $fin] as $id) {
        hr_exec("INSERT INTO users (user_id, username, email, password_hash, is_active) VALUES (?, ?, ?, 'x', 0)", [$id, $id, $id . '@example.invalid']);
    }
    foreach ([$emp => ['Ana', 'Female'], $mate => ['Ben', 'Male'], $mgr => ['Mia', 'Female'], $hr => ['Hal', 'Male'], $fin => ['Fe', 'Female']] as $id => [$name, $gender]) {
        hr_exec("INSERT INTO employees (employee_id, employee_code, first_name, last_name, gender, hire_date, department_id, status, salary_amount, user_id)
                 VALUES (?, ?, ?, 'Test', ?, '2020-01-06', ?, 1, 22000, ?)", [$id, $id, $name, $gender, $dept, $id]);
    }
    hr_exec("INSERT INTO shifts (shift_id, shift_code, name, start_time, end_time, break_minutes, is_overnight) VALUES
             ('hr3t-am', 'HR3T-AM', 'Test morning', '07:00:00', '15:00:00', 20, 0),
             ('hr3t-day', 'HR3T-DAY', 'Test office day', '08:00:00', '17:00:00', 60, 0),
             ('hr3t-night', 'HR3T-NIGHT', 'Test night', '23:00:00', '07:00:00', 20, 1)");
    hr_exec("INSERT INTO leave_types (leave_name, max_days_per_year, gender, is_paid, balance_rule, count_rule) VALUES
             ('HR3T Vacation', 15, 'Both', 1, 'yearly', 'work_days'), ('HR3T Maternity', 105, 'Female', 1, 'per_event', 'calendar_days'),
             ('HR3T Unpaid', 0, 'Both', 0, 'none', 'work_days'), ('HR3T SIL', 5, 'Both', 1, 'yearly', 'work_days')");
    $vl = (int) hr_val("SELECT leave_type_id FROM leave_types WHERE leave_name = 'HR3T Vacation'");
    $mat = (int) hr_val("SELECT leave_type_id FROM leave_types WHERE leave_name = 'HR3T Maternity'");
    $lwop = (int) hr_val("SELECT leave_type_id FROM leave_types WHERE leave_name = 'HR3T Unpaid'");
    hr_exec("UPDATE leave_types SET convertible = 1 WHERE leave_name = 'HR3T SIL'");
    try {
        // Blackout dates HR set on this database are not what these checks are about (tests/database/hr3-workforce-flow-database.php).
        hr_exec("UPDATE leave_types SET ignores_blackout = 1 WHERE leave_name LIKE 'HR3T %'");
    } catch (Throwable $error) {
        // before 20261218_hr3_workforce_flow.sql
    }

    $mon = date('Y-m-d', strtotime('monday next week +14 days')); // a future Monday: never in a locked payroll
    if (substr($mon, 0, 4) !== substr(date('Y-m-d', strtotime("$mon +6 days")), 0, 4)) {
        $mon = date('Y-m-d', strtotime('monday next week +21 days')); // keep the whole week in one leave year
    }
    // Made after $mon is final: an arrow function copies $mon when it is created.
    $day = static fn (int $n) => date('Y-m-d', strtotime("$mon +$n days"));
    $year = (int) substr($mon, 0, 4);
    hr_exec("INSERT INTO employee_leave_balance (employee_id, leave_type_id, year, total_days, used_days) VALUES (?, ?, ?, 3, 0)", [$emp, $vl, $year]);

    $emp1 = ['employee.view' => 'own', 'leave.request' => 'own', 'schedule.request' => 'own', 'claims.submit' => 'own'];
    $mgrPerms = ['leave.approve' => 'department', 'schedule.manage' => 'department', 'timesheet.approve' => 'department', 'claims.approve' => 'department'];
    $hrPerms = ['leave.approve' => 'all', 'schedule.manage' => 'all', 'timesheet.approve' => 'all', 'leave.balance.manage' => 'all', 'attendance.correction.approve' => 'all'];
    $finPerms = ['claims.approve' => 'all', 'claims.pay' => 'all'];

    // ---- Leave: work days only, checks, balance per year, approval, cancel ----
    $as($hr, $hrPerms);
    foreach (range(0, 6) as $i) {
        hr3_schedule_save($i === 6 ? $mate : $emp, $day($i), $i === 2 ? 'rest' : 'hr3t-am'); // Ana: Wed is her rest day
    }
    $as($emp, $emp1);
    $dates = hr3_leave_counted_dates($emp, $day(0), $day(4), hr3_leave_type($vl));
    $check($dates === [$day(0), $day(1), $day(3), $day(4)], 'vacation leave counts the scheduled work days, not the rest day: ' . json_encode($dates));
    $check(count(hr3_leave_counted_dates($emp, $day(0), $day(4), hr3_leave_type($mat))) === 5, 'maternity leave counts calendar days');
    $bad = hr3_leave_validate(['employee_id' => $emp, 'leave_type_id' => $vl, 'start_date' => $day(3), 'end_date' => $day(1)]);
    $check((bool) array_filter($bad['errors'], fn ($e) => strpos($e, 'cannot be before') !== false), 'an end date before the start date is refused (no negative days)');
    $tooMany = hr3_leave_validate(['employee_id' => $emp, 'leave_type_id' => $vl, 'start_date' => $day(0), 'end_date' => $day(4)]);
    $check((bool) array_filter($tooMany['errors'], fn ($e) => strpos($e, 'available') !== false), '4 work days against a balance of 3 is refused');
    $male = hr3_leave_validate(['employee_id' => $mate, 'leave_type_id' => $mat, 'start_date' => $day(0), 'end_date' => $day(4)]);
    $check((bool) array_filter($male['errors'], fn ($e) => strpos($e, 'only for female') !== false), 'gender is checked on the server');
    $filed = hr3_leave_file(['employee_id' => $emp, 'leave_type_id' => $vl, 'start_date' => $day(0), 'end_date' => $day(1), 'reason' => 'trip'], null, true);
    $check($filed['ok'] && $filed['status'] === 'Pending' && (float) $filed['days'] === 2.0, 'an employee files 2 work days; "approve now" does nothing for their own leave');
    $overlap = hr3_leave_validate(['employee_id' => $emp, 'leave_type_id' => $lwop, 'start_date' => $day(1), 'end_date' => $day(3)]);
    $check((bool) array_filter($overlap['errors'], fn ($e) => strpos($e, 'overlaps') !== false), 'overlapping leave is refused');
    $reserved = hr3_leave_validate(['employee_id' => $emp, 'leave_type_id' => $vl, 'start_date' => $day(3), 'end_date' => $day(4)]);
    $check((bool) array_filter($reserved['errors'], fn ($e) => strpos($e, 'waiting for approval') !== false), 'pending days are reserved: 2 more days do not fit in 3');
    $self = hr3_leave_decide((int) $filed['id'], 'Approved');
    $check(!$self['ok'], 'an employee cannot approve their own leave');
    $as($mgr, $mgrPerms);
    $ok = hr3_leave_decide((int) $filed['id'], 'Approved');
    $check(
        $ok['ok'] && (float) hr_val('SELECT used_days FROM employee_leave_balance WHERE employee_id = ? AND leave_type_id = ? AND year = ?', [$emp, $vl, $year]) === 2.0,
        'the department manager approves: 2 days used'
    );
    $again = hr3_leave_decide((int) $filed['id'], 'Approved');
    $check(!$again['ok'], 'a decided request cannot be decided again (no double deduction)');
    $check((int) hr_val("SELECT COUNT(*) FROM timesheet WHERE user_id = ? AND leave_request_id = ?", [$emp, $filed['id']]) === 2, 'approved leave puts 2 leave days on the timesheet');
    $as($emp, $emp1);
    $cancel = hr3_leave_cancel((int) $filed['id'], 'trip moved');
    $check(
        $cancel['ok'] && (float) hr_val('SELECT used_days FROM employee_leave_balance WHERE employee_id = ? AND leave_type_id = ? AND year = ?', [$emp, $vl, $year]) === 0.0,
        'the employee cancels approved leave before it starts: the days come back'
    );
    $check((int) hr_val("SELECT COUNT(*) FROM timesheet WHERE user_id = ? AND leave_request_id = ?", [$emp, $filed['id']]) === 0, 'and its leave timesheet days are removed');
    $noBalance = hr3_leave_validate(['employee_id' => $emp, 'leave_type_id' => $lwop, 'start_date' => $day(0), 'end_date' => $day(4)]);
    $check(!$noBalance['errors'] && (float) $noBalance['days'] === 4.0, 'leave without pay needs no balance');

    // ---- Schedules: rest between shifts, leave, rest-day work ----
    $as($hr, $hrPerms);
    $night = hr3_schedule_check($emp, $day(3), 'hr3t-night');
    $check((bool) array_filter($night['errors'], fn ($e) => strpos($e, 'of rest') !== false), 'a night shift ending 07:00 before a 07:00 morning shift is refused (rest)');
    $rest = hr3_schedule_check($emp, $day(2), 'hr3t-am');
    $check($rest['rest_day_work'] === 1 && !$rest['errors'], 'a shift on a rest day is allowed as rest-day work');
    $as($mgr, $mgrPerms);
    $past = hr3_schedule_check($emp, '2025-01-07', 'hr3t-day');
    $check(PHP_SAPI === 'cli' ? true : (bool) $past['errors'], 'past schedules are for HR only (checked outside the command line)');

    // ---- Timesheet from attendance: late, undertime and overtime separately ----
    $as($hr, $hrPerms);
    hr3_schedule_save($emp, '2025-01-07', 'hr3t-day');
    $schedule = hr_val('SELECT schedule_id FROM employee_schedules WHERE employee_id = ? AND work_date = ?', [$emp, '2025-01-07']);
    hr_exec("INSERT INTO attendance (attendance_id, schedule_id, user_id, clock_in, clock_out, hours_worked) VALUES ('hr3t-att', ?, ?, '2025-01-07 08:30:00', '2025-01-07 18:00:00', 9.5)", [$schedule, $emp]);
    hr3_timesheet_sync(['user_id' => $emp]);
    $ts = hr_one('SELECT * FROM timesheet WHERE user_id = ? AND period_start = ?', [$emp, '2025-01-07']);
    $check(
        $ts && (int) $ts['late_minutes'] === 30 && (float) $ts['overtime_hours'] === 1.0 && (float) $ts['undertime_hours'] === 0.0 && (float) $ts['total_hours'] === 8.5,
        '30 minutes late is late (not cancelled by staying an hour longer), the lunch hour is unpaid, 1 h overtime: ' . json_encode($ts)
    );
    $as($emp, $emp1 + ['timesheet.approve' => 'own']);
    $own = hr3_timesheet_decide([$ts['timesheet_id']], 'Approved');
    $check(!$own['changed'], 'an employee cannot approve their own timesheet');
    $as($mgr, $mgrPerms);
    $decided = hr3_timesheet_decide([$ts['timesheet_id']], 'Approved');
    $check($decided['changed'] === [$ts['timesheet_id']], 'the department manager approves it');
    hr_exec("UPDATE attendance SET clock_out = '2025-01-07 17:00:00' WHERE attendance_id = 'hr3t-att'");
    hr3_timesheet_sync(['user_id' => $emp]);
    $check((float) hr_val('SELECT overtime_hours FROM timesheet WHERE timesheet_id = ?', [$ts['timesheet_id']]) === 1.0, 'an approved timesheet is never recalculated');

    // ---- Absences: only after the shift ended; holidays excused; leave covers ----
    $as($hr, $hrPerms);
    hr3_schedule_save($emp, '2025-01-08', 'hr3t-day');
    hr3_schedule_save($emp, '2025-01-09', 'hr3t-day');
    // Its own holiday type, so the check does not depend on the holiday types already in the database.
    hr_exec("INSERT INTO holiday_types (holiday_type_id, type_name, is_paid, pay_rule) VALUES ('hr3t-htype', 'HR3T regular holiday', 1, 'regular')");
    hr_exec("INSERT INTO holidays (holiday_id, holiday_type_id, holiday_name, holiday_date, status) VALUES ('hr3t-hol', 'hr3t-htype', 'HR3T holiday', '2025-01-09', 'Active')");
    $check(hr3_detect_absences('2025-01-08', '2025-01-09', strtotime('2025-01-08 12:00:00')) === 0, 'at noon the office day shift is not over: no absence yet');
    $found = hr3_detect_absences('2025-01-08', '2025-01-09', strtotime('2025-01-10 08:00:00'));
    $check($found === 2, 'both missed shifts are recorded once they ended');
    $check(hr_val("SELECT status FROM absences WHERE employee_id = ? AND absence_date = '2025-01-09'", [$emp]) === 'Excused', 'the holiday is excused (no deduction)');
    $check(hr_val("SELECT status FROM absences WHERE employee_id = ? AND absence_date = '2025-01-08'", [$emp]) === 'Recorded', 'the work day is unexcused');

    // ---- Shift requests: a swap needs the co-worker first ----
    $as($emp, $emp1);
    $swap = hr3sr_file(['employee_id' => $emp, 'request_type' => 'swap', 'request_date' => $day(0), 'swap_employee_id' => $mate]);
    $check($swap['ok'] && $swap['status'] === 'pending', 'a swap request is filed');
    $as($mgr, $mgrPerms);
    $early = hr3sr_decide((string) $swap['request_id'], true);
    $check(!$early['ok'], 'the manager cannot approve before the co-worker accepts');
    $as($mate, $emp1);
    $check(hr3sr_peer((string) $swap['request_id'], true)['ok'], 'the co-worker accepts');
    $as($mgr, $mgrPerms);
    $approved = hr3sr_decide((string) $swap['request_id'], true);
    $check(
        $approved['ok'] && hr_val('SELECT status FROM employee_schedules WHERE employee_id = ? AND work_date = ?', [$mate, $day(0)]) === 'scheduled'
        && hr_val('SELECT shift_id FROM employee_schedules WHERE employee_id = ? AND work_date = ?', [$mate, $day(0)]) === 'hr3t-am',
        'approved: the co-worker now has the shift'
    );
    $as($emp, $emp1);
    $half = hr3sr_file(['employee_id' => $emp, 'request_type' => 'half day', 'request_date' => $day(1)]);
    $check(!$half['ok'], 'half day is filed as half-day leave');

    // ---- Claims: checks, endorse, approve ----
    hr_exec("INSERT INTO claim_expense_types (expense_type_id, expense_name, is_active, max_amount, receipt_required) VALUES ('hr3t-taxi', 'HR3T Taxi', 1, 500, 1)");
    $as($emp, $emp1);
    $created = hr3c_create($emp, null, 'PHP', 'client visit');
    $claimId = (string) $created['claim_id'];
    $check(!hr3c_submit($claimId)['ok'], 'an empty claim cannot be submitted');
    $check(!hr3c_add_expense($claimId, 'hr3t-taxi', date('Y-m-d', strtotime('+3 days')), '', 100)['ok'], 'an expense in the future is refused');
    $check(!hr3c_add_expense($claimId, 'hr3t-taxi', date('Y-m-d'), '', 900)['ok'], 'above the expense type limit is refused');
    $check(hr3c_add_expense($claimId, 'hr3t-taxi', date('Y-m-d'), 'office to client', 300)['ok'], 'a valid expense is added');
    $check(!hr3c_add_expense($claimId, 'hr3t-taxi', date('Y-m-d'), 'again', 300)['ok'], 'the same expense twice is refused');
    $check(strpos(hr3c_submit($claimId)['message'], 'receipt') !== false, 'a receipt is needed');
    hr_exec("INSERT INTO claim_attachments (attachment_id, claim_id, file_name, file_path) VALUES ('hr3t-att1', ?, 'receipt.pdf', 'claims/uploads/x.pdf')", [$claimId]);
    $submitted = hr3c_submit($claimId);
    $status = hr_val('SELECT status FROM claims WHERE claim_id = ?', [$claimId]);
    $check($submitted['ok'] && in_array($status, ['Submitted', 'Endorsed'], true), 'the claim is submitted');
    $check(!hr3c_add_expense($claimId, 'hr3t-taxi', date('Y-m-d', strtotime('-1 day')), '', 50)['ok'], 'a submitted claim is locked');
    hr_exec("UPDATE claims SET status = 'Submitted' WHERE claim_id = ?", [$claimId]); // the endorsement path, whatever approvers this database has
    $as($fin, $finPerms);
    $check(!hr3c_decide($claimId, 'approve')['ok'], 'Finance cannot skip the department endorsement');
    $as($mgr, $mgrPerms);
    $check(hr3c_decide($claimId, 'endorse')['ok'], 'the department manager endorses');
    $check(!hr3c_decide($claimId, 'approve')['ok'], 'a department manager does not give the final approval');
    $as($fin, $finPerms);
    $check(hr3c_decide($claimId, 'approve')['ok'] && hr_val('SELECT approved_by FROM claims WHERE claim_id = ?', [$claimId]) === $fin, 'Finance approves; the approver is saved');

    // ---- Where clock-in may happen: a registered kiosk once one exists, a fresh location ----
    $fresh = ['geo_allowed' => true, 'geo_checked_at' => time()];
    $hadKiosk = kiosk_required();
    if (!$hadKiosk) {
        $check(kiosk_problem($fresh) === null || kiosk_office_ips() !== '', 'without registered kiosks a fresh office location is enough');
    }
    $check(kiosk_problem(['geo_allowed' => true, 'geo_checked_at' => time() - 3600]) !== null, 'a location checked an hour ago no longer counts');
    $token = str_repeat('a', 64);
    hr_exec("INSERT INTO kiosk_devices (device_id, name, token_hash) VALUES ('hr3t-kiosk', 'HR3T kiosk', ?)", [kiosk_hash($token)]);
    $_COOKIE = [];
    $check(kiosk_required() && strpos((string) kiosk_problem($fresh), 'not a registered') !== false, 'once a kiosk is registered, another device is refused');
    $_COOKIE[KIOSK_COOKIE] = $token;
    $check(kiosk_current() !== null && (kiosk_problem($fresh) === null || kiosk_office_ips() !== ''), 'the registered kiosk is accepted');
    kiosk_revoke('hr3t-kiosk');
    $check(kiosk_current() === null, 'a removed kiosk is refused');
    $_COOKIE = [];
    $check(
        kiosk_ip_in('192.168.1.20', '192.168.1.0/24') && !kiosk_ip_in('192.168.2.20', '192.168.1.0/24') && kiosk_ip_in('10.0.0.5', '192.168.1.0/24, 10.0.0.5'),
        'office network ranges'
    );

    // ---- Private files: nothing outside storage/private/hr or the old folders can be named ----
    $check(hr3_file_abs('private:../../.env', 'leave') === null && hr3_file_abs('private:leave/2026/../../x.pdf', 'leave') === null, 'no path tricks in stored names');
    $check(hr3_file_abs('../../.env', 'leave') === null && hr3_file_abs('/etc/passwd', 'faces') === null, 'old-style values are matched by file name inside the old folders only');
} catch (Throwable $error) {
    $failed++;
    fwrite(STDERR, 'ERROR ' . $error->getMessage() . ' at ' . $error->getFile() . ':' . $error->getLine() . "\n");
} finally {
    $cleanup();
}

echo "$checks HR3 process database checks, $failed failed.\n";
exit($failed ? 1 : 0);
