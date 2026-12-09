<?php

namespace Atiera\Shared\Settings;

/** Email notification delivery (email_log): today's and this week's totals, the latest messages and what is waiting. */
final class EmailLogService
{
    /** ['today' => totals, 'week' => totals, 'month' => [], 'latest' => the newest 50 with their notification]. */
    public function stats(): array
    {
        $stats = [
            'today' => [],
            'week' => [],
            'month' => [],
            'latest' => [],
        ];
        $stats['today'] = hr_one("SELECT
                COUNT(*) as total,
                SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as sent,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed
                FROM email_log
                WHERE DATE(created_at) = CURDATE()");
        $stats['week'] = hr_one("SELECT
                COUNT(*) as total,
                SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as sent,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed
                FROM email_log
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
        $stats['latest'] = hr_all('SELECT el.*, n.title as notification_title, n.source_table
                FROM email_log el
                LEFT JOIN notifications n ON el.notification_id = n.notification_id
                ORDER BY el.created_at DESC
                LIMIT 50');

        return $stats;
    }

    /** Enabled notifications from the last day with no email yet (the same window as the email job). */
    public function pendingCount()
    {
        return hr_val('SELECT COUNT(*) as pending
                FROM notifications n
                LEFT JOIN email_log el ON n.notification_id = el.notification_id
                WHERE n.is_enabled = 1
                AND el.log_id IS NULL
                AND n.created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)');
    }
}
