<?php

namespace App\Shared\Helpdesk;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Files\UploadStore;
use App\Support\ListPage;
use App\Support\Me;
use App\Support\Notifications\Notifier;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Str;

/**
 * The helpdesk (legacy app/Shared/Helpdesk/TicketService.php): any staff member sends a request to a department; its
 * handlers assign, work and resolve it under the SLA; the requester confirms or reopens. A maintenance request can take
 * a hotel room out of order while it is worked on. RuleViolation messages are for the person; 403 aborts for access.
 *
 * @phpstan-import-type Listed from ListPage
 */
final class TicketService
{
    /** Open -> Assigned happens only through assign(), so an Assigned ticket always has a handler. */
    private const STATUS_TRANSITIONS = [
        'Assigned' => ['In Progress'],
        'In Progress' => ['On Hold', 'Resolved'],
        'On Hold' => ['In Progress', 'Resolved'],
    ];

    private const STATUS_ORDER = "CASE t.status WHEN 'Open' THEN 1 WHEN 'Assigned' THEN 2 WHEN 'In Progress' THEN 3 WHEN 'On Hold' THEN 4
                                  WHEN 'Resolved' THEN 5 WHEN 'Closed' THEN 6 WHEN 'Cancelled' THEN 7 ELSE 8 END";

    public function __construct(
        private Access $access,
        private SlaService $sla,
        private Notifier $notifier,
        private AuditTrail $audit,
        private UploadStore $uploads,
    ) {}

    /** @return list<string> the statuses a ticket in $status may move to with changeStatus() */
    public static function nextStatuses(string $status): array
    {
        return self::STATUS_TRANSITIONS[$status] ?? [];
    }

    private function now(): string
    {
        return now()->format('Y-m-d H:i:s');
    }

    /** @return list<array<string, mixed>> */
    public function departments(): array
    {
        return Db::all('SELECT department_id, name FROM departments ORDER BY name');
    }

    /** @return list<array<string, mixed>> */
    public function categories(?string $departmentId = null, bool $activeOnly = true): array
    {
        $this->ensureDefaultCategories();
        $where = [];
        $params = [];
        if ($departmentId !== null && $departmentId !== '') {
            $where[] = 'c.department_id = ?';
            $params[] = $departmentId;
        }
        if ($activeOnly) {
            $where[] = 'c.is_active = 1';
        }

        return Db::all('SELECT c.*, d.name AS department_name FROM helpdesk_categories c JOIN departments d ON d.department_id = c.department_id'
            .($where ? ' WHERE '.implode(' AND ', $where) : '').' ORDER BY d.name, c.name', $params);
    }

