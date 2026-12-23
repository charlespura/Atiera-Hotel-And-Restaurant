<?php

namespace Tests\Database;

use App\Models\User;
use App\Shared\Chatbot\ChatbotAccess;
use App\Shared\Chatbot\ChatbotIdentity;
use App\Shared\Chatbot\ChatbotIntents;
use App\Shared\Chatbot\ChatbotNavigation;
use App\Shared\Chatbot\DbHrActionStore;
use App\Shared\Chatbot\HrActionTools;
use App\Shared\Chatbot\HrDataTools;
use App\Support\Db;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/** ATIERAbot's tools, page links and shortcuts give the same results as the legacy chatbot for each kind of account. */
final class ChatbotParityTest extends TestCase
{
    use Hr4Parity;

    private const CALLS = [
        ['get_leave_balances', ['self_only' => true]],
        ['get_leave_requests', ['limit' => 5]],
        ['get_employee_directory', ['limit' => 5]],
        ['get_departments', []],
        ['get_attendance', ['start_date' => '2026-11-01', 'end_date' => '2026-11-30', 'limit' => 5]],
        ['get_schedules', ['start_date' => '2026-11-01', 'end_date' => '2026-12-31', 'limit' => 5]],
        ['get_claims', ['limit' => 5]],
        ['get_timesheets', ['limit' => 5]],
        ['get_user_statistics', []],
        ['get_module_records', ['dataset' => 'job_postings']],
        ['get_module_records', ['dataset' => 'rooms']],
        ['get_hr_workflow_options', []],
        ['list_hr_workflows', ['kind' => 'leave', 'scope' => 'self']],
    ];

