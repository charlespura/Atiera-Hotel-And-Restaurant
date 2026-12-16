<?php

namespace App\Support\Auth;

use App\Support\Db;

/**
 * What the sign-in pages read and write in users, user_logins and the two waiting-browser tables
 * (quick_login_codes and qr_login_tokens). $table and $tokenColumn always come from the controller's own KINDS list.
 */
final class SignInRecords
{
    /** @return array<string, mixed>|null whether the account is on and its email verified */
    public function accountState(string $userId): ?array
    {
        return Db::one('SELECT is_active, is_verified FROM users WHERE user_id = ?', [$userId]);
    }

    /** @return array<string, mixed>|null */
    public function passwordOf(string $userId): ?array
    {
        return Db::one('SELECT user_id, username, password_hash FROM users WHERE user_id = ?', [$userId]);
    }

    public function logAttempt(string $userId, string $ip, string $userAgent, string $status): void
    {
        Db::exec('INSERT INTO user_logins (user_id, login_time, ip_address, user_agent, login_status) VALUES (?, NOW(), ?, ?, ?)', [$userId, $ip, $userAgent, $status]);
    }

    public function countFailedPassword(string $userId): void
    {
        Db::exec('UPDATE users SET failed_login_attempts = failed_login_attempts + 1, last_failed_login = NOW() WHERE user_id = ?', [$userId]);
    }

    public function clearFailedPasswords(string $userId): void
    {
        Db::exec('UPDATE users SET failed_login_attempts = 0, last_failed_login = NULL WHERE user_id = ?', [$userId]);
    }

    /** Stores a new email verification link that works for 24 hours. */
    public function startEmailVerification(string $userId, string $tokenHash): void
    {
        Db::exec('UPDATE users SET verification_token = ?, verification_expires = NOW() + INTERVAL 24 HOUR WHERE user_id = ?', [$tokenHash, $userId]);
    }

    /** Seconds left on the emailed sign-in code. */
    public function secondsLeftOnLoginCode(string $userId): int
    {
        return (int) Db::val('SELECT GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), login_verification_expires_at)) AS s FROM users WHERE user_id = ?', [$userId]);
    }

    public function openRequestsFrom(string $table, string $ip): int
    {
        return (int) Db::val("SELECT COUNT(*) AS n FROM $table WHERE requester_ip = ? AND expires_at > NOW() AND consumed_at IS NULL", [$ip]);
    }

    /** Expired requests go; approved ones stay until their browser has used them. */
    public function removeExpired(string $table): void
    {
        Db::exec("DELETE FROM $table WHERE expires_at < NOW() - INTERVAL 10 MINUTE");
    }

    public function createQrRequest(string $id, string $secretHash, string $loginToken, string $ip, string $userAgent): void
    {
        Db::exec('INSERT INTO qr_login_tokens (id, qr_token_hash, login_token, user_id, used, expires_at, created_at, requester_ip, requester_user_agent)
                  VALUES (?, ?, ?, NULL, 0, NOW() + INTERVAL 120 SECOND, NOW(), ?, ?)', [$id, $secretHash, $loginToken, $ip, $userAgent]);
    }

    public function createQuickCode(string $id, string $codeHash, string $loginToken, string $ip, string $userAgent): void
    {
        Db::exec('INSERT INTO quick_login_codes (id, user_id, code_hash, expires_at, created_at, used, quick_login_token, requester_ip, requester_user_agent)
                  VALUES (?, NULL, ?, NOW() + INTERVAL 120 SECOND, NOW(), 0, ?, ?, ?)', [$id, $codeHash, $loginToken, $ip, $userAgent]);
    }

    /** @return array<string, mixed>|null a waiting browser's request, with whether it is still fresh or was just approved */
    public function request(string $table, string $tokenColumn, string $id): ?array
    {
        return Db::one("SELECT user_id, used, denied_at, consumed_at, $tokenColumn AS token, expires_at > NOW() AS fresh,
                               approved_at > NOW() - INTERVAL 60 SECOND AS recently_approved FROM $table WHERE id = ? LIMIT 1", [$id]);
    }

    /** Uses up an approved request once. Returns false when it was not approved, was denied, used or expired. */
    public function consume(string $table, string $tokenColumn, string $token): bool
    {
        return Db::exec("UPDATE $table SET consumed_at = NOW()
              WHERE $tokenColumn = ? AND used = 1 AND user_id IS NOT NULL AND consumed_at IS NULL AND denied_at IS NULL
                AND (expires_at > NOW() OR approved_at > NOW() - INTERVAL 60 SECOND)", [$token]) === 1;
    }

    public function approvedUser(string $table, string $tokenColumn, string $token): string
    {
        return (string) Db::val("SELECT user_id FROM $table WHERE $tokenColumn = ?", [$token]);
    }

    /** @return array<string, mixed>|null an open request waiting for an answer, with its age and seconds left */
    public function pendingRequest(string $table, string $id): ?array
    {
        return Db::one("SELECT requester_ip, requester_user_agent, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age,
                               GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), expires_at)) AS left_seconds
                          FROM $table WHERE id = ? AND used = 0 AND denied_at IS NULL AND expires_at > NOW()", [$id]);
    }

    public function openQuickCodeId(string $codeHash): ?string
    {
        $id = Db::val('SELECT id FROM quick_login_codes WHERE code_hash = ? AND used = 0 AND denied_at IS NULL AND consumed_at IS NULL AND expires_at > NOW() LIMIT 1', [$codeHash]);

        return $id === null ? null : (string) $id;
    }

    public function openQrRequestId(string $secretHash): ?string
    {
        $id = Db::val('SELECT id FROM qr_login_tokens WHERE qr_token_hash = ? AND used = 0 AND denied_at IS NULL AND consumed_at IS NULL AND expires_at > NOW() LIMIT 1', [$secretHash]);

        return $id === null ? null : (string) $id;
    }

    public function approve(string $table, string $id, string $userId): bool
    {
        return (bool) Db::exec("UPDATE $table SET used = 1, user_id = ?, approved_at = NOW() WHERE id = ? AND used = 0 AND denied_at IS NULL AND consumed_at IS NULL AND expires_at > NOW()", [$userId, $id]);
    }

    public function deny(string $table, string $id): bool
    {
        return (bool) Db::exec("UPDATE $table SET denied_at = NOW() WHERE id = ? AND used = 0 AND denied_at IS NULL", [$id]);
    }
}
