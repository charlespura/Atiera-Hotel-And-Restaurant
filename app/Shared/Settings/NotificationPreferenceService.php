<?php

namespace Atiera\Shared\Settings;

use mysqli;
use Throwable;

/**
 * One person's notification channels: Bell / Email / Discord for everything (notification_preferences) and per
 * department (notification_department_preferences). A channel is on when both switches are on.
 * Rules: app/Shared/Notifications/notification-preferences.php.
 */
final class NotificationPreferenceService
{
    public function __construct(private mysqli $db, private string $userId)
    {
        require_once APP_ROOT . '/app/Shared/Notifications/notification-preferences.php';
    }

    public function employeeId(): ?string
    {
        return hr_val('SELECT employee_id FROM employees WHERE user_id = ?', [$this->userId]) ?: null;
    }

    /** [connected, Discord username] for the employee's linked Discord account. */
    public function discord(?string $employeeId): array
    {
        $connected = false;
        $username = '';
        if ($row = hr_one('SELECT discord_id, username FROM employee_discord WHERE employee_id = ?', [$employeeId])) {
            $connected = !empty($row['discord_id']);
            $username = (string) ($row['username'] ?? '');
        }

        return [$connected, $username];
    }

    /** The saved switches: bell / email / discord, and the same per department code. */
    public function preferences(): array
    {
        return app_notification_user_preferences($this->db, $this->userId);
    }

    public function signInEmail(): string
    {
        return (string) hr_val('SELECT email FROM users WHERE user_id = ?', [$this->userId]);
    }

    /**
     * Saves the form's switches ($all: channel => on, $byDepartment: code => channel => on). Discord switches are
     * only on the form when Discord is connected; otherwise what was saved stays. Returns false when only the
     * "everything" switches could be saved (the per-department table is missing).
     */
    public function save(?string $employeeId, array $all, array $byDepartment, array $departments, array $prefs, bool $discordConnected): bool
    {
        $checked = static fn (array $values, string $channel): int => isset($values[$channel]) ? 1 : 0;
        $discordFrom = static fn (array $values, bool $saved): int => $discordConnected ? $checked($values, 'discord') : (int) $saved;
        $userId = $this->userId;

        $bell = $checked($all, 'bell');
        $email = $checked($all, 'email');
        $discord = $discordFrom($all, $prefs['discord']);
        hr_exec(
            'INSERT INTO notification_preferences (user_id, employee_id, is_email_enabled, is_in_app_enabled, is_discord_enabled)
                                VALUES (?, ?, ?, ?, ?)
                                ON DUPLICATE KEY UPDATE employee_id = VALUES(employee_id), is_email_enabled = VALUES(is_email_enabled),
                                                        is_in_app_enabled = VALUES(is_in_app_enabled), is_discord_enabled = VALUES(is_discord_enabled)',
            [$userId, $employeeId, $email, $bell, $discord]
        );

        try {
            $stmt = $this->db->prepare('INSERT INTO notification_department_preferences (user_id, department, is_in_app_enabled, is_email_enabled, is_discord_enabled)
                                    VALUES (?, ?, ?, ?, ?)
                                    ON DUPLICATE KEY UPDATE is_in_app_enabled = VALUES(is_in_app_enabled), is_email_enabled = VALUES(is_email_enabled),
                                                            is_discord_enabled = VALUES(is_discord_enabled)');
            foreach (array_keys($departments) as $code) {
                $values = is_array($byDepartment[$code] ?? null) ? $byDepartment[$code] : [];
                $deptBell = $checked($values, 'bell');
                $deptEmail = $checked($values, 'email');
                $deptDiscord = $discordFrom($values, $prefs['departments'][$code]['discord']);
                $stmt->bind_param('ssiii', $userId, $code, $deptBell, $deptEmail, $deptDiscord);
                $stmt->execute();
            }
            $stmt->close();
        } catch (Throwable $error) {
            error_log('Saving department notification preferences failed: ' . $error->getMessage());

            return false;
        }

        return true;
    }
}
