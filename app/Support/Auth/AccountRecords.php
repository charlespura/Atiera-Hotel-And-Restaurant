<?php

namespace App\Support\Auth;

use App\Support\Db;

/**
 * What the staff account pages read and write: sign-out, password reset and email verification links, the "this
 * wasn't me" alert, and the security page (two-factor, recovery codes, passkeys, sessions, trusted browsers, manager
 * PIN). Every token is stored only as a SHA-256 hash.
 */
final class AccountRecords
{
    public function clearPresence(string $userId): void
    {
        Db::exec('DELETE FROM user_presence WHERE user_id = ?', [$userId]);
    }

    /** Stamps the sign-out time on the user's latest open successful sign-in. */
    public function recordSignOut(string $userId): void
    {
        Db::exec("UPDATE user_logins SET logout_time = NOW() WHERE user_id = ? AND login_status = 'SUCCESS' AND logout_time IS NULL ORDER BY login_time DESC LIMIT 1", [$userId]);
    }

    /** Sets a new password for the account with this email and uses up its reset link. Returns the user id, or null. */
    public function resetPasswordByEmail(string $email, string $passwordHash): ?string
    {
        Db::exec('UPDATE users SET password_hash = ?, verification_token = NULL, verification_expires = NULL WHERE email = ?', [$passwordHash, $email]);
        $userId = Db::val('SELECT user_id FROM users WHERE email = ?', [$email]);

        return $userId === null ? null : (string) $userId;
    }

    public function clearFailedAttempts(string $userId): void
    {
        Db::exec('UPDATE users SET failed_login_attempts = 0 WHERE user_id = ?', [$userId]);
    }

    /** @return array<string, mixed>|null an active account by email */
    public function activeByEmail(string $email): ?array
    {
        return Db::one('SELECT user_id, username FROM users WHERE email = ? AND is_active = 1', [$email]);
    }

    /** Replaces any earlier reset link for this email with a new one that works until $expiresAt. */
    public function startPasswordReset(string $email, string $tokenHash, string $expiresAt): void
    {
        Db::exec('UPDATE users SET verification_token = NULL, verification_expires = NULL WHERE email = ?', [$email]);
        Db::exec('UPDATE users SET verification_token = ?, verification_expires = ? WHERE email = ?', [$tokenHash, $expiresAt, $email]);
    }

    /** @return array<string, mixed>|null the email and expiry a reset link belongs to */
    public function byResetToken(string $tokenHash): ?array
    {
        return Db::one('SELECT email, verification_expires FROM users WHERE verification_token = ?', [$tokenHash]);
    }

    public function clearResetToken(string $tokenHash): void
    {
        Db::exec('UPDATE users SET verification_token = NULL, verification_expires = NULL WHERE verification_token = ?', [$tokenHash]);
    }

    /** @return array<string, mixed>|null a set-password link HR sent, with the account's name and whether it is on */
    public function setPasswordLink(string $tokenHash): ?array
    {
        return Db::one('SELECT r.user_id, r.expires_at, u.username, u.is_active FROM password_resets r JOIN users u ON u.user_id = r.user_id WHERE r.token = ?', [$tokenHash]);
    }

    /**
     * Saves the password from an emailed set-password link. The link proves the address, so the account is verified
     * and a one-time password from HR is replaced too.
     */
    public function setPasswordFromLink(string $userId, string $passwordHash): void
    {
        Db::exec('UPDATE users SET password_hash = ? WHERE user_id = ?', [$passwordHash, $userId]);
        Db::exec('UPDATE users SET is_verified = 1, must_change_password = 0, temp_password_expires = NULL WHERE user_id = ?', [$userId]);
    }

    public function deleteSetPasswordLink(string $tokenHash): void
    {
        Db::exec('DELETE FROM password_resets WHERE token = ?', [$tokenHash]);
    }

    /** Verifies the email of an unverified account with an unexpired link. Returns false when the link is not valid. */
    public function verifyEmail(string $tokenHash): bool
    {
        $user = Db::one('SELECT user_id FROM users WHERE verification_token = ? AND verification_expires > NOW() AND is_verified = 0', [$tokenHash]);
        if (! $user) {
            return false;
        }
        Db::exec('UPDATE users SET is_verified = 1, verification_token = NULL, verification_expires = NULL WHERE user_id = ?', [$user['user_id']]);

        return true;
    }

    /** @return array<string, mixed>|null a new-sign-in alert, with whether its link is still fresh */
    public function loginAlert(string $alertId): ?array
    {
        return Db::one('SELECT a.*, a.expires_at > NOW() AS fresh, DATE_FORMAT(a.created_at, "%b %e, %Y %l:%i %p") AS when_text FROM login_alerts a WHERE a.alert_id = ?', [$alertId]);
    }

