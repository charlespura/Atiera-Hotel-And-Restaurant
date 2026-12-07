<?php

namespace Atiera\Shared\User;

/**
 * My profile: the signed-in person's own account and the details they may edit themselves (address, timezone,
 * language, and phone when no employee record holds it). Which detail is whose: app/Support/shared/profile.php.
 */
final class ProfileService
{
    public function __construct(private string $userId)
    {
        require_once APP_ROOT . '/app/Support/shared/profile.php';
    }

    /** The account with its profile and role names, or null. */
    public function account(): ?array
    {
        return $this->userId === '' ? null : hr_one(
            "SELECT u.username, u.email, u.reference_image, u.is_verified, u.created_at,
                    p.user_id AS profile_user_id, p.first_name, p.last_name, p.phone, p.address, p.timezone, p.locale,
                    (SELECT GROUP_CONCAT(r.name ORDER BY r.name SEPARATOR ', ')
                       FROM user_roles ur JOIN roles r ON r.role_id = ur.role_id WHERE ur.user_id = u.user_id) AS role_names
               FROM users u
               LEFT JOIN user_profiles p ON p.user_id = u.user_id
              WHERE u.user_id = ?",
            [$this->userId]
        );
    }

    /**
     * Checks and saves the person's own details ($form: address, timezone, locale, phone, already trimmed).
     * Returns the problem to show, or '' once saved (with the change in the audit trail).
     */
    public function saveOwnDetails(array $account, bool $hasEmployee, array $form, array $timezones, array $locales): string
    {
        if (mb_strlen($form['address']) > 500) {
            return 'Keep the address under 500 characters.';
        }
        if (!in_array($form['timezone'], $timezones, true)) {
            return 'Choose a timezone from the list.';
        }
        if (!isset($locales[$form['locale']]) && $form['locale'] !== (string) $account['locale']) {
            return 'Choose a language from the list.';
        }
        if (!$hasEmployee && $form['phone'] !== '' && !preg_match('/^\d{11}$/', $form['phone'])) {
            return 'Enter an 11-digit phone number, such as 09171234567.';
        }
        $before = array_intersect_key($account, array_flip(['address', 'timezone', 'locale', 'phone']));
        $after = ['address' => $form['address'] !== '' ? $form['address'] : null, 'timezone' => $form['timezone'], 'locale' => $form['locale']];
        if (!$hasEmployee) {
            $after['phone'] = $form['phone'] !== '' ? $form['phone'] : null;
        }
        if ($account['profile_user_id']) {
            $sets = implode(', ', array_map(static fn (string $column): string => "`$column` = ?", array_keys($after)));
            hr_exec("UPDATE user_profiles SET $sets WHERE user_id = ?", [...array_values($after), $this->userId]);
        } else {
            $columns = array_keys($after);
            hr_exec(
                'INSERT INTO user_profiles (user_id, `' . implode('`, `', $columns) . '`) VALUES (?' . str_repeat(', ?', count($columns)) . ')',
                [$this->userId, ...array_values($after)]
            );
        }
        app_audit('user.profile.self_update', [
            'description' => 'Updated their own profile details',
            'target_user_id' => $this->userId,
            'before' => array_intersect_key($before, $after),
            'after' => $after,
        ]);

        return '';
    }

    /** Pending change requests, the newest per detail (field name => request). */
    public function pendingRequests(string $employeeId): array
    {
        $pending = [];
        foreach (hr_all("SELECT field_name, new_value, created_at FROM ess_change_requests WHERE employee_id = ? AND status = 'Pending' ORDER BY created_at", [$employeeId]) as $row) {
            $pending[$row['field_name']] = $row;
        }

        return $pending;
    }
}
