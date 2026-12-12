<?php

namespace App\Shared\Helpdesk;

use App\Support\Db;

/** The helpdesk dashboard for helpdesk admins (legacy app/Shared/Helpdesk/HelpdeskReportService.php; MySQL date functions). */
final class HelpdeskReportService
{
    /** @return array{departments: list<array<string, mixed>>, summary: array<string, mixed>, categories: list<array<string, mixed>>, handlers: list<array<string, mixed>>} */
    public function dashboard(): array
    {
        $departments = Db::all("SELECT d.department_id, d.name, SUM(t.status NOT IN ('Closed', 'Cancelled')) AS open_tickets, SUM(t.is_breached = 1) AS breached_tickets
                                  FROM departments d LEFT JOIN helpdesk_tickets t ON t.department_id = d.department_id
                                 GROUP BY d.department_id, d.name ORDER BY d.name, d.department_id");
        $summary = Db::one("SELECT COUNT(*) AS total, SUM(t.status NOT IN ('Closed', 'Cancelled')) AS open_count,
                                   AVG(CASE WHEN r.resolved_at IS NOT NULL THEN GREATEST(0, TIMESTAMPDIFF(MINUTE, t.created_at, r.resolved_at) - t.paused_minutes) END) AS avg_resolution_minutes,
                                   SUM(t.is_breached = 1) AS breaches
                              FROM helpdesk_tickets t
                              LEFT JOIN (SELECT h.ticket_id, MAX(h.created_at) AS resolved_at
                                           FROM helpdesk_history h JOIN helpdesk_tickets x ON x.ticket_id = h.ticket_id
                                          WHERE h.event_type = 'status' AND h.new_value = 'Resolved' AND x.status IN ('Resolved', 'Closed')
                                          GROUP BY h.ticket_id) r ON r.ticket_id = t.ticket_id
                             WHERE t.status <> 'Cancelled' OR t.is_breached = 1") ?: [];
        $summary['total'] = (int) ($summary['total'] ?? 0);
        $summary['open_count'] = (int) ($summary['open_count'] ?? 0);
        $summary['breaches'] = (int) ($summary['breaches'] ?? 0);
        $summary['breach_percent'] = $summary['total'] ? round($summary['breaches'] * 100 / $summary['total'], 1) : 0;
        $summary['avg_resolution_minutes'] = ($summary['avg_resolution_minutes'] ?? null) === null ? null : (int) round((float) $summary['avg_resolution_minutes']);
        $categories = Db::all('SELECT c.name, d.name AS department_name, COUNT(t.ticket_id) AS total
                                 FROM helpdesk_categories c JOIN departments d ON d.department_id = c.department_id
                                 LEFT JOIN helpdesk_tickets t ON t.category_id = c.category_id
                                GROUP BY c.category_id, c.name, d.name ORDER BY total DESC, c.name, c.category_id LIMIT 10');
        $handlers = Db::all("SELECT COALESCE(NULLIF(CONCAT(e.first_name, ' ', e.last_name), ' '), u.username, 'Former staff') AS name,
                                    COUNT(*) AS resolved_count, AVG(GREATEST(0, TIMESTAMPDIFF(MINUTE, t.created_at, h.created_at) - t.paused_minutes)) AS avg_resolution_minutes
                               FROM helpdesk_history h JOIN helpdesk_tickets t ON t.ticket_id = h.ticket_id
                               LEFT JOIN users u ON u.user_id = h.actor_user_id LEFT JOIN employees e ON e.user_id = h.actor_user_id
                              WHERE h.event_type = 'status' AND h.new_value = 'Resolved' AND t.status IN ('Resolved', 'Closed')
                                AND h.created_at = (SELECT MAX(x.created_at) FROM helpdesk_history x WHERE x.ticket_id = h.ticket_id AND x.event_type = 'status' AND x.new_value = 'Resolved')
                              GROUP BY h.actor_user_id, name ORDER BY resolved_count DESC, name, h.actor_user_id LIMIT 20");

        return compact('departments', 'summary', 'categories', 'handlers');
    }
}
