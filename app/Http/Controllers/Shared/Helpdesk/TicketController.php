<?php

use Atiera\Shared\Helpdesk\TicketService;

require_once APP_ROOT . '/app/System/hr.php';
$helpdesk = new TicketService();
try {
    $ticket = $helpdesk->requireVisible(hr_get('id'));
} catch (RuntimeException $error) {
    http_response_code(404);
    exit('Ticket not found.');
}
$me = hr_me();
$isRequester = $ticket['requester_user_id'] === $me['user_id'];
$isHandler = $helpdesk->canHandle($ticket);

if (hr_get('file') === 'photo') {
    if (!$ticket['attachment_path']) {
        http_response_code(404);
        exit('Photo not found.');
    }
    hr_send_private_file($ticket['attachment_path'], $ticket['ticket_no'] . '-photo');
}

if (hr_is_post()) {
    hr_csrf_check();
    try {
        switch (hr_in('action')) {
            case 'assign':
                $helpdesk->assign($ticket, hr_in('employee_id') ?: null, $me);
                hr_flash('success', 'Ticket assignment updated.');
                break;
            case 'status':
                $helpdesk->changeStatus($ticket, hr_in('status'), hr_in('status_note'), $me);
                hr_flash('success', 'Ticket status updated.');
                break;
            case 'comment':
                $helpdesk->comment($ticket, (string) ($_POST['comment'] ?? ''), hr_in('internal') === '1', $me);
                hr_flash('success', hr_in('internal') === '1' ? 'Internal note saved.' : 'Comment posted.');
                break;
            case 'cancel':
                $helpdesk->cancel($ticket, $me);
                hr_flash('info', 'Ticket cancelled.');
                break;
            case 'confirm':
                $helpdesk->confirm($ticket, $me);
                hr_flash('success', 'Resolution confirmed. The ticket is closed.');
                break;
            case 'reopen':
                $helpdesk->reopen($ticket, $me);
                hr_flash('info', 'Ticket reopened and sent back to the department.');
                break;
            default:
                throw new RuntimeException('Choose a valid ticket action.');
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self(['id' => $ticket['ticket_id']]));
}

$timeline = $helpdesk->timeline($ticket, $isHandler);
$purchaseRequest = $helpdesk->linkedPurchaseRequest($ticket['ticket_id']);
$stockRequest = $helpdesk->linkedStockRequest($ticket['ticket_id']);
$canViewPurchaseRequest = $purchaseRequest && (
    hr_can('purchase.request', ['department_id' => $purchaseRequest['department_id'], 'employee_id' => $purchaseRequest['employee_id']])
    || hr_can('purchase.approve', ['department_id' => $purchaseRequest['department_id'], 'employee_id' => $purchaseRequest['employee_id']])
    || hr_can('budget.check') || hr_can('purchase.order')
);
$canViewStockRequest = $stockRequest && (
    hr_can('inventory.request', ['department_id' => $stockRequest['department_id'], 'employee_id' => $stockRequest['employee_id']])
    || hr_can('inventory.manage')
);
if (!$canViewPurchaseRequest) {
    $purchaseRequest = null;
}
if (!$canViewStockRequest) {
    $stockRequest = null;
}
$canCreatePurchaseRequest = hr_can('purchase.request', ['department_id' => $ticket['department_id'], 'employee_id' => $me['employee_id']]);
$canCreateStockRequest = hr_can('inventory.request', ['department_id' => $ticket['department_id'], 'employee_id' => $me['employee_id']]);
$resourceRequest = (bool) preg_match('/supply|supplies|stock|purchase|material|part/i', $ticket['title'] . ' ' . $ticket['category_name']) || (float) ($ticket['estimated_cost'] ?? 0) > 0;
$canAssign = $isHandler && $helpdesk->canAssign($ticket);
// Without assignment permission a handler can only pick up a ticket nobody has yet.
$canPickUp = $isHandler && !$canAssign && $me['employee_id'] && empty($ticket['assigned_employee_id']);
$staff = $canAssign ? $helpdesk->staff($ticket['department_id']) : [];
$allowedStatuses = $isHandler && $helpdesk->canWork($ticket) ? TicketService::nextStatuses($ticket['status']) : [];
require APP_ROOT . '/resources/views/shared/helpdesk/ticket.php';
