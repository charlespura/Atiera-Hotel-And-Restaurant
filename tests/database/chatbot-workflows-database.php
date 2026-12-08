<?php

/** Six workflow integrations, with real SQL against temporary tables only. */
if (getenv('HR3_CHATBOT_ACTION_DB_TEST') !== '1') {
    echo "SKIP: enable HR3_CHATBOT_ACTION_DB_TEST for temporary-table tests.\n";
    exit;
}
require dirname(__DIR__, 2) . '/app/Services/Chatbot/HrActionTools.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
date_default_timezone_set('Asia/Manila');
$_SERVER['SERVER_NAME'] = $_SERVER['HTTP_HOST'] = 'localhost';
require_once dirname(__DIR__, 2) . '/app/System/db.php';
$main = hr_db();
$store = new MysqlHrActionStore($main, $main);
$checks = 0;
$check = static function (bool $yes, string $message) use (&$checks): void {
    $checks++;
    if (!$yes) {
        throw new LogicException($message);
    }
};
$reject = static function (callable $call, string $part = '') use ($check): void {
    try {
        $call();
    } catch (InvalidArgumentException $e) {
        $check($part === '' || str_contains($e->getMessage(), $part), 'Wrong validation: '.$e->getMessage());
        return;
    } throw new LogicException('Unauthorized or invalid workflow accepted.');
};
$scalar = static fn ($sql) => $main->query($sql)->fetch_row()[0];
$token = static fn () => bin2hex(random_bytes(16));
$confirm = static function ($service, $name, $args) use ($token, $check) {
    $result = $service->execute($name, $args);
    $check($result['requires_confirmation'] === true, 'Mutation skipped preview.');
    $proposal = $service->pending();
    $id = $token();
    $first = $service->confirm($proposal, $id);
    $check($service->confirm($proposal, $id) === $first, 'Retry was not idempotent.');
    return [$id,$first,$proposal];
};
try {
    foreach (['leave_types','leave_requests','employee_leave_balance','shifts','employee_schedules','attendance','claim_event_types','currencies','claims','timesheet','user_audit_logs','chatbot_workflows'] as $table) {
        $ddl = $main->query('SHOW CREATE TABLE `'.$table.'`')->fetch_row()[1];
        $ddl = preg_replace('/^CREATE TABLE /', 'CREATE TEMPORARY TABLE ', $ddl);
        $ddl = preg_replace('/^\s*CONSTRAINT .*FOREIGN KEY.*\n/m', '', $ddl);
        $main->query(preg_replace('/,\n\) ENGINE/', "\n) ENGINE", $ddl));
    }
    $main->query('CREATE TEMPORARY TABLE users (user_id varchar(36) PRIMARY KEY) ENGINE=InnoDB');
    $main->query('CREATE TEMPORARY TABLE departments (department_id varchar(36) PRIMARY KEY,name varchar(100)) ENGINE=InnoDB');
    $main->query('CREATE TEMPORARY TABLE employees (employee_id varchar(36) PRIMARY KEY,user_id varchar(36),employee_code varchar(36),first_name varchar(100),last_name varchar(100),department_id varchar(36),gender varchar(16)) ENGINE=InnoDB');
    $main->query("INSERT INTO users VALUES ('u1'),('u2'),('um'),('ua')");
    $main->query("INSERT INTO departments VALUES ('a','Test Team A'),('b','Test Team B')");
    $main->query("INSERT INTO employees VALUES ('e1','u1','E1','Sample','One','a','Male'),('e2','u2','E2','Sample','Other','b','Female'),('em','um','EM','Sample','Manager','a','Male'),('ea','ua','EA','Sample','Admin','a','Male')");
    $main->query("INSERT INTO leave_types (leave_type_id,leave_name,max_days_per_year,gender) VALUES (1,'Test Vacation',30,'Both'),(2,'Test Restricted',30,'Female')");
    $main->query("INSERT INTO employee_leave_balance (employee_id,leave_type_id,total_days,used_days) VALUES ('e1',1,20,0),('e2',1,20,0),('em',1,20,0),('ea',1,20,0)");
    $main->query("INSERT INTO claim_event_types (event_type_id,event_name) VALUES ('event','Test Transport')");
    $main->query("INSERT INTO currencies (currency_code,currency_name) VALUES ('PHP','Philippine Peso')");
    $self = ['user_id' => 'u1','employee_id' => 'e1','role' => 'Employee','department_id' => 'a'];
    $emp = new HrActionTools($store, $self);
    $manager = new HrActionTools($store, ['user_id' => 'um','employee_id' => 'em','role' => 'Manager','department_id' => 'a']);
    $admin = new HrActionTools($store, ['user_id' => 'ua','employee_id' => 'ea','role' => 'Admin','department_id' => 'a']);
    $other = new HrActionTools($store, ['user_id' => 'u2','employee_id' => 'e2','role' => 'Employee','department_id' => 'b']);
    $leave = ['leave_type' => 'Test Vacation','start_date' => '2026-11-20','end_date' => '2026-11-21','reason' => 'Personal time'];
    $emp->execute('prepare_leave_request', $leave);
    $check((int)$scalar('SELECT COUNT(*) FROM leave_requests') === 0, 'Leave preview wrote data.');
    $confirm($emp, 'prepare_leave_request', $leave);
    $request = (int)$scalar('SELECT leave_request_id FROM leave_requests LIMIT 1');
    $check($scalar('SELECT status FROM leave_requests LIMIT 1') === 'Pending', 'Employee request was auto-approved.');
    $check((float)$scalar("SELECT used_days FROM employee_leave_balance WHERE employee_id='e1'") === 0.0, 'Submission changed used leave.');
    $reject(static fn () => $emp->execute('prepare_leave_request', $leave), 'overlap');
    $reject(static fn () => $emp->execute('prepare_leave_request', $leave + ['employee_name' => 'Sample Other']), 'permitted scope');
    $reject(static fn () => $manager->execute('prepare_leave_request', $leave + ['employee_name' => 'Sample Other']), 'permitted scope');
    $reject(static fn () => $emp->execute('prepare_leave_request', array_merge($leave, ['leave_type' => 'Test Restricted'])), 'not available');
    $reject(static fn () => $other->execute('prepare_leave_cancellation', ['request_id' => $request]), 'permitted scope');
    $confirm($emp, 'prepare_leave_cancellation', ['request_id' => $request]);
    $check($scalar('SELECT status FROM leave_requests LIMIT 1') === 'Cancelled', 'Pending cancellation failed.');
    $reject(static fn () => $emp->execute('prepare_leave_cancellation', ['request_id' => $request]), 'only Pending');
    $confirm($manager, 'prepare_leave_request', array_merge($leave, ['start_date' => '2026-12-01','end_date' => '2026-12-01']));
    $check($scalar("SELECT status FROM leave_requests WHERE employee_id='em'") === 'Pending', 'Manager request bypassed approval.');
    $reject(static fn () => $emp->execute('prepare_leave_request', array_merge($leave, ['start_date' => '2026-12-01','end_date' => '2026-12-25'])), 'Insufficient');

    // Claim drafts remain Initiated, with no expense amounts or payment changes.
    $draft = ['event_type' => 'Test Transport','currency_code' => 'PHP','purpose' => 'Transport reimbursement'];
    [$claimToken,$claimResult] = $confirm($emp, 'prepare_claim_draft', $draft);
    $check($scalar('SELECT status FROM claims LIMIT 1') === 'Initiated' && (float)$scalar('SELECT total_amount FROM claims LIMIT 1') === 0.0, 'A draft submitted or added money.');
    $check(str_contains($claimResult['reply'], 'AI-'), 'Created draft lacks a reference.');
    $reject(static fn () => $emp->execute('prepare_claim_draft', $draft + ['employee_name' => 'Sample Other']), 'permitted scope');
    $reject(static fn () => $emp->execute('prepare_claim_draft', array_merge($draft, ['currency_code' => 'XXX'])), 'active');

    // Correction submission, independent reviewer, actual hours and stale-state check.
    $main->query("INSERT INTO shifts (shift_id,shift_code,name,start_time,end_time) VALUES ('d','D','Test Day','08:00','17:00')");
    $main->query("INSERT INTO employee_schedules (schedule_id,employee_id,shift_id,work_date,status) VALUES ('s1','e1','d','2026-11-10','scheduled'),('s2','e2','d','2026-11-10','scheduled')");
    $main->query("INSERT INTO attendance (attendance_id,schedule_id,user_id,clock_in) VALUES ('at1','s1','u1','2026-11-10 08:00:23')");
    [$correction] = $confirm($emp, 'prepare_attendance_correction', ['work_date' => '2026-11-10','clock_out' => '2026-11-10 17:00','reason' => 'Missed clock out']);
    $check($scalar("SELECT clock_out FROM attendance WHERE attendance_id='at1'") === null, 'Submitting a correction altered attendance.');
    $review = ['workflow_id' => $correction,'decision' => 'Approved','review_note' => 'Times verified'];
    $reject(static fn () => $emp->execute('prepare_correction_review', $review), 'Only administrators');
    $check(count($emp->execute('list_hr_workflows', ['kind' => 'attendance_correction','scope' => 'self'])['records']) === 1, 'Own correction is not visible.');
    $confirm($manager, 'prepare_correction_review', $review);
    $check($scalar("SELECT clock_out FROM attendance WHERE attendance_id='at1'") === '2026-11-10 17:00:00', 'Approved correction was not applied.');
    $check(abs((float)$scalar("SELECT hours_worked FROM attendance WHERE attendance_id='at1'") - 8.99) < 0.011, 'Worked hours were not recalculated.');
    $reject(static fn () => $manager->execute('prepare_correction_review', $review), 'no longer pending');
    [$ownCorrection] = $confirm($manager, 'prepare_attendance_correction', ['employee_name' => 'Sample One','work_date' => '2026-11-10','clock_out' => '2026-11-10 18:00','reason' => 'Later departure']);
    $reject(static fn () => $manager->execute('prepare_correction_review', array_merge($review, ['workflow_id' => $ownCorrection])), 'Another manager');
    $main->query("UPDATE attendance SET clock_in='2026-11-10 09:00:00' WHERE attendance_id='at1'");
    $reject(static fn () => $admin->execute('prepare_correction_review', array_merge($review, ['workflow_id' => $ownCorrection])), 'changed since');
    $confirm($admin, 'prepare_correction_review', ['workflow_id' => $ownCorrection,'decision' => 'Rejected','review_note' => 'Please resubmit with current attendance']);
    $reject(static fn () => $manager->execute('prepare_attendance_correction', ['employee_name' => 'Sample Other','work_date' => '2026-11-10','clock_out' => '2026-11-10 17:00','reason' => 'Test']), 'permitted scope');

    // Onboarding has a real assigned checklist, role-scoped visibility and completion.
    $onboard = ['employee_name' => 'Sample One','title' => 'First day','tasks' => [['title' => 'Read staff guide','due_date' => '2026-11-20'],['title' => 'Complete orientation','due_date' => '2026-11-21']]];
    $reject(static fn () => $emp->execute('prepare_onboarding', $onboard), 'Only administrators');
    [$checklist] = $confirm($manager, 'prepare_onboarding', $onboard);
    $check(count($emp->execute('list_hr_workflows', ['kind' => 'onboarding','scope' => 'self'])['records']) === 1, 'Assigned checklist is not visible to its employee.');
    $reject(static fn () => $other->execute('prepare_onboarding_task', ['checklist_id' => $checklist,'task_number' => 1]), 'permitted scope');
    $confirm($emp, 'prepare_onboarding_task', ['checklist_id' => $checklist,'task_number' => 1]);
    $check($scalar("SELECT status FROM chatbot_workflows WHERE workflow_id='{$checklist}'") === 'Pending', 'Checklist completed before all tasks.');
    $confirm($emp, 'prepare_onboarding_task', ['checklist_id' => $checklist,'task_number' => 2]);
    $check($scalar("SELECT status FROM chatbot_workflows WHERE workflow_id='{$checklist}'") === 'Completed', 'Completed tasks did not finish the checklist.');

    // Real CSV exports use bounded scopes and neutralize spreadsheet formulas.
    $main->query("INSERT INTO timesheet (timesheet_id,user_id,period_start,period_end,total_hours) VALUES ('ts1','u1','2026-11-01','2026-11-15',40),('ts2','u2','2026-11-01','2026-11-15',50)");
    $report = ['report_type' => 'attendance','start_date' => '2026-11-01','end_date' => '2026-11-30','scope' => 'self'];
    $check($emp->execute('generate_hr_report', $report)['report']['row_count'] === 1, 'Employee report scope is wrong.');
    $reject(static fn () => $emp->execute('generate_hr_report', array_merge($report, ['scope' => 'all'])), 'not allowed');
    $reject(static fn () => $emp->execute('generate_hr_report', $report + ['employee_name' => 'Sample Other']), 'permitted scope');
    $reject(static fn () => $manager->execute('generate_hr_report', array_merge($report, ['scope' => 'all'])), 'not allowed');
    foreach (['attendance','schedules','leave','timesheets'] as $kind) {
        $r = $admin->execute('generate_hr_report', array_merge($report, ['report_type' => $kind,'scope' => 'all']));
        $check($r['success'] && str_ends_with($r['report']['filename'], '.csv') && $r['report']['row_count'] > 0, 'Real export query failed.');
    }
    $r = $admin->execute('generate_hr_report', array_merge($report, ['report_type' => 'timesheets','scope' => 'department','department_name' => 'Test Team A']));
    $check($r['report']['row_count'] === 1, 'Named department export escaped scope.');
    $main->query("UPDATE employees SET first_name='=1+1' WHERE employee_id='e1'");
    $csv = $emp->execute('generate_hr_report', $report)['report']['csv'];
    $check(str_contains($csv, "'=1+1"), 'CSV formula injection was not neutralized.');
    $reject(static fn () => $emp->execute('list_hr_workflows', ['kind' => 'onboarding','scope' => 'all']), 'not allowed');
    echo $checks . " chatbot employee workflows and scoped export database checks passed.\n";
} finally {
    // Notifications are sent at shutdown on another connection, which sees the real tables: a temporary
    // leave request would notify whoever owns the real request with that ID. Drop them so no HR record changes.
    $GLOBALS['hr3_later'] = $GLOBALS['hr3_schedule_changes'] = [];
    $main->close();
}
