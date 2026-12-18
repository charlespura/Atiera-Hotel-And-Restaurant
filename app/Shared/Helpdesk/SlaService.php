<?php

namespace App\Shared\Helpdesk;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Notifications\Notifier;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Str;

/**
 * Helpdesk service levels (legacy app/Shared/Helpdesk/SlaService.php): response and resolution deadlines per priority,
 * pausing them while a ticket is on hold, and the scheduled check that warns at 75% and escalates breaches.
 */
final class SlaService
{
    public const PRIORITIES = ['Urgent', 'High', 'Normal', 'Low'];

    public function __construct(private Notifier $notifier, private AuditTrail $audit) {}

    /** @return array<string, array{response_hours: int, resolve_hours: int}> */
    public function rules(): array
    {
        $rules = [];
        foreach (Db::all("SELECT priority, response_hours, resolve_hours FROM helpdesk_sla_rules
                           ORDER BY CASE priority WHEN 'Urgent' THEN 1 WHEN 'High' THEN 2 WHEN 'Normal' THEN 3 WHEN 'Low' THEN 4 ELSE 5 END") as $row) {
            $rules[$row['priority']] = ['response_hours' => (int) $row['response_hours'], 'resolve_hours' => (int) $row['resolve_hours']];
        }

        return $rules;
    }

    /** @return array{response_due_at: string, resolve_due_at: string} */
    public function dueDates(string $priority, ?string $createdAt = null): array
    {
        $rules = $this->rules();
        if (! isset($rules[$priority])) {
            throw new RuleViolation(__('Choose a priority with an active SLA rule.'));
        }
        $start = new DateTimeImmutable($createdAt ?: now()->format('Y-m-d H:i:s'), new DateTimeZone('Asia/Manila'));

        return [
            'response_due_at' => $start->modify('+'.$rules[$priority]['response_hours'].' hours')->format('Y-m-d H:i:s'),
            'resolve_due_at' => $start->modify('+'.$rules[$priority]['resolve_hours'].' hours')->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * Pausing preserves the remaining SLA time by moving both deadlines by the held duration.
     *
     * @param  array<string, mixed>  $ticket
     * @return array{paused_minutes: int, response_due_at: string, resolve_due_at: string, held_minutes: int}
     */
    public function resumeDates(array $ticket, string $resumedAt): array
    {
        $minutes = (int) ceil(max(0, strtotime($resumedAt) - strtotime((string) $ticket['hold_started_at'])) / 60);

        return [
            'paused_minutes' => (int) ($ticket['paused_minutes'] ?? 0) + $minutes,
            'response_due_at' => date('Y-m-d H:i:s', strtotime((string) $ticket['response_due_at']) + $minutes * 60),
            'resolve_due_at' => date('Y-m-d H:i:s', strtotime((string) $ticket['resolve_due_at']) + $minutes * 60),
            'held_minutes' => $minutes,
        ];
    }

    /** @return array{warnings: int, breaches: int} one-time 75% warnings and first breaches (a scheduled run every five minutes) */
    public function check(TicketService $helpdesk): array
    {
        $checked = ['warnings' => 0, 'breaches' => 0];
        $now = now()->getTimestamp();
        $weekAgo = date('Y-m-d H:i:s', $now - 7 * 86400);
        // Active tickets, plus finished ones from the last week (a ticket resolved late between two runs is still flagged).
        $tickets = Db::all("SELECT t.*, d.name AS department_name, ae.user_id AS assignee_user_id
                              FROM helpdesk_tickets t JOIN departments d ON d.department_id = t.department_id
                              LEFT JOIN employees ae ON ae.employee_id = t.assigned_employee_id
                             WHERE t.status <> 'Cancelled' AND (t.response_breached_at IS NULL OR t.resolve_breached_at IS NULL)
                               AND (t.status NOT IN ('Resolved', 'Closed') OR t.updated_at >= ?)", [$weekAgo]);
        foreach ($tickets as $ticket) {
            $onHold = ! empty($ticket['hold_started_at']);
            $activeStatus = ! in_array($ticket['status'], ['Resolved', 'Closed', 'Cancelled'], true);
            // While held, evaluate only time up to the hold start; the live timer and warning remain paused.
            $at = $onHold ? strtotime((string) $ticket['hold_started_at']) : $now;
            $paused = (int) $ticket['paused_minutes'] * 60;
            $created = strtotime((string) $ticket['created_at']);
            $activeElapsed = max(0, $at - $created - $paused);
            $responseDuration = max(1, strtotime((string) $ticket['response_due_at']) - $created - $paused);
            $resolveDuration = max(1, strtotime((string) $ticket['resolve_due_at']) - $created - $paused);
            $responseDue = empty($ticket['first_response_at']);
            if (! $onHold && $activeStatus && $responseDue && ! $ticket['response_warning_sent'] && $activeElapsed >= $responseDuration * .75 && $at < strtotime((string) $ticket['response_due_at'])
                && Db::exec('UPDATE helpdesk_tickets SET response_warning_sent = 1 WHERE ticket_id = ? AND response_warning_sent = 0', [$ticket['ticket_id']])) {
                $helpdesk->notifyDepartment($ticket, 'Helpdesk response SLA warning: '.$ticket['ticket_no'], 'The first response deadline is approaching.', false);
                $checked['warnings']++;
            }
            if (! $onHold && $activeStatus && ! $ticket['resolve_warning_sent'] && $activeElapsed >= $resolveDuration * .75 && $at < strtotime((string) $ticket['resolve_due_at'])
                && Db::exec('UPDATE helpdesk_tickets SET resolve_warning_sent = 1 WHERE ticket_id = ? AND resolve_warning_sent = 0', [$ticket['ticket_id']])) {
                $helpdesk->notifyDepartment($ticket, 'Helpdesk resolution SLA warning: '.$ticket['ticket_no'], 'The resolution deadline is approaching.', false);
                $checked['warnings']++;
            }
            $responseWasLate = $ticket['first_response_at'] ? strtotime((string) $ticket['first_response_at']) > strtotime((string) $ticket['response_due_at'])
                : ($activeStatus && $at > strtotime((string) $ticket['response_due_at']));
            $resolveWasLate = $ticket['resolved_at'] ? strtotime((string) $ticket['resolved_at']) > strtotime((string) $ticket['resolve_due_at'])
                : ($activeStatus && $at > strtotime((string) $ticket['resolve_due_at']));
            $responseBreach = $responseWasLate && empty($ticket['response_breached_at']);
            $resolveBreach = $resolveWasLate && empty($ticket['resolve_breached_at']);
            if (! $responseBreach && ! $resolveBreach) {
                continue;
            }
            $stamp = now()->format('Y-m-d H:i:s');
            $createdBreach = Db::tx(function () use ($ticket, $responseBreach, $resolveBreach, $stamp): bool {
                $sets = ['is_breached = 1'];
                $conditions = [];
                if ($responseBreach) {
                    $sets[] = 'response_breached_at = COALESCE(response_breached_at, ?)';
                    $conditions[] = 'response_breached_at IS NULL';
                }
                if ($resolveBreach) {
                    $sets[] = 'resolve_breached_at = COALESCE(resolve_breached_at, ?)';
                    $conditions[] = 'resolve_breached_at IS NULL';
                }
                $params = array_merge(array_fill(0, count($sets) - 1, $stamp), [$ticket['ticket_id']]);
                if (! Db::exec('UPDATE helpdesk_tickets SET '.implode(', ', $sets).' WHERE ticket_id = ? AND ('.implode(' OR ', $conditions).')', $params)) {
                    return false;
                }
                Db::exec("INSERT INTO helpdesk_history (history_id, ticket_id, actor_user_id, event_type, note) VALUES (?, ?, NULL, 'sla_breach', ?)", [(string) Str::uuid(), $ticket['ticket_id'],
                    $responseBreach && $resolveBreach ? 'Response and resolution SLA breached' : ($responseBreach ? 'Response SLA breached' : 'Resolution SLA breached')]);
                $this->audit->log('helpdesk.ticket.sla_breach', ['ticket_no' => $ticket['ticket_no'], 'response_breach' => $responseBreach, 'resolution_breach' => $resolveBreach]);

                return true;
            });
            if (! $createdBreach) {
                continue;
            }
            // Escalation: the department heads, and the assigned handler too.
            $text = 'Ticket "'.$ticket['title'].'" is past its '.($responseBreach && $resolveBreach ? 'response and resolution deadlines.' : ($responseBreach ? 'response deadline.' : 'resolution deadline.'));
            $this->notifier->permission('helpdesk.assign', $ticket['department_id'], 'helpdesk', (string) $ticket['ticket_id'], 'Helpdesk SLA breached: '.$ticket['ticket_no'], $text, ['scope' => 'department']);
            if ($ticket['assignee_user_id']) {
                $this->notifier->user('employee', (string) $ticket['assignee_user_id'], $ticket['department_id'], 'helpdesk', (string) $ticket['ticket_id'], 'Helpdesk SLA breached: '.$ticket['ticket_no'], $text, true, true);
            }
            if ($ticket['requester_user_id']) {
                $this->notifier->user('employee', (string) $ticket['requester_user_id'], $ticket['department_id'], 'helpdesk', (string) $ticket['ticket_id'], 'Helpdesk update: '.$ticket['ticket_no'],
                    'Your request is taking longer than its target service time.', false, false);
            }
            $checked['breaches']++;
        }

        return $checked;
    }
}
