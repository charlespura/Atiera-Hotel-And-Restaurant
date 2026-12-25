<?php

namespace App\Shared\Settings;

use App\Support\Db;
use Illuminate\Support\Facades\DB as Query;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One person's notification channels (legacy app/Shared/Settings/NotificationPreferenceService.php and
 * app/Shared/Notifications/notification-preferences.php): Bell / Email / Discord for everything (notification_preferences)
 * and per department (notification_department_preferences). A channel is on when both switches are on; missing rows
 * and tables mean "on".
 */
final class NotificationPreferenceService
{
    /** hr_notification_departments(): department code => label. */
    public const DEPARTMENTS = [
        'HR1' => 'HR1 · Talent Acquisition',
        'HR2' => 'HR2 · Talent Development',
        'Self-Service' => 'Self-Service',
        'HR3' => 'HR3 · Workforce',
        'HR4' => 'HR4 · Compensation and HCM',
        'ADM' => 'ADM · Administrative',
        'Announcements' => 'Announcements',
        'LOG1' => 'LOG1 · Logistics 1',
        'FIN' => 'FIN · Financials',
        'CORE1' => 'CORE1 · Hotel',
        'CORE2' => 'CORE2 · Restaurant',
        'LOG2' => 'LOG2 · Fleet',
        'ATIERA' => 'Other',
    ];

    /** Channel => column in both preference tables. */
    public const CHANNELS = ['bell' => 'is_in_app_enabled', 'email' => 'is_email_enabled', 'discord' => 'is_discord_enabled'];

    public function employeeId(string $userId): ?string
    {
        return Db::val('SELECT employee_id FROM employees WHERE user_id = ?', [$userId]) ?: null;
    }

    /**
     * [connected, Discord username] for the employee's linked Discord account.
     *
     * @return array{bool, string}
     */
    public function discord(?string $employeeId): array
    {
        try {
            $row = $employeeId ? Db::one('SELECT discord_id, username FROM employee_discord WHERE employee_id = ?', [$employeeId]) : null;
        } catch (Throwable) {
            $row = null;
        }

        return [! empty($row['discord_id']), (string) ($row['username'] ?? '')];
    }

    public function signInEmail(string $userId): string
    {
        return (string) Db::val('SELECT email FROM users WHERE user_id = ?', [$userId]);
    }

    /**
     * The saved switches: bell / email / discord, and the same per department code.
     *
     * @return array<string, mixed>
     */
    public function preferences(string $userId): array
    {
        $prefs = ['bell' => true, 'email' => true, 'discord' => true, 'departments' => []];
        foreach (array_keys(self::DEPARTMENTS) as $code) {
            $prefs['departments'][$code] = ['bell' => true, 'email' => true, 'discord' => true];
        }
        try {
            if ($row = Db::one('SELECT is_in_app_enabled, is_email_enabled, is_discord_enabled FROM notification_preferences WHERE user_id = ? LIMIT 1', [$userId])) {
                foreach (self::CHANNELS as $channel => $column) {
                    $prefs[$channel] = (bool) ($row[$column] ?? 1);
                }
            }
        } catch (Throwable $error) {
            Log::warning('Notification preferences unavailable: '.$error->getMessage());
        }
        try {
            foreach (Db::all('SELECT department, is_in_app_enabled, is_email_enabled, is_discord_enabled FROM notification_department_preferences WHERE user_id = ?', [$userId]) as $row) {
                if (isset($prefs['departments'][$row['department']])) {
                    foreach (self::CHANNELS as $channel => $column) {
                        $prefs['departments'][$row['department']][$channel] = (bool) $row[$column];
                    }
                }
            }
        } catch (Throwable) {
            // Not imported yet: every department stays on.
        }

        return $prefs;
    }

    /**
     * Saves the form's switches ($all: channel => on, $byDepartment: code => channel => on). Discord switches only
     * count when Discord is connected; otherwise what was saved stays. Returns false when only the "everything"
     * switches could be saved (the per-department table is missing).
     *
     * @param array<mixed> $all
     * @param array<mixed> $byDepartment
     */
    public function save(string $userId, array $all, array $byDepartment): bool
    {
        $prefs = $this->preferences($userId);
        [$discordConnected] = $this->discord($employeeId = $this->employeeId($userId));
        $on = static fn (array $values, string $channel): int => ! empty($values[$channel]) ? 1 : 0;
        $discord = static fn (array $values, bool $saved): int => $discordConnected ? $on($values, 'discord') : (int) $saved;

        Query::table('notification_preferences')->updateOrInsert(['user_id' => $userId], [
            'employee_id' => $employeeId, 'is_email_enabled' => $on($all, 'email'), 'is_in_app_enabled' => $on($all, 'bell'),
            'is_discord_enabled' => $discord($all, $prefs['discord']),
        ]);
        try {
            Query::transaction(function () use ($userId, $byDepartment, $on, $discord, $prefs): void {
                foreach (array_keys(self::DEPARTMENTS) as $code) {
                    $values = is_array($byDepartment[$code] ?? null) ? $byDepartment[$code] : [];
                    Query::table('notification_department_preferences')->updateOrInsert(['user_id' => $userId, 'department' => $code], [
                        'is_in_app_enabled' => $on($values, 'bell'), 'is_email_enabled' => $on($values, 'email'),
                        'is_discord_enabled' => $discord($values, $prefs['departments'][$code]['discord']),
                    ]);
                }
            });
        } catch (Throwable $error) {
            Log::warning('Saving department notification preferences failed: '.$error->getMessage());

            return false;
        }

        return true;
    }
}
