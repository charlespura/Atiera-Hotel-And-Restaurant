<?php

namespace App\Shared\User;

use App\Core1\Booking\BookingSite;
use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Me;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Staff accounts (legacy app/Shared/User/user-accounts.php): who may create accounts and give which roles, creating an
 * account with an emailed invite or a one-time password, and turning accounts on or off.
 */
final class UserAccounts
{
    public const INVITE_HOURS = 48;

    public const OTP_HOURS = 72;

    /** Only a Super Admin gives these roles or acts on accounts that hold them. */
    public const SUPER_ONLY_ROLES = ['Super Admin', 'Admin'];

    private const RANK = ['own' => 1, 'department' => 2, 'all' => 3];

    public function __construct(private AuditTrail $audit, private Access $access, private Notifier $notifier) {}

    private function atLeast(User $user, string $permission, string $minimum): bool
    {
        $scope = $this->access->scope($user, $permission);

        return $scope !== null && self::RANK[$scope] >= self::RANK[$minimum];
    }

    /** ua_creator_scope(): 'all', 'department' or null (may not create accounts). */
    public function creatorScope(User $user): ?string
    {
        if ($this->atLeast($user, 'user.invite', 'all') || $this->atLeast($user, 'user.manage', 'all')) {
            return 'all';
        }

        return $this->atLeast($user, 'user.invite', 'department') ? 'department' : null;
    }

    public function isSuperAdmin(User $user): bool
    {
        return in_array('Super Admin', $this->access->for($user)['roles'], true);
    }

