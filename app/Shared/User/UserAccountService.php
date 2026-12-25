<?php

namespace App\Shared\User;

use App\Hr3\TimeCheck\Hr3Files;
use App\Models\User;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Files\UploadStore;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;

/**
 * User accounts (legacy app/Shared/User/UserAccountService.php, the ua_* list helpers of user-accounts.php and the
 * totals of resources/views/shared/user/user-profile.php): every account with its status, who may act on which account,
 * editing an account's profile and clock-in face photo, and deleting an account. Invites, one-time passwords and
 * turning accounts on or off are in UserAccounts.
 */
final class UserAccountService
{
    public function __construct(private UserAccounts $accounts, private AuditTrail $audit, private UploadStore $uploads, private PrivacyConsents $consents) {}

    public function username(string $userId): string
    {
        return (string) Db::val('SELECT username FROM users WHERE user_id = ?', [$userId]);
    }

    /** @return list<string> ua_user_role_names() */
    public function roleNames(string $userId): array
    {
        return array_column(Db::all('SELECT r.name FROM user_roles ur JOIN roles r ON r.role_id = ur.role_id WHERE ur.user_id = ?', [$userId]), 'name');
    }

    /**
     * ua_account_block_reason(): why $me may not do $action ('edit', 'invite', 'otp', 'disable', 'enable', 'delete') to
     * the account $targetId, or null. Nobody deletes, resets or turns off their own account here; only a Super Admin acts
     * on an account that holds Admin or Super Admin.
     *
     * @param array<mixed> $targetRoles
     */
    public static function blockReason(string $action, string $targetId, array $targetRoles, string $myId, bool $iAmSuperAdmin): ?string
    {
        if ($targetId !== '' && $targetId === $myId) {
            if ($action === 'delete') {
                return 'You cannot delete your own account.';
            }

            return $action === 'edit' ? null : 'Use Change password or Sign-in & security for your own account.';
        }
        if (! $iAmSuperAdmin && array_intersect($targetRoles, UserAccounts::SUPER_ONLY_ROLES)) {
            return 'Only a Super Admin can change an Admin or Super Admin account.';
        }

        return null;
    }

    /** ua_manage_block_reason() for $me. */
    public function manageBlockReason(User $me, string $action, string $targetId): ?string
    {
        return self::blockReason($action, $targetId, $this->roleNames($targetId), (string) $me->user_id, $this->accounts->isSuperAdmin($me));
    }

    /**
     * ua_status(): [label, tone, detail] from is_active, last_login, must_change_password, temp_password_expires,
     * invite_expires and locked_until.
     *
     * @param array<string, mixed> $row
     * @return array{0: string, 1: string, 2: string}
     */
    public static function status(array $row, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $at = static fn (?string $value): ?CarbonImmutable => $value ? CarbonImmutable::parse($value) : null;
        if (! (int) ($row['is_active'] ?? 1)) {
            return ['Disabled', 'neutral', 'Cannot sign in'];
        }
        if (($locked = $at($row['locked_until'] ?? null)) && $locked > $now) {
            return ['Locked', 'danger', 'Too many wrong passwords until '.$locked->format('g:i A')];
        }
        if ((int) ($row['must_change_password'] ?? 0)) {
            $expires = $at($row['temp_password_expires'] ?? null);

            return $expires && $expires < $now ? ['Password expired', 'warning', 'The one-time password expired. Give a new one.']
                : ['One-time password', 'info', 'Must set their own password at first sign-in'];
        }
        if (empty($row['last_login'])) {
            if (($invite = $at($row['invite_expires'] ?? null)) && $invite >= $now) {
                return ['Invited', 'info', 'Invite link valid until '.$invite->format('M j, g:i A')];
            }

            return ['Invite expired', 'warning', 'Has never signed in. Resend the invite.'];
        }

        return ['Active', 'success', 'Last sign-in '.CarbonImmutable::parse((string) $row['last_login'])->format('M j, Y')];
    }

