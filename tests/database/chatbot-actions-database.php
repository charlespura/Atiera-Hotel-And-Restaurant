<?php

/** Real SQL tests using connection-local TEMPORARY tables only; no HR records change. */
require_once dirname(__DIR__) . '/fixtures/role-permissions.php'; // permissions of the test roles
if (getenv('HR3_CHATBOT_ACTION_DB_TEST') !== '1') {
    echo "SKIP: set HR3_CHATBOT_ACTION_DB_TEST=1 for isolated temporary-table action tests.\n";
    exit;
}
require dirname(__DIR__, 2) . '/app/Services/Chatbot/HrActionTools.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$_SERVER['SERVER_NAME'] = $_SERVER['HTTP_HOST'] = 'localhost';
require_once dirname(__DIR__, 2) . '/app/System/db.php';
$main = hr_db();
// The same connection hosts the temporary employee table so all test reads and
// locks, including employee authorization, use the service's real transaction.
$store = new MysqlHrActionStore($main, $main);
$checks = 0;
$check = static function (bool $condition, string $message) use (&$checks): void {
    $checks++;
    if (!$condition) {
        throw new LogicException($message);
    }
};
$reject = static function (callable $operation, string $message = '') use ($check): void {
    try {
        $operation();
    } catch (InvalidArgumentException $error) {
        $check($message === '' || str_contains($error->getMessage(), $message), 'Unexpected validation error.');
        return;
    }
    throw new LogicException('An invalid mutation was accepted.');
};
$scalar = static fn (string $sql) => $main->query($sql)->fetch_row()[0];
try {
    foreach (['shifts', 'holiday_types', 'holidays', 'leave_types', 'leave_requests', 'employee_leave_balance', 'employee_schedules', 'user_audit_logs'] as $table) {
        $ddl = $main->query('SHOW CREATE TABLE `' . $table . '`')->fetch_row()[1];
        // MariaDB cannot LIKE a table under the same temporary alias. Keep the
        // real columns/indexes, excluding foreign keys (unsupported on temp tables).
        $ddl = preg_replace('/^CREATE TABLE /', 'CREATE TEMPORARY TABLE ', $ddl);
        $ddl = preg_replace('/^\s*CONSTRAINT .*FOREIGN KEY.*\n/m', '', $ddl);
        $ddl = preg_replace('/,\n\) ENGINE/', "\n) ENGINE", $ddl);
        $main->query($ddl);
    }
    $main->query('CREATE TEMPORARY TABLE users (user_id varchar(36) PRIMARY KEY) ENGINE=InnoDB');
    $main->query('CREATE TEMPORARY TABLE employees (employee_id varchar(36) PRIMARY KEY, employee_code varchar(36), first_name varchar(100), last_name varchar(100), department_id varchar(36)) ENGINE=InnoDB');
    $main->query("INSERT INTO users VALUES ('test-admin'), ('test-manager')");
    $main->query("INSERT INTO employees VALUES ('test-employee','TEST-1','Sample','One','dept-a'), ('test-other','TEST-2','Sample','Other','dept-b')");
    $main->query("INSERT INTO holiday_types (holiday_type_id, type_name) VALUES ('test-type', 'Test Holiday Type')");
    $main->query("INSERT INTO leave_types (leave_type_id, leave_name) VALUES (1,'Test Leave')");
    // The approvers are not the employee whose leave they approve (nobody approves their own leave).
    $admin = hr3_test_identity(['user_id' => 'test-admin', 'employee_id' => 'test-approver', 'role' => 'Admin', 'department_id' => 'dept-a']);
    $actions = new HrActionTools($store, $admin);
    $manager = new HrActionTools($store, array_merge($admin, hr3_test_identity(['user_id' => 'test-manager', 'role' => 'Manager'])));
    $token = static fn () => bin2hex(random_bytes(16));

    // Creation is read-only until confirmation; retries use the audit record.
    $shift = ['shift_code' => 'D', 'name' => 'Test Day', 'start_time' => '08:00', 'end_time' => '17:00', 'break_minutes' => 60, 'overnight' => false];
    $actions->execute('prepare_shift', $shift);
    $check((int) $scalar('SELECT COUNT(*) FROM shifts') === 0, 'Preview wrote a shift.');
    $shiftProposal = $actions->pending();
    $shiftToken = $token();
    $saved = $actions->confirm($shiftProposal, $shiftToken);
    $check($actions->confirm($shiftProposal, $shiftToken) === $saved, 'Confirmation retry changed its result.');
    $check((int) $scalar('SELECT COUNT(*) FROM shifts') === 1 && (int) $scalar('SELECT COUNT(*) FROM user_audit_logs') === 1, 'Duplicate confirmation repeated a shift write or audit.');
    $reject(static fn () => $actions->execute('prepare_shift', $shift), 'already exists');

    $holiday = ['holiday_name' => 'Test Celebration', 'holiday_type' => 'Test Holiday Type', 'dates' => ['2026-11-17','2026-11-18','2026-11-19']];
    $actions->execute('prepare_holidays', $holiday);
    $check((int) $scalar('SELECT COUNT(*) FROM holidays') === 0, 'Preview wrote holidays.');
    $holidayProposal = $actions->pending();
    $holidayToken = $token();
    $actions->confirm($holidayProposal, $holidayToken);
    $actions->confirm($holidayProposal, $holidayToken);
    $check((int) $scalar('SELECT COUNT(*) FROM holidays') === 3, 'Holiday dates were missing or duplicated.');
    $reject(static fn () => $actions->execute('prepare_holidays', $holiday), 'already exists');
    $reject(static fn () => $actions->execute('prepare_holidays', array_merge($holiday, ['dates' => ['2026-02-30']])), 'invalid');
    $reject(static fn () => $manager->execute('prepare_holidays', $holiday), 'administrators');
    $reject(static fn () => $actions->execute('prepare_holidays', array_merge($holiday, ['dates' => ['2027-11-17'], 'recurring_yearly' => true])), 'already exists');
    $reject(static fn () => $actions->execute('prepare_holidays', array_merge($holiday, ['dates' => ['2026-12-25','2027-12-25'], 'recurring_yearly' => true])), 'only once');
    $actions->execute('prepare_holidays', array_merge($holiday, ['dates' => ['2026-12-25'], 'recurring_yearly' => true]));
    $actions->confirm($actions->pending(), $token());
    $reject(static fn () => $actions->execute('prepare_holidays', array_merge($holiday, ['dates' => ['2027-12-25']])), 'already exists');

    // November 2026 has exactly 21 Monday–Friday days. Weekends remain absent.
    $assignment = ['employee_name' => 'Sample One', 'shift_code' => 'D', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30', 'weekdays' => [1,2,3,4,5]];
    $manager->execute('prepare_shift_assignment', $assignment);
    $proposal = $manager->pending();
    $check(count($proposal['data']['dates']) === 21 && (int) $scalar('SELECT COUNT(*) FROM employee_schedules') === 0, 'Weekday preview dates or write isolation is wrong.');
    $assignmentToken = $token();
    $manager->confirm($proposal, $assignmentToken);
    $manager->confirm($proposal, $assignmentToken);
    $check((int) $scalar('SELECT COUNT(*) FROM employee_schedules') === 21, 'Weekday schedules were missing or duplicated.');
    $check((int) $scalar('SELECT COUNT(*) FROM employee_schedules WHERE DAYOFWEEK(work_date) IN (1,7)') === 0, 'A weekend was assigned.');
    $reject(static fn () => $manager->execute('prepare_shift_assignment', array_merge($assignment, ['employee_name' => 'Sample Other'])), 'accessible');
    $reject(static fn () => $manager->execute('prepare_shift_assignment', array_merge($assignment, ['employee_name' => 'Sample Other', 'employee_id' => 'test-other'])), 'accessible');
    $reject(static fn () => $actions->execute('prepare_shift_assignment', $assignment), 'already');

    // An exact employee ID can disambiguate names without escaping department scope.
    $main->query("INSERT INTO employees VALUES ('test-duplicate','TEST-3','Sample','One','dept-a')");
    $reject(static fn () => $actions->execute('prepare_shift_assignment', $assignment), 'More than one');
    $choices = $manager->execute('get_hr_action_options', ['employee_name' => 'Sample One']);
    $check(count($choices['employees']) === 2, 'Duplicate-name choices were not exposed within scope.');
    $main->query("DELETE FROM employees WHERE employee_id = 'test-duplicate'");

    $main->query("INSERT INTO employee_leave_balance (id, employee_id, leave_type_id, total_days, used_days) VALUES (1,'test-employee',1,10,0)");
    $main->query("INSERT INTO leave_requests (leave_request_id,employee_id,leave_type_id,start_date,end_date,total_days,status) VALUES (1,'test-employee',1,'2026-11-17','2026-11-19',3,'Pending')");
    $leave = ['employee_name' => 'Sample One', 'date' => '2026-11-17'];
    $self = new HrActionTools($store, array_merge($admin, hr3_test_identity(['user_id' => 'test-self', 'employee_id' => 'test-employee', 'role' => 'Manager'])));
    $reject(static fn () => $self->execute('prepare_leave_approval', $leave), 'your own leave');
    $manager->execute('prepare_leave_approval', $leave);
    $leaveProposal = $manager->pending();
    $leaveToken = $token();
    $check(str_contains($leaveProposal['summary'], '2026-11-17 through 2026-11-19'), 'An included date must preview the entire leave request.');
    $check($scalar('SELECT status FROM leave_requests WHERE leave_request_id = 1') === 'Pending', 'Preview approved leave.');
    $manager->confirm($leaveProposal, $leaveToken);
    $manager->confirm($leaveProposal, $leaveToken);
    $check($scalar('SELECT status FROM leave_requests WHERE leave_request_id = 1') === 'Approved' && (float) $scalar('SELECT used_days FROM employee_leave_balance WHERE id = 1') === 3.0, 'Leave approval or balance deduction was repeated or lost.');
    $check($scalar('SELECT approved_by FROM leave_requests WHERE leave_request_id = 1') === 'test-approver', 'Approver must be the authenticated employee, never a model argument.');
    $reject(static fn () => $actions->execute('prepare_leave_approval', $leave), 'No pending');
    $reject(static fn () => $actions->execute('prepare_shift_assignment', $assignment), 'Approved leave');

    // Stale previews and transaction failures must leave no partial data.
    $newAssignment = array_merge($assignment, ['start_date' => '2026-12-01', 'end_date' => '2026-12-04']);
    $manager->execute('prepare_shift_assignment', $newAssignment);
    $managerProposal = $manager->pending();
    $movedManager = new HrActionTools($store, array_merge($admin, hr3_test_identity(['role' => 'Manager', 'department_id' => 'dept-b'])));
    $reject(static fn () => $movedManager->confirm($managerProposal, $token()), 'accessible');
    $actions->execute('prepare_shift_assignment', $newAssignment);
    $stale = $actions->pending();
    $main->query("UPDATE shifts SET start_time = '09:00' WHERE shift_code = 'D'");
    $reject(static fn () => $actions->confirm($stale, $token()), 'changed after');
    $check((int) $scalar("SELECT COUNT(*) FROM employee_schedules WHERE work_date >= '2026-12-01'") === 0, 'A stale preview wrote schedules.');
    $failingStore = new class ($store) implements HrActionStore {
        private HrActionStore $store;
        public function __construct(HrActionStore $store)
        {
            $this->store = $store;
        }
        public function read(string $sql, array $parameters = [], bool $employees = false): array
        {
            return $this->store->read($sql, $parameters, $employees);
        }
        public function write(string $sql, array $parameters = []): int
        {
            if (str_starts_with($sql, 'INSERT INTO user_audit_logs')) {
                throw new RuntimeException('Simulated audit failure.');
            }
            return $this->store->write($sql, $parameters);
        }
        public function transaction(callable $operation)
        {
            return $this->store->transaction($operation);
        }
    };
    $failing = new HrActionTools($failingStore, $admin);
    $failing->execute('prepare_shift_assignment', $newAssignment);
    try {
        $failing->confirm($failing->pending(), $token());
        throw new LogicException('Audit failure did not roll back.');
    } catch (RuntimeException $error) {
        $check($error->getMessage() === 'Simulated audit failure.', 'Unexpected transaction error.');
    }
    $check((int) $scalar("SELECT COUNT(*) FROM employee_schedules WHERE work_date >= '2026-12-01'") === 0, 'A failed action partially committed schedules.');

    // Existing off days and overnight overlaps must not be overwritten.
    $main->query("UPDATE employee_schedules SET shift_id = NULL, status = 'off' WHERE work_date = '2026-11-02'");
    $reject(static fn () => $actions->execute('prepare_shift_assignment', array_merge($assignment, ['start_date' => '2026-11-02', 'end_date' => '2026-11-02'])), 'conflicts');
    $main->query("INSERT INTO shifts (shift_id, shift_code, name, start_time, end_time, break_minutes, is_overnight) VALUES ('night','N','Test Night','23:00','10:00',60,1)");
    $main->query("UPDATE employee_schedules SET shift_id = 'night' WHERE work_date = '2026-11-30'");
    $reject(static fn () => $actions->execute('prepare_shift_assignment', $newAssignment), 'overlaps');

    // Insufficient balances and multiple matching requests require clarification.
    $main->query("INSERT INTO leave_requests (leave_request_id,employee_id,leave_type_id,start_date,end_date,total_days,status) VALUES (2,'test-employee',1,'2026-12-10','2026-12-20',11,'Pending')");
    $reject(static fn () => $manager->execute('prepare_leave_approval', ['employee_name' => 'Sample One', 'date' => '2026-12-10']), 'insufficient');
    $main->query("INSERT INTO leave_requests (leave_request_id,employee_id,leave_type_id,start_date,end_date,total_days,status) VALUES (3,'test-employee',1,'2026-12-10','2026-12-10',1,'Pending')");
    $reject(static fn () => $manager->execute('prepare_leave_approval', ['employee_name' => 'Sample One', 'date' => '2026-12-10']), 'Multiple pending');
    echo $checks . " chatbot temporary-table database checks passed.\n";
} finally {
    // Notifications are sent at shutdown on another connection, which sees the real tables: a temporary
    // leave request 1 would notify whoever owns the real request 1. Drop them so no HR record changes.
    $GLOBALS['hr3_later'] = $GLOBALS['hr3_schedule_changes'] = [];
    // Closing drops every temporary table automatically, including on failure.
    $main->close();
}
