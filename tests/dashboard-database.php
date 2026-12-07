<?php

/**
 * Database checks for the home dashboard (app/Support/shared/dashboard.php), run against the demo data. It only reads, apart
 * from what opening the dashboard does anyway (the Payments card syncs HR payment vouchers, fin_sync_hr_vouchers()).
 * CI runs it after the operations demo is loaded; locally use a copy of the database, never the live one:
 *
 *   HR3_OPERATIONS_DB_TEST=1 php tests/dashboard-database.php
 *
 * Every demo account gets its dashboard; scopes, salaries and the attendance figures are compared with plain SQL.
 */
if (PHP_SAPI !== 'cli' || getenv('HR3_OPERATIONS_DB_TEST') !== '1') {
    fwrite(STDERR, "Set HR3_OPERATIONS_DB_TEST=1 (and point .env or LOCAL_DB_NAME at a test copy of the database).\n");
    exit(1);
}
putenv('HR3_AUDIT_DISABLED=1');
if (session_status() === PHP_SESSION_NONE) {
    session_save_path(sys_get_temp_dir());
    @session_start(); // some support files start a session; give them this one so $_SESSION is kept
}
require_once dirname(__DIR__) . '/app/Support/shared/dashboard.php';

$checks = 0;
$failed = 0;
$check = static function (bool $pass, string $message) use (&$checks, &$failed): void {
    $checks++;
    if (!$pass) {
        $failed++;
        fwrite(STDERR, "FAIL $message\n");
    }
};
$as = static function (string $username): ?array {
    $user = hr_one("SELECT u.user_id, e.employee_id, e.department_id FROM users u LEFT JOIN employees e ON e.user_id = u.user_id WHERE u.username = ?", [$username]);
    if (!$user) {
        return null;
    }
    $_SESSION = ['user_id' => $user['user_id'], 'employee_id' => $user['employee_id'], 'department_id' => $user['department_id'], 'user_name' => $username, 'roles' => 'Employee'];
    $access = hr_load_access(hr_db(), $user['user_id']);
    $_SESSION += ['rbac_loaded' => true, 'role_list' => $access['roles'], 'permissions' => $access['permissions']];
    return $user;
};

$users = array_column(hr_all("SELECT username FROM users WHERE username LIKE 'demo.%' ORDER BY username"), 'username');
$check(count($users) >= 20, 'the demo accounts are loaded (database/seeds)');

// Every demo account: the dashboard builds without an error, in its own scope.
foreach ($users as $username) {
    $as($username);
    try {
        $scope = dash_scope();
        $overview = dash_overview();
        $day = dash_my_day();
        $quick = dash_quick_actions($overview['approvals']);
        $team = $scope !== 'own' ? dash_workforce($scope, '', 30, dash_can_see_pay()) : null;
        $mine = $scope === 'own' ? dash_personal() : null;
        $check(is_array($day) && $day['text'] !== '', "$username: My day");
        $check(count($quick) <= 7, "$username: at most 7 quick actions");
        $labels = array_column($overview['cards'], 'label');
        $check(count($labels) === count(array_unique($labels)), "$username: no card twice");
        $check(!array_filter($overview['todos'], static fn ($t) => $t['count'] <= 0 || $t['href'] === ''), "$username: every to-do has a count and a link");
        $approvalRows = array_filter($overview['todos'], static fn ($t) => $t['approval']);
        $check(array_sum(array_column($approvalRows, 'count')) === $overview['approvals'], "$username: approval rows add up to My approvals");
        if ($team) {
            $check(array_sum(array_column($team['trend'], 'present')) <= array_sum(array_column($team['trend'], 'scheduled')), "$username: present never exceeds scheduled");
            if (!dash_can_see_pay()) {
                $check(!array_filter($team['hired'], static fn ($r) => array_key_exists('salary_amount', $r)) && $team['people']['payroll'] === null, "$username: no salaries without employee.sensitive.view");
            }
        }
        if ($mine) {
            $check(count($mine['strip']) === 14, "$username: 14 days in the strip");
        }
    } catch (Throwable $error) {
        $check(false, "$username: " . $error->getMessage());
    }
}

