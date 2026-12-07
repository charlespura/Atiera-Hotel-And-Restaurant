<?php
/**
 * fin/financials/payables.php, drawn by app/Http/Controllers/Fin/Financials/PayablesController.php.
 *
 * Values from the controller: $billView, $me, $releaseForm, $tab, $tabs, $tolerance, $voucherView.
 */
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