    /**
     * Every account with its profile, status columns and role names (a second query instead of GROUP_CONCAT).
     *
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        $rows = Db::all(
            "SELECT u.user_id, u.reference_image, u.username, u.email, u.is_verified, u.is_active, u.last_login, u.must_change_password, u.temp_password_expires,
                    (SELECT MAX(pr.expires_at) FROM password_resets pr WHERE pr.user_id = u.user_id) AS invite_expires,
                    (SELECT MAX(la.lock_expires_at) FROM login_attempts la WHERE la.user_id = u.user_id AND la.lock_scope = 'account') AS locked_until,
                    p.first_name, p.last_name, p.phone, p.address, p.timezone, p.locale
               FROM users u LEFT JOIN user_profiles p ON u.user_id = p.user_id
              ORDER BY u.username"
        );
        $roles = [];
        foreach (Db::all('SELECT ur.user_id, r.name FROM user_roles ur JOIN roles r ON r.role_id = ur.role_id ORDER BY r.name') as $r) {
            $roles[$r['user_id']][] = $r['name'];
        }
        foreach ($rows as &$row) {
            $row['roles'] = $roles[$row['user_id']] ?? [];
        }

        return $rows;
    }

    /**
     * The totals at the top of the page (legacy used DATE_SUB(NOW(), INTERVAL 30 DAY)).
     *
     * @return array<string, int>
     */
    public function totals(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $since = $now->subDays(30)->format('Y-m-d H:i:s');
        $users = (int) Db::val('SELECT COUNT(*) FROM users');
        $active = (int) Db::val('SELECT COUNT(*) FROM users WHERE last_login >= ?', [$since]);
        $verified = (int) Db::val('SELECT COUNT(*) FROM users WHERE is_verified = 1');

        return [
            'employees' => (int) Db::val('SELECT COUNT(*) FROM employees'),
            'users' => $users,
            'verified' => $verified,
            'pending_verification' => (int) Db::val('SELECT COUNT(*) FROM users WHERE is_verified = 0 AND verification_token IS NOT NULL AND verification_expires > ?', [$now->format('Y-m-d H:i:s')]),
            'active' => $active,
            'inactive' => $users - $active,
            'recent' => (int) Db::val('SELECT COUNT(*) FROM users WHERE created_at >= ?', [$since]),
        ];
    }

    /**
     * Saves the profile fields (first_name, last_name, phone, address, timezone, locale, already checked) and, when
     * one was uploaded, the clock-in face photo (the old private one is removed). The linked employee record takes the
     * phone number. Audited user.profile.update. Throws RuleViolation for a bad photo, or a photo of someone who has not
     * agreed to face recognition, before anything is saved.
     *
     * @param array<mixed> $fields
     */
    public function update(string $userId, array $fields, ?UploadedFile $photo): void
    {
        if ($photo) {
            $this->consents->requireFace($userId);
        }
        $stored = $photo ? $this->uploads->storeFace($photo) : null;
        $before = Db::one('SELECT u.reference_image, p.user_id AS profile_user_id, p.first_name, p.last_name, p.phone, p.address, p.timezone, p.locale
                             FROM users u LEFT JOIN user_profiles p ON p.user_id = u.user_id WHERE u.user_id = ?', [$userId]) ?? [];
        Db::tx(function () use ($userId, $fields, $stored, $before): void {
            if ($stored !== null) {
                Db::exec('UPDATE users SET reference_image = ? WHERE user_id = ?', [$stored, $userId]);
            }
            if (! empty($before['profile_user_id'])) {
                Db::exec('UPDATE user_profiles SET first_name = ?, last_name = ?, phone = ?, address = ?, timezone = ?, locale = ? WHERE user_id = ?',
                    [$fields['first_name'], $fields['last_name'], $fields['phone'], $fields['address'], $fields['timezone'], $fields['locale'], $userId]);
            } else {
                Db::exec('INSERT INTO user_profiles (user_id, first_name, last_name, phone, address, timezone, locale) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$userId, $fields['first_name'], $fields['last_name'], $fields['phone'], $fields['address'], $fields['timezone'], $fields['locale']]);
            }
            // One phone number: the linked employee record follows the account (profile_sync_phone_from_account()).
            if ($fields['phone'] !== null && trim((string) $fields['phone']) !== '') {
                Db::exec('UPDATE employees SET phone = ? WHERE user_id = ?', [trim((string) $fields['phone']), $userId]);
            }
        });
        if ($stored !== null && str_starts_with((string) ($before['reference_image'] ?? ''), 'private:') && ($old = Hr3Files::abs((string) $before['reference_image'], 'faces'))) {
            @unlink($old);
        }
        $keys = ['first_name', 'last_name', 'phone', 'address', 'timezone', 'locale'];
        $this->audit->log('user.profile.update', $stored !== null ? ['face_photo' => 'replaced'] : [], [
            'description' => 'Updated the account details of '.$this->username($userId),
            'target_user_id' => $userId,
            'before' => array_intersect_key($before, array_flip($keys)),
            'after' => array_intersect_key($fields, array_flip($keys)),
        ]);
    }

    /** Deletes the account: unlinks its employee record, then removes its roles, profile and the user. Audited user.delete. */
    public function delete(string $userId): void
    {
        $username = $this->username($userId);
        Db::tx(function () use ($userId): void {
            Db::exec('UPDATE employees SET user_id = NULL WHERE user_id = ?', [$userId]);
            Db::exec('DELETE FROM user_roles WHERE user_id = ?', [$userId]);
            Db::exec('DELETE FROM user_profiles WHERE user_id = ?', [$userId]);
            Db::exec('DELETE FROM users WHERE user_id = ?', [$userId]);
        });
        $this->audit->log('user.delete', [], ['description' => 'Deleted the account '.$username, 'target_user_id' => $userId]);
    }
}
