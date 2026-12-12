<?php

namespace App\Shared\User;

use App\Support\Audit\AuditTrail;
use App\Support\Db;
use Throwable;

/** Staff account switches (legacy app/Shared/User/user-accounts.php: ua_set_active(), ua_follow_employee_status()). */
final class UserAccounts
{
    public function __construct(private AuditTrail $audit) {}

    /** Turn an account on or off; turning it off also drops reset links, ends its sessions and forgets remembered devices. */
    public function setActive(string $userId, bool $active, string $why = ''): void
    {
        Db::exec('UPDATE users SET is_active = ? WHERE user_id = ?', [$active ? 1 : 0, $userId]);
        if (! $active) {
            foreach ([
                ['DELETE FROM password_resets WHERE user_id = ?', [$userId]],
                // app_auth_after_password_change(): sign out everywhere and forget "remember me".
                ["UPDATE user_sessions SET ended_at = ?, end_reason = 'password_changed' WHERE user_id = ? AND ended_at IS NULL", [now()->format('Y-m-d H:i:s'), $userId]],
                ['UPDATE user_devices SET remember_hash = NULL, remember_prev_hash = NULL, remember_until = NULL WHERE user_id = ?', [$userId]],
            ] as [$sql, $params]) {
                try {
                    Db::exec($sql, $params);
                } catch (Throwable) {
                    // a table of the sign-in security is not installed: nothing to revoke there
                }
            }
        }
        $username = (string) Db::val('SELECT username FROM users WHERE user_id = ?', [$userId]);
        $this->audit->log($active ? 'user.enable' : 'user.disable', [], [
            'description' => ($active ? 'Turned on' : 'Turned off').' the account '.$username.($why !== '' ? ' ('.$why.')' : ''),
            'target_user_id' => $userId,
        ]);
    }

    /** After HR changes an employee's status: Terminated (4) turns their account off. */
    public function followEmployeeStatus(string $employeeId, mixed $status): void
    {
        if ((int) $status !== 4) {
            return;
        }
        $userId = Db::val('SELECT u.user_id FROM employees e JOIN users u ON u.user_id = e.user_id WHERE e.employee_id = ? AND u.is_active = 1', [$employeeId]);
        if ($userId) {
            $this->setActive((string) $userId, false, 'employee marked Terminated');
        }
    }
}
