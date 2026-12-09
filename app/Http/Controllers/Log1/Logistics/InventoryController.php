<?php

/**
 * LOG1 Warehouse and inventory (weighted average cost).
 *   inventory.view:     stock levels per storeroom and the movement log.
 *   inventory.request:  departments request items from a storeroom (issue slip).
 *   inventory.manage:   issue requests, add items, opening stock, counts, write-offs and transfers.
 * Every stock change goes through log_stock_move(); every change in value is posted to FIN:
 *   issue        Dr department expense (by item category)   Cr inventory
 *   count/spoil  Dr/Cr 5910 Inventory losses and adjustments  Cr/Dr inventory
 *   opening      Dr inventory                               Cr 3000 Owner's capital
 * Deliveries are received on purchase orders (orders.php).
 * (/log1/logistics/inventory.php through public/router.php, which signs the user in first.)
 * The rules are in app/Log1/Logistics/InventoryService.php; the page is resources/views/log1/logistics/inventory.php.
 */

use Atiera\Log1\Logistics\InventoryService;
use Atiera\Shared\Helpdesk\TicketService;

require_once APP_ROOT . '/app/Log1/log1.php';
hr_require_any('inventory.view', 'inventory.request', 'inventory.manage');

$me = hr_me();
$canManage = hr_can('inventory.manage');
$formError = '';
$formValues = [];
$formItemId = '';

$inventory = new InventoryService();
$helpdeskTicket = null;
if (hr_get('helpdesk_id') !== '' && hr_can('inventory.request')) {
    $helpdeskTicket = (new TicketService())->requireVisible(hr_get('helpdesk_id'));
    if (!hr_can('inventory.request', ['department_id' => $helpdeskTicket['department_id'], 'employee_id' => $me['employee_id']])) {
        hr_forbidden('You cannot raise a stock request for this ticket department.');
    }
}

function sreq_load(string $id): ?array
{
    return (new InventoryService())->find($id);
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = ['tab' => hr_in('tab') ?: 'stock'];
    if ($action === 'item_save') {
        $formItemId = hr_in('item_id');
        foreach (['name', 'sku', 'category', 'unit', 'reorder_level', 'is_active'] as $field) {
            $formValues[$field] = isset($_POST[$field]) && is_string($_POST[$field]) ? $_POST[$field] : '';
        }
    }
    try {
        if ($action === 'request') {
            hr_require('inventory.request');
            [$departmentId] = erp_department_for('inventory.request');
            $helpdeskTicketId = hr_in('helpdesk_ticket_id');
            $ticket = null;
            if ($helpdeskTicketId !== '') {
                $ticket = (new TicketService())->requireVisible($helpdeskTicketId);
                if ($departmentId !== $ticket['department_id'] || !hr_can('inventory.request', ['department_id' => $ticket['department_id'], 'employee_id' => $me['employee_id']])) {
                    throw new RuntimeException('Choose the ticket department for this stock request.');
                }
            }
            [$id, $no] = $inventory->request($departmentId, hr_in('storeroom_id'), hr_in('purpose'), erp_rows('lines', ['item_id', 'qty']), $me, $helpdeskTicketId ?: null);
            hr_flash('success', "$no sent to the storeroom.");
            $back = ['tab' => 'requests', 'id' => $id];
        }

        if (in_array($action, ['issue', 'reject', 'cancel'], true)) {
            $back = ['tab' => 'requests', 'id' => hr_in('request_id')];
            $req = $inventory->open(hr_in('request_id'));
            if ($action === 'cancel') {
                $inventory->cancel($req, $me);
                hr_flash('info', $req['request_no'] . ' cancelled.');
            } elseif ($action === 'reject') {
                hr_require('inventory.manage');
                $inventory->reject($req, hr_in('note'), $me);
                hr_flash('info', $req['request_no'] . ' rejected.');
            } else {
                hr_require('inventory.manage');
                $issued = $inventory->issue($req, $_POST['issue'] ?? null, !empty($_POST['close']), $me);
                hr_flash('success', $req['request_no'] . ' issued (' . hr_money($issued) . ' charged to ' . $req['department_name'] . ').');
            }
        }

        if ($action === 'item_save') {
            hr_require('inventory.manage');
            $back = ['tab' => 'items'];
            $inventory->saveItem(hr_in('item_id'), hr_in('name'), hr_in('sku'), hr_in('category'), hr_in('unit'), hr_num('reorder_level'), hr_in('is_active'));
            hr_flash('success', 'Item saved.');
        }

        if ($action === 'adjust') {
            hr_require('inventory.manage');
            $back = ['tab' => 'adjust'];
            $message = $inventory->adjust(hr_in('item_id'), hr_in('storeroom_id'), hr_in('kind'), hr_in('reason'), [
                'qty' => hr_in('qty'), 'unit_cost' => hr_in('unit_cost'), 'to_storeroom_id' => hr_in('to_storeroom_id'), 'counted' => hr_num('counted'),
            ], $me);
            hr_flash('success', $message);
        }
    } catch (RuntimeException $error) {
        if ($action === 'item_save') {
            $formError = $error->getMessage();
        } else {
            hr_flash('danger', $error->getMessage());
        }
    }
    if ($action !== 'item_save' || $formError === '') {
        hr_redirect(hr_self($back));
    }
}

