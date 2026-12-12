<?php

namespace Tests\Database;

use App\Shared\User\PasswordService;
use App\Support\Db;
use Tests\TestCase;

final class SharedChangePasswordTest extends TestCase
{
    use Hr4Parity;

    public function test_checks_change_and_sign_out_match_legacy(): void
    {
        $args = [
            'hash' => password_hash('One-time-pass1', PASSWORD_BCRYPT),
            'keep' => hash('sha256', ''),
            'other' => hash('sha256', 'parity-other-'.bin2hex(random_bytes(4))),
            'device' => bin2hex(random_bytes(16)),
        ];
        $script = <<<'PHP'
            $id = hr_val("SELECT user_id FROM users WHERE username = 'demo.admin'");
            hr_exec("UPDATE users SET password_hash = ?, must_change_password = 1, temp_password_expires = '2026-12-13 00:00:00' WHERE user_id = ?", [$args['hash'], $id]);
            hr_exec('UPDATE user_sessions SET ended_at = NOW() WHERE user_id = ? AND ended_at IS NULL', [$id]);
            foreach ([$args['keep'], $args['other']] as $h) {
                hr_exec("INSERT INTO user_sessions (session_hash, user_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), ended_at = NULL, end_reason = NULL", [$h, $id]);
            }
            hr_exec("INSERT INTO user_devices (device_id, browser_id, user_id, token_hash, trusted_until, remember_hash, remember_until) VALUES (?, ?, ?, ?, '2027-01-01', 'r', '2027-01-01')", [$args['device'], $args['device'], $id, str_repeat('a', 64)]);
            $_SESSION['must_change_password'] = 1;
            $s = new Atiera\Shared\User\PasswordService();
            $out['steps'] = [
                $s->change($id, '', 'New-password1', 'New-password1'),
                $s->change($id, 'One-time-pass1', 'New-password1', '0'),
                $s->change($id, 'One-time-pass1', 'New-password1', 'New-password2'),
                $s->change($id, 'One-time-pass1', 'short', 'short'),
                $s->change($id, 'Wrong-password1', 'New-password1', 'New-password1'),
                $s->change($id, 'One-time-pass1', 'One-time-pass1', 'One-time-pass1'),
                $s->change($id, 'One-time-pass1', 'New-password1', 'New-password1'),
            ];
            $row = hr_one('SELECT password_hash, must_change_password, temp_password_expires FROM users WHERE user_id = ?', [$id]);
            $out['verifies'] = password_verify('New-password1', $row['password_hash']);
            $out['bcrypt'] = str_starts_with($row['password_hash'], '$2y$');
            $out['must'] = [(int) $row['must_change_password'], $row['temp_password_expires']];
            $out['sessions'] = hr_all('SELECT session_hash = ? AS kept, ended_at IS NULL AS open, end_reason FROM user_sessions WHERE session_hash IN (?, ?) ORDER BY kept', [$args['keep'], $args['keep'], $args['other']]);
            $out['remember'] = hr_one('SELECT remember_hash, remember_prev_hash, remember_until FROM user_devices WHERE device_id = ?', [$args['device']]);
            PHP;
        $expected = $this->legacy('demo.admin', $script, $args);

        $id = (string) Db::val("SELECT user_id FROM users WHERE username = 'demo.admin'");
        Db::exec("UPDATE users SET password_hash = ?, must_change_password = 1, temp_password_expires = '2026-12-13 00:00:00' WHERE user_id = ?", [$args['hash'], $id]);
        Db::exec('UPDATE user_sessions SET ended_at = NOW() WHERE user_id = ? AND ended_at IS NULL', [$id]);
        foreach ([$args['keep'], $args['other']] as $h) {
            Db::exec('INSERT INTO user_sessions (session_hash, user_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), ended_at = NULL, end_reason = NULL', [$h, $id]);
        }
        Db::exec("INSERT INTO user_devices (device_id, browser_id, user_id, token_hash, trusted_until, remember_hash, remember_until) VALUES (?, ?, ?, ?, '2027-01-01', 'r', '2027-01-01')", [$args['device'], $args['device'], $id, str_repeat('a', 64)]);
        $s = app(PasswordService::class);
        $change = fn (string $c, string $n, string $f) => $s->change($id, $c, $n, $f, true, $args['keep']);
        $actual['steps'] = [
            $change('', 'New-password1', 'New-password1'),
            $change('One-time-pass1', 'New-password1', '0'),
            $change('One-time-pass1', 'New-password1', 'New-password2'),
            $change('One-time-pass1', 'short', 'short'),
            $change('Wrong-password1', 'New-password1', 'New-password1'),
            $change('One-time-pass1', 'One-time-pass1', 'One-time-pass1'),
            $change('One-time-pass1', 'New-password1', 'New-password1'),
        ];
        $row = Db::one('SELECT password_hash, must_change_password, temp_password_expires FROM users WHERE user_id = ?', [$id]);
        $actual['verifies'] = password_verify('New-password1', (string) $row['password_hash']);
        $actual['bcrypt'] = str_starts_with((string) $row['password_hash'], '$2y$');
        $actual['must'] = [(int) $row['must_change_password'], $row['temp_password_expires']];
        $actual['sessions'] = Db::all('SELECT session_hash = ? AS kept, ended_at IS NULL AS open, end_reason FROM user_sessions WHERE session_hash IN (?, ?) ORDER BY kept', [$args['keep'], $args['keep'], $args['other']]);
        $actual['remember'] = Db::one('SELECT remember_hash, remember_prev_hash, remember_until FROM user_devices WHERE device_id = ?', [$args['device']]);

        $this->assertSame('success', $expected['steps'][6][1]);
        $this->assertEquals($expected, json_decode(json_encode($actual), true));
    }
}
