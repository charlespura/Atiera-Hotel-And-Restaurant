<?php
/**
 * Read-only integration checks against an existing local HR3 database.
 * Run explicitly: HR3_CHATBOT_DB_TEST=1 php tests/chatbot-data-tools.php
 * These checks never insert, update, or delete records and print no HR values.
 */
if (getenv('HR3_CHATBOT_DB_TEST') !== '1') {
    echo "SKIP chatbot data tools: set HR3_CHATBOT_DB_TEST=1 to enable local database checks.\n";
    exit(0);
}

$root = dirname(__DIR__);
require $root . '/app/Services/Chatbot/HrDataTools.php';
require $root . '/app/Services/Chatbot/ChatbotClock.php';
require $root . '/app/Services/Chatbot/ChatbotQuickReplies.php';
$failures = [];
$checks = 0;
$check = static function (string $label, bool $condition) use (&$failures, &$checks): void {
    $checks++;
    echo ($condition ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
    if (!$condition) {
        $failures[] = $label;
    }
};

try {
    // These connection files select local credentials from the server metadata.
    $_SERVER['SERVER_NAME'] = 'localhost';
    $_SERVER['HTTP_HOST'] = 'localhost';
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    ob_start();
    try {
        require $root . '/config/database/main.php';
        $main = $conn;
        require $root . '/config/database/employee.php';
        $emp = $conn;
    } finally {
        ob_end_clean();
        ini_set('display_errors', '0');
    }

    $employee = $emp->query('SELECT employee_id, user_id, department_id FROM employees WHERE user_id IS NOT NULL AND department_id IS NOT NULL LIMIT 1')->fetch_assoc();
    if (!$employee) {
        throw new RuntimeException('A local employee with a department is required.');
    }
    $identity = array_merge($employee, ['role' => 'Admin']);
    $tools = new HrDataTools($main, $emp, $identity, '/AtieraHotelAndRestaurant');
    $dates = ['start_date' => '1900-01-01', 'end_date' => '9999-12-31'];

    foreach ([[], ['user_id' => $identity['user_id']], ['employee_id' => $identity['employee_id']], array_merge($identity, ['user_id' => '']), array_merge($identity, ['employee_id' => null])] as $index => $missing) {
        try {
            new HrDataTools($main, $emp, $missing, '/AtieraHotelAndRestaurant');
            $check('missing identity rejected ' . ($index + 1), false);
        } catch (InvalidArgumentException $error) {
            $check('missing identity rejected ' . ($index + 1), true);
        }
    }

    $definitions = $tools->definitions();
    foreach ($definitions as $definition) {
        $name = $definition['function']['name'];
        $properties = (array) $definition['function']['parameters']['properties'];
        $arguments = isset($properties['start_date']) ? $dates : [];
        if ($name === 'get_navigation_link') {
            $arguments = ['page' => 'timesheet'];
        }
        $result = $tools->execute($name, $arguments);
        $check($name . ' reads existing schema', ($result['success'] ?? false) === true);
        if (isset($result['records'])) {
            $check($name . ' bounds output', count($result['records']) <= 10 && $result['returned'] === count($result['records']));
            $privateFields = ['salary_amount', 'salary_currency', 'phone', 'personal_email', 'dob', 'password', 'password_hash', 'total_amount', 'reason', 'remarks', 'explanation', 'ip_address', 'user_agent', 'email', 'username'];
            $hasPrivateField = false;
            foreach ($result['records'] as $record) {
                $hasPrivateField = $hasPrivateField || (bool) array_intersect(array_keys($record), $privateFields);
            }
            $check($name . ' excludes private fields', !$hasPrivateField);
        }
    }

    $expectedAll = (int) $emp->query('SELECT COUNT(*) AS total FROM employees')->fetch_assoc()['total'];
    $check('admin directory count is exact', $tools->execute('get_employee_directory', [])['total'] === $expectedAll);
    $check('admin my directory is self only', $tools->execute('get_employee_directory', ['self_only' => true])['total'] === 1);
    $page = $tools->execute('get_employee_directory', ['limit' => 1, 'offset' => 0]);
    $check('pagination limit and total', $page['returned'] === 1 && $page['total'] === $expectedAll);
    $page = $tools->execute('get_employee_directory', ['limit' => 1, 'offset' => 1]);
    $check('pagination offset and truncation', $page['offset'] === 1 && $page['returned'] === min(1, max(0, $expectedAll - 1)) && $page['truncated'] === ($expectedAll > 1 + $page['returned']));

    $invalid = [
        ['get_schedules', ['start_date' => '2026-02-30']],
        ['get_schedules', ['start_date' => '0000-01-01']],
        ['get_schedules', ['start_date' => '2026-13-01']],
        ['get_schedules', ['start_date' => '10/01/2026']],
        ['get_schedules', ['start_date' => '2026-10-30', 'end_date' => '2026-10-01']],
        ['get_employee_directory', ['employee_name' => null]],
        ['get_employee_directory', ['employee_id' => 'untrusted']],
        ['get_employee_directory', ['self_only' => 'false']],
        ['get_employee_directory', ['limit' => 0]],
        ['get_employee_directory', ['limit' => 26]],
        ['get_employee_directory', ['offset' => -1]],
        ['get_employee_directory', ['offset' => 1001]],
        ['get_claims', ['status' => 'invented']],
        ['get_navigation_link', ['page' => '../../.env']],
        ['get_login_activity', ['mode' => 'arbitrary']],
        ['run_sql', ['sql' => 'SELECT 1']],
    ];
    foreach ($invalid as $index => [$name, $arguments]) {
        $check('invalid tool input rejected ' . ($index + 1), $tools->execute($name, $arguments)['success'] === false);
    }
    $range = ['start_date' => '2026-10-01', 'end_date' => '2026-10-30'];
    $result = $tools->execute('get_employees_without_shifts', $range);
    $check('no-shift range retains both endpoints', $result['success'] && $result['date_range'] === $range);
    $result = $tools->execute('get_schedules', ['start_date' => '2024-02-29']);
    $check('real leap date accepted', $result['success'] && $result['date_range']['end_date'] === '2024-02-29');
    $check('claims monetary values unavailable', $tools->execute('get_claims', [])['amounts_available'] === false);
    foreach ($definitions as $definition) {
        if ($definition['function']['name'] === 'get_navigation_link') {
            foreach ($definition['function']['parameters']['properties']['page']['enum'] as $pageName) {
                $link = $tools->execute('get_navigation_link', ['page' => $pageName]);
                $relative = substr($link['url'], strlen('/AtieraHotelAndRestaurant'));
                $check('navigation target exists ' . $pageName, $link['success'] && is_file($root . $relative));
            }
        }
    }
    $absenceResult = $tools->execute('get_absences', $dates);
    $absenceCandidates = $absenceResult['success'];
    $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
    foreach ($absenceResult['records'] ?? [] as $record) {
        $absenceCandidates = $absenceCandidates && $record['confirmed_absence'] === false && $record['work_date'] <= $today && isset($record['review_status']);
    }
    $check('missing clock-ins remain review candidates', $absenceCandidates);

    $departmentStatement = $emp->prepare("SELECT CONCAT(first_name, ' ', last_name) AS employee_name FROM employees WHERE department_id = ?");
    $departmentStatement->bind_param('s', $identity['department_id']);
    $departmentStatement->execute();
    $departmentNames = array_column($departmentStatement->get_result()->fetch_all(MYSQLI_ASSOC), 'employee_name');
    $departmentStatement->close();
    $selfNames = [$tools->execute('get_my_profile', [])['profile']['employee_name']];

    foreach (['Admin' => 'all', 'HR Admin' => 'all', 'HR3 Admin' => 'all', 'Manager' => 'department', 'Employee' => 'self', 'Finance' => 'self', 'Unknown role' => 'self'] as $role => $expectedScope) {
        $scoped = new HrDataTools($main, $emp, array_merge($identity, ['role' => $role]), '/AtieraHotelAndRestaurant');
        $allowedNames = $expectedScope === 'department' ? $departmentNames : $selfNames;
        foreach ($definitions as $definition) {
            $name = $definition['function']['name'];
            $properties = (array) $definition['function']['parameters']['properties'];
            $arguments = isset($properties['start_date']) ? $dates : [];
            if (isset($properties['self_only'])) {
                // Explicit false must never widen a restricted user's scope.
                $arguments['self_only'] = false;
            }
            if ($name === 'get_navigation_link') {
                $result = $scoped->execute($name, ['page' => 'timesheet']);
                $check($role . ' ' . $name . ' internal path', $result['success'] && $result['url'] === '/AtieraHotelAndRestaurant/timesheet/timesheetReport.php');
                continue;
            }
            $result = $scoped->execute($name, $arguments);
            $scope = $name === 'get_my_profile' ? 'self' : ($name === 'get_holidays' ? 'shared_calendar' : $expectedScope);
            $valid = $result['success'] && $result['scope'] === $scope;
            if ($expectedScope !== 'all' && isset($result['records'])) {
                foreach ($result['records'] as $record) {
                    if (isset($record['employee_name']) && !in_array($record['employee_name'], $allowedNames, true)) {
                        $valid = false;
                    }
                }
            }
            $check($role . ' ' . $name . ' access scope', $valid);
        }
        $top = $scoped->execute('get_login_activity', array_merge($dates, ['mode' => 'top']));
        $topValid = $top['success'] && $top['scope'] === $expectedScope && $top['returned'] <= 10;
        if ($expectedScope !== 'all') {
            foreach ($top['records'] ?? [] as $record) {
                $topValid = $topValid && in_array($record['employee_name'], $allowedNames, true);
            }
        }
        $check($role . ' top login counts stay scoped', $topValid);
        $statistics = $scoped->execute('get_user_statistics', []);
        $check($role . ' global account totals permission', array_key_exists('global_account_totals', $statistics) === ($role === 'Admin'));
        if ($expectedScope === 'self') {
            $counts = $statistics['statistics'];
            $check($role . ' self account totals bounded', $counts['employee_linked_accounts'] === 1 && $counts['active_linked_accounts'] <= 1 && $counts['verified_linked_accounts'] <= 1 && $counts['discord_connected_employees'] <= 1);
        }
        $expectedCount = $expectedScope === 'all' ? $expectedAll : ($expectedScope === 'department' ? count($departmentNames) : 1);
        $check($role . ' exact accessible directory count', $scoped->execute('get_employee_directory', [])['total'] === $expectedCount);
        if ($expectedScope === 'department') {
            $check('manager department list restricted', $scoped->execute('get_departments', [])['total'] === 1);
        }
    }

    $missingDepartment = new HrDataTools($main, $emp, array_merge($identity, ['role' => 'Manager', 'department_id' => null]), '/AtieraHotelAndRestaurant');
    $result = $missingDepartment->execute('get_employee_directory', []);
    $check('manager missing department defaults to self', $result['success'] && $result['scope'] === 'self' && $result['total'] === 1);
    $employeeTools = new HrDataTools($main, $emp, array_merge($identity, ['role' => 'Employee']), '/AtieraHotelAndRestaurant');
    foreach (['Admin', 'Manager', 'Employee', 'Finance', 'Unknown role'] as $quickRole) {
        $live = new HrDataTools($main, $emp, array_merge($identity, ['role' => $quickRole]), '/AtieraHotelAndRestaurant');
        $scope = $quickRole === 'Admin' ? 'all' : ($quickRole === 'Manager' ? 'department' : 'self');
        $quick = new ChatbotQuickReplies([$live, 'execute'], $live->definitions(), new ChatbotNavigation('/AtieraHotelAndRestaurant'));
        $clock = (new ChatbotClock())->context();
        foreach (['schedule ko ngayon', 'attendance ko ngayon', 'remaining leave ko', 'pending leave ko', 'claims ko', 'timesheet ko'] as $index => $question) {
            $answer = $quick->reply($question, $scope, $clock);
            $check($quickRole . ' direct question ' . ($index + 1) . ' reads real schema without AI', $answer['provider'] === 'system' && $answer['data_available'] === true && $answer['card']['scope'] === 'Your records');
        }
        if ($scope !== 'self') {
            $question = $scope === 'all' ? 'All attendance today' : 'Department attendance today';
            $answer = $quick->reply($question, $scope, $clock);
            $check($quickRole . ' staff attendance card keeps scope', $answer['data_available'] && $answer['card']['scope'] === ($scope === 'all' ? 'All accessible employees' : 'Your department'));
        }
    }
    foreach ($definitions as $definition) {
        $name = $definition['function']['name'];
        $properties = (array) $definition['function']['parameters']['properties'];
        if (isset($properties['employee_name'])) {
            $arguments = isset($properties['start_date']) ? $dates : [];
            $arguments['employee_name'] = '__chatbot_nonexistent_' . bin2hex(random_bytes(8));
            $result = $employeeTools->execute($name, $arguments);
            $empty = isset($result['total']) ? $result['total'] === 0 : array_sum($result['statistics'] ?? []) === 0;
            $check($name . ' employee filter cannot widen scope', $result['success'] && $empty);
        }
    }
    $main->close();
    $emp->close();
} catch (Throwable $error) {
    // Avoid exposing SQL, credentials, or private data even on test failures.
    echo 'FAIL database checks could not complete (' . get_class($error) . ").\n";
    exit(1);
}

echo $checks . ' checks; ' . count($failures) . " failures.\n";
exit($failures ? 1 : 0);
