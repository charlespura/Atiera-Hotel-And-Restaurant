<?php

namespace App\Support;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use Illuminate\Support\Facades\Auth;

/** Manager username + 6-digit PIN verification for cashier/front-desk override actions. */
final class ManagerOverride
{
    public function __construct(private AuditTrail $audit) {}

    /** @return array{user_id: string, username: string} */
    public function require(string $permission, string $username, string $pin): array
    {
        $requesterId = (string) (Auth::id() ?? '');
        $username = trim($username);
        if ($username === '' || ! preg_match('/^\d{6}$/', $pin)) {
            throw new RuleViolation(__('A manager must enter their username and six-digit PIN to approve this action.'));
        }

        $manager = Db::one(
            'SELECT user_id, username, manager_pin_hash, manager_pin_locked_until FROM users WHERE username = ? AND is_active = 1 LIMIT 1',
            [$username],
        );
        if (! $manager || (string) $manager['user_id'] === $requesterId || ! $this->hasManagerPermission((string) $manager['user_id'], $permission)) {
            throw new RuleViolation(__('That account is not a different active manager with permission to approve this action.'));
        }

        $managerId = (string) $manager['user_id'];
        if (! empty($manager['manager_pin_locked_until']) && strtotime((string) $manager['manager_pin_locked_until']) > time()) {
            throw new RuleViolation(__('That manager PIN is temporarily locked for 15 minutes.'));
        }

        if (empty($manager['manager_pin_hash']) || ! password_verify($pin, (string) $manager['manager_pin_hash'])) {
            Db::exec('INSERT INTO manager_pin_attempts (manager_user_id) VALUES (?)', [$managerId]);
            Db::exec('DELETE FROM manager_pin_attempts WHERE manager_user_id = ? AND attempted_at < NOW() - INTERVAL 1 DAY', [$managerId]);
            $failures = (int) Db::val(
                'SELECT COUNT(*) FROM manager_pin_attempts WHERE manager_user_id = ? AND attempted_at > NOW() - INTERVAL 15 MINUTE',
                [$managerId],
            );
            if ($failures >= 5) {
                Db::exec('UPDATE users SET manager_pin_locked_until = NOW() + INTERVAL 15 MINUTE WHERE user_id = ?', [$managerId]);
            }
            $this->audit->log('security.manager_pin.failed', [], [
                'status' => 'failed',
                'description' => 'Failed manager override PIN check',
                'target_user_id' => $managerId,
            ]);
            throw new RuleViolation((empty($manager['manager_pin_hash']) ? __('That manager has not set a PIN yet.') : __('The manager PIN is not correct.')));
        }

        Db::exec('DELETE FROM manager_pin_attempts WHERE manager_user_id = ?', [$managerId]);
        Db::exec('UPDATE users SET manager_pin_locked_until = NULL WHERE user_id = ?', [$managerId]);

        return ['user_id' => $managerId, 'username' => (string) $manager['username']];
    }

    private function hasManagerPermission(string $userId, string $permission): bool
    {
        return (bool) Db::val(
            "SELECT 1 FROM user_roles ur
               JOIN role_permissions rp ON rp.role_id = ur.role_id
               JOIN permissions p ON p.permission_id = rp.permission_id
               JOIN users u ON u.user_id = ur.user_id
              WHERE ur.user_id = ? AND u.is_active = 1 AND p.name = ? AND rp.scope <> 'own' LIMIT 1",
            [$userId, $permission],
        );
    }
}
