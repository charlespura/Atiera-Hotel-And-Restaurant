<?php

namespace App\Shared\User;

use App\Support\Audit\AuditTrail;
use App\Support\Db;
use DateTimeZone;

/**
 * My profile (legacy app/Shared/User/ProfileService.php and profile.php): the signed-in person's own account and the
 * details they edit themselves (address, timezone, language, and phone when no employee record holds it). The details a
 * manager approves go through App\Hr2\Ess\ProfileRequestService; everything else is HR's or a user admin's.
 */
final class ProfileService
{
    /** profile_locales(): a stored value outside this list is kept as is. */
    public const LOCALES = ['en' => 'English', 'fil_PH' => 'Filipino (Philippines)', 'en_PH' => 'English (Philippines)'];

    public function __construct(private AuditTrail $audit) {}

    /**
     * The account with its profile and role names (alphabetical, ", "), or null.
     *
     * @return array<string, mixed>|null
     */
    public function account(string $userId): ?array
    {
        if ($userId === '') {
            return null;
        }
        $account = Db::one(
            'SELECT u.username, u.email, u.reference_image, u.is_verified, u.created_at,
                    p.user_id AS profile_user_id, p.first_name, p.last_name, p.phone, p.address, p.timezone, p.locale
               FROM users u LEFT JOIN user_profiles p ON p.user_id = u.user_id
              WHERE u.user_id = ?',
            [$userId]
        );
        if ($account) {
            $account['role_names'] = implode(', ', array_column(Db::all(
                'SELECT r.name FROM user_roles ur JOIN roles r ON r.role_id = ur.role_id WHERE ur.user_id = ? ORDER BY r.name',
                [$userId]
            ), 'name'));
        }

        return $account;
    }

    /** @return list<string> */
    public static function timezones(): array
    {
        return DateTimeZone::listIdentifiers();
    }

    /**
     * Checks and saves the person's own details ($form: address, timezone, locale, phone, already trimmed), with the
     * legacy checks and messages. Returns the problem to show, or '' once saved (audited user.profile.self_update).
     *
     * @param array<string, string> $form
     * @param array<string, mixed> $account
     */
    public function saveOwnDetails(string $userId, array $account, bool $hasEmployee, array $form): string
    {
        if (mb_strlen($form['address']) > 500) {
            return 'Keep the address under 500 characters.';
        }
        if (! in_array($form['timezone'], self::timezones(), true)) {
            return 'Choose a timezone from the list.';
        }
        if (! isset(self::LOCALES[$form['locale']]) && $form['locale'] !== (string) $account['locale']) {
            return 'Choose a language from the list.';
        }
        if (! $hasEmployee && $form['phone'] !== '' && ! preg_match('/^\d{11}$/', $form['phone'])) {
            return 'Enter an 11-digit phone number, such as 09171234567.';
        }
        $before = array_intersect_key($account, array_flip(['address', 'timezone', 'locale', 'phone']));
        $after = ['address' => $form['address'] !== '' ? $form['address'] : null, 'timezone' => $form['timezone'], 'locale' => $form['locale']];
        if (! $hasEmployee) {
            $after['phone'] = $form['phone'] !== '' ? $form['phone'] : null;
        }
        if ($account['profile_user_id']) {
            $sets = implode(', ', array_map(static fn (string $column): string => "$column = ?", array_keys($after)));
            Db::exec("UPDATE user_profiles SET $sets WHERE user_id = ?", [...array_values($after), $userId]);
        } else {
            $columns = array_keys($after);
            Db::exec(
                'INSERT INTO user_profiles (user_id, '.implode(', ', $columns).') VALUES (?'.str_repeat(', ?', count($columns)).')',
                [$userId, ...array_values($after)]
            );
        }
        $this->audit->log('user.profile.self_update', [], [
            'description' => 'Updated their own profile details',
            'target_user_id' => $userId,
            'before' => array_intersect_key($before, $after),
            'after' => $after,
        ]);

        return '';
    }

    /**
     * Pending change requests, the newest per detail (field name => field_name, new_value, created_at).
     *
     * @return array<array-key, array<string, mixed>>
     */
    public function pendingRequests(string $employeeId): array
    {
        $pending = [];
        foreach (Db::all("SELECT field_name, new_value, created_at FROM ess_change_requests WHERE employee_id = ? AND status = 'Pending' ORDER BY created_at", [$employeeId]) as $row) {
            $pending[$row['field_name']] = $row;
        }

        return $pending;
    }
}
