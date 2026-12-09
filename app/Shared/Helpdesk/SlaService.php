<?php

namespace Atiera\Shared\Helpdesk;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

final class SlaService
{
    public const PRIORITIES = ['Urgent', 'High', 'Normal', 'Low'];

    public function rules(): array
    {
        $rows = hr_all('SELECT priority, response_hours, resolve_hours FROM helpdesk_sla_rules ORDER BY FIELD(priority, \'Urgent\', \'High\', \'Normal\', \'Low\')');
        $rules = [];
        foreach ($rows as $row) {
            $rules[$row['priority']] = ['response_hours' => (int) $row['response_hours'], 'resolve_hours' => (int) $row['resolve_hours']];
        }
        return $rules;
    }

    public function dueDates(string $priority, ?string $createdAt = null): array
    {
        $rules = $this->rules();
        if (!isset($rules[$priority])) {
            throw new RuntimeException('Choose a priority with an active SLA rule.');
        }
        $start = new DateTimeImmutable($createdAt ?: 'now', new DateTimeZone('Asia/Manila'));
        return [
            'response_due_at' => $start->modify('+' . $rules[$priority]['response_hours'] . ' hours')->format('Y-m-d H:i:s'),
            'resolve_due_at' => $start->modify('+' . $rules[$priority]['resolve_hours'] . ' hours')->format('Y-m-d H:i:s'),
        ];
    }

    /** Pausing preserves the remaining SLA time by moving both deadlines by the held duration. */
    public function resumeDates(array $ticket, string $resumedAt): array
    {
        $heldSeconds = max(0, strtotime($resumedAt) - strtotime($ticket['hold_started_at']));
        $minutes = (int) ceil($heldSeconds / 60);
        return [
            'paused_minutes' => (int) ($ticket['paused_minutes'] ?? 0) + $minutes,
            'response_due_at' => date('Y-m-d H:i:s', strtotime($ticket['response_due_at']) + $minutes * 60),
            'resolve_due_at' => date('Y-m-d H:i:s', strtotime($ticket['resolve_due_at']) + $minutes * 60),
            'held_minutes' => $minutes,
        ];
    }

