<?php

/**
 * LOG1 + FIN purchase-to-pay with the demo accounts: purchase request → department head → Finance budget check →
 * quotation and PO (and PO approval above the limit) → receiving into a storeroom → supplier bill (3-way match) →
 * payment voucher approval → release. Checks the segregation of duties, the budget, stock and that every journal
 * entry balances. Everything is rolled back (tests/support/database-test.php).
 *
 *   ATIERA_DB_TEST=1 php tests/database/purchase-to-pay-flow-database.php
 */
require_once dirname(__DIR__) . '/support/database-test.php';
require_once APP_ROOT . '/app/Log1/log1.php';

use Atiera\Fin\Financials\BudgetService;
use Atiera\Fin\Financials\PayablesService;
use Atiera\Log1\Logistics\OrderService;
use Atiera\Log1\Logistics\RequestService;

db_test_run('LOG1 + FIN purchase-to-pay', static function (): void {
    $since = hr_val('SELECT NOW()');
    $year = (int) date('Y');
    $requests = new RequestService();
    $orders = new OrderService();
    $payables = new PayablesService();

    $item = hr_one("SELECT * FROM inventory_items WHERE is_active = 1 AND category = 'Food' ORDER BY name LIMIT 1");
    $supplier = hr_one("SELECT * FROM suppliers WHERE status = 'Accredited' ORDER BY name LIMIT 1");
    $storeroom = hr_one('SELECT * FROM storerooms WHERE is_active = 1 ORDER BY name LIMIT 1');
    db_check($item && $supplier && $storeroom, 'the demo has a food item, an accredited supplier and a storeroom');
    $account = log_item_accounts('Food')[1];

    // Finance gives the department room in its budget for this test.
    $manager = db_as('demo.manager');
    $department = $manager['department_id'];
    db_as('demo.finmanager');
    $current = (float) hr_val('SELECT amount FROM fin_budgets WHERE fiscal_year = ? AND department_id = ? AND account_code = ?', [$year, $department, $account]);
    (new BudgetService())->save($year, $department, $account, $current + 1000000, 'test', hr_me()['user_id']);

    // 1. The department head raises a request; nobody approves their own.
    $manager = db_as('demo.manager');
    db_check(db_refuses(fn () => $requests->create($department, '', null, [['item_id' => $item['item_id'], 'description' => '', 'unit' => '', 'qty' => '10', 'cost' => '100', 'account' => '']], $manager)), 'a request needs a purpose');
    db_check(db_refuses(fn () => $requests->create($department, 'Test', null, [['item_id' => $item['item_id'], 'description' => '', 'unit' => '', 'qty' => '0', 'cost' => '100', 'account' => '']], $manager)), 'a line needs a quantity');
    [$prId, $prNo] = $requests->create($department, 'Test: kitchen stock', null, [['item_id' => $item['item_id'], 'description' => '', 'unit' => '', 'qty' => '10', 'cost' => '100', 'account' => '']], $manager);
    $pr = $requests->find($prId);
    db_check($pr['status'] === 'Pending' && (float) $pr['estimated_total'] === 1000.0 && str_starts_with($prNo, 'PR-'), 'the request waits for the department head, ₱1,000 estimated');
    db_check(db_refuses(fn () => $requests->review($pr, true, '', $manager)), 'the requester cannot approve their own request');

    $admin = db_as('demo.admin');
    db_check(db_refuses(fn () => $requests->review($pr, false, '', $admin)), 'a rejection needs a reason');
    $requests->review($pr, true, '', $admin);
    $pr = $requests->find($prId);
    db_check($pr['status'] === 'Budget check', 'approved by the head, on to the budget check');

    // 2. Finance checks the budget and commits it.
    $accountant = db_as('demo.accountant');
    $requests->budgetApprove($pr, $year, false, '', $accountant, static function (): void {
    });
    $pr = $requests->find($prId);
    db_check($pr['status'] === 'Approved', 'Finance approves within budget');
    db_check(
        (float) hr_val("SELECT COALESCE(SUM(amount), 0) FROM fin_budget_usage WHERE source = 'purchase_requests' AND source_id = ? AND kind = 'Committed'", [$prId]) === 1000.0,
        'the budget is committed for the request'
    );

    // 3. Procurement orders it from a quoted supplier; one quote is enough below the three-quote amount.
    $buyer = db_as('demo.procurement');
    $pr = $orders->approvedRequest($prId);
    db_check(db_refuses(fn () => $orders->createOrder($pr, $supplier['supplier_id'], '', null, [], [], $buyer, 50000, 50000)), 'no PO without a quotation');
    $orders->saveQuote($pr, $supplier['supplier_id'], '950', '3', '', $buyer['user_id']);
    $lineId = hr_val('SELECT line_id FROM purchase_request_lines WHERE pr_id = ?', [$prId]);
    db_check(db_refuses(fn () => $orders->createOrder($pr, $supplier['supplier_id'], '', null, [$lineId => '0'], [], $buyer, 50000, 50000)), 'every ordered line needs the supplier\'s price');
    // A PO limit of ₱500 for this test: the PO needs the Finance Manager's approval.
    [$poId, $poNo, $status, $net] = $orders->createOrder($pr, $supplier['supplier_id'], '', null, [$lineId => '95'], [], $buyer, 500, 50000);
    db_check($status === 'Pending approval' && (float) $net === 950.0, 'above the PO limit the PO waits for approval (₱950 net)');
    db_check(hr_val('SELECT status FROM purchase_requests WHERE pr_id = ?', [$prId]) === 'Ordered', 'the request is ordered');
    $po = $orders->find($poId);
    db_check(db_refuses(fn () => $orders->review($po, true, '', $buyer)), 'the buyer cannot approve their own PO');
    db_check(db_refuses(fn () => $orders->receive($po, $storeroom['storeroom_id'], null, [], '', '5', '', $buyer)), 'a PO waiting for approval cannot be received');
    $finmanager = db_as('demo.finmanager');
    $orders->review($po, true, '', $finmanager);
    $po = $orders->find($poId);
    db_check($po['status'] === 'Issued', 'the Finance Manager issues the PO');

    // 4. The storeroom receives part, then the rest; stock goes up and the journal posts GRNI.
    $inventory = db_as('demo.inventory');
    $poLine = $orders->lines($poId)[0];
    $stockBefore = (float) hr_val('SELECT COALESCE(SUM(qty), 0) FROM inventory_stock WHERE item_id = ? AND storeroom_id = ?', [$item['item_id'], $storeroom['storeroom_id']]);
    db_check(db_refuses(fn () => $orders->receive($po, $storeroom['storeroom_id'], null, [$poLine['line_id'] => '11'], '', '5', '', $inventory)), 'more than ordered cannot be received');
    db_check(db_refuses(fn () => $orders->receive($po, $storeroom['storeroom_id'], date('Y-m-d', strtotime('+1 day')), [$poLine['line_id'] => '1'], '', '5', '', $inventory)), 'no receiving in the future');
    $orders->receive($po, $storeroom['storeroom_id'], null, [$poLine['line_id'] => '4'], 'DR-1', '5', '', $inventory);
    db_check($orders->find($poId)['status'] === 'Partially received', 'part of the delivery: partially received');
    $orders->receive($orders->find($poId), $storeroom['storeroom_id'], null, [$poLine['line_id'] => '6'], 'DR-2', '4', '', $inventory);
    db_check($orders->find($poId)['status'] === 'Received', 'the rest: received');
    $stockAfter = (float) hr_val('SELECT COALESCE(SUM(qty), 0) FROM inventory_stock WHERE item_id = ? AND storeroom_id = ?', [$item['item_id'], $storeroom['storeroom_id']]);
    db_check(abs($stockAfter - $stockBefore - 10) < 0.001, 'stock went up by the 10 received');

    // 5. Payables records the invoice: it must match what was received (3-way match).
    $accountant = db_as('demo.accountant');
    db_check(db_refuses(fn () => $payables->billPurchaseOrder($poId, 'INV-T1', date('Y-m-d'), '1200', 1.0, $accountant)), '3-way match: an invoice above the deliveries is refused');
    [$billNo] = $payables->billPurchaseOrder($poId, 'INV-T1', date('Y-m-d'), '950', 1.0, $accountant);
    db_check(db_refuses(fn () => $payables->billPurchaseOrder($poId, 'INV-T1', date('Y-m-d'), '950', 1.0, $accountant)), 'the same delivery cannot be billed twice');
    $bill = hr_one('SELECT * FROM fin_bills WHERE bill_no = ?', [$billNo]);
    db_check((float) $bill['vat_amount'] === round(950 * 0.12, 2) && (float) $bill['gross_amount'] === round(950 * 1.12, 2), 'VAT 12% on the bill');
    db_check((float) hr_val("SELECT COALESCE(SUM(amount), 0) FROM fin_budget_usage WHERE source = 'fin_bills' AND source_id = ? AND kind = 'Actual'", [$bill['bill_id']]) === 950.0, 'the bill is actual spending on the budget');

    // 6. The voucher: never approved by its preparer, then released.
    $voucher = $payables->voucher(hr_val("SELECT voucher_id FROM fin_vouchers WHERE source_type = 'fin_bills' AND source_id = ?", [$bill['bill_id']]));
    db_check($voucher['status'] === 'Pending approval', 'the bill makes a payment voucher waiting for approval');
    db_check(db_refuses(fn () => $payables->approve($voucher, $accountant['user_id'])), 'the preparer cannot approve the voucher');
    $finmanager = db_as('demo.finmanager');
    [$result] = $payables->approve($voucher, $finmanager['user_id']);
    db_check($result === 'approved', 'a small voucher needs one approval');
    db_as('demo.finance');
    $voucher = $payables->voucher($voucher['voucher_id']);
    db_check(db_refuses(fn () => $payables->release($voucher, 'Bank transfer', '', '1020')), 'a bank transfer needs its reference');
    $payables->release($voucher, 'Bank transfer', 'BT-1', '1020');
    db_check($payables->voucher($voucher['voucher_id'])['status'] === 'Released', 'the payment is released');

    db_check(db_journal_balanced($since), 'every journal entry of the flow balances');
    db_check((int) hr_val("SELECT COUNT(*) FROM fin_journal WHERE created_at >= ? AND source IN ('Receiving', 'Supplier bill')", [$since]) === 3, 'two receivings and the bill posted to the ledger');
});
