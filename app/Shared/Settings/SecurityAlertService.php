<?php

namespace App\Shared\Settings;

use App\Support\Db;

/** Security alerts (security_alerts): the list for the people who receive them, and marking one checked. */
final class SecurityAlertService
{
    /** Marks an open alert as checked by the user. */
    public function check(string $alertId, string $userId): void
    {
        Db::exec('UPDATE security_alerts SET checked_by = ?, checked_at = ? WHERE alert_id = ? AND checked_at IS NULL', [$userId, now()->format('Y-m-d H:i:s'), $alertId]);
    }

    /**
     * The newest 250 alerts (only the unchecked ones when $onlyOpen), High first, with the user names.
     *
     * @return list<array<string, mixed>>
     */
    public function list(bool $onlyOpen): array
    {
        $where = $onlyOpen ? 'WHERE a.checked_at IS NULL' : '';

        return Db::all("SELECT a.*, actor.username AS actor_name, target.username AS target_name, checker.username AS checker_name
                          FROM security_alerts a
                          LEFT JOIN users actor ON actor.user_id = a.actor_user_id
                          LEFT JOIN users target ON target.user_id = a.target_user_id
                          LEFT JOIN users checker ON checker.user_id = a.checked_by
                          $where ORDER BY CASE a.severity WHEN 'High' THEN 1 WHEN 'Medium' THEN 2 ELSE 0 END, a.created_at DESC LIMIT 250");
    }

    public function highOpenCount(): int
    {
        return (int) Db::val("SELECT COUNT(*) FROM security_alerts WHERE severity = 'High' AND checked_at IS NULL");
    }
}
