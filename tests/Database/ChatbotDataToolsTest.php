<?php

namespace Tests\Database;

use App\Http\Controllers\LegacyAddressController;
use App\Services\Chatbot\ChatbotAccess;
use App\Services\Chatbot\ChatbotClock;
use App\Services\Chatbot\ChatbotNavigation;
use App\Services\Chatbot\ChatbotQuickReplies;
use App\Services\Chatbot\HrDataTools;
use App\Services\Chatbot\HrModuleDataTools;
use App\Support\Db;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB as LaravelDb;
use InvalidArgumentException;
use ReflectionClassConstant;
use RuntimeException;
use Tests\Feature\Chatbot\ChatbotFixtures;
use Tests\TestCase;
use Throwable;

/**
 * Read-only checks of ATIERAbot's HR data tools against the seeded MariaDB database (the old
 * tests/php/chatbot-data-tools.php): every tool reads the real schema, keeps private fields out, stays bounded,
 * and returns only the rows each role's permissions allow. Runs in a transaction that is rolled back.
 */
final class ChatbotDataToolsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ATIERA_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Enable ATIERA_MARIADB_TEST for a seeded disposable MariaDB database.');
        }
        config(['database.connections.mysql.database' => 'atiera_db_test']);
        LaravelDb::setDefaultConnection('mysql');
        LaravelDb::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => LaravelDb::rollBack());
    }

    /** A page link counts when a Laravel route serves it, not the catch-all for old addresses. */
    private function routed(string $path): bool
    {
        try {
            return ! str_contains((string) app('router')->getRoutes()->match(Request::create($path))->getActionName(), class_basename(LegacyAddressController::class));
        } catch (Throwable) {
            return false;
        }
    }

    public function test_the_data_tools_read_the_real_schema_within_each_roles_scope(): void
    {
        $failures = [];
        $checks = 0;
        $check = static function (string $label, bool $condition) use (&$failures, &$checks): void {
            $checks++;
            if (! $condition) {
                $failures[] = $label;
            }
        };

        $employee = Db::one('SELECT employee_id, user_id, department_id FROM employees WHERE user_id IS NOT NULL AND department_id IS NOT NULL LIMIT 1');
        if (! $employee) {
            throw new RuntimeException('A local employee with a department is required.');
        }
        $identity = array_merge($employee, ChatbotFixtures::identity(['role' => 'Admin']));
        $tools = new HrDataTools(null, null, $identity, '/AtieraHotelAndRestaurant');
        $dates = ['start_date' => '1900-01-01', 'end_date' => '9999-12-31'];

        foreach ([[], ['user_id' => $identity['user_id']], ['employee_id' => $identity['employee_id']], array_merge($identity, ['user_id' => '']), array_merge($identity, ['employee_id' => null])] as $index => $missing) {
            try {
                new HrDataTools(null, null, $missing, '/AtieraHotelAndRestaurant');
                $check('missing identity rejected '.($index + 1), false);
            } catch (InvalidArgumentException $error) {
                $check('missing identity rejected '.($index + 1), true);
            }
        }

        $definitions = $tools->definitions();
        // get_module_records needs a dataset; it has its own RBAC checks below.
        $definitions = array_values(array_filter($definitions, static fn ($definition) => $definition['function']['name'] !== HrModuleDataTools::NAME));
        foreach ($definitions as $definition) {
            $name = $definition['function']['name'];
            $properties = (array) $definition['function']['parameters']['properties'];
            $arguments = isset($properties['start_date']) ? $dates : [];
            if ($name === 'get_navigation_link') {
                $arguments = ['page' => 'timesheet'];
            }
            $result = $tools->execute($name, $arguments);
            $check($name.' reads existing schema', ($result['success'] ?? false) === true);
            if (isset($result['records'])) {
                $check($name.' bounds output', count($result['records']) <= 10 && $result['returned'] === count($result['records']));
                $privateFields = ['salary_amount', 'salary_currency', 'phone', 'personal_email', 'dob', 'password', 'password_hash', 'total_amount', 'reason', 'remarks', 'explanation', 'ip_address', 'user_agent', 'email', 'username'];
                $hasPrivateField = false;
                foreach ($result['records'] as $record) {
                    $hasPrivateField = $hasPrivateField || (bool) array_intersect(array_keys($record), $privateFields);
                }
                $check($name.' excludes private fields', ! $hasPrivateField);
            }
        }

        $expectedAll = (int) Db::val('SELECT COUNT(*) FROM employees');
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
            $check('invalid tool input rejected '.($index + 1), $tools->execute($name, $arguments)['success'] === false);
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
                    $check('navigation target exists '.$pageName, $link['success'] && $this->routed(substr($link['url'], strlen('/AtieraHotelAndRestaurant'))));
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

        $departmentNames = array_column(Db::all("SELECT CONCAT(first_name, ' ', last_name) AS employee_name FROM employees WHERE department_id = ?", [$identity['department_id']]), 'employee_name');
        $selfNames = [$tools->execute('get_my_profile', [])['profile']['employee_name']];

        // Role names never grant access: only the roles in the permissions fixture have permissions here.
        foreach (['Admin' => 'all', 'Manager' => 'department', 'Employee' => 'self', 'Finance' => 'self', 'Unknown role' => 'self'] as $role => $expectedScope) {
            $scoped = new HrDataTools(null, null, array_merge($identity, ChatbotFixtures::identity(['role' => $role])), '/AtieraHotelAndRestaurant');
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
                    $check($role.' '.$name.' internal path', $result['success'] && $result['url'] === '/AtieraHotelAndRestaurant/hr3/timesheet/timesheet-report.php');

                    continue;
                }
                $result = $scoped->execute($name, $arguments);
                $scope = $name === 'get_my_profile' ? 'self' : ($name === 'get_holidays' ? 'shared_calendar' : $expectedScope);
                $valid = $result['success'] && $result['scope'] === $scope;
                if ($expectedScope !== 'all' && isset($result['records'])) {
                    foreach ($result['records'] as $record) {
                        if (isset($record['employee_name']) && ! in_array($record['employee_name'], $allowedNames, true)) {
                            $valid = false;
                        }
                    }
                }
                $check($role.' '.$name.' access scope', $valid);
            }
            $top = $scoped->execute('get_login_activity', array_merge($dates, ['mode' => 'top']));
            $topValid = $top['success'] && $top['scope'] === $expectedScope && $top['returned'] <= 10;
            if ($expectedScope !== 'all') {
                foreach ($top['records'] ?? [] as $record) {
                    $topValid = $topValid && in_array($record['employee_name'], $allowedNames, true);
                }
            }
            $check($role.' top login counts stay scoped', $topValid);
            $statistics = $scoped->execute('get_user_statistics', []);
            $check($role.' global account totals permission', array_key_exists('global_account_totals', $statistics) === ($role === 'Admin'));
            if ($expectedScope === 'self') {
                $counts = $statistics['statistics'];
                $check($role.' self account totals bounded', $counts['employee_linked_accounts'] === 1 && $counts['active_linked_accounts'] <= 1 && $counts['verified_linked_accounts'] <= 1 && $counts['discord_connected_employees'] <= 1);
            }
            $expectedCount = $expectedScope === 'all' ? $expectedAll : ($expectedScope === 'department' ? count($departmentNames) : 1);
            $check($role.' exact accessible directory count', $scoped->execute('get_employee_directory', [])['total'] === $expectedCount);
            if ($expectedScope === 'department') {
                $check('manager department list restricted', $scoped->execute('get_departments', [])['total'] === 1);
            }
        }

        $missingDepartment = new HrDataTools(null, null, array_merge($identity, ChatbotFixtures::identity(['role' => 'Manager', 'department_id' => null])), '/AtieraHotelAndRestaurant');
        $result = $missingDepartment->execute('get_employee_directory', []);
        $check('manager missing department defaults to self', $result['success'] && $result['scope'] === 'self' && $result['total'] === 1);
        $employeeTools = new HrDataTools(null, null, array_merge($identity, ChatbotFixtures::identity(['role' => 'Employee'])), '/AtieraHotelAndRestaurant');
        foreach (['Admin', 'Manager', 'Employee', 'Finance', 'Unknown role'] as $quickRole) {
            $live = new HrDataTools(null, null, array_merge($identity, ['role' => $quickRole]), '/AtieraHotelAndRestaurant');
            $scope = $quickRole === 'Admin' ? 'all' : ($quickRole === 'Manager' ? 'department' : 'self');
            $quick = new ChatbotQuickReplies([$live, 'execute'], $live->definitions(), new ChatbotNavigation('/AtieraHotelAndRestaurant'));
            $clock = (new ChatbotClock)->context();
            foreach (['schedule ko ngayon', 'attendance ko ngayon', 'remaining leave ko', 'pending leave ko', 'claims ko', 'timesheet ko'] as $index => $question) {
                $answer = $quick->reply($question, $scope, $clock);
                $check($quickRole.' direct question '.($index + 1).' reads real schema without AI', $answer['provider'] === 'system' && $answer['data_available'] === true && $answer['card']['scope'] === 'Your records');
            }
            if ($scope !== 'self') {
                $question = $scope === 'all' ? 'All attendance today' : 'Department attendance today';
                $answer = $quick->reply($question, $scope, $clock);
                $check($quickRole.' staff attendance card keeps scope', $answer['data_available'] && $answer['card']['scope'] === ($scope === 'all' ? 'All accessible employees' : 'Your department'));
            }
        }
        foreach ($definitions as $definition) {
            $name = $definition['function']['name'];
            $properties = (array) $definition['function']['parameters']['properties'];
            if (isset($properties['employee_name'])) {
                $arguments = isset($properties['start_date']) ? $dates : [];
                $arguments['employee_name'] = '__chatbot_nonexistent_'.bin2hex(random_bytes(8));
                $result = $employeeTools->execute($name, $arguments);
                $empty = isset($result['total']) ? $result['total'] === 0 : array_sum($result['statistics'] ?? []) === 0;
                $check($name.' employee filter cannot widen scope', $result['success'] && $empty);
            }
        }
        // HR1 / HR2 / HR4 / Administrative records: each real role's RBAC permissions decide
        // which datasets exist and which rows come back.
        $roleNames = array_column(Db::all('SELECT name FROM roles ORDER BY name'), 'name');
        $ownName = Db::val("SELECT CONCAT(first_name, ' ', last_name) FROM employees WHERE employee_id = ?", [$identity['employee_id']]);
        $departmentAndOwn = array_unique(array_merge($departmentNames, [$ownName]));
        $moduleFields = ['salary_amount', 'salary_min', 'salary_max', 'monthly_salary', 'basic_pay', 'gross_pay', 'net_pay', 'total_deductions', 'final_pay_amount',
            'final_pay_breakdown', 'amount', 'employee_share', 'employer_share', 'phone', 'email', 'address', 'dob', 'password_hash', 'resume_path', 'cover_letter',
            'answers', 'file_path', 'verification_code', 'issued_data', 'id_type', 'badge_no', 'old_value', 'new_value', 'reason', 'comments', 'notes', 'self_comments',
            'justification', 'review_note', 'location_or_link', 'development_plan', 'body', 'purpose_detail'];
        foreach ($roleNames as $roleName) {
            $permissions = array_column(Db::all('SELECT p.name, rp.scope FROM role_permissions rp JOIN roles r ON r.role_id = rp.role_id JOIN permissions p ON p.permission_id = rp.permission_id WHERE r.name = ?', [$roleName]), 'scope', 'name');
            $rbacIdentity = array_merge($identity, ['role' => $roleName, 'roles' => [$roleName], 'permissions' => $permissions]);
            $rbac = new HrDataTools(null, null, $rbacIdentity, '/AtieraHotelAndRestaurant');
            $module = null;
            foreach ($rbac->definitions() as $definition) {
                if ($definition['function']['name'] === HrModuleDataTools::NAME) {
                    $module = $definition['function'];
                }
            }
            $datasets = $module['parameters']['properties']['dataset']['enum'] ?? [];
            $check($roleName.' module datasets follow permissions', $module !== null && in_array('announcements', $datasets, true));
            foreach ($datasets as $dataset) {
                if ($dataset === 'restaurant_order_status') {
                    // One exact order number, never a list.
                    $check($roleName.' module restaurant_order_status needs an order number', $rbac->execute(HrModuleDataTools::NAME, ['dataset' => $dataset])['success'] === false);

                    continue;
                }
                $result = $rbac->execute(HrModuleDataTools::NAME, ['dataset' => $dataset, 'limit' => 25]);
                $valid = ($result['success'] ?? false) === true && $result['returned'] <= 25 && $result['returned'] === count($result['records']);
                foreach ($result['records'] ?? [] as $record) {
                    if (array_intersect(array_keys($record), $moduleFields)) {
                        $valid = false;
                    }
                    // Own scope may only return my rows; department scope my department's rows.
                    if (isset($record['employee_name']) && $result['scope'] === 'self' && $record['employee_name'] !== $ownName) {
                        $valid = false;
                    }
                    if (isset($record['employee_name']) && $result['scope'] === 'department' && ! in_array($record['employee_name'], $departmentAndOwn, true)) {
                        $valid = false;
                    }
                }
                // FIN payments: payroll, employee claim and final pay vouchers never show the amount or the employee.
                if ($dataset === 'payments') {
                    foreach ($result['records'] ?? [] as $record) {
                        if (in_array($record['payee_type'], ['Payroll', 'Employee claim', 'Final pay'], true) && $record['net_amount'] !== null) {
                            $valid = false;
                        }
                        if (in_array($record['payee_type'], ['Employee claim', 'Final pay'], true) && $record['payee'] !== 'Employee (hidden)') {
                            $valid = false;
                        }
                    }
                }
                $check($roleName.' module '.$dataset.' reads safely within scope', $valid);
                $mine = $rbac->execute(HrModuleDataTools::NAME, ['dataset' => $dataset, 'self_only' => true]);
                $selfValid = ($mine['success'] ?? false) === true;
                foreach ($mine['records'] ?? [] as $record) {
                    if (isset($record['employee_name']) && $record['employee_name'] !== $ownName) {
                        $selfValid = false;
                    }
                }
                $check($roleName.' module '.$dataset.' self_only stays mine', $selfValid);
            }
            if ($roleName === 'Super Admin') {
                $check('Super Admin sees every module dataset', count($datasets) === count((new ReflectionClassConstant(HrModuleDataTools::class, 'DATASETS'))->getValue()));
                $check('Super Admin HR3 scope is all departments', ChatbotAccess::fromIdentity($rbacIdentity)->overall() === 'all');
                $check('Super Admin gets global account totals', array_key_exists('global_account_totals', $rbac->execute('get_user_statistics', [])));
            }
            if ($roleName === 'Employee') {
                $check('Employee cannot read restricted module data', ! array_intersect($datasets, ['applications', 'job_offers', 'payroll_periods', 'legal_matters', 'succession_plans', 'headcount', 'requisitions']));
                $check('Employee module request outside role refused', $rbac->execute(HrModuleDataTools::NAME, ['dataset' => 'payroll_periods'])['success'] === false);
                $check('Employee directory is self only', $rbac->execute('get_employee_directory', [])['total'] === 1);
                foreach (['overtime_requests', 'document_requests', 'benefit_enrollments', 'course_enrollments'] as $dataset) {
                    $result = $rbac->execute(HrModuleDataTools::NAME, ['dataset' => $dataset, 'employee_name' => '__chatbot_nonexistent_'.bin2hex(random_bytes(8))]);
                    $check('Employee module '.$dataset.' name filter cannot widen scope', $result['success'] && $result['total'] === 0);
                }
            }
            if ($roleName === 'Payroll Officer') {
                $check('Payroll Officer attendance is all, schedules own', ChatbotAccess::fromIdentity($rbacIdentity)->scope('attendance.view') === 'all'
                    && ChatbotAccess::fromIdentity($rbacIdentity)->scope('schedule.view') === 'self');
            }
        }
        $check('unknown dataset refused', $tools->execute(HrModuleDataTools::NAME, ['dataset' => 'users'])['success'] === false);
        $check('module dataset argument required to be text', $tools->execute(HrModuleDataTools::NAME, ['dataset' => ['x']])['success'] === false);

        $this->assertSame([], $failures, $checks.' checks');
    }
}