    /** Mark one-time 75% warnings and first breaches; intended for a five-minute scheduled run. */
    public function check(): array
    {
        $checked = ['warnings' => 0, 'breaches' => 0];
        // Active tickets, plus finished ones from the last week (a ticket resolved late between two runs is still flagged).
        $tickets = hr_all("SELECT t.*, d.name AS department_name, ae.user_id AS assignee_user_id
            FROM helpdesk_tickets t JOIN departments d ON d.department_id = t.department_id
            LEFT JOIN employees ae ON ae.employee_id = t.assigned_employee_id
            WHERE t.status <> 'Cancelled' AND (t.response_breached_at IS NULL OR t.resolve_breached_at IS NULL)
              AND (t.status NOT IN ('Resolved', 'Closed') OR t.updated_at >= NOW() - INTERVAL 7 DAY)");
        $helpdesk = new TicketService($this);
        foreach ($tickets as $ticket) {
            $onHold = !empty($ticket['hold_started_at']);
            $activeStatus = !in_array($ticket['status'], ['Resolved', 'Closed', 'Cancelled'], true);
            // While held, evaluate only time up to the hold start; the live timer and warning remain paused.
            $now = $onHold ? strtotime($ticket['hold_started_at']) : time();
            $activeElapsed = max(0, $now - strtotime($ticket['created_at']) - ((int) $ticket['paused_minutes'] * 60));
            $responseDuration = max(1, strtotime($ticket['response_due_at']) - strtotime($ticket['created_at']) - ((int) $ticket['paused_minutes'] * 60));
            $resolveDuration = max(1, strtotime($ticket['resolve_due_at']) - strtotime($ticket['created_at']) - ((int) $ticket['paused_minutes'] * 60));
            $responseDue = empty($ticket['first_response_at']);
            $resolveDue = $activeStatus;
            if (!$onHold && $activeStatus && $responseDue && !$ticket['response_warning_sent'] && $activeElapsed >= $responseDuration * .75 && $now < strtotime($ticket['response_due_at'])) {
                if (hr_exec('UPDATE helpdesk_tickets SET response_warning_sent = 1 WHERE ticket_id = ? AND response_warning_sent = 0', [$ticket['ticket_id']])) {
                    $helpdesk->notifyDepartment($ticket, 'Helpdesk response SLA warning: ' . $ticket['ticket_no'], 'The first response deadline is approaching.', false);
                    $checked['warnings']++;
                }
            }
            if (!$onHold && $resolveDue && !$ticket['resolve_warning_sent'] && $activeElapsed >= $resolveDuration * .75 && $now < strtotime($ticket['resolve_due_at'])) {
                if (hr_exec('UPDATE helpdesk_tickets SET resolve_warning_sent = 1 WHERE ticket_id = ? AND resolve_warning_sent = 0', [$ticket['ticket_id']])) {
                    $helpdesk->notifyDepartment($ticket, 'Helpdesk resolution SLA warning: ' . $ticket['ticket_no'], 'The resolution deadline is approaching.', false);
                    $checked['warnings']++;
                }
            }
            $responseWasLate = $ticket['first_response_at']
                ? strtotime($ticket['first_response_at']) > strtotime($ticket['response_due_at'])
                : ($activeStatus && $now > strtotime($ticket['response_due_at']));
            $resolveWasLate = $ticket['resolved_at']
                ? strtotime($ticket['resolved_at']) > strtotime($ticket['resolve_due_at'])
                : ($resolveDue && $now > strtotime($ticket['resolve_due_at']));
            $responseBreach = $responseWasLate && empty($ticket['response_breached_at']);
            $resolveBreach = $resolveWasLate && empty($ticket['resolve_breached_at']);
            if ($responseBreach || $resolveBreach) {
                $created = false;
                hr_tx(function () use ($ticket, $responseBreach, $resolveBreach, &$created): void {
                    $changed = hr_exec('UPDATE helpdesk_tickets SET is_breached = 1, response_breached_at = IF(? = 1, COALESCE(response_breached_at, NOW()), response_breached_at), resolve_breached_at = IF(? = 1, COALESCE(resolve_breached_at, NOW()), resolve_breached_at) WHERE ticket_id = ? AND ((? = 1 AND response_breached_at IS NULL) OR (? = 1 AND resolve_breached_at IS NULL))', [$responseBreach ? 1 : 0, $resolveBreach ? 1 : 0, $ticket['ticket_id'], $responseBreach ? 1 : 0, $resolveBreach ? 1 : 0]);
                    if (!$changed) {
                        return;
                    }
                    hr_exec("INSERT INTO helpdesk_history (history_id, ticket_id, actor_user_id, event_type, note) VALUES (?, ?, NULL, 'sla_breach', ?)", [hr_uuid(), $ticket['ticket_id'], $responseBreach && $resolveBreach ? 'Response and resolution SLA breached' : ($responseBreach ? 'Response SLA breached' : 'Resolution SLA breached')]);
                    hr_audit('helpdesk.ticket.sla_breach', [
                        'ticket_no' => $ticket['ticket_no'],
                        'response_breach' => $responseBreach,
                        'resolution_breach' => $resolveBreach,
                    ]);
                    $created = true;
                });
                if (!$created) {
                    continue;
                }
                // Escalation: the department heads, and the assigned handler too.
                $breachText = 'Ticket "' . $ticket['title'] . '" is past its ' . ($responseBreach && $resolveBreach ? 'response and resolution deadlines.' : ($responseBreach ? 'response deadline.' : 'resolution deadline.'));
                hr_notify_permission('helpdesk.assign', $ticket['department_id'], 'helpdesk', $ticket['ticket_id'], 'Helpdesk SLA breached: ' . $ticket['ticket_no'], $breachText, ['scope' => 'department']);
                if ($ticket['assignee_user_id']) {
                    hr_notify('employee', $ticket['assignee_user_id'], $ticket['department_id'], 'helpdesk', $ticket['ticket_id'], 'Helpdesk SLA breached: ' . $ticket['ticket_no'], $breachText, true, true);
                }
                if ($ticket['requester_user_id']) {
                    hr_notify('employee', $ticket['requester_user_id'], $ticket['department_id'], 'helpdesk', $ticket['ticket_id'], 'Helpdesk update: ' . $ticket['ticket_no'], 'Your request is taking longer than its target service time.', false, false);
                }
                $checked['breaches']++;
            }
        }
        return $checked;
    }
}
