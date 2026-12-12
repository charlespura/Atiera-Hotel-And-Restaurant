<?php

namespace App\Shared\Notifications;

use App\Support\Db;
use Illuminate\Support\Facades\DB as Query;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Old notifications are deleted by the morning job (legacy app/Shared/Notifications/notification-cleanup.php): read ones
 * after 180 days, unread ones after a year. Log rows follow their notification. Deletes run in batches of 5,000.
 */
final class NotificationCleanup
{
    public const KEEP_READ_DAYS = 180;

    public const KEEP_UNREAD_DAYS = 365;

    /** @return array{read: int, unread: int, logs: int} */
    public function run(?string $today = null): array
    {
        $day = $today ? strtotime($today) : time();
        $readCutoff = date('Y-m-d H:i:s', strtotime('-'.self::KEEP_READ_DAYS.' days', $day));
        $unreadCutoff = date('Y-m-d H:i:s', strtotime('-'.self::KEEP_UNREAD_DAYS.' days', $day));
        $counts = ['read' => 0, 'unread' => 0, 'logs' => 0];
        try {
            $counts['read'] = $this->batches('DELETE FROM notifications WHERE is_read = 1 AND created_at < ?', $readCutoff);
            $counts['unread'] = $this->batches('DELETE FROM notifications WHERE is_read = 0 AND created_at < ?', $unreadCutoff);
            foreach (['email_log' => 'created_at', 'discord_notification_log' => 'sent_at', 'discord_log' => 'created_at'] as $table => $column) {
                $counts['logs'] += $this->batches("DELETE FROM $table WHERE $column < ? AND notification_id IS NOT NULL
                    AND NOT EXISTS (SELECT 1 FROM notifications n WHERE n.notification_id = $table.notification_id)", $readCutoff);
            }
        } catch (Throwable $error) {
            Log::error('Notification cleanup failed: '.$error->getMessage());
        }

        return $counts;
    }

    /** DELETE … LIMIT 5000 until nothing is left (MySQL); one plain DELETE where LIMIT is not allowed. */
    private function batches(string $sql, string $cutoff): int
    {
        if (! in_array(Query::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return Db::exec($sql, [$cutoff]);
        }
        $total = 0;
        do {
            $deleted = Db::exec($sql.' LIMIT 5000', [$cutoff]);
            $total += max(0, $deleted);
        } while ($deleted >= 5000);

        return $total;
    }
}
