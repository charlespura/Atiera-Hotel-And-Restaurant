<?php

namespace Tests\Database;

use App\Models\User;
use App\Shared\User\AccountCreationService;
use App\Shared\User\UserAccounts;
use App\Support\Db;
use Tests\TestCase;

final class SharedCreateUserTest extends TestCase
{
    use Hr4Parity;

    public function test_employee_choices_and_suggestions_match_legacy(): void
    {
        $seed = <<<'SQL'
            INSERT INTO employees (employee_id, employee_code, first_name, last_name, department_id, position_id, status, personal_email)
            SELECT 'parity-e1', 'PAR-1', 'Paz', 'Rivera', department_id, 'pos-cook', 1, 'paz@example.test' FROM positions WHERE position_id = 'pos-cook'
            UNION ALL SELECT 'parity-e2', 'PAR-2', 'Rey', 'Santos', department_id, 'pos-fnb-supervisor', 1, NULL FROM positions WHERE position_id = 'pos-fnb-supervisor'
            SQL;
        $script = <<<PHP
            hr_exec("$seed");
            PHP.<<<'PHP'
            $s = new Atiera\Shared\User\AccountCreationService();
            $roles = $s->roles();
            [, $data, $departments] = $s->employeeChoices($roles);
            $out['people'] = array_values(array_map(static fn (array $p): array => [$p['id'], $p['name'], $p['dept'], $p['username'], $p['suggested']], $data));
            $out['departments'] = $departments;
            PHP;
        $expected = $this->legacy('demo.admin', $script);
        $this->assertGreaterThanOrEqual(2, count($expected['people']));
        Db::exec($seed);

        $admin = User::query()->findOrFail((string) Db::val("SELECT user_id FROM users WHERE username = 'demo.admin'"));
        $roles = app(UserAccounts::class)->roles($admin);
        [$people, $departments] = app(AccountCreationService::class)->employeeChoices($admin, $roles);
        $this->assertSame($expected['people'], array_map(static fn (array $p): array => [$p['id'], $p['name'], $p['dept'], $p['username'], $p['suggested']], $people));
        $this->assertSame($expected['departments'], $departments);
    }
}
