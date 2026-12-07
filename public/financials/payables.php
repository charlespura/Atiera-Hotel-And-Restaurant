<?php
/**
 * FIN Payables and disbursement.
 *   payables.manage:      record supplier bills. PO bills need a 3-way match: the invoice amount must equal
 *                         the received deliveries at PO prices (within "invoice_tolerance"). Direct bills
 *                         (utilities, services) are checked against the department budget.
 *                           bill:    Dr 2010 GRNI (or the expense) + Dr 1300 Input VAT   Cr 2000 Accounts payable
 *   disbursement.approve: approve supplier payment vouchers (not the person who prepared them).
 *   disbursement.release: pay approved vouchers. HR payments arrive here already approved in HR:
 *                         HR4 payroll (releases the payslips), HR3 claims (marks them Paid), HR4 final pay.
 *                           payment: Dr 2000 / salaries / reimbursements   Cr cash or bank   Cr 2150 EWT
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/log1.php';
hr_require_any('payables.manage', 'disbursement.approve', 'disbursement.release');

$me = hr_me();
$tolerance = erp_amount_setting('invoice_tolerance', 1.0);
fin_sync_hr_vouchers();

function bill_load(string $id): ?array
{
    return hr_one('SELECT b.*, s.name AS supplier, s.tin, s.ewt_rate, po.po_no, d.name AS department_name FROM fin_bills b JOIN suppliers s ON s.supplier_id = b.supplier_id
                     LEFT JOIN purchase_orders po ON po.po_id = b.po_id LEFT JOIN departments d ON d.department_id = b.department_id WHERE b.bill_id = ?', [$id]);
}

/** Where the thing being paid can be seen. */
function voucher_source_url(array $v): string
{
    return match ($v['source_type']) {
        'payroll_periods' => app_url('/payroll/periods.php?id=' . rawurlencode($v['source_id'])),
        'separations' => app_url('/separation/requests.php?id=' . rawurlencode($v['source_id'])),
        'claims' => app_url('/claims/claims.php'),
        default => erp_doc_url('fin_bills', $v['source_id']),
    };
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = ['tab' => hr_in('tab') ?: 'vouchers'];
    try {
        if ($action === 'bill_po') {
            hr_require('payables.manage');
            $back = ['tab' => 'bills'];
            $po = hr_one('SELECT po.*, s.name AS supplier, s.vat_registered, s.ewt_rate, s.payment_terms_days FROM purchase_orders po JOIN suppliers s ON s.supplier_id = po.supplier_id WHERE po.po_id = ?', [hr_in('po_id')]);
            $invoiceNo = mb_substr(hr_in('supplier_invoice_no'), 0, 64);
            $date = hr_date_in('invoice_date');
            $net = fin_round(erp_number(hr_in('net_amount')));
            if (!$po || $invoiceNo === '' || !$date || $net <= 0) {
                throw new RuntimeException('Choose the purchase order and enter the supplier\'s invoice number, date and amount before VAT.');
            }
            $received = fin_round((float) hr_val('SELECT COALESCE(SUM(total_value), 0) FROM receiving_reports WHERE po_id = ? AND bill_id IS NULL', [$po['po_id']]));
            if ($received <= 0) {
                throw new RuntimeException('Nothing received on ' . $po['po_no'] . ' is waiting for an invoice. Receive the delivery first.');
            }
            if (abs($net - $received) > $tolerance) {
                throw new RuntimeException(sprintf(
                    '3-way match failed: the invoice is %s but the deliveries received on %s are worth %s at PO prices. Ask the supplier for a corrected invoice, or receive the missing items first.',
                    hr_money($net),
                    $po['po_no'],
                    hr_money($received)
                ));
            }
            if (hr_val('SELECT 1 FROM fin_bills WHERE supplier_id = ? AND supplier_invoice_no = ?', [$po['supplier_id'], $invoiceNo])) {
                throw new RuntimeException("Invoice $invoiceNo from " . $po['supplier'] . ' is already recorded.');
            }
            $vat = fin_vat($net, (bool) $po['vat_registered']);
            $gross = fin_round($net + $vat);
            $ewt = fin_round($net * (float) $po['ewt_rate']);
            $due = date('Y-m-d', strtotime($date . ' +' . (int) $po['payment_terms_days'] . ' days'));
            $id = hr_uuid();
            $no = erp_tx(static function () use ($id, $po, $invoiceNo, $date, $due, $net, $vat, $gross, $ewt, $received, $me) {
                $no = erp_next_no('AP');
                hr_exec(
                    "INSERT INTO fin_bills (bill_id, bill_no, supplier_id, po_id, supplier_invoice_no, invoice_date, due_date, department_id, description, received_value, net_amount, vat_amount, gross_amount, ewt_amount, match_status, created_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Matched', ?)",
                    [$id, $no, $po['supplier_id'], $po['po_id'], $invoiceNo, $date, $due, $po['department_id'], 'Invoice for ' . $po['po_no'], $received, $net, $vat, $gross, $ewt, $me['user_id']]
                );
                $actual = array_column(hr_all('SELECT pol.account_code, SUM(rl.qty * rl.unit_price) AS amount FROM receiving_lines rl JOIN receiving_reports rr ON rr.rr_id = rl.rr_id
                                                 JOIN purchase_order_lines pol ON pol.line_id = rl.po_line_id WHERE rr.po_id = ? AND rr.bill_id IS NULL GROUP BY pol.account_code', [$po['po_id']]), 'amount', 'account_code');
                hr_exec('UPDATE receiving_reports SET bill_id = ? WHERE po_id = ? AND bill_id IS NULL', [$id, $po['po_id']]);
                fin_post('Supplier bill', $id, $date, "$no: " . $po['supplier'] . " invoice $invoiceNo (" . $po['po_no'] . ')', [
                    fin_dr('2010', $received, null, $po['po_no']), fin_dr('5900', $net - $received, $po['department_id'], 'Invoice rounding difference'),
                    fin_dr('1300', $vat, null, 'Input VAT'), fin_cr('2000', $gross, null, $po['supplier']),
                ], 'Posted', $me['user_id']);
                fin_budget_record('fin_bills', $id, 'Actual', (int) substr($po['order_date'], 0, 4), $po['department_id'], $actual);
                log_po_commit($po['po_id']);
                fin_upsert_voucher('fin_bills', $id, 'Supplier', $po['supplier'], $po['department_id'], "$no · invoice $invoiceNo · " . $po['po_no'], $gross, $ewt, 'Pending approval');
                return $no;
            });
            hr_audit('fin.bill.create', ['bill_no' => $no, 'po_no' => $po['po_no'], 'gross' => $gross]);
            hr_notify_permission('disbursement.approve', null, 'fin_vouchers', $id, 'Supplier payment to approve', $po['supplier'] . ": $no for " . hr_money($gross - $ewt) . ' (due ' . hr_date($due) . ').');
            hr_flash('success', "$no recorded and matched to " . $po['po_no'] . '. The payment voucher waits for the Finance Manager.');
        }

        if ($action === 'bill_direct') {
            hr_require('payables.manage');
            $back = ['tab' => 'bills'];
            $supplier = hr_one("SELECT * FROM suppliers WHERE supplier_id = ? AND status <> 'Blacklisted'", [hr_in('supplier_id')]);
            $departmentId = hr_in('department_id');
            $account = hr_in('account_code');
            $invoiceNo = mb_substr(hr_in('supplier_invoice_no'), 0, 64);
            $date = hr_date_in('invoice_date');
            $net = fin_round(erp_number(hr_in('net_amount')));
            $description = mb_substr(hr_in('description'), 0, 255);
            if (!$supplier || !$departmentId || !$invoiceNo || !$date || $net <= 0 || $description === '' || !in_array($account, array_column(fin_accounts(['Expense', 'Asset']), 'account_code'), true)) {
                throw new RuntimeException('Fill in the supplier, department, expense account, invoice number, date, amount and description.');
            }
            if (hr_val('SELECT 1 FROM fin_bills WHERE supplier_id = ? AND supplier_invoice_no = ?', [$supplier['supplier_id'], $invoiceNo])) {
                throw new RuntimeException("Invoice $invoiceNo from " . $supplier['name'] . ' is already recorded.');
            }
            $year = (int) substr($date, 0, 4);
            // HR2: the trainer's bill for a training session uses its department and the 5800 training account,
            // and replaces the session's budget commitment.
            $session = hr_in('training_session_id') !== '' ? hr_one('SELECT * FROM training_sessions WHERE session_id = ?', [hr_in('training_session_id')]) : null;
            if ($session) {
                $departmentId = $session['department_id'] ?: $departmentId;
                $account = '5800';
            }
            $check = fin_budget_check($year, $departmentId, [$account => $net], $session ? ['training_sessions', $session['session_id']] : null);
            $reason = mb_substr(hr_in('override_reason'), 0, 500);
            if (!$check['ok']) {
                if (!hr_can('budget.override')) {
                    throw new RuntimeException('Over budget: ' . fin_budget_summary($check) . '. A Finance Manager must record this bill (approve over budget).');
                }
                if (mb_strlen($reason) < 10) {
                    throw new RuntimeException('Over budget: ' . fin_budget_summary($check) . '. Write the reason for approving it over budget.');
                }
            }
            $vat = fin_vat($net, (bool) $supplier['vat_registered'] && hr_in('vat') !== '0');
            $gross = fin_round($net + $vat);
            $ewt = fin_round($net * (float) $supplier['ewt_rate']);
            $due = date('Y-m-d', strtotime($date . ' +' . (int) $supplier['payment_terms_days'] . ' days'));
            $id = hr_uuid();
            $no = erp_tx(static function () use ($id, $supplier, $invoiceNo, $date, $due, $departmentId, $account, $description, $net, $vat, $gross, $ewt, $year, $check, $reason, $me, $session) {
                $no = erp_next_no('AP');
                hr_exec(
                    "INSERT INTO fin_bills (bill_id, bill_no, supplier_id, supplier_invoice_no, invoice_date, due_date, department_id, account_code, description, net_amount, vat_amount, gross_amount, ewt_amount, match_status, created_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'No PO', ?)",
                    [$id, $no, $supplier['supplier_id'], $invoiceNo, $date, $due, $departmentId, $account, $description, $net, $vat, $gross, $ewt, $me['user_id']]
                );
                fin_post(
                    'Supplier bill',
                    $id,
                    $date,
                    "$no: " . $supplier['name'] . " invoice $invoiceNo · $description",
                    [fin_dr($account, $net, $departmentId, $description), fin_dr('1300', $vat, null, 'Input VAT'), fin_cr('2000', $gross, null, $supplier['name'])],
                    'Posted',
                    $me['user_id']
                );
                fin_budget_record('fin_bills', $id, 'Actual', $year, $departmentId, [$account => $net]);
                if ($session) {
                    hr_exec('UPDATE fin_bills SET training_session_id = ? WHERE bill_id = ?', [$session['session_id'], $id]);
                    fin_budget_release('training_sessions', $session['session_id']);
                }
                if (!$check['ok']) {
                    fin_budget_override('fin_bills', $id, $departmentId, $check, $reason);
                }
                fin_upsert_voucher('fin_bills', $id, 'Supplier', $supplier['name'], $departmentId, "$no · invoice $invoiceNo · $description", $gross, $ewt, 'Pending approval');
                return $no;
            });
            hr_audit('fin.bill.create', ['bill_no' => $no, 'supplier' => $supplier['name'], 'gross' => $gross, 'over_budget' => !$check['ok']]);
            hr_notify_permission('disbursement.approve', null, 'fin_vouchers', $id, 'Supplier payment to approve', $supplier['name'] . ": $no for " . hr_money($gross - $ewt) . '.');
            hr_flash('success', "$no recorded. The payment voucher waits for the Finance Manager.");
        }

        if ($action === 'bill_void') {
            hr_require('payables.manage');
            $bill = bill_load(hr_in('bill_id'));
            $back = ['tab' => 'bills', 'id' => hr_in('bill_id')];
            $reason = mb_substr(hr_in('reason'), 0, 200);
            if (!$bill || $bill['status'] !== 'Open' || hr_val("SELECT 1 FROM fin_vouchers WHERE source_type = 'fin_bills' AND source_id = ? AND status = 'Released'", [$bill['bill_id']])) {
                throw new RuntimeException('Only an unpaid bill can be voided.');
            }
            if ($reason === '') {
                throw new RuntimeException('Write why the bill is voided.');
            }
            erp_tx(static function () use ($bill, $reason) {
                hr_exec("UPDATE fin_bills SET status = 'Void' WHERE bill_id = ?", [$bill['bill_id']]);
                hr_exec("UPDATE fin_vouchers SET status = 'Void', note = ? WHERE source_type = 'fin_bills' AND source_id = ?", ['Bill voided: ' . $reason, $bill['bill_id']]);
                hr_exec('UPDATE receiving_reports SET bill_id = NULL WHERE bill_id = ?', [$bill['bill_id']]);
                hr_exec("DELETE FROM fin_budget_usage WHERE source = 'fin_bills' AND source_id = ?", [$bill['bill_id']]);
                $entry = hr_val("SELECT entry_id FROM fin_journal WHERE source = 'Supplier bill' AND source_id = ?", [$bill['bill_id']]);
                if ($entry) {
                    fin_reverse($entry, date('Y-m-d'), 'Void ' . $bill['bill_no'] . ': ' . $reason);
                }
                if ($bill['po_id']) {
                    log_po_commit($bill['po_id']);
                }
            });
            hr_audit('fin.bill.void', ['bill_no' => $bill['bill_no'], 'reason' => $reason]);
            hr_flash('info', $bill['bill_no'] . ' voided and reversed. Deliveries on its PO are waiting for an invoice again.');
        }

        if (in_array($action, ['approve', 'reject', 'release', 'resubmit'], true)) {
            $voucher = hr_one('SELECT * FROM fin_vouchers WHERE voucher_id = ?', [hr_in('voucher_id')]);
            if (!$voucher) {
                throw new RuntimeException('Voucher not found.');
            }
            $note = mb_substr(hr_in('note'), 0, 500);
            if ($action === 'approve') {
                hr_require('disbursement.approve');
                hr_step_up_require('approve this payment');
                if (!in_array($voucher['status'], ['Pending approval', 'Pending 2nd approval'], true)) {
                    throw new RuntimeException('This voucher is not waiting for approval.');
                }
                if ($voucher['prepared_by'] === $me['user_id'] || $voucher['approved_by'] === $me['user_id']) {
                    throw new RuntimeException('You prepared this voucher, so someone else must approve it.');
                }
                if ($voucher['status'] === 'Pending 2nd approval') {
                    if ($voucher['approved_by'] === $me['user_id']) {
                        throw new RuntimeException('The first approver cannot give the second approval.');
                    }
                    hr_exec("UPDATE fin_vouchers SET status = 'Approved', approved2_by = ?, approved2_at = NOW() WHERE voucher_id = ? AND status = 'Pending 2nd approval'", [$me['user_id'], $voucher['voucher_id']]);
                    hr_audit('fin.voucher.approve_second', ['voucher_no' => $voucher['voucher_no'], 'payee' => $voucher['payee_name'], 'amount' => $voucher['net_amount']]);
                    hr_notify_permission('disbursement.release', null, 'fin_vouchers', $voucher['voucher_id'], 'Payment ready to release', $voucher['voucher_no'] . ' to ' . $voucher['payee_name'] . ': ' . hr_money($voucher['net_amount']) . '.');
                    hr_flash('success', $voucher['voucher_no'] . ' received its second approval. The cashier can release it.');
                } else {
                    $threshold = erp_amount_setting('fin_dual_approval_amount', 100000.0);
                    $large = (float) $voucher['net_amount'] >= $threshold;
                    $nextStatus = $large ? 'Pending 2nd approval' : 'Approved';
                    hr_exec(
                        'UPDATE fin_vouchers SET status = ?, approved_by = ?, approved_at = NOW() WHERE voucher_id = ? AND status = \'Pending approval\'',
                        [$nextStatus, $me['user_id'], $voucher['voucher_id']]
                    );
                    hr_audit('fin.voucher.approve', ['voucher_no' => $voucher['voucher_no'], 'payee' => $voucher['payee_name'], 'amount' => $voucher['net_amount'], 'awaiting_second_approval' => $large]);
                    if ($large) {
                        hr_notify_permission('disbursement.approve', null, 'fin_vouchers', $voucher['voucher_id'], 'Second payment approval needed', $voucher['voucher_no'] . ' to ' . $voucher['payee_name'] . ': ' . hr_money($voucher['net_amount']) . '.');
                        hr_flash('success', $voucher['voucher_no'] . ' is waiting for a second approver because it is at least ' . hr_money($threshold) . '.');
                    } else {
                        hr_notify_permission('disbursement.release', null, 'fin_vouchers', $voucher['voucher_id'], 'Payment ready to release', $voucher['voucher_no'] . ' to ' . $voucher['payee_name'] . ': ' . hr_money($voucher['net_amount']) . '.');
                        hr_flash('success', $voucher['voucher_no'] . ' approved. The cashier can release it.');
                    }
                }
            }
            if ($action === 'reject') {
                hr_require('disbursement.approve');
                hr_step_up_require('reject this payment');
                if (!in_array($voucher['status'], ['Pending approval', 'Pending 2nd approval', 'Approved'], true) || $note === '') {
                    throw new RuntimeException('Write why the payment is rejected.');
                }
                hr_exec("UPDATE fin_vouchers SET status = 'Rejected', note = ? WHERE voucher_id = ?", [$note, $voucher['voucher_id']]);
                hr_audit('fin.voucher.reject', ['voucher_no' => $voucher['voucher_no'], 'note' => $note]);
                hr_flash('info', $voucher['voucher_no'] . ($voucher['source_type'] === 'fin_bills' ? ' rejected. The bill stays open until it is corrected or voided.' : ' rejected: it will not be paid through FIN.'));
            }
            if ($action === 'resubmit') {
                hr_require('payables.manage');
                if ($voucher['status'] !== 'Rejected' || $voucher['source_type'] !== 'fin_bills') {
                    throw new RuntimeException('Only a rejected supplier voucher can be sent again.');
                }
                hr_exec("UPDATE fin_vouchers SET status = 'Pending approval', prepared_by = ?, note = ? WHERE voucher_id = ?", [$me['user_id'], $note ?: null, $voucher['voucher_id']]);
                hr_flash('success', $voucher['voucher_no'] . ' sent for approval again.');
            }
            if ($action === 'release') {
                hr_require('disbursement.release');
                hr_step_up_require('release this payment');
                $method = in_array(hr_in('method'), FIN_PAY_METHODS, true) ? hr_in('method') : 'Bank transfer';
                if ($method !== 'Cash' && hr_in('reference_no') === '') {
                    throw new RuntimeException('Enter the check number or bank transfer reference.');
                }
                fin_release_voucher($voucher, $method, hr_in('reference_no'), hr_in('cash_account') ?: '1010');
                hr_flash('success', $voucher['voucher_no'] . ' released: ' . hr_money($voucher['net_amount']) . ' to ' . $voucher['payee_name'] . '.'
                    . ($voucher['source_type'] === 'payroll_periods' ? ' Employees can now see their payslips.' : ''));
            }
            $back = ['voucher' => $voucher['voucher_id']];
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($back));
}

$tabs = [];
if (hr_can('disbursement.approve') || hr_can('disbursement.release') || hr_can('payables.manage')) {
    $q = fin_queue_counts();
    $tabs['vouchers'] = ['Payments', $q['to_approve'] + $q['to_release']];
}
if (hr_can('payables.manage')) {
    $tabs['bills'] = ['Supplier bills', (int) hr_val("SELECT COUNT(DISTINCT po_id) FROM receiving_reports WHERE bill_id IS NULL")];
}
$tab = erp_current_tab($tabs);
$voucherView = hr_get('voucher') !== '' ? hr_one('SELECT v.*, d.name AS department_name, p.username AS preparer, a.username AS approver, a2.username AS second_approver, r.username AS releaser FROM fin_vouchers v
                                                     LEFT JOIN departments d ON d.department_id = v.department_id LEFT JOIN users p ON p.user_id = v.prepared_by
                                                     LEFT JOIN users a ON a.user_id = v.approved_by LEFT JOIN users a2 ON a2.user_id = v.approved2_by LEFT JOIN users r ON r.user_id = v.released_by
                                                    WHERE v.voucher_id = ? OR (v.source_type = "fin_bills" AND v.source_id = ?)', [hr_get('voucher'), hr_get('voucher')]) : null;
$billView = $tab === 'bills' && hr_get('id') !== '' ? bill_load(hr_get('id')) : null;
$releaseForm = static function (array $v): string {
    $blocked = fin_voucher_release_block_reason($v, (string) ($_SESSION['user_id'] ?? ''));
    return '<form method="post" class="hr-inline-form" style="flex-wrap:wrap" data-step-up="release payment">' . hr_csrf_field() . '<input type="hidden" name="voucher_id" value="' . hr_e($v['voucher_id']) . '">'
        . '<select class="hr-input" name="method" aria-label="Payment method">' . hr_options(FIN_PAY_METHODS, 'Bank transfer') . '</select>'
        . '<select class="hr-input" name="cash_account" aria-label="Paid from">' . fin_cash_account_options('1010') . '</select>'
        . '<input class="hr-input" name="reference_no" maxlength="64" placeholder="Check / transfer ref." aria-label="Reference" style="width:150px">'
        . '<button class="ui-action ui-action-approve" name="action" value="release"' . ($blocked ? ' disabled title="' . hr_e($blocked) . '"' : '') . ' data-ui-confirm="Release ' . hr_e(hr_money($v['net_amount'])) . ' to ' . hr_e($v['payee_name']) . '?" data-ui-confirm-accept="Release payment" data-ui-confirm-tone="primary">Release</button>'
        . ($blocked ? '<small class="hr-muted">' . hr_e($blocked) . '</small>' : '') . '</form>';
};
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Payables & Payments | ' . $tabs[$tab][0]); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Payables & Payments | ' . $tabs[$tab][0], 'fin_payables'); ?>

<?php if ($voucherView): $v = $voucherView;
    $entries = hr_all("SELECT entry_id, entry_no, description FROM fin_journal WHERE (source = 'Payment' AND source_id = ?) OR (source IN ('Payroll', 'Claim', 'Final pay', 'Supplier bill') AND source_id = ?)", [$v['voucher_id'], $v['source_id']]); ?>
  <p><a class="hr-link" href="<?= hr_e(hr_self()) ?>">← Payments</a></p>
  <div class="hr-split hr-split-form">
    <section class="hr-card">
      <div class="hr-card-title"><span><?= hr_e($v['voucher_no']) ?> <?= hr_badge($v['status']) ?></span><small><?= hr_e($v['payee_type']) ?> · <a class="hr-link" href="<?= hr_e(voucher_source_url($v)) ?>">open source</a></small></div>
      <dl class="hr-kv">
        <dt>Pay to</dt><dd><?= hr_e($v['payee_name']) ?><?= $v['department_name'] ? ' · ' . hr_e($v['department_name']) : '' ?></dd>
        <dt>For</dt><dd><?= hr_e($v['description']) ?></dd>
        <dt>Amount</dt><dd><?= hr_money($v['gross_amount']) ?><?= (float) $v['ewt_amount'] > 0 ? ' − EWT ' . hr_money($v['ewt_amount']) : '' ?> = <strong><?= hr_money($v['net_amount']) ?></strong></dd>
        <dt>Prepared</dt><dd><?= $v['prepared_by'] ? hr_e($v['preparer'] ?? '') : 'Created from HR after approval there' ?> · <?= hr_datetime($v['created_at']) ?></dd>
        <?php if ($v['approved_at']): ?><dt>Approved</dt><dd><?= hr_e($v['approver'] ?? '') ?> · <?= hr_datetime($v['approved_at']) ?></dd><?php endif; ?>
        <?php if ($v['approved2_at']): ?><dt>Second approval</dt><dd><?= hr_e($v['second_approver'] ?? '') ?> · <?= hr_datetime($v['approved2_at']) ?></dd><?php endif; ?>
        <?php if ($v['released_at']): ?><dt>Released</dt><dd><?= hr_e($v['releaser'] ?? '') ?> · <?= hr_datetime($v['released_at']) ?> · <?= hr_e(trim($v['method'] . ' ' . ($v['reference_no'] ?? ''))) ?> · from <?= hr_e($v['cash_account'] . ' ' . fin_account_name((string) $v['cash_account'])) ?></dd><?php endif; ?>
        <?php if ($v['note']): ?><dt>Note</dt><dd><?= hr_e($v['note']) ?></dd><?php endif; ?>
      </dl>
      <?php if ($entries && hr_can('ledger.view')): ?><div class="hr-section-title" style="margin-top:12px">Ledger</div>
        <?php foreach ($entries as $e): ?><div class="hr-tile"><a class="hr-link" href="<?= hr_e(erp_doc_url('fin_journal', $e['entry_id'])) ?>"><?= hr_e($e['entry_no']) ?></a><span><?= hr_e($e['description']) ?></span></div><?php endforeach; ?><?php endif; ?>
    </section>
    <aside class="hr-card">
      <?php if (in_array($v['status'], ['Pending approval', 'Pending 2nd approval'], true) && hr_can('disbursement.approve') && $v['prepared_by'] !== $me['user_id'] && $v['approved_by'] !== $me['user_id']): ?>
        <div class="hr-card-title"><?= $v['status'] === 'Pending 2nd approval' ? 'Give second approval' : 'Approve payment' ?></div>
        <form method="post" class="hr-form" data-step-up="approve this payment"><?= hr_csrf_field() ?><input type="hidden" name="voucher_id" value="<?= hr_e($v['voucher_id']) ?>">
          <label class="hr-field"><span>Note (needed to reject)</span><input name="note" maxlength="500"></label>
          <div class="hr-actions"><button class="ui-button ui-button-primary" name="action" value="approve">Approve</button><button class="ui-button ui-button-secondary" name="action" value="reject">Reject</button></div></form>
      <?php elseif ($v['status'] === 'Approved' && hr_can('disbursement.release')): ?>
        <div class="hr-card-title">Release payment</div><?= $releaseForm($v) ?>
      <?php elseif ($v['status'] === 'Rejected' && $v['source_type'] === 'fin_bills' && hr_can('payables.manage')): ?>
        <div class="hr-card-title">Send again</div>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="voucher_id" value="<?= hr_e($v['voucher_id']) ?>">
          <label class="hr-field"><span>What was corrected</span><input name="note" maxlength="500"></label><button class="ui-button ui-button-primary" name="action" value="resubmit">Send for approval</button></form>
      <?php else: ?><div class="hr-card-title">Status</div><p class="hr-muted"><?= hr_e($v['status']) ?>.</p><?php endif; ?>
    </aside>
  </div>

<?php elseif ($tab === 'bills'):
    $unbilled = hr_all("SELECT po.po_id, po.po_no, s.name AS supplier, SUM(rr.total_value) AS value, COUNT(*) AS deliveries FROM receiving_reports rr JOIN purchase_orders po ON po.po_id = rr.po_id
                          JOIN suppliers s ON s.supplier_id = po.supplier_id WHERE rr.bill_id IS NULL GROUP BY po.po_id ORDER BY MIN(rr.received_date)");
    $bills = hr_all("SELECT b.*, s.name AS supplier, (SELECT status FROM fin_vouchers v WHERE v.source_type = 'fin_bills' AND v.source_id = b.bill_id) AS voucher_status
                       FROM fin_bills b JOIN suppliers s ON s.supplier_id = b.supplier_id WHERE b.status = 'Open' OR b.created_at >= DATE_SUB(CURDATE(), INTERVAL 60 DAY) ORDER BY b.status = 'Open' DESC, b.due_date"); ?>
  <div class="hr-split hr-split-form">
    <div>
      <section class="hr-card">
        <div class="hr-card-title">Payables and disbursement</div>
        <?php if ($billView): ?>
          <p><a class="hr-link" href="<?= hr_e(hr_self(['tab' => 'bills'])) ?>">← All bills</a></p>
          <div class="hr-section-title"><?= hr_e($billView['bill_no']) ?> <?= hr_badge($billView['status'] === 'Open' ? 'Unpaid' : $billView['status']) ?> <?= hr_badge($billView['match_status']) ?></div>
          <dl class="hr-kv">
            <dt>Supplier</dt><dd><a class="hr-link" href="<?= hr_e(erp_doc_url('suppliers', $billView['supplier_id'])) ?>"><?= hr_e($billView['supplier']) ?></a> · invoice <?= hr_e($billView['supplier_invoice_no']) ?> · <?= hr_date($billView['invoice_date']) ?></dd>
            <dt>For</dt><dd><?= hr_e($billView['description']) ?><?= $billView['po_no'] ? ' · <a class="hr-link" href="' . hr_e(erp_doc_url('purchase_orders', (string) $billView['po_id'])) . '">' . hr_e($billView['po_no']) . '</a>' : '' ?> · <?= hr_e($billView['department_name'] ?? '') ?></dd>
            <?php if ($billView['po_id']): ?><dt>3-way match</dt><dd>Received at PO prices <?= hr_money($billView['received_value']) ?> · invoice <?= hr_money($billView['net_amount']) ?></dd><?php endif; ?>
            <dt>Amount</dt><dd><?= hr_money($billView['net_amount']) ?> + VAT <?= hr_money($billView['vat_amount']) ?> = <?= hr_money($billView['gross_amount']) ?> · EWT <?= hr_money($billView['ewt_amount']) ?> · pay <strong><?= hr_money((float) $billView['gross_amount'] - (float) $billView['ewt_amount']) ?></strong></dd>
            <dt>Due</dt><dd><?= hr_date($billView['due_date']) ?></dd>
          </dl>
          <p><a class="hr-link" href="<?= hr_e(hr_self(['voucher' => $billView['bill_id']])) ?>">Payment voucher</a></p>
          <?php if ($billView['status'] === 'Open'): ?>
            <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="bill_void"><input type="hidden" name="bill_id" value="<?= hr_e($billView['bill_id']) ?>">
              <input class="hr-input" name="reason" maxlength="200" required placeholder="Why void it?" aria-label="Void reason">
              <button class="ui-action ui-action-delete" type="submit" data-ui-confirm="Void <?= hr_e($billView['bill_no']) ?>?" data-ui-confirm-accept="Void bill">Void bill</button></form>
          <?php endif; ?>
        <?php else: ?>
          <div class="hr-section-title">Deliveries waiting for the supplier's invoice</div>
          <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>PO</th><th>Supplier</th><th class="hr-num">Received value</th><th></th></tr></thead><tbody>
          <?php foreach ($unbilled as $u): ?><tr><td data-label="PO"><a class="hr-link" href="<?= hr_e(erp_doc_url('purchase_orders', $u['po_id'])) ?>"><?= hr_e($u['po_no']) ?></a><br><small class="hr-muted"><?= (int) $u['deliveries'] ?> delivery(ies)</small></td>
            <td data-label="Supplier"><?= hr_e($u['supplier']) ?></td><td data-label="Received" class="hr-num"><?= hr_money($u['value']) ?></td>
            <td data-label=""><a class="ui-action ui-action-edit" href="<?= hr_e(hr_self(['tab' => 'bills', 'po' => $u['po_id']])) ?>">Record invoice</a></td></tr><?php endforeach; ?>
          <?php if (!$unbilled) {
              echo hr_empty(4, 'Every delivery has its invoice.');
          } ?>
          </tbody></table></div>
          <div class="hr-section-title" style="margin-top:16px">Bills</div>
          <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Bill</th><th>Supplier</th><th>Due</th><th class="hr-num">To pay</th><th>Status</th></tr></thead><tbody>
          <?php foreach ($bills as $b): $overdue = $b['status'] === 'Open' && $b['due_date'] < date('Y-m-d'); ?>
            <tr><td data-label="Bill"><a class="hr-link" href="<?= hr_e(hr_self(['tab' => 'bills', 'id' => $b['bill_id']])) ?>"><strong><?= hr_e($b['bill_no']) ?></strong></a><br><small class="hr-muted">Invoice <?= hr_e($b['supplier_invoice_no']) ?> · <?= hr_e($b['match_status']) ?></small></td>
              <td data-label="Supplier"><?= hr_e($b['supplier']) ?></td><td data-label="Due"><?= hr_date($b['due_date']) ?> <?= $overdue ? hr_badge('Overdue') : '' ?></td>
              <td data-label="To pay" class="hr-num"><?= hr_money((float) $b['gross_amount'] - (float) $b['ewt_amount']) ?></td>
              <td data-label="Status"><?= hr_badge($b['status'] === 'Open' ? 'Unpaid' : $b['status']) ?><?= $b['voucher_status'] && $b['status'] === 'Open' ? '<br><small class="hr-muted">Voucher: ' . hr_e($b['voucher_status']) . '</small>' : '' ?></td></tr>
          <?php endforeach; ?>
          <?php if (!$bills) {
              echo hr_empty(5, 'No bills yet.');
          } ?>
          </tbody></table></div>
        <?php endif; ?>
      </section>
    </div>
    <aside class="hr-card">
      <?php $poPick = hr_get('po') !== '' ? hr_one('SELECT po.*, s.name AS supplier, s.vat_registered, s.ewt_rate FROM purchase_orders po JOIN suppliers s ON s.supplier_id = po.supplier_id WHERE po.po_id = ?', [hr_get('po')]) : null;
$pickValue = $poPick ? (float) hr_val('SELECT COALESCE(SUM(total_value), 0) FROM receiving_reports WHERE po_id = ? AND bill_id IS NULL', [$poPick['po_id']]) : 0; ?>
      <div class="hr-card-title">Supplier invoice for a PO</div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="bill_po">
        <label class="hr-field"><span>Purchase order</span><select name="po_id" required><?= hr_options_map(array_column(array_map(static fn ($u) => ['id' => $u['po_id'], 'label' => $u['po_no'] . ' · ' . $u['supplier'] . ' · ' . hr_money($u['value'])], $unbilled), 'label', 'id'), $poPick['po_id'] ?? null, true, 'Select PO…') ?></select></label>
        <?php if ($poPick): ?><p class="hr-muted" style="margin:0">Received and not yet invoiced: <strong><?= hr_money($pickValue) ?></strong> before VAT<?= $poPick['vat_registered'] ? ' (+ ' . hr_money(fin_vat($pickValue)) . ' VAT)' : '' ?>. The invoice must match within <?= hr_money($tolerance) ?>.</p><?php endif; ?>
        <div class="hr-form-row">
          <label class="hr-field"><span>Supplier invoice no.</span><input name="supplier_invoice_no" required maxlength="64"></label>
          <label class="hr-field"><span>Invoice date</span><input type="date" name="invoice_date" required max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>"></label>
        </div>
        <label class="hr-field"><span>Amount before VAT</span><input type="number" name="net_amount" min="0.01" step="0.01" required value="<?= $poPick ? hr_e(number_format($pickValue, 2, '.', '')) : '' ?>"></label>
        <button class="ui-button ui-button-primary" type="submit">Match and record</button>
      </form>
      <div class="hr-card-title" style="margin-top:20px">Bill without a PO</div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="bill_direct">
        <label class="hr-field"><span>Supplier</span><select name="supplier_id" required><?= log_supplier_options(null, false) ?></select></label>
        <label class="hr-field"><span>Department charged</span><select name="department_id" required><?= hr_department_options() ?></select></label>
        <label class="hr-field"><span>Expense account</span><select name="account_code" required><?= fin_account_options('5400', ['Expense', 'Asset'], false) ?></select></label>
        <label class="hr-field"><span>Description</span><input name="description" required maxlength="255" placeholder="For example: November electricity"></label>
        <label class="hr-field"><span>For an HR2 training session (trainer's bill)</span><select name="training_session_id"><?= hr_options_map(array_column(hr_all("SELECT s.session_id, CONCAT(s.title, ' · ', DATE_FORMAT(s.starts_at, '%b %e'), ' · est. ', FORMAT(s.estimated_cost, 2)) AS label FROM training_sessions s
            WHERE s.estimated_cost > 0 AND s.status <> 'Cancelled' AND NOT EXISTS (SELECT 1 FROM fin_bills b WHERE b.training_session_id = s.session_id AND b.status <> 'Void') ORDER BY s.starts_at DESC"), 'label', 'session_id'), null, true, 'Not a training bill') ?></select></label>
        <div class="hr-form-row">
          <label class="hr-field"><span>Invoice no.</span><input name="supplier_invoice_no" required maxlength="64"></label>
          <label class="hr-field"><span>Invoice date</span><input type="date" name="invoice_date" required max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>"></label>
        </div>
        <div class="hr-form-row">
          <label class="hr-field"><span>Amount before VAT</span><input type="number" name="net_amount" min="0.01" step="0.01" required></label>
          <label class="hr-field"><span>VAT</span><select name="vat"><?= hr_options_map(['1' => 'Add 12% if VAT-registered', '0' => 'No VAT'], '1') ?></select></label>
        </div>
        <?php if (hr_can('budget.override')): ?><label class="hr-field"><span>Reason if over budget (Finance Manager)</span><input name="override_reason" maxlength="500"></label><?php endif; ?>
        <p class="hr-muted" style="margin:0">Checked against the department's budget for that account. Withholding tax follows the supplier's EWT rate.</p>
        <button class="ui-button ui-button-primary" type="submit"<?= hr_can('budget.override') ? ' data-step-up="override this budget if needed"' : '' ?>>Record bill</button>
      </form>
    </aside>
  </div>

<?php else:
    $pending = hr_all("SELECT * FROM fin_vouchers WHERE status IN ('Pending approval', 'Pending 2nd approval') ORDER BY status = 'Pending 2nd approval' DESC, created_at");
    $approved = hr_all("SELECT * FROM fin_vouchers WHERE status = 'Approved' ORDER BY FIELD(payee_type, 'Payroll', 'Final pay', 'Employee claim', 'Supplier'), created_at");
    $recent = hr_all("SELECT * FROM fin_vouchers WHERE status IN ('Released', 'Rejected') ORDER BY COALESCE(released_at, created_at) DESC LIMIT 40");
    $row = static function (array $v, string $actions = '') {
        return '<tr><td data-label="Voucher"><a class="hr-link" href="' . hr_e(hr_self(['voucher' => $v['voucher_id']])) . '"><strong>' . hr_e($v['voucher_no']) . '</strong></a><br><small class="hr-muted">' . hr_e($v['payee_type']) . '</small></td>'
            . '<td data-label="Pay to">' . hr_e($v['payee_name']) . '<br><small class="hr-muted">' . hr_e($v['description']) . '</small></td>'
            . '<td data-label="Amount" class="hr-num">' . hr_money($v['net_amount']) . ((float) $v['ewt_amount'] > 0 ? '<br><small class="hr-muted">EWT ' . hr_money($v['ewt_amount']) . '</small>' : '') . '</td>'
            . '<td data-label="Status">' . hr_badge($v['status']) . '</td><td data-label="">' . $actions . '</td></tr>';
    }; ?>
  <section class="hr-card">
    <div class="hr-card-title">Payables and disbursement <small>Payroll, claims and final pay come from HR already approved</small></div>
    <div class="hr-section-title">Waiting for approval <small class="hr-muted">Supplier payments and large HR payments · Finance Manager</small></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Voucher</th><th>Pay to</th><th class="hr-num">Amount</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($pending as $v) {
        $can = hr_can('disbursement.approve') && $v['prepared_by'] !== $me['user_id'] && $v['approved_by'] !== $me['user_id'];
        $label = $v['status'] === 'Pending 2nd approval' ? 'Second approval' : 'Approve';
        echo $row($v, $can ? '<form method="post" class="hr-inline-form" data-step-up="approve this payment">' . hr_csrf_field() . '<input type="hidden" name="voucher_id" value="' . hr_e($v['voucher_id']) . '"><button class="ui-action ui-action-approve" name="action" value="approve">' . $label . '</button></form>' : '<span class="hr-muted">Needs another approver</span>');
    } ?>
    <?php if (!$pending) {
        echo hr_empty(5, 'Nothing waiting for approval.');
    } ?>
    </tbody></table></div>
    <div class="hr-section-title" style="margin-top:16px">Ready to release <small class="hr-muted">Cashier</small></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Voucher</th><th>Pay to</th><th class="hr-num">Amount</th><th>Status</th><th>Release</th></tr></thead><tbody>
    <?php foreach ($approved as $v) {
        echo $row($v, hr_can('disbursement.release') ? $releaseForm($v) : '<span class="hr-muted">Waiting for the cashier</span>');
    } ?>
    <?php if (!$approved) {
        echo hr_empty(5, 'Nothing to release.');
    } ?>
    </tbody></table></div>
    <div class="hr-section-title" style="margin-top:16px">Recent</div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Voucher</th><th>Pay to</th><th class="hr-num">Amount</th><th>Status</th><th>When</th></tr></thead><tbody>
    <?php foreach ($recent as $v) {
        echo $row($v, hr_datetime($v['released_at'] ?? $v['created_at']) . ($v['method'] ? '<br><small class="hr-muted">' . hr_e($v['method'] . ' ' . ($v['reference_no'] ?? '')) . '</small>' : ''));
    } ?>
    <?php if (!$recent) {
        echo hr_empty(5, 'No payments yet.');
    } ?>
    </tbody></table></div>
  </section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