    /** Uses up a login alert's link once. */
    public function useLoginAlert(string $alertId): bool
    {
        return Db::exec('UPDATE login_alerts SET used_at = NOW() WHERE alert_id = ? AND used_at IS NULL', [$alertId]) === 1;
    }

    public function revokeAllDevices(string $userId): void
    {
        Db::exec('UPDATE user_devices SET revoked_at = NOW(), remember_hash = NULL, remember_prev_hash = NULL, remember_until = NULL WHERE user_id = ? AND revoked_at IS NULL', [$userId]);
    }

    /** @return array<string, mixed>|null the security page's account row */
    public function securitySettings(string $userId): ?array
    {
        return Db::one('SELECT username, email, two_factor_enabled, two_factor_secret, manager_pin_hash IS NOT NULL AS has_pin FROM users WHERE user_id = ?', [$userId]);
    }

    /** @return array<string, mixed>|null */
    public function twoFactorState(string $userId): ?array
    {
        return Db::one('SELECT username, two_factor_enabled, two_factor_secret FROM users WHERE user_id = ?', [$userId]);
    }

    public function recoveryCodesLeft(string $userId): int
    {
        return (int) Db::val('SELECT COUNT(*) FROM user_recovery_codes WHERE user_id = ? AND used = 0', [$userId]);
    }

    /** @return array<int, array<string, mixed>> the last 10 sign-ins */
    public function recentSignIns(string $userId): array
    {
        return Db::all('SELECT login_time, ip_address, user_agent, login_status FROM user_logins WHERE user_id = ? ORDER BY login_time DESC LIMIT 10', [$userId]);
    }

    /** Stores a new authenticator secret that is not turned on until a code confirms it. */
    public function storePendingSecret(string $userId, string $storedSecret): void
    {
        Db::exec('UPDATE users SET two_factor_secret = ?, two_factor_enabled = 0, two_factor_last_step = NULL WHERE user_id = ?', [$storedSecret, $userId]);
    }

    public function dropPendingSecret(string $userId): void
    {
        Db::exec('UPDATE users SET two_factor_secret = NULL WHERE user_id = ?', [$userId]);
    }

    public function turnOnTwoFactor(string $userId, int $step): void
    {
        Db::exec('UPDATE users SET two_factor_enabled = 1, two_factor_last_step = ? WHERE user_id = ?', [$step, $userId]);
    }

    /** Turns two-factor off and deletes the recovery codes. */
    public function turnOffTwoFactor(string $userId): void
    {
        Db::exec('UPDATE users SET two_factor_enabled = 0, two_factor_secret = NULL, two_factor_last_step = NULL WHERE user_id = ?', [$userId]);
        Db::exec('DELETE FROM user_recovery_codes WHERE user_id = ?', [$userId]);
    }

    public function renamePasskey(string $userId, string $passkeyId, string $name): bool
    {
        return (bool) Db::exec('UPDATE user_passkeys SET name = ? WHERE passkey_id = ? AND user_id = ?', [$name, $passkeyId, $userId]);
    }

    /** @return array<string, mixed>|null */
    public function passkey(string $userId, string $passkeyId): ?array
    {
        return Db::one('SELECT name FROM user_passkeys WHERE passkey_id = ? AND user_id = ?', [$passkeyId, $userId]);
    }

    public function deletePasskey(string $userId, string $passkeyId): bool
    {
        return (bool) Db::exec('DELETE FROM user_passkeys WHERE passkey_id = ? AND user_id = ?', [$passkeyId, $userId]);
    }

    public function endOtherSession(string $userId, string $sessionHash): bool
    {
        return (bool) Db::exec("UPDATE user_sessions SET ended_at = NOW(), end_reason = 'signed_out_remotely' WHERE session_hash = ? AND user_id = ? AND ended_at IS NULL", [$sessionHash, $userId]);
    }

    /** @return array<string, mixed>|null */
    public function device(string $userId, string $deviceId): ?array
    {
        return Db::one('SELECT label FROM user_devices WHERE device_id = ? AND user_id = ?', [$deviceId, $userId]);
    }

    /** Sets a manager override PIN, unlocks it and clears earlier wrong tries. */
    public function setManagerPin(string $userId, string $pinHash): void
    {
        Db::exec('UPDATE users SET manager_pin_hash = ?, manager_pin_locked_until = NULL WHERE user_id = ?', [$pinHash, $userId]);
        Db::exec('DELETE FROM manager_pin_attempts WHERE manager_user_id = ?', [$userId]);
    }

    /** Remembers whether the person keeps the app in full screen. */
    public function setFullscreen(string $userId, bool $on): void
    {
        Db::exec('UPDATE users SET fullscreen_mode = ? WHERE user_id = ?', [$on ? 1 : 0, $userId]);
    }
}
