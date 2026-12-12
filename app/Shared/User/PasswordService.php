<?php

namespace App\Shared\User;

use App\Support\Db;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Changing your own password (legacy app/Shared/User/PasswordService.php): the checks, the new hash, and signing out
 * every other session. Messages, their leading spaces and the order of the checks match the legacy page.
 */
final class PasswordService
{
    /**
     * Changes the password when the fields are filled, match, are long enough and the current one is right.
     * Returns [message, "success" or "error"]. A one-time password from HR ($mustChange) is replaced; every other
     * session ($keepSessionHash stays signed in) is signed out and "Remember me" stops everywhere.
     *
     * @return array{0: string, 1: 'success'|'error'}
     */
    public function change(string $userId, string $currentPassword, string $newPassword, string $confirmPassword, bool $mustChange = false, ?string $keepSessionHash = null): array
    {
        if ($currentPassword === '' || $currentPassword === '0' || $newPassword === '' || $newPassword === '0' || $confirmPassword === '' || $confirmPassword === '0') {
            return [' All fields are required', 'error'];
        }
        if ($newPassword !== $confirmPassword) {
            return [' New password and confirmation do not match', 'error'];
        }
        if (strlen($newPassword) < 8) {
            return [' Password must be at least 8 characters long', 'error'];
        }
        $row = Db::one('SELECT password_hash, email FROM users WHERE user_id = ?', [$userId]);
        if (! $row || ! password_verify($currentPassword, (string) $row['password_hash'])) {
            return [' Current password is incorrect', 'error'];
        }
        if (hash_equals($currentPassword, $newPassword)) {
            return [' Choose a new password that is different from the current one', 'error'];
        }
        $newHash = password_hash($newPassword, PASSWORD_BCRYPT);
        try {
            Db::exec('UPDATE users SET password_hash = ? WHERE user_id = ?', [$newHash, $userId]);
            // A one-time password from HR (UserAccounts::issueOneTimePassword) is now replaced by their own.
            if ($mustChange) {
                Db::exec('UPDATE users SET must_change_password = 0, temp_password_expires = NULL WHERE user_id = ?', [$userId]);
            }
            $this->afterPasswordChange($userId, $keepSessionHash);
        } catch (Throwable) {
            return [' Failed to update password. Please try again.', 'error'];
        }

        return ['Password changed successfully. Your other sessions were signed out. You will be logged out in 5 seconds.', 'success'];
    }

    /** app_auth_after_password_change(): end the other sessions and forget "Remember me" on every device. */
    private function afterPasswordChange(string $userId, ?string $keepSessionHash): void
    {
        if (! Schema::hasTable('user_sessions')) {
            return;
        }
        $sql = "UPDATE user_sessions SET ended_at = NOW(), end_reason = 'password_changed' WHERE user_id = ? AND ended_at IS NULL";
        $params = [$userId];
        if ($keepSessionHash !== null) {
            $sql .= ' AND session_hash <> ?';
            $params[] = $keepSessionHash;
        }
        Db::exec($sql, $params);
        Db::exec('UPDATE user_devices SET remember_hash = NULL, remember_prev_hash = NULL, remember_until = NULL WHERE user_id = ?', [$userId]);
    }
}