$tabs = ['stock' => ['Stock levels', null]];
if (hr_can('inventory.request') || $canManage) {
    $tabs['requests'] = ['Requests', $canManage ? $inventory->openRequestCount() : null];
}
if ($canManage) {
    $tabs['items'] = ['Items', null];
    $tabs['adjust'] = ['Counts and adjustments', null];
}
$tabs['movements'] = ['Movement log', null];
$tab = $helpdeskTicket ? 'requests' : erp_current_tab($tabs);
$relatedHelpdeskTicketVisible = false;
if ($tab === 'requests' && hr_get('id') !== '') {
    $relatedStockRequest = $inventory->find(hr_get('id'));
    if ($relatedStockRequest && $relatedStockRequest['helpdesk_ticket_id']) {
        $relatedTicketService = new TicketService();
        $relatedTicket = $relatedTicketService->find($relatedStockRequest['helpdesk_ticket_id']);
        $relatedHelpdeskTicketVisible = $relatedTicket && (
            $relatedTicket['requester_user_id'] === $me['user_id']
            || $relatedTicketService->canHandle($relatedTicket)
            || hr_can('helpdesk.admin')
        );
    }
}

/* Movement log rows: server-side DataTables (app/System/datatables.php), one page at a time, no row cap. */
require_once APP_ROOT . '/app/System/datatables.php';
if ($tab === 'movements' && hr_dt_requested()) {
    $itemFilter = hr_get('item');
    hr_dt_send(hr_dt_query(
        'm.created_at, m.type, m.qty, m.total_cost, m.ref_no, m.note, i.name, i.unit, s.name AS storeroom, d.name AS department_name, u.username',
        'stock_movements m JOIN inventory_items i ON i.item_id = m.item_id JOIN storerooms s ON s.storeroom_id = m.storeroom_id
           LEFT JOIN departments d ON d.department_id = m.department_id LEFT JOIN users u ON u.user_id = m.created_by',
        $itemFilter !== '' ? 'm.item_id = ?' : '',
        $itemFilter !== '' ? [$itemFilter] : [],
        [
            ['order' => 'm.created_at', 'search' => 'u.username'],
            ['order' => 'i.name', 'search' => "CONCAT_WS(' ', i.name, i.sku)"],
            ['order' => 's.name', 'search' => 's.name'],
            ['order' => 'm.type', 'search' => 'm.type'],
            ['order' => 'm.qty', 'search' => null],
            ['order' => 'm.total_cost', 'search' => null],
            ['order' => 'm.ref_no', 'search' => "CONCAT_WS(' ', m.ref_no, d.name, m.note)"],
        ],
        'm.created_at DESC',
        static fn (array $m): array => [
            hr_datetime($m['created_at']) . '<br><small class="hr-muted">' . hr_e($m['username'] ?? '') . '</small>',
            hr_e($m['name']),
            hr_e($m['storeroom']),
            hr_e($m['type']),
            '<span style="color:' . ((float) $m['qty'] < 0 ? 'var(--danger, #b42318)' : 'inherit') . '">' . ((float) $m['qty'] > 0 ? '+' : '') . log_qty($m['qty']) . ' ' . hr_e($m['unit']) . '</span>',
            hr_money($m['total_cost']),
            hr_e(trim(($m['ref_no'] ?? '') . ' ' . ($m['department_name'] ? '· ' . $m['department_name'] : ''))) . ($m['note'] ? '<br><small class="hr-muted">' . hr_e($m['note']) . '</small>' : ''),
        ],
        'stock_movements m'
    ));
}
$rooms = $inventory->storerooms();
$category = in_array(hr_get('category'), LOG_ITEM_CATEGORIES, true) ? hr_get('category') : '';
$q = mb_substr(hr_get('q'), 0, 80);
$low = hr_get('low') === '1';
// Values for the edit modal (hr_edit_attrs): Add and Edit fill the same form.
$itemValues = static fn (array $i): array => ['item_id' => $i['item_id'] ?? '', 'name' => $i['name'] ?? '', 'sku' => $i['sku'] ?? '', 'category' => $i['category'] ?? 'Food',
    'unit' => $i['unit'] ?? 'pc', 'reorder_level' => isset($i['reorder_level']) ? log_qty($i['reorder_level']) : '0', 'is_active' => (string) (int) ($i['is_active'] ?? 1)];

require APP_ROOT . '/resources/views/log1/logistics/inventory.php';