    public function test_tools_links_and_shortcuts_match_legacy(): void
    {
        $script = '$calls = '.var_export(self::CALLS, true).";\n".<<<'PHP'
            foreach (['Services/Chatbot/HrDataTools.php', 'Services/Chatbot/HrActionTools.php', 'Services/Chatbot/ChatbotIntents.php'] as $f) { require_once APP_ROOT . '/app/' . $f; }
            $e = hr_one('SELECT e.employee_id, e.user_id, e.first_name, e.last_name, e.department_id, d.name AS department_name, p.title AS position_title FROM employees e LEFT JOIN departments d ON e.department_id = d.department_id LEFT JOIN positions p ON e.position_id = p.position_id WHERE e.user_id = ? AND e.employee_id = ?', [$_SESSION['user_id'], $_SESSION['employee_id']]);
            $roles = $_SESSION['role_list'] ?: ['Employee'];
            $identity = ['user_id' => $_SESSION['user_id'], 'employee_id' => $_SESSION['employee_id'], 'role' => hr_display_role($roles), 'roles' => $roles,
                'permissions' => $_SESSION['permissions'], 'department_id' => $e['department_id'], 'employee' => $e];
            $tools = new HrDataTools(hr_db(), hr_db(), $identity, '');
            $actions = new HrActionTools(new MysqlHrActionStore(hr_db(), hr_db()), $identity);
            $access = ChatbotAccess::fromIdentity($identity);
            $out = ['role' => $identity['role'], 'tools' => array_column(array_column($tools->definitions(), 'function'), 'name'),
                'actions' => array_column(array_column($actions->definitions(), 'function'), 'name'),
                'links' => (new ChatbotNavigation(''))->links($access->overall()),
                'shortcuts' => array_merge(ChatbotIntents::shortcuts($access->overall()), ChatbotIntents::workflowShortcuts($access->overall(), $access))];
            foreach ($calls as $i => [$name, $arguments]) {
                try {
                    $out['calls'][$i] = in_array($name, $out['actions'], true) ? $actions->execute($name, $arguments) : $tools->execute($name, $arguments);
                } catch (Throwable $error) {
                    $out['calls'][$i] = ['error' => get_class($error) . ': ' . $error->getMessage()];
                }
            }
            PHP;

        foreach (['demo.admin', 'demo.employee', 'demo.manager'] as $username) {
            $user = User::query()->where('username', $username)->first();
            if (! $user) {
                continue;
            }
            $expected = $this->legacy($username, $script);
            Auth::login($user);
            $identity = ChatbotIdentity::for($user);
            $tools = new HrDataTools(null, null, $identity, '');
            $actions = new HrActionTools(new DbHrActionStore, $identity);
            $access = ChatbotAccess::fromIdentity($identity);
            $this->assertSame($expected['role'], $identity['role'], $username);
            $this->assertSame($expected['tools'], array_column(array_column($tools->definitions(), 'function'), 'name'), $username);
            $this->assertSame($expected['actions'], array_column(array_column($actions->definitions(), 'function'), 'name'), $username);
            // Same pages; a page whose old .php address Laravel does not answer yet is linked at its Laravel address.
            $plain = static fn (array $links): array => array_map(static fn ($link) => ['title' => $link['title'], 'url' => preg_replace('/\.php$/', '', $link['url'])], $links);
            // Laravel fixes the old "My Profile" link (it pointed at the user-accounts page) and adds the signed-in
            // password and security pages, so a signed-in person is not sent to "Forgot password?". The home
            // dashboard moved from /hr3/timesheet/dashboard to /shared/dashboard (the old address redirects there).
            $old = $plain($expected['links']);
            $old['dashboard'] = ['title' => 'Dashboard', 'url' => '/shared/dashboard'];
            $old['profile'] = ['title' => 'My Profile', 'url' => '/shared/user/profile'];
            $old = array_slice($old, 0, array_search('profile', array_keys($old), true) + 1, true)
                + ['change_password' => ['title' => 'Change Password', 'url' => '/shared/user/change-password'],
                    'security' => ['title' => 'Sign-in & security', 'url' => '/shared/user/security']]
                + $old;
            // Loyalty is newer than the old code: it follows the guests page, for people who may open it.
            if ($access->has('loyalty.enroll')) {
                $old = array_slice($old, 0, array_search('guests', array_keys($old), true) + 1, true)
                    + ['loyalty' => ['title' => 'Loyalty points and members', 'url' => '/core1/hotel/loyalty']]
                    + $old;
            }
            // So is month closing, right after the ledger.
            if ($access->has('ledger.view')) {
                $old = array_slice($old, 0, array_search('ledger', array_keys($old), true) + 1, true)
                    + ['month_closing' => ['title' => 'Month closing and bank matching', 'url' => '/fin/financials/closing']]
                    + $old;
            }
            $this->assertSame($old, $plain((new ChatbotNavigation(''))->links($access->overall())), $username);
            $this->assertSame($expected['shortcuts'], array_merge(ChatbotIntents::shortcuts($access->overall()), ChatbotIntents::workflowShortcuts($access->overall(), $access)), $username);
            foreach (self::CALLS as $i => [$name, $arguments]) {
                try {
                    $actual = in_array($name, $expected['actions'], true) ? $actions->execute($name, $arguments) : $tools->execute($name, $arguments);
                } catch (\Throwable $error) {
                    $actual = ['error' => get_class($error).': '.$error->getMessage()];
                }
                $this->assertEquals(json_decode(json_encode($expected['calls'][$i]), true), json_decode(json_encode($actual), true), "$username $name");
            }
        }
    }

