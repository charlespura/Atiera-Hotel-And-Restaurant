<?php

namespace App\Shared\Settings;

use App\Support\Db;
use Carbon\CarbonImmutable;

/** Email notification delivery (email_log): today's and this week's totals, the latest messages and what is waiting. */
final class EmailLogService
{
    /**
     * ['today' => totals, 'week' => totals, 'latest' => the newest 50 with their notification].
     *
     * @return array<string, array<mixed>>
     */
    public function stats(): array
    {
        $now = CarbonImmutable::now();
        $totals = static fn (string $from, ?string $to = null): array => array_map('intval', Db::one(
            "SELECT COUNT(*) AS total, COALESCE(SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END), 0) AS sent,
                    COALESCE(SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END), 0) AS failed
               FROM email_log WHERE created_at >= ?".($to ? ' AND created_at < ?' : ''),
            $to ? [$from, $to] : [$from]
        ) ?? []);

        return [
            'today' => $totals($now->startOfDay()->format('Y-m-d H:i:s'), $now->addDay()->startOfDay()->format('Y-m-d H:i:s')),
            'week' => $totals($now->subDays(7)->format('Y-m-d H:i:s')),
            'latest' => Db::all('SELECT el.log_id, el.created_at, el.recipient_email, el.recipient_role, el.status, el.error_message,
                                        n.title AS notification_title, n.source_table
                                   FROM email_log el
                                   LEFT JOIN notifications n ON el.notification_id = n.notification_id
                                  ORDER BY el.created_at DESC, el.log_id DESC
                                  LIMIT 50'),
        ];
    }

    /** Enabled notifications from the last day with no email yet (the same window as the email job). */
    public function pendingCount(): int
    {
        return (int) Db::val('SELECT COUNT(*) FROM notifications n
                                LEFT JOIN email_log el ON n.notification_id = el.notification_id
                               WHERE n.is_enabled = 1 AND el.log_id IS NULL AND n.created_at >= ?', [CarbonImmutable::now()->subDay()->format('Y-m-d H:i:s')]);
    }
}
