<?php

/**
 * LOG1 Purchase orders: quotations (canvass), PO creation and approval, and receiving deliveries.
 *   purchase.order:       record quotations for approved PRs, create and cancel POs. At least one quotation;
 *                         three from the "three_quotes_from" amount. Choosing a supplier that is not the
 *                         cheapest needs a written reason. Only accredited suppliers.
 *   purchase.po.approve:  POs at or above "po_approval_from" wait for the Finance Manager.
 *   inventory.manage:     receive deliveries (receiving report). Stock items go into the storeroom at the PO
 *                         price; FIN gets Dr inventory/expense, Cr 2010 Goods received not invoiced.
 * Supplier invoices for received deliveries are recorded in FIN Payables (3-way match: PO, receipt, invoice).
 * (/log1/logistics/orders.php through public/router.php, which signs the user in first.)
 * The rules are in app/Log1/Logistics/OrderService.php; the page is resources/views/log1/logistics/orders.php.
 */

use Atiera\Log1\Logistics\OrderService;

require_once APP_ROOT . '/app/Support/log1/log1.php';
hr_require_any('purchase.order', 'purchase.po.approve', 'inventory.manage', 'logistics.documents.view', 'payables.manage');

$me = hr_me();
// Purchasing, receiving and Finance see every PO; a department head (documents at department scope) only theirs.
$seesAll = hr_can_any('purchase.order', 'purchase.po.approve', 'inventory.manage', 'payables.manage') || hr_scope('logistics.documents.view') === 'all';
$deptOnly = $seesAll ? '' : ' AND po.department_id = ' . "'" . hr_db()->real_escape_string((string) ($me['department_id'] ?? '')) . "'";
$poLimit = erp_amount_setting('po_approval_from', 50000);
$quotesFrom = erp_amount_setting('three_quotes_from', 50000);

$orderService = new OrderService();

function po_lines(string $id): array
{
    return (new OrderService())->lines($id);
}

function po_quotes(string $prId): array
{
    return (new OrderService())->quotes($prId);
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = [];
    try {
        // ---------------- Quotations and PO creation from an approved PR ----------------
        if (in_array($action, ['quote_save', 'quote_delete', 'create_po'], true)) {
            hr_require('purchase.order');
            $back = ['pr' => hr_in('pr_id')];
            $pr = $orderService->approvedRequest(hr_in('pr_id'));
            if ($action === 'quote_save') {
                $supplier = $orderService->saveQuote($pr, hr_in('supplier_id'), hr_in('amount'), hr_in('delivery_days'), hr_in('notes'), $me['user_id']);
                hr_flash('success', 'Quotation from ' . $supplier . ' saved.');
            }
            if ($action === 'quote_delete') {
                $orderService->deleteQuote($pr, hr_in('quote_id'));
                hr_flash('info', 'Quotation removed.');
            }
            if ($action === 'create_po') {
                [$poId, $poNo, $status, $net, $supplier] = $orderService->createOrder(
                    $pr,
                    hr_in('supplier_id'),
                    hr_in('notes'),
                    hr_date_in('expected_date'),
                    $_POST['price'] ?? null,
                    $_POST['qty'] ?? null,
                    $me,
                    $poLimit,
                    $quotesFrom
                );
                if ($status === 'Pending approval') {
                    hr_flash('success', "$poNo created. It is " . hr_money($net) . ' before VAT, so the Finance Manager approves it before it is sent.');
                } else {
                    hr_flash('success', "$poNo issued to " . $supplier . '. Send it to the supplier.');
                }
                hr_redirect(hr_self(['id' => $poId]));
            }
            hr_redirect(hr_self($back));
        }

        // ---------------- Actions on a purchase order ----------------
        $po = $orderService->find(hr_in('po_id'));
        if (!$po) {
            throw new RuntimeException('Purchase order not found.');
        }
        $back = ['id' => $po['po_id']];
        $note = mb_substr(hr_in('note'), 0, 500);

        if (in_array($action, ['po_approve', 'po_reject'], true)) {
            hr_require('purchase.po.approve');
            $orderService->review($po, $action === 'po_approve', $note, $me);
            hr_flash('success', $po['po_no'] . ($action === 'po_approve' ? ' approved and issued.' : ' rejected. The PR is back in Ready to order.'));
        }

        if ($action === 'po_cancel') {
            hr_require('purchase.order');
            $orderService->cancel($po, $note);
            hr_flash('info', $po['po_no'] . ' cancelled. Its purchase request is back in Ready to order.');
        }

        if ($action === 'receive') {
            hr_require('inventory.manage');
            [$rrNo, $assetLines] = $orderService->receive(
                $po,
                hr_in('storeroom_id'),
                hr_date_in('received_date'),
                $_POST['receive'] ?? null,
                hr_in('delivery_receipt_no'),
                hr_in('quality_rating', '5'),
                hr_in('notes'),
                $me
            );
            hr_flash('success', "$rrNo saved. Stock is updated and Finance was told to record the supplier's invoice.");
            if ($assetLines) {
                hr_flash('info', 'This delivery has equipment. Register it in LOG1 → Assets (Register asset) so it can be tracked and maintained.');
            }
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($back));
}

// ---------------- Views ----------------
$fromRr = hr_get('rr') !== '' ? $orderService->poOfReceivingReport(hr_get('rr')) : null;
$view = $orderService->find($fromRr ?? (hr_get('id') ?: null));
if ($view && !$seesAll && $view['department_id'] !== ($me['department_id'] ?? null)) {
    hr_forbidden('This purchase order belongs to another department.');
}
$prView = !$view && hr_get('pr') !== '' && hr_can('purchase.order') ? $orderService->request(hr_get('pr')) : null;

$tabs = ['open' => ['Open orders', $orderService->count("po.status IN ('Pending approval', 'Issued', 'Partially received')", $deptOnly)]];
if (hr_can('purchase.order')) {
    $tabs['ready'] = ['Ready to order', $orderService->readyCount()];
}
if (hr_can('purchase.po.approve')) {
    $tabs['approve'] = ['To approve', $orderService->count("po.status = 'Pending approval'")];
}
if (hr_can('inventory.manage')) {
    $tabs['receive'] = ['To receive', $orderService->count("po.status IN ('Issued', 'Partially received')")];
}
$tabs['all'] = ['All orders', null];
$tab = erp_current_tab($tabs);
$orders = $tab === 'ready' ? [] : $orderService->list($tab, $deptOnly);
$ready = $tab === 'ready' ? $orderService->ready() : [];

require APP_ROOT . '/resources/views/log1/logistics/orders.php';
