<?php

namespace Atiera\Shared\User;

use Throwable;

/**
 * User accounts (administrators): the account list, editing an account's profile and clock-in face photo, and
 * deleting an account. Who may act on which account, invites, one-time passwords and turning accounts off:
 * app/Support/shared/user-accounts.php.
 */
final class UserAccountService
{
    public function __construct()
    {
        require_once APP_ROOT . '/app/Support/shared/user-accounts.php';
    }

    public function username(string $userId): string
    {
        return (string) hr_val('SELECT username FROM users WHERE user_id = ?', [$userId]);
    }

    /** Deletes the account: unlinks its employee record, then removes its roles, profile and the user. */
    public function delete(string $userId): void
    {
        hr_exec('UPDATE employees SET user_id = NULL WHERE user_id = ?', [$userId]);
        hr_exec('DELETE FROM user_roles WHERE user_id = ?', [$userId]);
        hr_exec('DELETE FROM user_profiles WHERE user_id = ?', [$userId]);
        hr_exec('DELETE FROM users WHERE user_id = ?', [$userId]);
    }

    /**
     * Saves the profile fields (first_name, last_name, phone, address, timezone, locale) and, when one was
     * uploaded, the clock-in face photo (stored privately; the old one is removed). The linked employee record
     * takes the phone number. Returns the photo's upload problem, or ''.
     */
    public function update(string $userId, array $fields, ?array $photo): string
    {
        $imageUploadError = '';
        if ($photo !== null && $photo['error'] !== UPLOAD_ERR_NO_FILE) {
            require_once APP_ROOT . '/app/Support/hr3/files.php';
            try {
                $referenceImage = hr3_store_face($photo);
                $previous = hr_val('SELECT reference_image FROM users WHERE user_id = ?', [$userId]);
                hr_exec('UPDATE users SET reference_image=? WHERE user_id=?', [$referenceImage, $userId]);
                hr3_delete_stored($previous, 'faces');
            } catch (Throwable $error) {
                $imageUploadError = $error->getMessage();
            }
        }
        hr_exec('
            UPDATE user_profiles
            SET first_name=?, last_name=?, phone=?, address=?, timezone=?, locale=?
            WHERE user_id=?
        ', [$fields['first_name'], $fields['last_name'], $fields['phone'], $fields['address'], $fields['timezone'], $fields['locale'], $userId]);
        // One phone number: the linked employee record follows the account (app/Support/shared/profile.php).
        require_once APP_ROOT . '/app/Support/shared/profile.php';
        profile_sync_phone_from_account($userId, $fields['phone']);

        return $imageUploadError;
    }

    /** Every account with its profile, status and role names. */
    public function all(): array
    {
        return hr_all("
            SELECT u.user_id, u.reference_image, u.username, u.email, u.is_verified, " . ua_status_columns() . ",
                   p.first_name, p.last_name, p.phone, p.address, p.timezone, p.locale,
                   (SELECT GROUP_CONCAT(r.name SEPARATOR '|') FROM user_roles ur JOIN roles r ON r.role_id = ur.role_id WHERE ur.user_id = u.user_id) AS role_names
            FROM users u
            LEFT JOIN user_profiles p ON u.user_id = p.user_id
        ");
    }
}