    /** Preview then confirm: the same reply and the same rows as the legacy chatbot (both rolled back). */
    public function test_confirmed_changes_match_legacy(): void
    {
        $shift = (string) Db::val('SELECT shift_code FROM shifts ORDER BY shift_code LIMIT 1');
        $event = (string) Db::val('SELECT event_name FROM claim_event_types WHERE is_active = 1 ORDER BY event_name LIMIT 1');
        $currency = (string) Db::val('SELECT currency_code FROM currencies WHERE is_active = 1 ORDER BY currency_code LIMIT 1');
        $cases = [
            ['demo.employee', 'prepare_leave_request', ['leave_type' => 'Vacation Leave', 'start_date' => '2026-12-28', 'end_date' => '2026-12-29', 'reason' => 'Family trip'],
                "SELECT employee_id, leave_type_id, start_date, end_date, total_days, status, reason FROM leave_requests WHERE reason = 'Family trip'"],
            ['demo.employee', 'prepare_claim_draft', ['event_type' => $event, 'currency_code' => $currency, 'purpose' => 'Taxi to supplier'],
                "SELECT employee_id, reference_id, status, currency_code, remarks FROM claims WHERE remarks = 'Taxi to supplier'"],
            ['demo.admin', 'prepare_shift_assignment', ['employee_name' => 'Ella Employee', 'shift_code' => $shift, 'start_date' => '2027-02-01', 'end_date' => '2027-02-07', 'weekdays' => [1, 2, 3]],
                "SELECT es.work_date, es.status FROM employee_schedules es JOIN employees e ON e.employee_id = es.employee_id WHERE e.first_name = 'Ella' AND e.last_name = 'Employee' AND es.work_date BETWEEN '2027-02-01' AND '2027-02-07' ORDER BY es.work_date"],
        ];
        $script = <<<'PHP'
            foreach (['Services/Chatbot/HrActionTools.php'] as $f) { require_once APP_ROOT . '/app/' . $f; }
            $e = hr_one('SELECT employee_id, user_id, first_name, last_name, department_id FROM employees WHERE employee_id = ?', [$_SESSION['employee_id']]);
            $roles = $_SESSION['role_list'] ?: ['Employee'];
            $identity = ['user_id' => $_SESSION['user_id'], 'employee_id' => $_SESSION['employee_id'], 'role' => hr_display_role($roles), 'roles' => $roles,
                'permissions' => $_SESSION['permissions'], 'department_id' => $e['department_id'], 'employee' => $e];
            // The test's own transaction stays open: a store whose transaction is the surrounding one.
            $store = new class implements HrActionStore {
                public function read(string $sql, array $parameters = [], bool $employees = false): array { return hr_all($sql, $parameters); }
                public function write(string $sql, array $parameters = []): int { return hr_exec($sql, $parameters); }
                public function insertId(): int { return (int) hr_db()->insert_id; }
                public function transaction(callable $operation) { return $operation(); }
            };
            $actions = new HrActionTools($store, $identity);
            try {
                $preview = $actions->execute($args['action'], $args['arguments']);
                $out = ['preview' => $preview, 'confirm' => $actions->confirm($actions->pending(), str_repeat('ab', 16)), 'rows' => hr_all($args['check'])];
            } catch (Throwable $error) {
                $out = ['error' => $error->getMessage()];
            }
            PHP;
        // All legacy runs first: the Laravel side's open test transaction holds the rows it locks.
        $legacy = array_map(fn ($case) => $this->legacy($case[0], $script, ['action' => $case[1], 'arguments' => $case[2], 'check' => $case[3]]), $cases);
        foreach ($cases as $i => [$username, $action, $arguments, $check]) {
            $expected = $legacy[$i];
            $user = User::query()->where('username', $username)->firstOrFail();
            Auth::login($user);
            $actions = new HrActionTools(new DbHrActionStore, ChatbotIdentity::for($user));
            try {
                $actual = ['preview' => $actions->execute($action, $arguments), 'confirm' => $actions->confirm($actions->pending(), str_repeat('ab', 16)),
                    'rows' => Db::all($check)];
            } catch (\Throwable $error) {
                $actual = ['error' => $error->getMessage()];
            }
            $this->assertArrayNotHasKey('error', $expected, "$action: ".json_encode($expected));
            $this->assertEquals(json_decode(json_encode($expected), true), json_decode(json_encode($actual), true), $action);
            $this->assertNotEmpty($actual['rows'], $action);
            $this->assertDatabaseHas('user_audit_logs', ['audit_id' => str_repeat('ab', 16), 'action' => 'chatbot.'.$action]);
            Db::exec('DELETE FROM user_audit_logs WHERE audit_id = ?', [str_repeat('ab', 16)]);
        }
    }
}