    /** @return list<string> roles that control accounts, settings or money */
    public function sensitiveRoleNames(): array
    {
        $names = array_column(Db::all("SELECT DISTINCT r.name FROM roles r JOIN role_permissions rp ON rp.role_id = r.role_id
                                         JOIN permissions p ON p.permission_id = rp.permission_id
                                        WHERE p.name IN ('security.2fa.required', 'user.manage', 'rbac.manage', 'system.settings.manage', 'role.assign')"), 'name');

        return array_values(array_unique(array_merge($names, self::SUPER_ONLY_ROLES, ['General Manager', 'Manager'])));
    }

    /**
     * Why $user may not give this role, or null when they may.
     *
     * @param list<string> $sensitive
     */
    public function roleBlockReason(User $user, string $roleName, ?array $sensitive = null): ?string
    {
        if (in_array($roleName, self::SUPER_ONLY_ROLES, true) && ! $this->isSuperAdmin($user)) {
            return 'Only a Super Admin can give this role.';
        }
        if ($this->creatorScope($user) !== 'all' && in_array($roleName, $sensitive ?? $this->sensitiveRoleNames(), true)) {
            return 'Ask an administrator: this role controls accounts, settings or money.';
        }

        return null;
    }

    /** @return array<string, array<string, mixed>> every role with whether it needs 2FA and why $user may not give it */
    public function roles(User $user): array
    {
        $twoFactor = array_column(Db::all("SELECT DISTINCT r.name FROM roles r JOIN role_permissions rp ON rp.role_id = r.role_id
                                             JOIN permissions p ON p.permission_id = rp.permission_id WHERE p.name = 'security.2fa.required'"), 'name');
        $sensitive = $this->sensitiveRoleNames();
        $roles = [];
        foreach (Db::all('SELECT role_id, name, description FROM roles ORDER BY name') as $role) {
            $role['needs_2fa'] = in_array($role['name'], $twoFactor, true);
            $role['blocked'] = $this->roleBlockReason($user, (string) $role['name'], $sensitive);
            $roles[(string) $role['role_id']] = $role;
        }

        return $roles;
    }

    /** first.last, made unique. */
    public function suggestUsername(string $first, string $last): string
    {
        $base = trim(strtolower((string) preg_replace('/[^a-z0-9.]/i', '', trim($first).'.'.trim($last))), '.') ?: 'employee';
        $username = $base;
        for ($i = 2; Db::val('SELECT 1 FROM users WHERE username = ?', [$username]); $i++) {
            $username = $base.$i;
        }

        return $username;
    }

    /** Easy to read aloud and type, no 0/O or 1/l: Kp7m-Rw3t-9Hza */
    public static function oneTimePassword(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
        $groups = [];
        for ($g = 0; $g < 3; $g++) {
            $part = '';
            for ($i = 0; $i < 4; $i++) {
                $part .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $groups[] = $part;
        }

        return implode('-', $groups);
    }

    /**
     * ua_create_account(): $input employee_id, username, email, role_ids, method ('invite' | 'otp').
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed> user_id, username, name, email, method, roles, invite_url, password, emailed
     */
    public function createAccount(User $creator, array $input): array
    {
        $scope = $this->creatorScope($creator);
        if ($scope === null) {
            throw new RuleViolation(__('You do not have permission to create accounts.'));
        }
        $employee = Db::one('SELECT e.*, d.code AS department_code FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id WHERE e.employee_id = ?',
            [(string) ($input['employee_id'] ?? '')]);
        if (! $employee) {
            throw new RuleViolation(__('Choose an employee from the list.'), field: 'employee_id');
        }
        $name = trim($employee['first_name'].' '.$employee['last_name']);
        if (! empty($employee['user_id'])) {
            throw new RuleViolation(__(':value1 already has an account.', ['value1' => $name]));
        }
        if ((int) ($employee['status'] ?? 1) === 4) {
            throw new RuleViolation(__(':value1 is no longer employed.', ['value1' => $name]));
        }
        if ($scope === 'department' && (string) $employee['department_id'] !== (string) (Me::of($creator)['department_id'] ?? '')) {
            throw new RuleViolation(__('You can only create accounts for your own department.'));
        }
        $username = strtolower(trim((string) ($input['username'] ?? '')));
        if (! preg_match('/^[a-z0-9][a-z0-9._-]{2,31}$/', $username)) {
            throw new RuleViolation(__('Username: 3 to 32 letters, numbers, dots, dashes or underscores.'), field: 'username');
        }
        if (Db::val('SELECT 1 FROM users WHERE username = ?', [$username])) {
            throw new RuleViolation(__('The username :value1 is taken. Try :value2.', ['value1' => $username, 'value2' => $this->suggestUsername($employee['first_name'], $employee['last_name'])]), field: 'username');
        }
        $email = strtolower(trim((string) ($input['email'] ?? '')));
        if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuleViolation(__('Enter a valid email address, or leave it empty to give a one-time password.'));
        }
        if ($email !== '' && Db::val('SELECT 1 FROM users WHERE email = ?', [$email])) {
            throw new RuleViolation(__('Another account already uses :value1.', ['value1' => $email]), field: 'email');
        }
        $method = ($input['method'] ?? 'invite') === 'otp' || $email === '' ? 'otp' : 'invite';
        $roles = $this->roles($creator);
        $roleIds = array_values(array_unique(array_filter(array_map('strval', (array) ($input['role_ids'] ?? [])))));
        if (! $roleIds) {
            throw new RuleViolation(__('Choose at least one role.'), field: 'role_ids');
        }
        foreach ($roleIds as $roleId) {
            if (! isset($roles[$roleId])) {
                throw new RuleViolation(__('One of the roles no longer exists. Reload the page.'), field: 'role_ids');
            }
            if ($roles[$roleId]['blocked']) {
                throw new RuleViolation($roles[$roleId]['name'].': '.$roles[$roleId]['blocked']);
            }
        }
        $userId = (string) Str::uuid();
        $creatorId = (string) $creator->user_id;
        Db::tx(function () use ($userId, $username, $email, $employee, $roleIds, $creatorId): void {
            // The password is unusable until the invite link or the one-time password sets one.
            Db::exec('INSERT INTO users (user_id, username, email, password_hash, is_active, is_verified, created_at, created_by) VALUES (?, ?, ?, ?, 1, 0, ?, ?)',
                [$userId, $username, $email !== '' ? $email : null, password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), now()->format('Y-m-d H:i:s'), $creatorId]);
            Db::exec('INSERT INTO user_profiles (user_id, first_name, last_name, phone) VALUES (?, ?, ?, ?)',
                [$userId, $employee['first_name'], $employee['last_name'], $employee['phone'] ?: null]);
            foreach ($roleIds as $roleId) {
                Db::exec('INSERT INTO user_roles (user_id, role_id, assigned_by) VALUES (?, ?, ?)', [$userId, $roleId, $creatorId]);
            }
            // Two people may create an account for the same employee at once: only one can link it.
            if (Db::exec('UPDATE employees SET user_id = ? WHERE employee_id = ? AND user_id IS NULL', [$userId, $employee['employee_id']]) !== 1) {
                throw new RuleViolation(__(':value1 already has an account.', ['value1' => trim($employee['first_name'].' '.$employee['last_name'])]));
            }
        });
        $roleNames = array_map(static fn (string $id): string => (string) $roles[$id]['name'], $roleIds);
        $this->audit->log('user.create', ['employee_id' => $employee['employee_id'], 'roles' => $roleNames, 'method' => $method], [
            'description' => 'Created account '.$username.' for '.$name.' ('.implode(', ', $roleNames).') with '.($method === 'otp' ? 'a one-time password' : 'an emailed invite'),
            'target_user_id' => $userId,
        ]);
        foreach ($roleNames as $roleName) {
            $this->audit->log('rbac.role.add', ['role' => $roleName, 'username' => $username], ['target_user_id' => $userId]);
        }
        $this->notifier->permission('user.invite', $employee['department_id'], 'users', $userId, 'New account in your department',
            $name.' now has a sign-in account ('.implode(', ', $roleNames).').', ['scope' => 'department']);
        $result = ['user_id' => $userId, 'username' => $username, 'name' => $name, 'email' => $email, 'method' => $method,
            'roles' => $roleNames, 'invite_url' => null, 'password' => null, 'emailed' => false];
        if ($method === 'invite') {
            [$result['invite_url'], $result['emailed']] = $this->sendInvite($userId);
        } else {
            $result['password'] = $this->issueOneTimePassword($userId);
        }

        return $result;
    }

    /** @return array{0: string, 1: bool} a fresh invite link (older ones stop working) and whether it was emailed */
    public function sendInvite(string $userId): array
    {
        $user = Db::one('SELECT u.user_id, u.username, u.email, u.is_active, p.first_name FROM users u LEFT JOIN user_profiles p ON p.user_id = u.user_id WHERE u.user_id = ?', [$userId]);
        if (! $user || ! (int) $user['is_active']) {
            throw new RuleViolation(__('This account is turned off. Turn it on first.'));
        }
        if (empty($user['email'])) {
            throw new RuleViolation(__('This account has no email. Give a one-time password instead.'));
        }
        $token = bin2hex(random_bytes(32));
        Db::tx(function () use ($userId, $token): void {
            Db::exec('DELETE FROM password_resets WHERE user_id = ?', [$userId]);
            Db::exec('INSERT INTO password_resets (user_id, token, expires_at) VALUES (?, ?, ?)', [$userId, hash('sha256', $token), now()->addHours(self::INVITE_HOURS)->format('Y-m-d H:i:s')]);
            Db::exec('UPDATE users SET invited_at = ?, must_change_password = 0, temp_password_expires = NULL WHERE user_id = ?', [now()->format('Y-m-d H:i:s'), $userId]);
        });
        $url = url('/shared/user/reset-password.php?token='.$token.'&invite=1');
        $emailed = ! app()->environment('local') && BookingSite::mail((string) $user['email'], 'Your ATIERA staff account',
            '<p>Hi '.e($user['first_name'] ?: $user['username']).',</p>'
            .'<p>An account was made for you in the ATIERA staff portal. Your username is <strong>'.e($user['username']).'</strong>.</p>'
            .'<p><a href="'.e($url).'" style="display:inline-block;padding:10px 18px;background:#315b99;color:#fff;border-radius:8px;text-decoration:none">Set my password</a></p>'
            .'<p style="color:#68758b;font-size:13px">The link works once and expires in '.self::INVITE_HOURS.' hours. If it expires, ask HR to send a new one.<br>'.e($url).'</p>');
        if (! $emailed) {
            Log::info('Invite email not sent to '.$user['email'].': '.$url);
        }
        $this->audit->log('user.invite.sent', [], ['description' => 'Sent a sign-in invite to '.$user['username'], 'target_user_id' => $userId]);

        return [$url, $emailed];
    }

    /** A new one-time password (shown once). Pending invites stop working and other sessions end. */
    public function issueOneTimePassword(string $userId): string
    {
        $user = Db::one('SELECT user_id, username, is_active FROM users WHERE user_id = ?', [$userId]);
        if (! $user || ! (int) $user['is_active']) {
            throw new RuleViolation(__('This account is turned off. Turn it on first.'));
        }
        $password = self::oneTimePassword();
        Db::tx(function () use ($userId, $password): void {
            Db::exec('DELETE FROM password_resets WHERE user_id = ?', [$userId]);
            // Handed over in person, so the person is known: no email check is needed to sign in.
            Db::exec('UPDATE users SET password_hash = ?, must_change_password = 1, is_verified = 1, invited_at = ?, temp_password_expires = ? WHERE user_id = ?',
                [password_hash($password, PASSWORD_DEFAULT), now()->format('Y-m-d H:i:s'), now()->addHours(self::OTP_HOURS)->format('Y-m-d H:i:s'), $userId]);
        });
        $this->endSessions($userId);
        $this->audit->log('user.password.one_time', [], ['description' => 'Gave '.$user['username'].' a one-time password', 'target_user_id' => $userId]);

        return $password;
    }

    /** app_auth_after_password_change(): sign out everywhere and forget "remember me". */
    private function endSessions(string $userId): void
    {
        foreach ([
            ["UPDATE user_sessions SET ended_at = ?, end_reason = 'password_changed' WHERE user_id = ? AND ended_at IS NULL", [now()->format('Y-m-d H:i:s'), $userId]],
            ['UPDATE user_devices SET remember_hash = NULL, remember_prev_hash = NULL, remember_until = NULL WHERE user_id = ?', [$userId]],
        ] as [$sql, $params]) {
            try {
                Db::exec($sql, $params);
            } catch (Throwable) {
                // the sign-in security tables are not installed: nothing to revoke
            }
        }
    }

    /** Turn an account on or off; turning it off also drops reset links, ends its sessions and forgets remembered devices. */
    public function setActive(string $userId, bool $active, string $why = ''): void
    {
        Db::exec('UPDATE users SET is_active = ? WHERE user_id = ?', [$active ? 1 : 0, $userId]);
        if (! $active) {
            try {
                Db::exec('DELETE FROM password_resets WHERE user_id = ?', [$userId]);
            } catch (Throwable) {
                // no password resets table yet
            }
            $this->endSessions($userId);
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
