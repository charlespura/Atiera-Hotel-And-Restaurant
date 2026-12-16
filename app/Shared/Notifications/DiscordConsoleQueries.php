<?php

namespace App\Shared\Notifications;

use App\Support\Db;

/** Settings → Discord notifications: who connected Discord, what waits to be sent, and the send log. */
final class DiscordConsoleQueries
{
    /** Pending: for people with Discord connected and Discord on, not logged yet. */
    private const PENDING = "FROM notifications n
        INNER JOIN employees e ON e.employee_id = n.recipient_id OR e.user_id = n.recipient_id
        INNER JOIN employee_discord ed ON ed.employee_id = e.employee_id
        LEFT JOIN notification_preferences np ON np.employee_id = e.employee_id OR np.user_id = n.recipient_id OR np.user_id = e.user_id
        WHERE n.recipient_role = 'employee' AND n.recipient_id IS NOT NULL AND n.is_enabled = 1 AND ed.discord_id IS NOT NULL
          AND (np.is_discord_enabled = 1 OR np.is_discord_enabled IS NULL)
          AND NOT EXISTS (SELECT 1 FROM discord_notification_log dnl WHERE dnl.notification_id = n.notification_id)";

    /** @return array<int, array<string, mixed>> one row per waiting notification, newest first */
    public function pending(): array
    {
        $pending = [];
        foreach (Db::all('SELECT n.notification_id, n.title, n.message, n.source_table, n.created_at, e.employee_id, e.first_name, e.last_name, ed.username '.self::PENDING.' ORDER BY n.created_at DESC') as $row) {
            $pending[(int) $row['notification_id']] ??= $row; // the preference join can match two rows
        }

        return array_values($pending);
    }

    /** @return list<int> the waiting notification ids, oldest first */
    public function pendingIds(): array
    {
        return array_values(array_unique(array_map('intval', array_column(Db::all('SELECT n.notification_id '.self::PENDING.' ORDER BY n.created_at ASC'), 'notification_id'))));
    }

    /** @return array<string, mixed>|null the notification with its recipient's Discord id, while it still waits */
    public function pendingOne(int $notificationId): ?array
    {
        return Db::one('SELECT n.*, ed.discord_id, e.first_name, e.last_name '.self::PENDING.' AND n.notification_id = ? LIMIT 1', [$notificationId]);
    }

    /** @return array<int, array<string, mixed>> */
    public function users(): array
    {
        return Db::all('SELECT e.employee_id, e.first_name, e.last_name, e.personal_email, ed.discord_id, ed.username AS discord_username, ed.created_at AS connected_at,
                COALESCE(np.is_discord_enabled, 1) AS enabled
            FROM employees e INNER JOIN employee_discord ed ON ed.employee_id = e.employee_id
            LEFT JOIN notification_preferences np ON np.employee_id = e.employee_id
            WHERE ed.discord_id IS NOT NULL ORDER BY e.first_name, e.last_name');
    }

    /** @return array<int, array<string, mixed>> the last 50 sent */
    public function history(): array
    {
        return Db::all('SELECT dnl.notification_id, dnl.sent_at, dnl.status, n.title, e.first_name, e.last_name FROM discord_notification_log dnl
            INNER JOIN notifications n ON n.notification_id = dnl.notification_id
            INNER JOIN employees e ON e.employee_id = n.recipient_id OR e.user_id = n.recipient_id
            ORDER BY dnl.sent_at DESC LIMIT 50');
    }

    public function sentToday(): int
    {
        return (int) Db::val('SELECT COUNT(*) FROM discord_notification_log WHERE sent_at >= ? AND sent_at < ?', [date('Y-m-d 00:00:00'), date('Y-m-d 00:00:00', strtotime('+1 day'))]);
    }

    public function sentTotal(): int
    {
        return (int) Db::val('SELECT COUNT(*) FROM discord_notification_log');
    }

    /** @return array<string, mixed>|null an employee's Discord id and name, when connected */
    public function connected(string $employeeId): ?array
    {
        return Db::one('SELECT ed.discord_id, e.first_name, e.last_name FROM employee_discord ed INNER JOIN employees e ON e.employee_id = ed.employee_id WHERE ed.employee_id = ?', [$employeeId]);
    }

    public function markSent(int $notificationId): void
    {
        Db::exec("INSERT INTO discord_notification_log (notification_id, sent_at, status) VALUES (?, ?, 'sent')", [$notificationId, date('Y-m-d H:i:s')]);
    }
}
