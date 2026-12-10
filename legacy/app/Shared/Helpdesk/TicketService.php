<?php

namespace Atiera\Shared\Helpdesk;

use RuntimeException;

final class TicketService
{
    /** Open -> Assigned happens only through assign(), so an Assigned ticket always has a handler. */
    private const STATUS_TRANSITIONS = [
        'Assigned' => ['In Progress'],
        'In Progress' => ['On Hold', 'Resolved'],
        'On Hold' => ['In Progress', 'Resolved'],
    ];

    /** The statuses a ticket in $status may move to with changeStatus(). */
    public static function nextStatuses(string $status): array
    {
        return self::STATUS_TRANSITIONS[$status] ?? [];
    }

    public function __construct(private ?SlaService $sla = null)
    {
        $this->sla ??= new SlaService();
    }

    public function departments(): array
    {
        return hr_all('SELECT department_id, name FROM departments ORDER BY name');
    }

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
        return hr_all(
            'SELECT c.*, d.name AS department_name FROM helpdesk_categories c JOIN departments d ON d.department_id = c.department_id'
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY d.name, c.name',
            $params
        );
    }

    public function staff(string $departmentId): array
    {
        return hr_all("SELECT e.employee_id, e.user_id, CONCAT(e.first_name, ' ', e.last_name) AS name
            FROM employees e JOIN users u ON u.user_id = e.user_id AND u.is_active = 1
            WHERE e.department_id = ? AND e.status IN (1, 2) ORDER BY e.last_name, e.first_name", [$departmentId]);
    }

    public function rooms(): array
    {
        return hr_all('SELECT room_id, room_no, housekeeping_status FROM hotel_rooms WHERE is_active = 1 ORDER BY room_no');
    }

    public function create(array $input, ?array $upload, array $me): string
    {
        hr_require('helpdesk.create');
        $departmentId = trim((string) ($input['department_id'] ?? ''));
        $categoryId = trim((string) ($input['category_id'] ?? ''));
        $priority = trim((string) ($input['priority'] ?? ''));
        $title = trim((string) ($input['title'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        $location = trim((string) ($input['location'] ?? ''));
        $estimatedCostInput = trim((string) ($input['estimated_cost'] ?? ''));
        $roomId = trim((string) ($input['room_id'] ?? ''));
        $lostItemId = trim((string) ($input['lost_item_id'] ?? ''));
        $markRoomOutOfOrder = ($input['mark_room_out_of_order'] ?? '') === '1';
        if ($departmentId === '' || $categoryId === '' || $title === '' || $description === '' || mb_strlen($title) > 200 || mb_strlen($description) > 12000 || mb_strlen($location) > 160) {
            throw new RuntimeException('Choose a department and category, and enter a title and a description of up to 12,000 characters.');
        }
        if (!in_array($priority, SlaService::PRIORITIES, true)) {
            throw new RuntimeException('Choose a valid priority.');
        }
        if ($estimatedCostInput !== '' && (!is_numeric($estimatedCostInput) || (float) $estimatedCostInput < 0 || (float) $estimatedCostInput > 9999999999.99)) {
            throw new RuntimeException('Enter an estimated cost from 0 to 9,999,999,999.99.');
        }
        $estimatedCost = $estimatedCostInput === '' ? null : round((float) $estimatedCostInput, 2);
        $category = hr_one('SELECT category_id FROM helpdesk_categories WHERE category_id = ? AND department_id = ? AND is_active = 1', [$categoryId, $departmentId]);
        if (!$category || !hr_val('SELECT 1 FROM departments WHERE department_id = ?', [$departmentId])) {
            throw new RuntimeException('Choose an active category in the selected department.');
        }
        if ($markRoomOutOfOrder && $roomId === '') {
            throw new RuntimeException('Choose a hotel room before marking it Out of Order.');
        }
        // Taking a room out of service also takes it off confirmed reservations: the same people as on the Rooms
        // and Housekeeping pages may do it.
        if ($markRoomOutOfOrder && !self::canMarkRoomOutOfOrder()) {
            throw new RuntimeException('Only housekeeping or room managers can mark a room Out of Order. Send the request without it and the department will decide.');
        }
        $room = $roomId !== '' ? hr_one('SELECT room_id, room_no FROM hotel_rooms WHERE room_id = ? AND is_active = 1', [$roomId]) : null;
        if ($roomId !== '' && !$room) {
            throw new RuntimeException('Choose an active hotel room.');
        }
        $lostItem = null;
        if ($lostItemId !== '') {
            hr_require('lostfound.manage');
            $lostItem = hr_one('SELECT item_id, tag_no FROM lost_items WHERE item_id = ?', [$lostItemId]);
            if (!$lostItem) {
                throw new RuntimeException('The linked Lost & Found item could not be found.');
            }
        }
        if ($room && $location === '') {
            $location = 'Room ' . $room['room_no'];
        }
        $attachment = null;
        if (is_array($upload) && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $attachment = hr_store_upload($upload, 'helpdesk', ['jpg', 'jpeg', 'png'], 5242880);
        }
        $id = hr_uuid();
        $number = 'HD-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $due = $this->sla->dueDates($priority);
        hr_tx(function () use ($id, $number, $departmentId, $categoryId, $priority, $title, $description, $location, $estimatedCost, $roomId, $lostItemId, $lostItem, $markRoomOutOfOrder, $attachment, $due, $me): void {
            $roomPreviousStatus = null;
            $roomPreviousNote = null;
            if ($roomId !== '') {
                $room = hr_one('SELECT * FROM hotel_rooms WHERE room_id = ? AND is_active = 1 FOR UPDATE', [$roomId]);
                if (!$room) {
                    throw new RuntimeException('Choose an active hotel room.');
                }
                if ($markRoomOutOfOrder) {
                    if ($room['housekeeping_status'] === 'Out of order') {
                        throw new RuntimeException('This room is already Out of Order.');
                    }
                    if (hr_val("SELECT 1 FROM hotel_reservations WHERE room_id = ? AND status = 'Checked in' LIMIT 1", [$roomId])) {
                        throw new RuntimeException('A guest is in this room. Move the guest at the front desk before marking it Out of Order.');
                    }
                    $roomPreviousStatus = $room['housekeeping_status'];
                    $roomPreviousNote = $room['status_note'];
                    hr_exec("UPDATE hotel_rooms SET housekeeping_status = 'Out of order', status_note = ? WHERE room_id = ?", ['Helpdesk ' . $number . ': ' . mb_substr($title, 0, 200), $roomId]);
                    $futureBookings = (int) hr_val("SELECT COUNT(*) FROM hotel_reservations WHERE room_id = ? AND status = 'Confirmed'", [$roomId]);
                    if ($futureBookings) {
                        hr_exec("UPDATE hotel_reservations SET room_id = NULL WHERE room_id = ? AND status = 'Confirmed'", [$roomId]);
                        hr_notify_permission('reservation.manage', null, 'hotel_reservations', $roomId, 'Room ' . $room['room_no'] . ' out of order', $futureBookings . ' confirmed reservation(s) need a room assignment. ' . $title);
                    }
                }
            }
            hr_exec(
                'INSERT INTO helpdesk_tickets (ticket_id, ticket_no, requester_user_id, requester_employee_id, department_id, category_id, priority, title, description, estimated_cost, location, room_id, lost_item_id, room_previous_status, room_previous_note, attachment_path, response_due_at, resolve_due_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $number, $me['user_id'], $me['employee_id'] ?: null, $departmentId, $categoryId, $priority, $title, $description, $estimatedCost, $location ?: null, $roomId ?: null, $lostItemId ?: null, $roomPreviousStatus, $roomPreviousNote, $attachment, $due['response_due_at'], $due['resolve_due_at']]
            );
            $this->history($id, $me['user_id'], 'created', null, $number, null, false);
            if ($lostItem) {
                $this->history($id, $me['user_id'], 'lost_item', null, $lostItem['tag_no'], 'Helpdesk request linked to Lost & Found item ' . $lostItem['tag_no'] . '.', false);
                hr_audit('helpdesk.ticket.lost_item', ['ticket_no' => $number, 'tag_no' => $lostItem['tag_no']]);
            }
            if ($roomPreviousStatus !== null) {
                $this->history($id, $me['user_id'], 'room', null, 'Out of order', 'Room marked Out of Order while this request is active.', false);
                hr_audit('helpdesk.room.out_of_order', ['ticket_no' => $number, 'room_id' => $roomId]);
            }
            hr_audit('helpdesk.ticket.create', ['ticket_no' => $number, 'department_id' => $departmentId, 'priority' => $priority]);
            hr_notify_permission('helpdesk.handle', $departmentId, 'helpdesk', $id, 'New helpdesk request: ' . $number, $title, ['scope' => 'department']);
        });
        return $id;
    }

    public function find(string $ticketId): ?array
    {
        return hr_one("SELECT t.*, d.name AS department_name, c.name AS category_name,
                CONCAT(re.first_name, ' ', re.last_name) AS requester_name,
                CONCAT(ae.first_name, ' ', ae.last_name) AS assignee_name, ae.user_id AS assignee_user_id, rm.room_no,
                li.tag_no AS lost_item_tag
            FROM helpdesk_tickets t
            JOIN departments d ON d.department_id = t.department_id
            JOIN helpdesk_categories c ON c.category_id = t.category_id
            LEFT JOIN employees re ON re.employee_id = t.requester_employee_id
            LEFT JOIN employees ae ON ae.employee_id = t.assigned_employee_id
            LEFT JOIN hotel_rooms rm ON rm.room_id = t.room_id
            LEFT JOIN lost_items li ON li.item_id = t.lost_item_id
            WHERE t.ticket_id = ?", [$ticketId]);
    }

    public function requireVisible(string $ticketId): array
    {
        $ticket = $this->find($ticketId);
        if (!$ticket) {
            throw new RuntimeException('Ticket not found.');
        }
        $owner = $ticket['requester_user_id'] === ($_SESSION['user_id'] ?? null);
        $handler = $this->canHandle($ticket);
        $admin = hr_can('helpdesk.admin');
        if (!$owner && !$handler && !$admin) {
            hr_forbidden();
        }
        return $ticket;
    }

    public function myTickets(string $userId): array
    {
        return hr_all("SELECT t.*, d.name AS department_name, c.name AS category_name FROM helpdesk_tickets t
            JOIN departments d ON d.department_id = t.department_id JOIN helpdesk_categories c ON c.category_id = t.category_id
            WHERE t.requester_user_id = ? ORDER BY t.created_at DESC LIMIT 300", [$userId]);
    }

    public function linkedPurchaseRequest(string $ticketId): ?array
    {
        return hr_one('SELECT pr_id, pr_no, status, estimated_total, department_id, employee_id FROM purchase_requests WHERE helpdesk_ticket_id = ? ORDER BY created_at DESC LIMIT 1', [$ticketId]);
    }

    public function linkedStockRequest(string $ticketId): ?array
    {
        return hr_one('SELECT request_id, request_no, status, department_id, employee_id FROM stock_requests WHERE helpdesk_ticket_id = ? ORDER BY created_at DESC LIMIT 1', [$ticketId]);
    }

    public function queue(): array
    {
        $scope = hr_scope('helpdesk.handle');
        if ($scope === null && !hr_can('helpdesk.admin')) {
            hr_forbidden();
        }
        if (hr_can('helpdesk.admin') || $scope === 'all') {
            $where = '';
            $params = [];
        } elseif ($scope === 'department') {
            $departmentId = (string) ($_SESSION['department_id'] ?? '');
            if ($departmentId === '') {
                return [];
            }
            $where = ' WHERE t.department_id = ?';
            $params = [$departmentId];
        } else {
            $where = ' WHERE t.assigned_employee_id = ?';
            $params = [(string) ($_SESSION['employee_id'] ?? '')];
        }
        return hr_all("SELECT t.*, d.name AS department_name, c.name AS category_name,
                CONCAT(e.first_name, ' ', e.last_name) AS requester_name, CONCAT(a.first_name, ' ', a.last_name) AS assignee_name
            FROM helpdesk_tickets t JOIN departments d ON d.department_id = t.department_id
            JOIN helpdesk_categories c ON c.category_id = t.category_id
            LEFT JOIN employees e ON e.employee_id = t.requester_employee_id
            LEFT JOIN employees a ON a.employee_id = t.assigned_employee_id
            $where ORDER BY FIELD(t.status, 'Open', 'Assigned', 'In Progress', 'On Hold', 'Resolved', 'Closed', 'Cancelled'), t.priority = 'Urgent' DESC, t.created_at", $params);
    }

    public function assign(array $ticket, ?string $employeeId, array $me): void
    {
        $this->assertHandler($ticket);
        if (!in_array($ticket['status'], ['Open', 'Assigned'], true)) {
            throw new RuntimeException('Only Open or Assigned tickets can be assigned.');
        }
        $myEmployeeId = (string) ($me['employee_id'] ?? '');
        if ($employeeId === null || $employeeId === '') {
            $employeeId = $myEmployeeId;
            if ($employeeId === '') {
                throw new RuntimeException('Your account is not linked to an employee record.');
            }
        }
        if (!$this->canAssign($ticket)) {
            // Without assignment permission a handler may only pick up an unassigned ticket for themselves.
            if ($employeeId !== $myEmployeeId) {
                throw new RuntimeException('You need assignment permission to choose another staff member.');
            }
            if (!empty($ticket['assigned_employee_id']) && $ticket['assigned_employee_id'] !== $myEmployeeId) {
                throw new RuntimeException('This ticket is already assigned. Ask your department head to reassign it.');
            }
        }
        $person = hr_one('SELECT e.employee_id, e.user_id FROM employees e JOIN users u ON u.user_id = e.user_id AND u.is_active = 1 WHERE e.employee_id = ? AND e.department_id = ? AND e.status IN (1, 2)', [$employeeId, $ticket['department_id']]);
        if (!$person) {
            throw new RuntimeException('Choose an active staff member from the receiving department.');
        }
        $oldStatus = $ticket['status'];
        $newStatus = $oldStatus === 'Open' ? 'Assigned' : $oldStatus;
        if ($newStatus === $oldStatus && (string) $ticket['assigned_employee_id'] === (string) $person['employee_id']) {
            return;
        }
        hr_tx(function () use ($ticket, $person, $oldStatus, $newStatus, $me): void {
            if (!hr_exec("UPDATE helpdesk_tickets SET assigned_employee_id = ?, status = ?, hold_started_at = NULL WHERE ticket_id = ? AND status = ? AND (assigned_employee_id <=> ?)", [$person['employee_id'], $newStatus, $ticket['ticket_id'], $oldStatus, $ticket['assigned_employee_id']])) {
                throw new RuntimeException('This ticket changed while you were viewing it. Refresh and try again.');
            }
            if ($oldStatus !== $newStatus) {
                $this->history($ticket['ticket_id'], $me['user_id'], 'status', $oldStatus, $newStatus, null, false);
            }
            $this->history($ticket['ticket_id'], $me['user_id'], 'assignment', $ticket['assigned_employee_id'], $person['employee_id'], null, false);
            hr_audit('helpdesk.ticket.assign', ['ticket_no' => $ticket['ticket_no'], 'employee_id' => $person['employee_id']], $person['user_id']);
            hr_notify('employee', $person['user_id'], $ticket['department_id'], 'helpdesk', $ticket['ticket_id'], 'Ticket assigned: ' . $ticket['ticket_no'], $ticket['title']);
            if ($ticket['requester_user_id'] !== $person['user_id']) {
                hr_notify('employee', $ticket['requester_user_id'], $ticket['department_id'], 'helpdesk', $ticket['ticket_id'], 'Helpdesk request assigned', 'Your request is assigned to a handler.');
            }
        });
    }

    public function changeStatus(array $ticket, string $newStatus, string $note, array $me): void
    {
        $this->assertHandler($ticket);
        if (!$this->canWork($ticket)) {
            throw new RuntimeException('Only the assigned handler or a department head can update this ticket.');
        }
        if (!in_array($newStatus, self::nextStatuses($ticket['status']), true)) {
            throw new RuntimeException('That status change is not allowed. Follow the ticket workflow.');
        }
        $note = trim($note);
        if (mb_strlen($note) > 2000) {
            throw new RuntimeException('The status note must be 2,000 characters or fewer.');
        }
        hr_tx(function () use ($ticket, $newStatus, $note, $me): void {
            $sql = 'UPDATE helpdesk_tickets SET status = ?';
            $params = [$newStatus];
            if ($newStatus === 'On Hold') {
                $sql .= ', hold_started_at = NOW()';
            } elseif ($ticket['status'] === 'On Hold') {
                $dates = $this->sla->resumeDates($ticket, date('Y-m-d H:i:s'));
                $sql .= ', hold_started_at = NULL, paused_minutes = ?, response_due_at = ?, resolve_due_at = ?';
                array_push($params, $dates['paused_minutes'], $dates['response_due_at'], $dates['resolve_due_at']);
            }
            if ($newStatus === 'In Progress' && empty($ticket['first_response_at'])) {
                $sql .= ', first_response_at = NOW()';
            }
            if ($newStatus === 'Resolved') {
                $sql .= ', resolved_at = NOW()';
            }
            $sql .= ' WHERE ticket_id = ?';
            $params[] = $ticket['ticket_id'];
            $params[] = $ticket['status'];
            $sql .= ' AND status = ?';
            if (!hr_exec($sql, $params)) {
                throw new RuntimeException('This ticket changed while you were viewing it. Refresh and try again.');
            }
            if ($newStatus === 'Resolved') {
                $this->restoreRoom($ticket, $me['user_id']);
            }
            $this->history($ticket['ticket_id'], $me['user_id'], 'status', $ticket['status'], $newStatus, $note ?: null, false);
            hr_audit('helpdesk.ticket.status', ['ticket_no' => $ticket['ticket_no'], 'from' => $ticket['status'], 'to' => $newStatus]);
            hr_notify('employee', $ticket['requester_user_id'], $ticket['department_id'], 'helpdesk', $ticket['ticket_id'], 'Helpdesk status: ' . $ticket['ticket_no'], 'Your request is now ' . $newStatus . '.');
        });
    }

    public function comment(array $ticket, string $body, bool $internal, array $me): void
    {
        $body = trim($body);
        if ($body === '' || mb_strlen($body) > 5000) {
            throw new RuntimeException('Enter a comment of up to 5,000 characters.');
        }
        $handler = $this->canHandle($ticket);
        $requester = $ticket['requester_user_id'] === $me['user_id'];
        if (!$handler && !$requester) {
            hr_forbidden();
        }
        if ($internal && !$handler) {
            hr_forbidden('Only the receiving department can write internal notes.');
        }
        if (in_array($ticket['status'], ['Closed', 'Cancelled'], true)) {
            throw new RuntimeException('Closed or cancelled tickets cannot receive comments.');
        }
        hr_tx(function () use ($ticket, $body, $internal, $handler, $requester, $me): void {
            $this->history($ticket['ticket_id'], $me['user_id'], $internal ? 'note' : 'comment', null, null, $body, $internal);
            if ($handler && !$internal && empty($ticket['first_response_at'])) {
                hr_exec('UPDATE helpdesk_tickets SET first_response_at = NOW() WHERE ticket_id = ? AND first_response_at IS NULL', [$ticket['ticket_id']]);
            }
            hr_audit($internal ? 'helpdesk.ticket.note' : 'helpdesk.ticket.comment', ['ticket_no' => $ticket['ticket_no']]);
            if (!$internal && $handler) {
                hr_notify('employee', $ticket['requester_user_id'], $ticket['department_id'], 'helpdesk', $ticket['ticket_id'], 'New comment: ' . $ticket['ticket_no'], mb_strimwidth($body, 0, 180, '…'));
            } elseif (!$internal && $requester) {
                $this->notifyDepartment($ticket, 'Requester replied: ' . $ticket['ticket_no'], mb_strimwidth($body, 0, 180, '…'));
            }
        });
    }

    public function cancel(array $ticket, array $me): void
    {
        if ($ticket['requester_user_id'] !== $me['user_id'] || $ticket['status'] !== 'Open') {
            throw new RuntimeException('You can cancel only your own Open tickets.');
        }
        hr_tx(function () use ($ticket, $me): void {
            if (!hr_exec("UPDATE helpdesk_tickets SET status = 'Cancelled' WHERE ticket_id = ? AND status = 'Open'", [$ticket['ticket_id']])) {
                throw new RuntimeException('This ticket changed while you were viewing it. Refresh and try again.');
            }
            $this->restoreRoom($ticket, $me['user_id']);
            $this->history($ticket['ticket_id'], $me['user_id'], 'status', 'Open', 'Cancelled', 'Cancelled by requester', false);
            hr_audit('helpdesk.ticket.cancel', ['ticket_no' => $ticket['ticket_no']]);
            hr_notify_permission('helpdesk.handle', $ticket['department_id'], 'helpdesk', $ticket['ticket_id'], 'Request cancelled: ' . $ticket['ticket_no'], 'The requester cancelled this Open ticket.', ['scope' => 'department', 'action' => false]);
        });
    }

    public function confirm(array $ticket, array $me): void
    {
        if ($ticket['requester_user_id'] !== $me['user_id'] || $ticket['status'] !== 'Resolved') {
            throw new RuntimeException('Only the requester can confirm a Resolved ticket.');
        }
        hr_tx(function () use ($ticket, $me): void {
            if (!hr_exec("UPDATE helpdesk_tickets SET status = 'Closed', closed_at = NOW() WHERE ticket_id = ? AND status = 'Resolved'", [$ticket['ticket_id']])) {
                throw new RuntimeException('This ticket changed while you were viewing it. Refresh and try again.');
            }
            $this->history($ticket['ticket_id'], $me['user_id'], 'status', 'Resolved', 'Closed', 'Confirmed by requester', false);
            hr_audit('helpdesk.ticket.confirm', ['ticket_no' => $ticket['ticket_no']]);
            if ($ticket['assignee_user_id'] ?? null) {
                hr_notify('employee', $ticket['assignee_user_id'], $ticket['department_id'], 'helpdesk', $ticket['ticket_id'], 'Ticket confirmed: ' . $ticket['ticket_no'], 'The requester confirmed the resolution.');
            }
        });
    }

    public function reopen(array $ticket, array $me): void
    {
        if ($ticket['requester_user_id'] !== $me['user_id'] || $ticket['status'] !== 'Resolved') {
            throw new RuntimeException('Only the requester can reopen a Resolved ticket.');
        }
        hr_tx(function () use ($ticket, $me): void {
            if (!hr_exec("UPDATE helpdesk_tickets SET status = 'In Progress', resolved_at = NULL WHERE ticket_id = ? AND status = 'Resolved'", [$ticket['ticket_id']])) {
                throw new RuntimeException('This ticket changed while you were viewing it. Refresh and try again.');
            }
            $this->markRoomOutOfOrderAgain($ticket, $me['user_id']);
            $this->history($ticket['ticket_id'], $me['user_id'], 'status', 'Resolved', 'In Progress', 'Reopened by requester', false);
            hr_audit('helpdesk.ticket.reopen', ['ticket_no' => $ticket['ticket_no']]);
            $this->notifyDepartment($ticket, 'Ticket reopened: ' . $ticket['ticket_no'], 'The requester reopened this request.');
        });
    }

    public function timeline(array $ticket, bool $includeInternal): array
    {
        return hr_all("SELECT h.*, COALESCE(NULLIF(CONCAT(e.first_name, ' ', e.last_name), ' '), u.username, 'System') AS actor_name
            FROM helpdesk_history h LEFT JOIN users u ON u.user_id = h.actor_user_id LEFT JOIN employees e ON e.user_id = h.actor_user_id
            WHERE h.ticket_id = ?" . ($includeInternal ? '' : ' AND h.is_internal = 0') . ' ORDER BY h.created_at, h.history_id', [$ticket['ticket_id']]);
    }

    public function assertHandler(array $ticket): void
    {
        if (!$this->canHandle($ticket)) {
            hr_forbidden('This ticket is outside your department queue.');
        }
    }

    public function canHandle(array $ticket): bool
    {
        return hr_can('helpdesk.handle', [
            'department_id' => $ticket['department_id'],
            'employee_id' => $ticket['assigned_employee_id'] ?? null,
        ]) || hr_can('helpdesk.admin');
    }

    /** Department heads (and helpdesk admins) may assign and reassign tickets of the department. */
    public function canAssign(array $ticket): bool
    {
        return hr_can('helpdesk.assign', ['department_id' => $ticket['department_id']]) || hr_can('helpdesk.admin');
    }

    /** Moving a ticket along is for its assigned handler or someone who can assign it. */
    public function canWork(array $ticket): bool
    {
        $mine = (string) ($_SESSION['employee_id'] ?? '');
        return $this->canAssign($ticket)
            || ($mine !== '' && (string) ($ticket['assigned_employee_id'] ?? '') === $mine && $this->canHandle($ticket));
    }

    public static function canMarkRoomOutOfOrder(): bool
    {
        return hr_can('housekeeping.manage') || hr_can('room.manage');
    }

    /**
     * Tells the receiving side about a ticket event: its assigned handler, or while nobody has it yet, the
     * department heads (helpdesk.assign), not every employee of the department.
     */
    public function notifyDepartment(array $ticket, string $title, string $message, bool $action = true): void
    {
        $assignee = $ticket['assignee_user_id'] ?? null;
        if (!$assignee && !empty($ticket['assigned_employee_id'])) {
            $assignee = hr_val('SELECT user_id FROM employees WHERE employee_id = ?', [$ticket['assigned_employee_id']]);
        }
        if ($assignee) {
            if ($assignee !== ($_SESSION['user_id'] ?? null)) {
                hr_notify('employee', $assignee, $ticket['department_id'], 'helpdesk', $ticket['ticket_id'], $title, $message, true, $action);
            }
            return;
        }
        hr_notify_permission('helpdesk.assign', $ticket['department_id'], 'helpdesk', $ticket['ticket_id'], $title, $message, ['scope' => 'department', 'action' => $action]);
    }

    /**
     * Every department gets a "General request" category, also departments added after the migration ran
     * (otherwise nobody could send that department a request until an admin adds a category).
     */
    private function ensureDefaultCategories(): void
    {
        hr_exec("INSERT IGNORE INTO helpdesk_categories (category_id, department_id, name)
            SELECT UUID(), d.department_id, 'General request' FROM departments d
            WHERE NOT EXISTS (SELECT 1 FROM helpdesk_categories c WHERE c.department_id = d.department_id)");
    }

    public function saveCategory(?string $id, string $departmentId, string $name, bool $active): void
    {
        hr_require('helpdesk.admin');
        $name = trim($name);
        if ($departmentId === '' || $name === '' || mb_strlen($name) > 100) {
            throw new RuntimeException('Choose a department and enter a category name up to 100 characters.');
        }
        if (!hr_val('SELECT 1 FROM departments WHERE department_id = ?', [$departmentId])) {
            throw new RuntimeException('Choose a valid department.');
        }
        if ($id) {
            $current = hr_one('SELECT department_id FROM helpdesk_categories WHERE category_id = ?', [$id]);
            if (!$current) {
                throw new RuntimeException('Category not found.');
            }
            if ($current['department_id'] !== $departmentId && hr_val('SELECT 1 FROM helpdesk_tickets WHERE category_id = ? LIMIT 1', [$id])) {
                throw new RuntimeException('A category already used by tickets cannot be moved to another department.');
            }
            hr_exec('UPDATE helpdesk_categories SET department_id = ?, name = ?, is_active = ? WHERE category_id = ?', [$departmentId, $name, $active ? 1 : 0, $id]);
            hr_audit('helpdesk.category.update', ['category_id' => $id, 'name' => $name, 'department_id' => $departmentId]);
        } else {
            hr_exec('INSERT INTO helpdesk_categories (category_id, department_id, name, is_active) VALUES (?, ?, ?, ?)', [hr_uuid(), $departmentId, $name, $active ? 1 : 0]);
            hr_audit('helpdesk.category.create', ['name' => $name, 'department_id' => $departmentId]);
        }
    }

    public function saveSla(string $priority, int $responseHours, int $resolveHours): void
    {
        hr_require('helpdesk.admin');
        if (!in_array($priority, SlaService::PRIORITIES, true) || $responseHours < 1 || $responseHours > 720 || $resolveHours < $responseHours || $resolveHours > 2160) {
            throw new RuntimeException('Set response hours from 1 to 720 and resolution hours from response time up to 2,160.');
        }
        hr_exec('INSERT INTO helpdesk_sla_rules (priority, response_hours, resolve_hours) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE response_hours = VALUES(response_hours), resolve_hours = VALUES(resolve_hours)', [$priority, $responseHours, $resolveHours]);
        hr_audit('helpdesk.sla.update', ['priority' => $priority, 'response_hours' => $responseHours, 'resolve_hours' => $resolveHours]);
    }

    private function history(string $ticketId, ?string $actor, string $type, ?string $old, ?string $new, ?string $note, bool $internal): void
    {
        hr_exec(
            'INSERT INTO helpdesk_history (history_id, ticket_id, actor_user_id, event_type, old_value, new_value, note, is_internal) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [hr_uuid(), $ticketId, $actor ?: null, $type, $old, $new, $note, $internal ? 1 : 0]
        );
    }

    private function restoreRoom(array $ticket, ?string $actorUserId): void
    {
        if (empty($ticket['room_id']) || empty($ticket['room_previous_status'])) {
            return;
        }
        $marker = 'Helpdesk ' . $ticket['ticket_no'] . ':';
        $changed = hr_exec(
            "UPDATE hotel_rooms SET housekeeping_status = ?, status_note = ? WHERE room_id = ? AND housekeeping_status = 'Out of order' AND status_note LIKE CONCAT(?, '%')",
            [$ticket['room_previous_status'], $ticket['room_previous_note'] ?? null, $ticket['room_id'], $marker]
        );
        if ($changed) {
            $this->history($ticket['ticket_id'], $actorUserId, 'room', 'Out of order', $ticket['room_previous_status'], 'Room ' . ($ticket['room_no'] ?? '') . ' returned to its previous status.', false);
            hr_audit('helpdesk.room.restore', ['ticket_no' => $ticket['ticket_no'], 'room' => $ticket['room_no'] ?? '']);
        }
    }

    private function markRoomOutOfOrderAgain(array $ticket, ?string $actorUserId): void
    {
        if (empty($ticket['room_id']) || empty($ticket['room_previous_status'])) {
            return;
        }
        $room = hr_one('SELECT * FROM hotel_rooms WHERE room_id = ? FOR UPDATE', [$ticket['room_id']]);
        if (!$room || $room['housekeeping_status'] === 'Out of order') {
            return;
        }
        if (hr_val("SELECT 1 FROM hotel_reservations WHERE room_id = ? AND status = 'Checked in' LIMIT 1", [$ticket['room_id']])) {
            throw new RuntimeException('A guest is currently in the room. Move the guest before reopening this maintenance ticket.');
        }
        hr_exec('UPDATE helpdesk_tickets SET room_previous_status = ?, room_previous_note = ? WHERE ticket_id = ?', [$room['housekeeping_status'], $room['status_note'], $ticket['ticket_id']]);
        hr_exec("UPDATE hotel_rooms SET housekeeping_status = 'Out of order', status_note = ? WHERE room_id = ?", ['Helpdesk ' . $ticket['ticket_no'] . ': ' . mb_substr($ticket['title'], 0, 200), $ticket['room_id']]);
        $this->history($ticket['ticket_id'], $actorUserId, 'room', $room['housekeeping_status'], 'Out of order', 'Room placed Out of Order while the reopened request is worked on.', false);
        hr_audit('helpdesk.room.out_of_order', ['ticket_no' => $ticket['ticket_no'], 'room' => $room['room_no']]);
    }
}
