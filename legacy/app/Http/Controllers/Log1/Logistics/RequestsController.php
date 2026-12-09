<?php

/**
 * LOG1 Purchase requests (PR), following the usual hotel process:
 *   1. A department (purchase.request) asks for items or services with estimated costs.
 *   2. The department head (purchase.approve, department scope) approves. Nobody approves their own PR.
 *   3. Finance (budget.check) checks the department's FIN budget per expense account. Within budget the PR
 *      is approved and the amount is committed. Over budget it is blocked; only a Finance Manager
 *      (budget.override) can approve it over budget, with a written reason.
 *   4. Procurement (purchase.order) gets quotations and creates the purchase order (orders.php).
 * (/log1/logistics/requests.php through public/router.php, which signs the user in first.)
 * The rules are in app/Log1/Logistics/RequestService.php; the page is resources/views/log1/logistics/requests.php.
 */

use Atiera\Log1\Logistics\RequestService;
use Atiera\Shared\Helpdesk\TicketService;

require_once APP_ROOT . '/app/Log1/log1.php';
hr_require_any('purchase.request', 'purchase.approve', 'budget.check', 'purchase.order');

$me = hr_me();
$year = (int) date('Y');

$requestService = new RequestService();
$helpdeskTicket = null;
if (hr_get('helpdesk_id') !== '' && hr_can('purchase.request')) {
    $helpdeskTicket = (new TicketService())->requireVisible(hr_get('helpdesk_id'));
    if (!hr_can('purchase.request', ['department_id' => $helpdeskTicket['department_id'], 'employee_id' => $me['employee_id']])) {
        hr_forbidden('You cannot raise a purchase request for this ticket department.');
    }
}

function pr_lines(string $id): array
{
    return (new RequestService())->lines($id);
}

function pr_visible(array $pr): bool
{
    return hr_can('purchase.request', hr_target($pr)) || hr_can('purchase.approve', hr_target($pr)) || hr_can('budget.check') || hr_can('purchase.order');
}

function pr_is_mine(array $pr, array $me): bool
{
    return RequestService::isMine($pr, $me);
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    try {
        if ($action === 'create') {
            hr_require('purchase.request');
            [$departmentId] = erp_department_for('purchase.request');
            $helpdeskTicketId = hr_in('helpdesk_ticket_id');
            $ticket = null;
            if ($helpdeskTicketId !== '') {
                $ticket = (new TicketService())->requireVisible($helpdeskTicketId);
                if ($departmentId !== $ticket['department_id'] || !hr_can('purchase.request', ['department_id' => $ticket['department_id'], 'employee_id' => $me['employee_id']])) {
                    throw new RuntimeException('Choose the ticket department for this purchase request.');
                }
            }
            [$id, $number] = $requestService->create($departmentId, hr_in('purpose'), hr_date_in('needed_by'), erp_rows('lines', ['item_id', 'description', 'unit', 'qty', 'cost', 'account']), $me, $helpdeskTicketId ?: null);
            hr_flash('success', "$number sent to your department head for approval.");
            hr_redirect(hr_self(['id' => $id]));
        }

        $pr = $requestService->find(hr_in('pr_id'));
        if (!$pr || !pr_visible($pr)) {
            throw new RuntimeException('Purchase request not found.');
        }
        $note = mb_substr(hr_in('note'), 0, 500);

        if (in_array($action, ['approve', 'reject'], true)) {
            hr_require('purchase.approve', hr_target($pr));
            $requestService->review($pr, $action === 'approve', $note, $me);
            if ($action === 'approve') {
                hr_flash('success', $pr['pr_no'] . ' approved. Finance will check the budget next.');
            } else {
                hr_flash('info', $pr['pr_no'] . ' rejected.');
            }
        }

        if (in_array($action, ['budget_approve', 'budget_override', 'budget_reject'], true)) {
            hr_require('budget.check');
            if ($action === 'budget_reject') {
                $requestService->budgetReject($pr, $note, $me);
                hr_flash('info', $pr['pr_no'] . ' returned to the requester.');
            } else {
                $override = $action === 'budget_override';
                $requestService->budgetApprove($pr, $year, $override, $note, $me, static fn () => hr_require('budget.override'));
                hr_flash('success', $pr['pr_no'] . ($override ? ' approved over budget. The reason is saved in the audit trail.' : ' approved and the budget is committed.'));
            }
        }

        if ($action === 'cancel') {
            if (!pr_is_mine($pr, $me) && !hr_can('purchase.approve', hr_target($pr))) {
                hr_forbidden();
            }
            $requestService->cancel($pr);
            hr_flash('info', $pr['pr_no'] . ' cancelled' . ($pr['status'] === 'Approved' ? '; its budget is free again.' : '.'));
        }
        hr_redirect(hr_self(['id' => $pr['pr_id']]));
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
        hr_redirect(hr_self(hr_in('pr_id') !== '' ? ['id' => hr_in('pr_id')] : ['new' => 1]));
    }
}