    /** @return list<array<string, mixed>> active staff of a department, for assigning */
    public function staff(string $departmentId): array
    {
        return Db::all("SELECT e.employee_id, e.user_id, CONCAT(e.first_name, ' ', e.last_name) AS name
                          FROM employees e JOIN users u ON u.user_id = e.user_id AND u.is_active = 1
                         WHERE e.department_id = ? AND e.status IN (1, 2) ORDER BY e.last_name, e.first_name", [$departmentId]);
    }

    /** @return list<array<string, mixed>> */
    public function rooms(): array
    {
        return Db::all('SELECT room_id, room_no, housekeeping_status FROM hotel_rooms WHERE is_active = 1 ORDER BY room_no');
    }

    public function canMarkRoomOutOfOrder(User $user): bool
    {
        return $this->access->can($user, 'housekeeping.manage') || $this->access->can($user, 'room.manage');
    }

    /** @param array<string, mixed> $input */
    public function create(User $user, array $input, ?UploadedFile $photo): string
    {
        abort_unless($this->access->can($user, 'helpdesk.create'), 403);
        $me = Me::of($user);
        $in = static fn (string $key): string => trim((string) ($input[$key] ?? ''));
        [$departmentId, $categoryId, $priority, $title, $description, $location, $estimatedCostInput, $roomId, $lostItemId] = array_map($in,
            ['department_id', 'category_id', 'priority', 'title', 'description', 'location', 'estimated_cost', 'room_id', 'lost_item_id']);
        $markRoomOutOfOrder = ($input['mark_room_out_of_order'] ?? '') === '1';
        if ($departmentId === '' || $categoryId === '' || $title === '' || $description === '' || mb_strlen($title) > 200 || mb_strlen($description) > 12000 || mb_strlen($location) > 160) {
            throw new RuleViolation(__('Choose a department and category, and enter a title and a description of up to 12,000 characters.'));
        }
        if (! in_array($priority, SlaService::PRIORITIES, true)) {
            throw new RuleViolation(__('Choose a valid priority.'));
        }
        if ($estimatedCostInput !== '' && (! is_numeric($estimatedCostInput) || (float) $estimatedCostInput < 0 || (float) $estimatedCostInput > 9999999999.99)) {
            throw new RuleViolation(__('Enter an estimated cost from 0 to 9,999,999,999.99.'));
        }
        $estimatedCost = $estimatedCostInput === '' ? null : round((float) $estimatedCostInput, 2);
        if (! Db::one('SELECT category_id FROM helpdesk_categories WHERE category_id = ? AND department_id = ? AND is_active = 1', [$categoryId, $departmentId])
            || ! Db::val('SELECT 1 FROM departments WHERE department_id = ?', [$departmentId])) {
            throw new RuleViolation(__('Choose an active category in the selected department.'));
        }
        if ($markRoomOutOfOrder && $roomId === '') {
            throw new RuleViolation(__('Choose a hotel room before marking it Out of Order.'));
        }
        // Taking a room out of service also takes it off confirmed reservations: the same people as on Rooms and Housekeeping.
        if ($markRoomOutOfOrder && ! $this->canMarkRoomOutOfOrder($user)) {
            throw new RuleViolation(__('Only housekeeping or room managers can mark a room Out of Order. Send the request without it and the department will decide.'));
        }
        $room = $roomId !== '' ? Db::one('SELECT room_id, room_no FROM hotel_rooms WHERE room_id = ? AND is_active = 1', [$roomId]) : null;
        if ($roomId !== '' && ! $room) {
            throw new RuleViolation(__('Choose an active hotel room.'));
        }
        $lostItem = null;
        if ($lostItemId !== '') {
            abort_unless($this->access->can($user, 'lostfound.manage'), 403);
            $lostItem = Db::one('SELECT item_id, tag_no FROM lost_items WHERE item_id = ?', [$lostItemId]);
            if (! $lostItem) {
                throw new RuleViolation(__('The linked Lost & Found item could not be found.'));
            }
        }
        if ($room && $location === '') {
            $location = 'Room '.$room['room_no'];
        }
        $attachment = $photo ? $this->uploads->store($photo, 'helpdesk', ['jpg', 'jpeg', 'png'], 5242880) : null;
        $id = (string) Str::uuid();
        $number = 'HD-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(3)));
        $due = $this->sla->dueDates($priority);
        Db::tx(function () use ($id, $number, $departmentId, $categoryId, $priority, $title, $description, $location, $estimatedCost, $roomId, $lostItemId, $lostItem, $markRoomOutOfOrder, $attachment, $due, $me): void {
            $previousStatus = null;
            $previousNote = null;
            if ($roomId !== '') {
                $room = LaravelDB::table('hotel_rooms')->where('room_id', $roomId)->where('is_active', 1)->lockForUpdate()->first();
                if (! $room) {
                    throw new RuleViolation(__('Choose an active hotel room.'));
                }
                if ($markRoomOutOfOrder) {
                    if ($room->housekeeping_status === 'Out of order') {
                        throw new RuleViolation(__('This room is already Out of Order.'));
                    }
                    if (Db::val("SELECT 1 FROM hotel_reservations WHERE room_id = ? AND status = 'Checked in' LIMIT 1", [$roomId])) {
                        throw new RuleViolation(__('A guest is in this room. Move the guest at the front desk before marking it Out of Order.'));
                    }
                    $previousStatus = $room->housekeeping_status;
                    $previousNote = $room->status_note;
                    Db::exec("UPDATE hotel_rooms SET housekeeping_status = 'Out of order', status_note = ? WHERE room_id = ?", ['Helpdesk '.$number.': '.mb_substr($title, 0, 200), $roomId]);
                    $futureBookings = (int) Db::val("SELECT COUNT(*) FROM hotel_reservations WHERE room_id = ? AND status = 'Confirmed'", [$roomId]);
                    if ($futureBookings) {
                        Db::exec("UPDATE hotel_reservations SET room_id = NULL WHERE room_id = ? AND status = 'Confirmed'", [$roomId]);
                        $this->notifier->permission('reservation.manage', null, 'hotel_reservations', $roomId, 'Room '.$room->room_no.' out of order',
                            $futureBookings.' confirmed reservation(s) need a room assignment. '.$title);
                    }
                }
            }
            Db::exec('INSERT INTO helpdesk_tickets (ticket_id, ticket_no, requester_user_id, requester_employee_id, department_id, category_id, priority, title, description, estimated_cost,
                                                    location, room_id, lost_item_id, room_previous_status, room_previous_note, attachment_path, response_due_at, resolve_due_at)
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$id, $number, $me['user_id'], $me['employee_id'] ?: null, $departmentId, $categoryId, $priority,
                $title, $description, $estimatedCost, $location ?: null, $roomId ?: null, $lostItemId ?: null, $previousStatus, $previousNote, $attachment, $due['response_due_at'], $due['resolve_due_at']]);
            $this->history($id, $me['user_id'], 'created', null, $number, null, false);
            if ($lostItem) {
                $this->history($id, $me['user_id'], 'lost_item', null, $lostItem['tag_no'], 'Helpdesk request linked to Lost & Found item '.$lostItem['tag_no'].'.', false);
                $this->audit->log('helpdesk.ticket.lost_item', ['ticket_no' => $number, 'tag_no' => $lostItem['tag_no']]);
            }
            if ($previousStatus !== null) {
                $this->history($id, $me['user_id'], 'room', null, 'Out of order', 'Room marked Out of Order while this request is active.', false);
                $this->audit->log('helpdesk.room.out_of_order', ['ticket_no' => $number, 'room_id' => $roomId]);
            }
            $this->audit->log('helpdesk.ticket.create', ['ticket_no' => $number, 'department_id' => $departmentId, 'priority' => $priority]);
            $this->notifier->permission('helpdesk.handle', $departmentId, 'helpdesk', $id, 'New helpdesk request: '.$number, $title, ['scope' => 'department']);
        });

