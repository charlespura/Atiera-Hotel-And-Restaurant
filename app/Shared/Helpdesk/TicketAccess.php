<?php

namespace App\Shared\Helpdesk;

use App\Models\User;
use App\Support\Access;
use App\Support\Db;

/** Which helpdesk tickets a user may see (TicketService::requireVisible): the requester, its handlers and helpdesk admins. */
final class TicketAccess
{
    public function __construct(private Access $access) {}

    /**
     * The ticket when $user may see it, otherwise null.
     *
     * @return array<string, mixed>|null
     */
    public function visible(User $user, string $ticketId): ?array
    {
        $ticket = Db::one(
            'SELECT ticket_id, ticket_no, title, estimated_cost, department_id, requester_user_id, assigned_employee_id FROM helpdesk_tickets WHERE ticket_id = ?',
            [$ticketId],
        );
        if ($ticket === null) {
            return null;
        }

        return $ticket['requester_user_id'] === $user->user_id || $this->canHandle($user, $ticket) ? $ticket : null;
    }

    /**
     * TicketService::canHandle(): a handler for the ticket's department (or assigned to it), or a helpdesk admin.
     *
     * @param array<string, mixed> $ticket
     */
    public function canHandle(User $user, array $ticket): bool
    {
        return $this->access->can($user, 'helpdesk.handle', ['department_id' => $ticket['department_id'], 'employee_id' => $ticket['assigned_employee_id'] ?? null])
            || $this->access->can($user, 'helpdesk.admin');
    }
}
