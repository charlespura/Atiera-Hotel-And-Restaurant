<?php

namespace Tests\Database;

use App\Shared\User\UserAccountService;
use Tests\TestCase;

final class SharedUserAccountsTest extends TestCase
{
    use Hr4Parity;

    public function test_accounts_statuses_and_totals_match_legacy(): void
    {
        $script = <<<'PHP'
            $s = new Atiera\Shared\User\UserAccountService();
            $out['rows'] = [];
            foreach ($s->all() as $row) {
                $roles = array_filter(explode('|', (string) ($row['role_names'] ?? '')));
                sort($roles);
                $out['rows'][$row['user_id']] = [$row['username'], implode(', ', $roles), ua_status($row)];
            }
            ksort($out['rows']);
            $out['totals'] = [
                (int) hr_val('SELECT COUNT(*) FROM employees'),
                (int) hr_val('SELECT COUNT(*) FROM users'),
                (int) hr_val('SELECT COUNT(*) FROM users WHERE is_verified = 1'),
                (int) hr_val('SELECT COUNT(*) FROM users WHERE is_verified = 0 AND verification_token IS NOT NULL AND verification_expires > NOW()'),
                (int) hr_val('SELECT COUNT(*) FROM users WHERE last_login >= DATE_SUB(NOW(), INTERVAL 30 DAY)'),
                (int) hr_val('SELECT COUNT(*) FROM users WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)'),
            ];
            PHP;
        $expected = $this->legacy('demo.admin', $script);

        $service = app(UserAccountService::class);
        $rows = [];
        foreach ($service->all() as $row) {
            $roles = $row['roles'];
            sort($roles);
            $rows[$row['user_id']] = [$row['username'], implode(', ', $roles), UserAccountService::status($row)];
        }
        ksort($rows);
        $this->assertSame($expected['rows'], $rows);
        $t = $service->totals();
        $this->assertSame($expected['totals'], [$t['employees'], $t['users'], $t['verified'], $t['pending_verification'], $t['active'], $t['recent']]);
    }
}
