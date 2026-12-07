<?php

/**
 * Old notifications are deleted by the morning job (tools/cron/notification-reminders.php):
 *   read notifications   after 180 days
 *   unread notifications after 1 year, so nobody loses something they never saw too soon
 * Log rows follow their notification: email_log deletes with it (foreign key), and the Discord logs, which
 * have no foreign key, lose rows whose notification is gone.
 * Deletes run in batches of 5,000 so a long history never locks the table for long.
 */

const APP_NOTIFICATION_KEEP_READ_DAYS = 180;
const APP_NOTIFICATION_KEEP_UNREAD_DAYS = 365;

/** Run one DELETE … LIMIT repeatedly until nothing is left; returns how many rows went. */
function app_notification_cleanup_batches(mysqli $db, string $sql, string $cutoff): int
{
    $total = 0;
    do {
        $stmt = $db->prepare($sql . ' LIMIT 5000');
        $stmt->bind_param('s', $cutoff);
        $stmt->execute();
        $deleted = $stmt->affected_rows;
        $stmt->close();
        $total += max(0, $deleted);
    } while ($deleted >= 5000);
    return $total;
}

/**
 * Delete old notifications and their logs. $db: connection to the main database. $today: run as if it were
 * that day (Y-m-d), for testing. Returns counts per kind. A failure is logged and never stops the reminder job.
 */
function app_notification_cleanup(mysqli $db, ?string $today = null): array
{
    $day = $today ? strtotime($today) : time();
    $readCutoff = date('Y-m-d H:i:s', strtotime('-' . APP_NOTIFICATION_KEEP_READ_DAYS . ' days', $day));
    $unreadCutoff = date('Y-m-d H:i:s', strtotime('-' . APP_NOTIFICATION_KEEP_UNREAD_DAYS . ' days', $day));
    $counts = ['read' => 0, 'unread' => 0, 'logs' => 0];
    try {
        $counts['read'] = app_notification_cleanup_batches($db, 'DELETE FROM notifications WHERE is_read = 1 AND created_at < ?', $readCutoff);
        $counts['unread'] = app_notification_cleanup_batches($db, 'DELETE FROM notifications WHERE is_read = 0 AND created_at < ?', $unreadCutoff);
        // Logs are at least as old as their notification, so only logs older than the shorter limit can be orphans.
        $logs = [
            'email_log' => 'created_at',                // also deleted by its foreign key, where the install has it
            'discord_notification_log' => 'sent_at',
            'discord_log' => 'created_at',
        ];
        foreach ($logs as $table => $dateColumn) {
            $counts['logs'] += app_notification_cleanup_batches(
                $db,
                "DELETE FROM $table WHERE $dateColumn < ? AND notification_id IS NOT NULL
                   AND NOT EXISTS (SELECT 1 FROM notifications n WHERE n.notification_id = $table.notification_id)",
                $readCutoff
            );
        }
    } catch (Throwable $error) {
        error_log('Notification cleanup failed: ' . $error->getMessage());
    }
    return $counts;
}
