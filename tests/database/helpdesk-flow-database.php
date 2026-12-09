<?php

/**
 * Helpdesk flow: create -> assign -> progress -> hold/resume -> resolve -> reopen/resolve/close.
 * Uses a transaction that is rolled back, including notifications and audit events.
 * Run with ATIERA_DB_TEST=1 php tests/database/helpdesk-flow-database.php against a migrated test database.
 */
require_once dirname(__DIR__) . '/support/database-test.php';
require_once APP_ROOT . '/app/Shared/Helpdesk/TicketService.php';
require_once APP_ROOT . '/app/Shared/Helpdesk/SlaService.php';

use Atiera\Shared\Helpdesk\SlaService;
use Atiera\Shared\Helpdesk\TicketService;

db_test_run('Helpdesk request flow', static function (): void {
    $tickets = new TicketService();
    $sla = new SlaService();
    $rules = $sla->rules();
    db_check(isset($rules['Urgent'], $rules['High'], $rules['Normal'], $rules['Low']), 'four priority SLA rules are seeded');
    $dates = $sla->dueDates('Urgent', '2026-12-09 10:00:00');
    db_check(strtotime($dates['response_due_at']) - strtotime('2026-12-09 10:00:00') === 3600, 'urgent response target is one hour');
    db_check(strtotime($dates['resolve_due_at']) - strtotime('2026-12-09 10:00:00') === 14400, 'urgent resolution target is four hours');
    $paused = $sla->resumeDates([
        'hold_started_at' => '2026-12-09 10:00:00', 'response_due_at' => '2026-12-09 11:00:00',
        'resolve_due_at' => '2026-12-09 14:00:00', 'paused_minutes' => 0,
    ], '2026-12-09 11:30:00');
    db_check($paused['held_minutes'] === 90 && $paused['paused_minutes'] === 90, 'hold duration rounds up to paused minutes');
    db_check(strtotime($paused['response_due_at']) - strtotime('2026-12-09 11:00:00') === 5400, 'response deadline moves by the held time');
    db_check(strtotime($paused['resolve_due_at']) - strtotime('2026-12-09 14:00:00') === 5400, 'resolution deadline moves by the held time');

    $requester = db_as('demo.employee');
    $handler = db_as('demo.manager');
    $departmentId = (string) $handler['department_id'];
    $tickets->categories(); // what the New request page does first: departments without a category get one
    $category = hr_one('SELECT category_id FROM helpdesk_categories WHERE department_id = ? AND is_active = 1 ORDER BY name LIMIT 1', [$departmentId]);
    db_check((bool) $category, 'the receiving department has an active request category');
    db_check(hr_scope('helpdesk.handle') === 'department', 'department manager receives department-scoped handling permission');

    db_as('demo.employee');
    $ticketId = $tickets->create([
        'department_id' => $departmentId, 'category_id' => $category['category_id'], 'priority' => 'Urgent',
        'title' => 'Database test request', 'description' => 'Temporary request for the helpdesk flow check', 'location' => 'Test location',
    ], null, $requester);
    $ticket = $tickets->find($ticketId);
    db_check($ticket['status'] === 'Open' && str_starts_with($ticket['ticket_no'], 'HD-'), 'new ticket gets its number and Open status');
    db_check(count($tickets->timeline($ticket, false)) === 1, 'creation is the first timeline event');

    db_as('demo.manager');
    $handler = hr_me();
    $ticket = $tickets->find($ticketId);
    db_check(!$tickets->canHandle($ticket) ? false : true, 'handler can access a ticket sent to their department');
    $otherDepartment = hr_val('SELECT department_id FROM departments WHERE department_id <> ? ORDER BY name LIMIT 1', [$departmentId]);
    db_check($otherDepartment !== null && !hr_can('helpdesk.handle', ['department_id' => $otherDepartment]), 'department scope blocks a different department queue');
    db_check(db_refuses(fn () => $tickets->changeStatus($ticket, 'Resolved', '', $handler)), 'invalid Open-to-Resolved transition is rejected');

    $tickets->assign($ticket, null, $handler);
    $ticket = $tickets->find($ticketId);
    db_check($ticket['status'] === 'Assigned' && $ticket['assigned_employee_id'] === $handler['employee_id'], 'handler can pick up an Open ticket');
    $tickets->changeStatus($ticket, 'In Progress', '', $handler);
    $ticket = $tickets->find($ticketId);
    db_check($ticket['status'] === 'In Progress' && $ticket['first_response_at'] !== null, 'first progress update records the first response');
    $tickets->comment($ticket, 'Department-only diagnostic note', true, $handler);
    $ticket = $tickets->find($ticketId);
    db_check(count($tickets->timeline($ticket, false)) === count($tickets->timeline($ticket, true)) - 1, 'requesters do not see internal notes');

    $tickets->changeStatus($ticket, 'On Hold', 'Waiting for a replacement part', $handler);
    $ticket = $tickets->find($ticketId);
    $holdStartedAt = date('Y-m-d H:i:s', time() - 5400);
    hr_exec('UPDATE helpdesk_tickets SET hold_started_at = ? WHERE ticket_id = ?', [$holdStartedAt, $ticketId]);
    $ticket = $tickets->find($ticketId);
    $responseDueBefore = strtotime($ticket['response_due_at']);
    $resolveDueBefore = strtotime($ticket['resolve_due_at']);
    $tickets->changeStatus($ticket, 'In Progress', 'Part received', $handler);
    $ticket = $tickets->find($ticketId);
    db_check((int) $ticket['paused_minutes'] >= 89, 'resuming adds the held minutes to the ticket');
    db_check(strtotime($ticket['response_due_at']) - $responseDueBefore === (int) $ticket['paused_minutes'] * 60, 'response deadline moves by the stored pause');
    db_check(strtotime($ticket['resolve_due_at']) - $resolveDueBefore === (int) $ticket['paused_minutes'] * 60, 'resolution deadline moves by the stored pause');

    $tickets->changeStatus($ticket, 'Resolved', 'Repair completed', $handler);
    db_as('demo.employee');
    $requester = hr_me();
    $ticket = $tickets->find($ticketId);
    $tickets->reopen($ticket, $requester);
    $ticket = $tickets->find($ticketId);
    db_check($ticket['status'] === 'In Progress', 'requester can reopen a resolved ticket');
    db_as('demo.manager');
    $handler = hr_me();
    $tickets->changeStatus($tickets->find($ticketId), 'Resolved', 'Repair verified', $handler);
    db_as('demo.employee');
    $tickets->confirm($tickets->find($ticketId), hr_me());
    db_check(hr_val('SELECT status FROM helpdesk_tickets WHERE ticket_id = ?', [$ticketId]) === 'Closed', 'requester confirmation closes the resolved ticket');

    $breachId = $tickets->create([
        'department_id' => $departmentId, 'category_id' => $category['category_id'], 'priority' => 'Low',
        'title' => 'Database test overdue request', 'description' => 'Temporary SLA breach fixture',
    ], null, $requester);
    hr_exec('UPDATE helpdesk_tickets SET created_at = DATE_SUB(NOW(), INTERVAL 2 DAY), response_due_at = DATE_SUB(NOW(), INTERVAL 1 DAY), resolve_due_at = DATE_SUB(NOW(), INTERVAL 1 HOUR) WHERE ticket_id = ?', [$breachId]);
    $sla->check();
    db_check((int) hr_val('SELECT is_breached FROM helpdesk_tickets WHERE ticket_id = ?', [$breachId]) === 1, 'overdue active tickets are flagged as breached');

    // Departments added after the migration still get a category, so every department can receive requests.
    $tickets->categories();
    db_check((int) hr_val('SELECT COUNT(*) FROM departments d WHERE NOT EXISTS (SELECT 1 FROM helpdesk_categories c WHERE c.department_id = d.department_id)') === 0, 'every department has a request category');

    // A plain employee may not take a room out of service from a helpdesk request.
    db_as('demo.employee');
    $requester = hr_me();
    $roomId = hr_val("SELECT room_id FROM hotel_rooms WHERE is_active = 1 AND housekeeping_status <> 'Out of order' LIMIT 1");
    if ($roomId) {
        db_check(db_refuses(fn () => $tickets->create([
            'department_id' => $departmentId, 'category_id' => $category['category_id'], 'priority' => 'Normal',
            'title' => 'Database test room request', 'description' => 'Temporary room fixture', 'room_id' => $roomId, 'mark_room_out_of_order' => '1',
        ], null, $requester)), 'an employee without housekeeping or room rights cannot mark a room Out of Order');
    }

    // Plain handlers pick up unassigned tickets themselves; only the assignee or a head moves a ticket along.
    $pickId = $tickets->create([
        'department_id' => $departmentId, 'category_id' => $category['category_id'], 'priority' => 'Normal',
        'title' => 'Database test pick-up request', 'description' => 'Temporary pick-up fixture',
    ], null, $requester);
    $tickets->assign($tickets->find($pickId), (string) $requester['employee_id'], $requester);
    db_check(hr_val('SELECT assigned_employee_id FROM helpdesk_tickets WHERE ticket_id = ?', [$pickId]) === $requester['employee_id'], 'a handler can pick up an unassigned ticket by choosing themselves');

    db_as('demo.manager');
    $handler = hr_me();
    $tickets->assign($tickets->find($pickId), (string) $handler['employee_id'], $handler);
    db_check(hr_val('SELECT assigned_employee_id FROM helpdesk_tickets WHERE ticket_id = ?', [$pickId]) === $handler['employee_id'], 'a department head can reassign a ticket');

    db_as('demo.employee');
    $requester = hr_me();
    db_check(db_refuses(fn () => $tickets->assign($tickets->find($pickId), null, $requester)), 'a plain handler cannot take over a ticket assigned to someone else');
    db_check(db_refuses(fn () => $tickets->changeStatus($tickets->find($pickId), 'In Progress', '', $requester)), 'only the assignee or a head can change the status');
    db_check(!in_array('Assigned', TicketService::nextStatuses('Open'), true), 'a ticket becomes Assigned only through an assignment');
});