// Company-wide: yesterday's present count equals the attendance tied to yesterday's schedules.
if ($as('demo.admin')) {
    $team = dash_workforce('all', '', 7, true);
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $present = (int) hr_val("SELECT COUNT(DISTINCT es.schedule_id) FROM employee_schedules es JOIN employees e ON e.employee_id = es.employee_id
                              JOIN attendance a ON a.schedule_id = es.schedule_id WHERE es.work_date = ? AND e.status IN (1, 2)", [$yesterday]);
    $check($team['trend'][$yesterday]['present'] === $present, "present yesterday: dashboard {$team['trend'][$yesterday]['present']}, attendance $present");
    $people = hr_one('SELECT SUM(status = 1) active, SUM(status = 2) on_leave FROM employees');
    $check($team['people']['active'] === (int) $people['active'] && $team['people']['on_leave'] === (int) $people['on_leave'], 'headcount matches the employee list');
    $check(array_sum(array_map('intval', array_column($team['headcount'], 'n'))) === (int) $people['active'] + (int) $people['on_leave'], 'headcount by department adds up');
    $check(isset($team['hired'][0]) && array_key_exists('salary_amount', $team['hired'][0]), 'Admin sees salaries');
    $check(count($team['trend']) === 7 && array_key_last($team['trend']) === date('Y-m-d'), 'the period ends today');
}

// Department scope: a manager only sees their own department.
if ($manager = $as('demo.manager')) {
    $team = dash_workforce(dash_scope(), 'ignored-department', 30, dash_can_see_pay());
    $check(dash_scope() === 'department', 'the Manager role has department scope');
    $inDepartment = (int) hr_val('SELECT COUNT(*) FROM employees WHERE department_id = ? AND status IN (1, 2)', [$manager['department_id']]);
    $check($team['people']['active'] + $team['people']['on_leave'] === $inDepartment, 'manager headcount = their department, the filter is ignored');
    $names = array_column(hr_all("SELECT CONCAT(first_name, ' ', last_name) n FROM employees WHERE department_id = ?", [$manager['department_id']]), 'n');
    foreach (array_merge($team['hired'], $team['watch'], $team['today_list'], $team['leave_soon']) as $row) {
        $check(in_array($row['name'], $names, true), "manager sees only their department ({$row['name']})");
    }
    foreach ($team['activity'] as $item) {
        $check(in_array($item['who'], $names, true), "manager activity is their department ({$item['who']})");
    }
}

// Department filter for company-wide viewers.
if ($as('demo.hr3admin')) {
    $department = hr_one('SELECT department_id, COUNT(*) n FROM employees WHERE status IN (1, 2) AND department_id IS NOT NULL GROUP BY department_id ORDER BY n DESC LIMIT 1');
    $team = dash_workforce('all', $department['department_id'], 30, dash_can_see_pay());
    $check($team['people']['active'] + $team['people']['on_leave'] === (int) $department['n'], 'the department filter narrows the company view');
    $check($team['headcount_by'] === 'position', 'one department shows headcount by position');
}

// Personal view: own records only, vacation leave first.
if ($as('demo.employee')) {
    $mine = dash_personal();
    $check(dash_scope() === 'own', 'the Employee role sees its own records');
    $check($mine['leave_main'] === null || stripos($mine['leave_main']['name'], 'Vacation') !== false || stripos($mine['leave_main']['name'], 'Service') !== false, 'headline leave balance is vacation leave');
    $check($mine['month']['present'] <= $mine['month']['scheduled'], 'present this month never exceeds scheduled');
}

// Links lead to a page the person may open (hr_module_landing): the Recruiter manages postings, not requisitions.
if ($as('demo.recruiter')) {
    $check(hr_module_landing('/hr1/recruitment/requisitions.php') === '/hr1/recruitment/postings.php', 'the Recruiter\'s Recruitment link opens Job postings');
    $postings = array_values(array_filter(dash_overview()['cards'], static fn ($c) => $c['label'] === 'Open job postings'));
    $check(!$postings || !str_contains((string) $postings[0]['href'], 'requisitions.php'), 'the Recruiter\'s job postings card does not open Requisitions');
}
if ($as('demo.admin')) {
    $check(hr_module_landing('/hr1/recruitment/requisitions.php') === '/hr1/recruitment/requisitions.php', 'the HR head still opens Requisitions');
    $check(hr_module_landing('/shared/employee/employee.php') === '/shared/employee/employee.php', 'a page that is not a module tab is unchanged');
}

echo "$checks dashboard database checks, $failed failed.\n";
exit($failed ? 1 : 0);