        return $id;
    }

    /** @return array<string, mixed>|null */
    public function find(string $ticketId): ?array
    {
        return Db::one("SELECT t.*, d.name AS department_name, c.name AS category_name,
                               CONCAT(re.first_name, ' ', re.last_name) AS requester_name,
                               CONCAT(ae.first_name, ' ', ae.last_name) AS assignee_name, ae.user_id AS assignee_user_id, rm.room_no, li.tag_no AS lost_item_tag
                          FROM helpdesk_tickets t
                          JOIN departments d ON d.department_id = t.department_id
                          JOIN helpdesk_categories c ON c.category_id = t.category_id
                          LEFT JOIN employees re ON re.employee_id = t.requester_employee_id
                          LEFT JOIN employees ae ON ae.employee_id = t.assigned_employee_id
                          LEFT JOIN hotel_rooms rm ON rm.room_id = t.room_id
                          LEFT JOIN lost_items li ON li.item_id = t.lost_item_id
                         WHERE t.ticket_id = ?", [$ticketId]);
    }

    /** @return array<string, mixed>|null the ticket when $user is its requester, a handler or a helpdesk admin */
    public function visible(User $user, string $ticketId): ?array
    {
        $ticket = $this->find($ticketId);

        return $ticket && ($ticket['requester_user_id'] === (string) $user->user_id || $this->canHandle($user, $ticket)) ? $ticket : null;
    }

    /** @return list<array<string, mixed>> */
    public function myTickets(string $userId): array
    {
        return Db::all('SELECT t.*, d.name AS department_name, c.name AS category_name FROM helpdesk_tickets t
                          JOIN departments d ON d.department_id = t.department_id JOIN helpdesk_categories c ON c.category_id = t.category_id
                         WHERE t.requester_user_id = ? ORDER BY t.created_at DESC LIMIT 300', [$userId]);
    }

    /** @return array<string, mixed>|null */
    public function linkedPurchaseRequest(string $ticketId): ?array
    {
        return Db::one('SELECT pr_id, pr_no, status, estimated_total, department_id, employee_id FROM purchase_requests WHERE helpdesk_ticket_id = ? ORDER BY created_at DESC LIMIT 1', [$ticketId]);
    }

    /** @return array<string, mixed>|null */
    public function linkedStockRequest(string $ticketId): ?array
    {
        return Db::one('SELECT request_id, request_no, status, department_id, employee_id FROM stock_requests WHERE helpdesk_ticket_id = ? ORDER BY created_at DESC LIMIT 1', [$ticketId]);
    }

    /** @return Listed one page of the tickets in $user's queue (all, their department, or assigned to them) */
    public function queue(User $user, ListPage $list): array
    {
        $scope = $this->access->scope($user, 'helpdesk.handle');
        $admin = $this->access->can($user, 'helpdesk.admin');
        abort_if($scope === null && ! $admin, 403);
        $me = Me::of($user);
        if ($admin || $scope === 'all') {
            [$where, $params] = ['1 = 1', []];
        } elseif ($scope === 'department') {
            if ((string) ($me['department_id'] ?? '') === '') {
                return ['rows' => []] + $list->at(0);
            }
            [$where, $params] = ['t.department_id = ?', [(string) $me['department_id']]];
        } else {
            [$where, $params] = ['t.assigned_employee_id = ?', [(string) ($me['employee_id'] ?? '')]];
        }

        $requester = "CONCAT(e.first_name, ' ', e.last_name)";
        $assignee = "CONCAT(a.first_name, ' ', a.last_name)";

        return $list->read(
            "t.*, d.name AS department_name, c.name AS category_name, $requester AS requester_name, $assignee AS assignee_name",
            'helpdesk_tickets t JOIN departments d ON d.department_id = t.department_id
             JOIN helpdesk_categories c ON c.category_id = t.category_id
             LEFT JOIN employees e ON e.employee_id = t.requester_employee_id
             LEFT JOIN employees a ON a.employee_id = t.assigned_employee_id',
            $where, $params, self::STATUS_ORDER.", CASE WHEN t.priority = 'Urgent' THEN 0 ELSE 1 END, t.created_at, t.ticket_no",
            ['t.ticket_no', 't.title', 'd.name', 'c.name', $requester, $assignee, 't.status', 't.priority'],
        );
    }

    /** @param array<string, mixed> $ticket */
    public function assign(User $user, array $ticket, ?string $employeeId): void
    {
        $this->assertHandler($user, $ticket);
        $me = Me::of($user);
        if (! in_array($ticket['status'], ['Open', 'Assigned'], true)) {
            throw new RuleViolation(__('Only Open or Assigned tickets can be assigned.'));
        }
        $myEmployeeId = (string) ($me['employee_id'] ?? '');
        if ($employeeId === null || $employeeId === '') {
            $employeeId = $myEmployeeId;
            if ($employeeId === '') {
                throw new RuleViolation(__('Your account is not linked to an employee record.'));
            }
        }
        if (! $this->canAssign($user, $ticket)) {
            // Without assignment permission a handler may only pick up an unassigned ticket for themselves.
            if ($employeeId !== $myEmployeeId) {
                throw new RuleViolation(__('You need assignment permission to choose another staff member.'));
            }
            if (! empty($ticket['assigned_employee_id']) && $ticket['assigned_employee_id'] !== $myEmployeeId) {
                throw new RuleViolation(__('This ticket is already assigned. Ask your department head to reassign it.'));
            }
        }
        $person = Db::one('SELECT e.employee_id, e.user_id FROM employees e JOIN users u ON u.user_id = e.user_id AND u.is_active = 1
                            WHERE e.employee_id = ? AND e.department_id = ? AND e.status IN (1, 2)', [$employeeId, $ticket['department_id']]);
        if (! $person) {
            throw new RuleViolation(__('Choose an active staff member from the receiving department.'));
        }
        $oldStatus = $ticket['status'];
        $newStatus = $oldStatus === 'Open' ? 'Assigned' : $oldStatus;
        if ($newStatus === $oldStatus && (string) $ticket['assigned_employee_id'] === (string) $person['employee_id']) {
            return;
        }
        Db::tx(function () use ($ticket, $person, $oldStatus, $newStatus, $me): void {
            $current = $ticket['assigned_employee_id'];
            $changed = Db::exec('UPDATE helpdesk_tickets SET assigned_employee_id = ?, status = ?, hold_started_at = NULL WHERE ticket_id = ? AND status = ?
                                   AND '.($current === null ? 'assigned_employee_id IS NULL' : 'assigned_employee_id = ?'),
                array_merge([$person['employee_id'], $newStatus, $ticket['ticket_id'], $oldStatus], $current === null ? [] : [$current]));
            if (! $changed) {
                throw new RuleViolation(__('This ticket changed while you were viewing it. Refresh and try again.'));
            }
            if ($oldStatus !== $newStatus) {
                $this->history($ticket['ticket_id'], $me['user_id'], 'status', $oldStatus, $newStatus, null, false);
            }
            $this->history($ticket['ticket_id'], $me['user_id'], 'assignment', $ticket['assigned_employee_id'], $person['employee_id'], null, false);
            $this->audit->log('helpdesk.ticket.assign', ['ticket_no' => $ticket['ticket_no'], 'employee_id' => $person['employee_id']], ['target_user_id' => $person['user_id']]);
            $this->notifier->user('employee', (string) $person['user_id'], $ticket['department_id'], 'helpdesk', (string) $ticket['ticket_id'], 'Ticket assigned: '.$ticket['ticket_no'], (string) $ticket['title']);
            if ($ticket['requester_user_id'] !== $person['user_id']) {
                $this->notifier->user('employee', (string) $ticket['requester_user_id'], $ticket['department_id'], 'helpdesk', (string) $ticket['ticket_id'], 'Helpdesk request assigned',
                    'Your request is assigned to a handler.');
            }
        });
    }

    /** @param array<string, mixed> $ticket */
    public function changeStatus(User $user, array $ticket, string $newStatus, string $note): void
    {
        $this->assertHandler($user, $ticket);
        $me = Me::of($user);
        if (! $this->canWork($user, $ticket)) {
            throw new RuleViolation(__('Only the assigned handler or a department head can update this ticket.'));
        }
        if (! in_array($newStatus, self::nextStatuses((string) $ticket['status']), true)) {
            throw new RuleViolation(__('That status change is not allowed. Follow the ticket workflow.'));
        }
        $note = trim($note);
        if (mb_strlen($note) > 2000) {
            throw new RuleViolation(__('The status note must be 2,000 characters or fewer.'));
        }
        Db::tx(function () use ($ticket, $newStatus, $note, $me): void {
            $now = $this->now();
            $sets = ['status = ?'];
            $params = [$newStatus];
            if ($newStatus === 'On Hold') {
                $sets[] = 'hold_started_at = ?';
                $params[] = $now;
            } elseif ($ticket['status'] === 'On Hold') {
                $dates = $this->sla->resumeDates($ticket, $now);
                array_push($sets, 'hold_started_at = NULL', 'paused_minutes = ?', 'response_due_at = ?', 'resolve_due_at = ?');
                array_push($params, $dates['paused_minutes'], $dates['response_due_at'], $dates['resolve_due_at']);
            }
            if ($newStatus === 'In Progress' && empty($ticket['first_response_at'])) {
                $sets[] = 'first_response_at = ?';
                $params[] = $now;
            }
            if ($newStatus === 'Resolved') {
                $sets[] = 'resolved_at = ?';
                $params[] = $now;
            }
            array_push($params, $ticket['ticket_id'], $ticket['status']);
            if (! Db::exec('UPDATE helpdesk_tickets SET '.implode(', ', $sets).' WHERE ticket_id = ? AND status = ?', $params)) {
                throw new RuleViolation(__('This ticket changed while you were viewing it. Refresh and try again.'));
            }
            if ($newStatus === 'Resolved') {
                $this->restoreRoom($ticket, $me['user_id']);
            }
            $this->history($ticket['ticket_id'], $me['user_id'], 'status', $ticket['status'], $newStatus, $note ?: null, false);
            $this->audit->log('helpdesk.ticket.status', ['ticket_no' => $ticket['ticket_no'], 'from' => $ticket['status'], 'to' => $newStatus]);
            $this->notifier->user('employee', (string) $ticket['requester_user_id'], $ticket['department_id'], 'helpdesk', (string) $ticket['ticket_id'], 'Helpdesk status: '.$ticket['ticket_no'],
                'Your request is now '.$newStatus.'.');
        });
    }

    /** @param array<string, mixed> $ticket */
    public function comment(User $user, array $ticket, string $body, bool $internal): void
    {
        $me = Me::of($user);
        $body = trim($body);
        if ($body === '' || mb_strlen($body) > 5000) {
            throw new RuleViolation(__('Enter a comment of up to 5,000 characters.'));
        }
        $handler = $this->canHandle($user, $ticket);
        $requester = $ticket['requester_user_id'] === $me['user_id'];
        abort_if(! $handler && ! $requester, 403);
        abort_if($internal && ! $handler, 403, 'Only the receiving department can write internal notes.');
        if (in_array($ticket['status'], ['Closed', 'Cancelled'], true)) {
            throw new RuleViolation(__('Closed or cancelled tickets cannot receive comments.'));
        }
        Db::tx(function () use ($ticket, $body, $internal, $handler, $requester, $me): void {
            $this->history($ticket['ticket_id'], $me['user_id'], $internal ? 'note' : 'comment', null, null, $body, $internal);
            if ($handler && ! $internal && empty($ticket['first_response_at'])) {
                Db::exec('UPDATE helpdesk_tickets SET first_response_at = ? WHERE ticket_id = ? AND first_response_at IS NULL', [$this->now(), $ticket['ticket_id']]);
            }
            $this->audit->log($internal ? 'helpdesk.ticket.note' : 'helpdesk.ticket.comment', ['ticket_no' => $ticket['ticket_no']]);
            if (! $internal && $handler) {
                $this->notifier->user('employee', (string) $ticket['requester_user_id'], $ticket['department_id'], 'helpdesk', (string) $ticket['ticket_id'], 'New comment: '.$ticket['ticket_no'],
                    mb_strimwidth($body, 0, 180, '…'));
            } elseif (! $internal && $requester) {
                $this->notifyDepartment($ticket, 'Requester replied: '.$ticket['ticket_no'], mb_strimwidth($body, 0, 180, '…'), true, $me['user_id']);
            }
        });
    }

    /** @param array<string, mixed> $ticket */
    public function cancel(User $user, array $ticket): void
    {
        $me = Me::of($user);
        if ($ticket['requester_user_id'] !== $me['user_id'] || $ticket['status'] !== 'Open') {
            throw new RuleViolation(__('You can cancel only your own Open tickets.'));
        }
        Db::tx(function () use ($ticket, $me): void {
            if (! Db::exec("UPDATE helpdesk_tickets SET status = 'Cancelled' WHERE ticket_id = ? AND status = 'Open'", [$ticket['ticket_id']])) {
                throw new RuleViolation(__('This ticket changed while you were viewing it. Refresh and try again.'));
            }
            $this->restoreRoom($ticket, $me['user_id']);
            $this->history($ticket['ticket_id'], $me['user_id'], 'status', 'Open', 'Cancelled', 'Cancelled by requester', false);
            $this->audit->log('helpdesk.ticket.cancel', ['ticket_no' => $ticket['ticket_no']]);
            $this->notifier->permission('helpdesk.handle', $ticket['department_id'], 'helpdesk', (string) $ticket['ticket_id'], 'Request cancelled: '.$ticket['ticket_no'],
                'The requester cancelled this Open ticket.', ['scope' => 'department', 'action' => false]);
        });
    }

    /** @param array<string, mixed> $ticket */
    public function confirm(User $user, array $ticket): void
    {
        $me = Me::of($user);
        if ($ticket['requester_user_id'] !== $me['user_id'] || $ticket['status'] !== 'Resolved') {
            throw new RuleViolation(__('Only the requester can confirm a Resolved ticket.'));
        }
        Db::tx(function () use ($ticket, $me): void {
            if (! Db::exec("UPDATE helpdesk_tickets SET status = 'Closed', closed_at = ? WHERE ticket_id = ? AND status = 'Resolved'", [$this->now(), $ticket['ticket_id']])) {
                throw new RuleViolation(__('This ticket changed while you were viewing it. Refresh and try again.'));
            }
            $this->history($ticket['ticket_id'], $me['user_id'], 'status', 'Resolved', 'Closed', 'Confirmed by requester', false);
            $this->audit->log('helpdesk.ticket.confirm', ['ticket_no' => $ticket['ticket_no']]);
            if ($ticket['assignee_user_id'] ?? null) {
                $this->notifier->user('employee', (string) $ticket['assignee_user_id'], $ticket['department_id'], 'helpdesk', (string) $ticket['ticket_id'], 'Ticket confirmed: '.$ticket['ticket_no'],
                    'The requester confirmed the resolution.');
            }
        });
    }

    /** @param array<string, mixed> $ticket */
    public function reopen(User $user, array $ticket): void
    {
        $me = Me::of($user);
        if ($ticket['requester_user_id'] !== $me['user_id'] || $ticket['status'] !== 'Resolved') {
            throw new RuleViolation(__('Only the requester can reopen a Resolved ticket.'));
        }
        Db::tx(function () use ($ticket, $me): void {
            if (! Db::exec("UPDATE helpdesk_tickets SET status = 'In Progress', resolved_at = NULL WHERE ticket_id = ? AND status = 'Resolved'", [$ticket['ticket_id']])) {
                throw new RuleViolation(__('This ticket changed while you were viewing it. Refresh and try again.'));
            }
            $this->markRoomOutOfOrderAgain($ticket, $me['user_id']);
            $this->history($ticket['ticket_id'], $me['user_id'], 'status', 'Resolved', 'In Progress', 'Reopened by requester', false);
            $this->audit->log('helpdesk.ticket.reopen', ['ticket_no' => $ticket['ticket_no']]);
            $this->notifyDepartment($ticket, 'Ticket reopened: '.$ticket['ticket_no'], 'The requester reopened this request.', true, $me['user_id']);
        });
    }

    /**
     * @param  array<string, mixed>  $ticket
     * @return list<array<string, mixed>>
     */
    public function timeline(array $ticket, bool $includeInternal): array
    {
        return Db::all("SELECT h.*, COALESCE(NULLIF(CONCAT(e.first_name, ' ', e.last_name), ' '), u.username, 'System') AS actor_name
                          FROM helpdesk_history h LEFT JOIN users u ON u.user_id = h.actor_user_id LEFT JOIN employees e ON e.user_id = h.actor_user_id
                         WHERE h.ticket_id = ?".($includeInternal ? '' : ' AND h.is_internal = 0').' ORDER BY h.created_at, h.history_id', [$ticket['ticket_id']]);
    }

    /** @param array<string, mixed> $ticket */
    public function assertHandler(User $user, array $ticket): void
    {
        abort_unless($this->canHandle($user, $ticket), 403, 'This ticket is outside your department queue.');
    }

    /** @param array<string, mixed> $ticket */
    public function canHandle(User $user, array $ticket): bool
    {
        return $this->access->can($user, 'helpdesk.handle', ['department_id' => $ticket['department_id'], 'employee_id' => $ticket['assigned_employee_id'] ?? null])
            || $this->access->can($user, 'helpdesk.admin');
    }

    /** @param array<string, mixed> $ticket department heads (and helpdesk admins) may assign and reassign tickets of the department */
    public function canAssign(User $user, array $ticket): bool
    {
        return $this->access->can($user, 'helpdesk.assign', ['department_id' => $ticket['department_id'], 'employee_id' => null]) || $this->access->can($user, 'helpdesk.admin');
    }

    /** @param array<string, mixed> $ticket moving a ticket along is for its assigned handler or someone who can assign it */
    public function canWork(User $user, array $ticket): bool
    {
        $mine = (string) (Me::of($user)['employee_id'] ?? '');

        return $this->canAssign($user, $ticket) || ($mine !== '' && (string) ($ticket['assigned_employee_id'] ?? '') === $mine && $this->canHandle($user, $ticket));
    }

    /**
     * Tells the receiving side about a ticket event: its assigned handler, or while nobody has it yet, the department
     * heads (helpdesk.assign). $actorUserId is not told about their own action.
     *
     * @param  array<string, mixed>  $ticket
     */
    public function notifyDepartment(array $ticket, string $title, string $message, bool $action = true, ?string $actorUserId = null): void
    {
        $assignee = $ticket['assignee_user_id'] ?? null;
        if (! $assignee && ! empty($ticket['assigned_employee_id'])) {
            $assignee = Db::val('SELECT user_id FROM employees WHERE employee_id = ?', [$ticket['assigned_employee_id']]);
        }
        if ($assignee) {
            if ((string) $assignee !== (string) $actorUserId) {
                $this->notifier->user('employee', (string) $assignee, $ticket['department_id'], 'helpdesk', (string) $ticket['ticket_id'], $title, $message, true, $action);
            }

            return;
        }
        $this->notifier->permission('helpdesk.assign', $ticket['department_id'], 'helpdesk', (string) $ticket['ticket_id'], $title, $message, ['scope' => 'department', 'action' => $action]);
    }

    /** Every department gets a "General request" category, also departments added later. */
    private function ensureDefaultCategories(): void
    {
        foreach (Db::all('SELECT d.department_id FROM departments d WHERE NOT EXISTS (SELECT 1 FROM helpdesk_categories c WHERE c.department_id = d.department_id)') as $department) {
            LaravelDB::table('helpdesk_categories')->insertOrIgnore(['category_id' => (string) Str::uuid(), 'department_id' => $department['department_id'], 'name' => 'General request']);
        }
    }

    public function saveCategory(User $user, ?string $id, string $departmentId, string $name, bool $active): void
    {
        abort_unless($this->access->can($user, 'helpdesk.admin'), 403);
        $name = trim($name);
        if ($departmentId === '' || $name === '' || mb_strlen($name) > 100) {
            throw new RuleViolation(__('Choose a department and enter a category name up to 100 characters.'));
        }
        if (! Db::val('SELECT 1 FROM departments WHERE department_id = ?', [$departmentId])) {
            throw new RuleViolation(__('Choose a valid department.'));
        }
        if ($id) {
            $current = Db::one('SELECT department_id FROM helpdesk_categories WHERE category_id = ?', [$id]);
            if (! $current) {
                throw new RuleViolation(__('Category not found.'));
            }
            if ($current['department_id'] !== $departmentId && Db::val('SELECT 1 FROM helpdesk_tickets WHERE category_id = ? LIMIT 1', [$id])) {
                throw new RuleViolation(__('A category already used by tickets cannot be moved to another department.'));
            }
            Db::exec('UPDATE helpdesk_categories SET department_id = ?, name = ?, is_active = ? WHERE category_id = ?', [$departmentId, $name, $active ? 1 : 0, $id]);
            $this->audit->log('helpdesk.category.update', ['category_id' => $id, 'name' => $name, 'department_id' => $departmentId]);
        } else {
            Db::exec('INSERT INTO helpdesk_categories (category_id, department_id, name, is_active) VALUES (?, ?, ?, ?)', [(string) Str::uuid(), $departmentId, $name, $active ? 1 : 0]);
            $this->audit->log('helpdesk.category.create', ['name' => $name, 'department_id' => $departmentId]);
        }
    }

    public function saveSla(User $user, string $priority, int $responseHours, int $resolveHours): void
    {
        abort_unless($this->access->can($user, 'helpdesk.admin'), 403);
        if (! in_array($priority, SlaService::PRIORITIES, true) || $responseHours < 1 || $responseHours > 720 || $resolveHours < $responseHours || $resolveHours > 2160) {
            throw new RuleViolation(__('Set response hours from 1 to 720 and resolution hours from response time up to 2,160.'));
        }
        LaravelDB::table('helpdesk_sla_rules')->updateOrInsert(['priority' => $priority], ['response_hours' => $responseHours, 'resolve_hours' => $resolveHours]);
        $this->audit->log('helpdesk.sla.update', ['priority' => $priority, 'response_hours' => $responseHours, 'resolve_hours' => $resolveHours]);
    }

    private function history(string $ticketId, ?string $actor, string $type, ?string $old, ?string $new, ?string $note, bool $internal): void
    {
        Db::exec('INSERT INTO helpdesk_history (history_id, ticket_id, actor_user_id, event_type, old_value, new_value, note, is_internal, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [(string) Str::uuid(), $ticketId, $actor ?: null, $type, $old, $new, $note, $internal ? 1 : 0, $this->now()]);
    }

    /** @param array<string, mixed> $ticket */
    private function restoreRoom(array $ticket, ?string $actorUserId): void
    {
        if (empty($ticket['room_id']) || empty($ticket['room_previous_status'])) {
            return;
        }
        $changed = Db::exec("UPDATE hotel_rooms SET housekeeping_status = ?, status_note = ? WHERE room_id = ? AND housekeeping_status = 'Out of order' AND status_note LIKE ?",
            [$ticket['room_previous_status'], $ticket['room_previous_note'] ?? null, $ticket['room_id'], 'Helpdesk '.$ticket['ticket_no'].':%']);
        if ($changed) {
            $this->history($ticket['ticket_id'], $actorUserId, 'room', 'Out of order', $ticket['room_previous_status'], 'Room '.($ticket['room_no'] ?? '').' returned to its previous status.', false);
            $this->audit->log('helpdesk.room.restore', ['ticket_no' => $ticket['ticket_no'], 'room' => $ticket['room_no'] ?? '']);
        }
    }

    /** @param array<string, mixed> $ticket */
    private function markRoomOutOfOrderAgain(array $ticket, ?string $actorUserId): void
    {
        if (empty($ticket['room_id']) || empty($ticket['room_previous_status'])) {
            return;
        }
        $room = LaravelDB::table('hotel_rooms')->where('room_id', $ticket['room_id'])->lockForUpdate()->first();
        if (! $room || $room->housekeeping_status === 'Out of order') {
            return;
        }
        if (Db::val("SELECT 1 FROM hotel_reservations WHERE room_id = ? AND status = 'Checked in' LIMIT 1", [$ticket['room_id']])) {
            throw new RuleViolation(__('A guest is currently in the room. Move the guest before reopening this maintenance ticket.'));
        }
        Db::exec('UPDATE helpdesk_tickets SET room_previous_status = ?, room_previous_note = ? WHERE ticket_id = ?', [$room->housekeeping_status, $room->status_note, $ticket['ticket_id']]);
        Db::exec("UPDATE hotel_rooms SET housekeeping_status = 'Out of order', status_note = ? WHERE room_id = ?", ['Helpdesk '.$ticket['ticket_no'].': '.mb_substr((string) $ticket['title'], 0, 200), $ticket['room_id']]);
        $this->history($ticket['ticket_id'], $actorUserId, 'room', $room->housekeeping_status, 'Out of order', 'Room placed Out of Order while the reopened request is worked on.', false);
        $this->audit->log('helpdesk.room.out_of_order', ['ticket_no' => $ticket['ticket_no'], 'room' => $room->room_no]);
    }
}
