<?php

namespace Tests\Database;

use App\Shared\User\UserLogService;
use App\Support\Db;
use Tests\TestCase;

final class SharedUserLogTest extends TestCase
{
    use Hr4Parity;

    public function test_daily_counts_and_the_newest_sign_ins_match_legacy(): void
    {
        $args = ['agent' => 'parity-'.bin2hex(random_bytes(4))];
        $seed = <<<'SQL'
            INSERT INTO user_logins (user_id, login_time, ip_address, user_agent, login_status)
            SELECT user_id, NOW() - INTERVAL 1 DAY, '10.9.9.9', ?, 'FAILED' FROM users WHERE username = 'demo.admin'
            SQL;
        $script = <<<PHP
            hr_exec("$seed", [\$args['agent']]);
            \$days = 30;
            \$out['success'] = array_fill(0, \$days, 0);
            \$out['failed'] = array_fill(0, \$days, 0);
            foreach (hr_all("SELECT DATE(login_time) AS login_date, SUM(login_status = 'SUCCESS') AS success_count, SUM(login_status = 'FAILED') AS failed_count FROM user_logins WHERE login_time >= CURDATE() - INTERVAL ? DAY GROUP BY login_date", [\$days]) as \$row) {
                \$diff = (int) ((strtotime(date('Y-m-d')) - strtotime(\$row['login_date'])) / 86400);
                if (\$diff < \$days) {
                    \$out['success'][\$diff] = (int) \$row['success_count'];
                    \$out['failed'][\$diff] = (int) \$row['failed_count'];
                }
            }
            \$roles = "(SELECT GROUP_CONCAT(r.name ORDER BY r.name SEPARATOR ', ') FROM user_roles ur JOIN roles r ON r.role_id = ur.role_id WHERE ur.user_id = l.user_id)";
            \$out['rows'] = hr_all("SELECT l.log_id, l.user_id, u.username, \$roles AS roles, l.login_status FROM user_logins l LEFT JOIN users u ON u.user_id = l.user_id ORDER BY l.login_time DESC, l.log_id DESC LIMIT 20");
            PHP;
        $expected = $this->legacy('demo.admin', $script, $args);

        Db::exec($seed, [$args['agent']]);
        $activity = app(UserLogService::class)->activity();
        $days = array_reverse($activity['days']);
        $this->assertSame($expected['success'], array_map('intval', array_column($days, 'success')));
        $this->assertSame($expected['failed'], array_map('intval', array_column($days, 'failed')));
        $rows = app(UserLogService::class)->page('', '', 'login', 'desc', 20, 0)['rows'];
        $this->assertSame(
            array_map(static fn (array $r): array => [$r['user_id'], $r['username'], (string) ($r['roles'] ?? ''), $r['login_status']], $expected['rows']),
            array_map(static fn (array $r): array => [$r['user_id'], $r['username'], $r['roles'], $r['login_status']], $rows),
        );
    }
}