$view = hr_get('id') !== '' ? $requestService->find(hr_get('id')) : null;
if ($view && !pr_visible($view)) {
    hr_forbidden();
}
$relatedHelpdeskTicketVisible = false;
if ($view && $view['helpdesk_ticket_id']) {
    $relatedTicketService = new TicketService();
    $relatedTicket = $relatedTicketService->find($view['helpdesk_ticket_id']);
    $relatedHelpdeskTicketVisible = $relatedTicket && (
        $relatedTicket['requester_user_id'] === $me['user_id']
        || $relatedTicketService->canHandle($relatedTicket)
        || hr_can('helpdesk.admin')
    );
}

$tabs = [];
if (hr_can('purchase.request')) {
    $tabs['list'] = ['Requests', null];
    $tabs['new'] = ['New request', null];
}
if (hr_can('purchase.approve')) {
    [$w, $p] = erp_scope_where('purchase.approve', 'pr');
    $tabs['approve'] = ['To approve', (int) hr_val("SELECT COUNT(*) FROM purchase_requests pr WHERE pr.status = 'Pending' AND $w", $p)];
}
if (hr_can('budget.check')) {
    $tabs['budget'] = ['Budget check', $requestService->count('Budget check')];
}
if (hr_can('purchase.order')) {
    $tabs['ready'] = ['Ready to order', $requestService->count('Approved')];
    $tabs['all'] = ['All requests', null];
}
$tab = (hr_get('new') !== '' || hr_get('prefill') === 'low' || $helpdeskTicket) && hr_can('purchase.request') ? 'new' : erp_current_tab($tabs);
[$where, $params] = match ($tab) {
    'approve' => (static function () {
        [$w, $p] = erp_scope_where('purchase.approve', 'pr');
        return ["pr.status = 'Pending' AND $w", $p];
    })(),
    'budget' => ["pr.status = 'Budget check'", []],
    'ready' => ["pr.status = 'Approved'", []],
    'all' => ['1 = 1', []],
    default => erp_scope_where('purchase.request', 'pr'),
};
$requests = $requestService->list($where, $params);

// Budget check details for the Finance queue and the detail view.
$checks = [];
foreach ($tab === 'budget' ? $requests : ($view && $view['status'] === 'Budget check' ? [$view] : []) as $r) {
    $checks[$r['pr_id']] = $requestService->check($year, $r);
}

// New request form, optionally prefilled from the low-stock list.
$showForm = hr_can('purchase.request') && ($tab === 'new' || hr_get('new') !== '' || hr_get('prefill') === 'low');
$prefill = [];
if ($showForm && $helpdeskTicket) {
    $prefill[] = ['item_id' => '', 'description' => $helpdeskTicket['title'], 'unit' => 'pc', 'qty' => 1, 'cost' => $helpdeskTicket['estimated_cost'] ?? ''];
} elseif ($showForm && hr_get('prefill') === 'low') {
    foreach (array_slice(log_low_stock(), 0, 12) as $item) {
        $prefill[] = ['item_id' => $item['item_id'], 'qty' => max((float) $item['reorder_level'] * 2 - (float) $item['on_hand'], (float) $item['reorder_level']),
            'cost' => (float) $item['avg_cost'] ?: ''];
    }
}
$expenseOptions = fin_account_options('5900', ['Expense', 'Asset'], false);
$itemOptions = static fn ($selected = null) => log_item_options($selected, true, 'Not a stock item');

require APP_ROOT . '/resources/views/log1/logistics/requests.php';
