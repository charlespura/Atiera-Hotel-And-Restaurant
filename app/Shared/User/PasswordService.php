<?php

namespace Atiera\Shared\User;

use mysqli_sql_exception;

/** Changing your own password: checks, the new hash, and signing out every other session. */
final class PasswordService
{
    /**
     * Changes the password when the fields are filled, match, are long enough and the current one is right.
     * Returns [message, "success" or "error"]. A one-time password from HR is replaced (and the session forgets
     * it had to change); every other browser is signed out and "Remember me" stops everywhere.
     */
    public function change(string $userId, string $currentPassword, string $newPassword, string $confirmPassword): array
    {
        if (!$currentPassword || !$newPassword || !$confirmPassword) {
            return [' All fields are required', 'error'];
        }
        if ($newPassword !== $confirmPassword) {
            return [' New password and confirmation do not match', 'error'];
        }
        if (strlen($newPassword) < 8) {
            return [' Password must be at least 8 characters long', 'error'];
        }
        $row = hr_one('SELECT password_hash, email FROM users WHERE user_id = ?', [$userId]);
        if (!$row || !password_verify($currentPassword, $row['password_hash'])) {
            return [' Current password is incorrect', 'error'];
        }
        if (hash_equals($currentPassword, $newPassword)) {
            return [' Choose a new password that is different from the current one', 'error'];
        }
        $newHash = password_hash($newPassword, PASSWORD_BCRYPT);
        try {
            hr_exec('UPDATE users SET password_hash = ? WHERE user_id = ?', [$newHash, $userId]);
            // A one-time password from HR (app/Support/shared/user-accounts.php) is now replaced by their own.
            if (!empty($_SESSION['must_change_password'])) {
                hr_exec('UPDATE users SET must_change_password = 0, temp_password_expires = NULL WHERE user_id = ?', [$userId]);
                unset($_SESSION['must_change_password']);
            }
            // Every other browser is signed out and "Remember me" stops everywhere (app/Support/system/login-security.php).
            require_once APP_ROOT . '/app/Support/system/login-security.php';
            app_auth_after_password_change(hr_db(), $userId, true);
        } catch (mysqli_sql_exception $e) {
            return [' Failed to update password. Please try again.', 'error'];
        }

        return ['Password changed successfully. Your other sessions were signed out. You will be logged out in 5 seconds.', 'success'];
    }
}
