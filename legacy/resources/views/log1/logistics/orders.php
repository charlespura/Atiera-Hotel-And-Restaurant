<?php
/**
 * log1/logistics/orders.php, drawn by app/Http/Controllers/Log1/Logistics/OrdersController.php.
 *
 * Values from the controller: $fromRr, $me, $orders, $poLimit, $prView, $quotesFrom, $ready, $tab, $tabs, $view.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Purchase Orders | ' . $tabs[$tab][0]); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Purchase Orders | ' . $tabs[$tab][0], 'log1_orders'); ?>

<?php if ($prView): $quotes = po_quotes($prView['pr_id']);
    $prLines = hr_all('SELECT * FROM purchase_request_lines WHERE pr_id = ? ORDER BY line_id', [$prView['pr_id']]);
    $needed = (float) $prView['estimated_total'] >= $quotesFrom ? 3 : 1; ?>
  <p><a class="hr-link" href="<?= hr_e(hr_self(['tab' => 'ready'])) ?>">← Ready to order</a></p>
  <div class="hr-split hr-split-form">
    <div>
      <section class="hr-card">
        <div class="hr-card-title"><span><a class="hr-link" href="<?= hr_e(erp_doc_url('purchase_requests', $prView['pr_id'])) ?>"><?= hr_e($prView['pr_no']) ?></a> <?= hr_badge($prView['status']) ?></span>
          <small><?= hr_e($prView['department_name']) ?> · estimate <?= hr_money($prView['estimated_total']) ?></small></div>
        <p style="margin-top:0"><?= hr_e($prView['purpose']) ?></p>
        <div class="hr-section-title">Quotations <small class="hr-muted"><?= count($quotes) ?> of <?= $needed ?> needed</small></div>
        <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Supplier</th><th class="hr-num">Quoted (before VAT)</th><th>Delivery</th><th>Notes</th><th></th></tr></thead><tbody>
        <?php foreach ($quotes as $i => $q): ?>
          <tr><td data-label="Supplier"><?= hr_e($q['supplier']) ?> <?= $q['supplier_status'] !== 'Accredited' ? hr_badge('Pending') : '' ?> <?= $i === 0 ? '<span class="hr-badge hr-badge-success">Lowest</span>' : '' ?></td>
            <td data-label="Quoted" class="hr-num"><?= hr_money($q['amount']) ?></td><td data-label="Delivery"><?= $q['delivery_days'] !== null ? (int) $q['delivery_days'] . ' days' : '—' ?></td>
            <td data-label="Notes"><?= hr_e($q['notes'] ?? '') ?></td>
            <td data-label=""><?php if ($prView['status'] === 'Approved'): ?><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="pr_id" value="<?= hr_e($prView['pr_id']) ?>"><input type="hidden" name="quote_id" value="<?= hr_e($q['quote_id']) ?>">
              <button class="ui-action ui-action-delete" name="action" value="quote_delete">Remove</button></form><?php endif; ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$quotes) {
            echo hr_empty(5, 'No quotations yet.');
        } ?>
        </tbody></table></div>
        <?php if ($prView['status'] === 'Approved'): ?>
        <form method="post" class="hr-inline-form" style="margin-top:12px;flex-wrap:wrap"><?= hr_csrf_field() ?><input type="hidden" name="action" value="quote_save"><input type="hidden" name="pr_id" value="<?= hr_e($prView['pr_id']) ?>">
          <select class="hr-input" name="supplier_id" required aria-label="Supplier"><?= log_supplier_options(null, false) ?></select>
          <input class="hr-input" type="number" name="amount" min="0.01" step="0.01" required placeholder="Total before VAT" aria-label="Quoted total">
          <input class="hr-input" type="number" name="delivery_days" min="0" placeholder="Delivery days" style="width:120px" aria-label="Delivery days">
          <input class="hr-input" name="notes" maxlength="255" placeholder="Notes (validity, terms)" aria-label="Notes">
          <button class="ui-button ui-button-secondary" type="submit">Add quotation</button>
        </form>
        <?php endif; ?>
      </section>
    </div>
    <aside class="hr-card">
      <div class="hr-card-title">Create purchase order</div>
      <?php if ($prView['status'] !== 'Approved'): ?><p class="hr-muted">This request is <?= hr_e(strtolower($prView['status'])) ?>.</p>
      <?php elseif (count($quotes) < $needed): ?><p class="hr-muted">Record <?= $needed ?> quotation(s) first<?= $needed === 3 ? ' (the estimate is ' . hr_money($quotesFrom) . ' or more)' : '' ?>.</p>
      <?php else: ?>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="create_po"><input type="hidden" name="pr_id" value="<?= hr_e($prView['pr_id']) ?>">
        <label class="hr-field"><span>Supplier (accredited)</span><select name="supplier_id" required>
          <?php foreach ($quotes as $q): if ($q['supplier_status'] !== 'Accredited') {
              continue;
          } ?><option value="<?= hr_e($q['supplier_id']) ?>"><?= hr_e($q['supplier'] . ' · ' . hr_money($q['amount'])) ?></option><?php endforeach; ?>
        </select></label>
        <?php foreach ($prLines as $l): ?>
          <div class="hr-form-row">
            <label class="hr-field"><span><?= hr_e($l['description']) ?> (<?= hr_e($l['unit']) ?>)</span><input type="number" name="qty[<?= hr_e($l['line_id']) ?>]" min="0" step="0.001" value="<?= hr_e(log_qty($l['qty'])) ?>" aria-label="Quantity"></label>
            <label class="hr-field"><span>Unit price</span><input type="number" name="price[<?= hr_e($l['line_id']) ?>]" min="0" step="0.01" value="<?= hr_e(number_format((float) $l['est_unit_cost'], 2, '.', '')) ?>" required></label>
          </div>
        <?php endforeach; ?>
        <label class="hr-field"><span>Expected delivery</span><input type="date" name="expected_date" min="<?= date('Y-m-d') ?>" value="<?= hr_e($prView['needed_by'] ?? '') ?>"></label>
        <label class="hr-field"><span>Notes / reason for the supplier chosen</span><textarea name="notes" rows="2" maxlength="500" placeholder="Needed when it is not the lowest quotation"></textarea></label>
        <p class="hr-muted" style="margin:0">Prices are before VAT. POs of <?= hr_money($poLimit) ?> or more wait for the Finance Manager.</p>
        <button class="ui-button ui-button-primary" type="submit">Create purchase order</button>
      </form>
      <?php endif; ?>
    </aside>
  </div>

<?php elseif ($view): $lines = po_lines($view['po_id']);
    $rrs = hr_all('SELECT rr.*, s.name AS storeroom, u.username FROM receiving_reports rr JOIN storerooms s ON s.storeroom_id = rr.storeroom_id LEFT JOIN users u ON u.user_id = rr.received_by WHERE rr.po_id = ? ORDER BY rr.created_at', [$view['po_id']]);
    $bills = hr_all('SELECT bill_id, bill_no, supplier_invoice_no, gross_amount, status FROM fin_bills WHERE po_id = ? ORDER BY created_at', [$view['po_id']]); ?>
  <p><a class="hr-link" href="<?= hr_e(hr_self()) ?>">← Purchase orders</a></p>
  <div class="hr-split hr-split-form">
    <div>
      <section class="hr-card">
        <div class="hr-card-title"><span><?= hr_e($view['po_no']) ?> <?= hr_badge($view['status']) ?></span>
          <small><?= hr_e($view['supplier']) ?> · <?= hr_e($view['department_name']) ?><?= $view['pr_no'] ? ' · <a class="hr-link" href="' . hr_e(erp_doc_url('purchase_requests', (string) $view['pr_id'])) . '">' . hr_e($view['pr_no']) . '</a>' : '' ?></small></div>
        <dl class="hr-kv">
          <dt>Ordered</dt><dd><?= hr_date($view['order_date']) ?><?= $view['expected_date'] ? ' · expected ' . hr_date($view['expected_date']) : '' ?></dd>
          <dt>Amount</dt><dd><?= hr_money($view['net_total']) ?> + VAT <?= hr_money($view['vat_total']) ?> = <strong><?= hr_money($view['total']) ?></strong></dd>
          <?php if ($view['notes']): ?><dt>Notes</dt><dd><?= hr_e($view['notes']) ?></dd><?php endif; ?>
        </dl>
        <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Item</th><th class="hr-num">Ordered</th><th class="hr-num">Received</th><th class="hr-num">Unit price</th><th class="hr-num">Amount</th></tr></thead><tbody>
        <?php foreach ($lines as $l): ?>
          <tr><td data-label="Item"><?= hr_e($l['description']) ?><br><small class="hr-muted"><?= $l['sku'] ? hr_e($l['sku']) . ' · stock item' : hr_e($l['account_code'] . ' ' . fin_account_name($l['account_code'])) ?></small></td>
            <td data-label="Ordered" class="hr-num"><?= log_qty($l['qty']) ?> <?= hr_e($l['unit']) ?></td><td data-label="Received" class="hr-num"><?= log_qty($l['qty_received']) ?></td>
            <td data-label="Unit price" class="hr-num"><?= hr_money($l['unit_price']) ?></td><td data-label="Amount" class="hr-num"><?= hr_money((float) $l['qty'] * (float) $l['unit_price']) ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
      </section>
      <section class="hr-card">
        <div class="hr-card-title">Deliveries and invoices</div>
        <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Receiving report</th><th>Storeroom</th><th>Rating</th><th class="hr-num">Value</th><th>Invoice (FIN)</th></tr></thead><tbody>
        <?php foreach ($rrs as $rr): $bill = $rr['bill_id'] ? array_values(array_filter($bills, static fn ($b) => $b['bill_id'] === $rr['bill_id']))[0] ?? null : null; ?>
          <tr<?= $fromRr && hr_get('rr') === $rr['rr_id'] ? ' style="outline:2px solid var(--accent)"' : '' ?>><td data-label="Receiving report"><strong><?= hr_e($rr['rr_no']) ?></strong><br><small class="hr-muted"><?= hr_date($rr['received_date']) ?> · <?= hr_e($rr['username'] ?? '') ?><?= $rr['delivery_receipt_no'] ? ' · DR ' . hr_e($rr['delivery_receipt_no']) : '' ?></small></td>
            <td data-label="Storeroom"><?= hr_e($rr['storeroom']) ?></td>
            <td data-label="Rating"><?= (int) $rr['quality_rating'] ?>/5 · <?= $rr['on_time'] ? 'on time' : '<span class="hr-badge hr-badge-danger">Late</span>' ?></td>
            <td data-label="Value" class="hr-num"><?= hr_money($rr['total_value']) ?></td>
            <td data-label="Invoice"><?= $bill ? hr_e($bill['bill_no'] . ' · ' . $bill['supplier_invoice_no']) . ' ' . hr_badge($bill['status'] === 'Open' ? 'Unpaid' : $bill['status']) : '<span class="hr-muted">Not yet recorded</span>' ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$rrs) {
            echo hr_empty(5, 'Nothing received yet.');
        } ?>
        </tbody></table></div>
      </section>
    </div>
    <aside class="hr-card">
      <?php if ($view['status'] === 'Pending approval' && hr_can('purchase.po.approve') && $view['created_by'] !== $me['user_id']): ?>
        <div class="hr-card-title">Approve purchase order</div>
        <p class="hr-muted">POs of <?= hr_money($poLimit) ?> or more need the Finance Manager.</p>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="po_id" value="<?= hr_e($view['po_id']) ?>">
          <label class="hr-field"><span>Note (needed to reject)</span><input name="note" maxlength="500"></label>
          <div class="hr-actions"><button class="ui-button ui-button-primary" name="action" value="po_approve">Approve</button><button class="ui-button ui-button-secondary" name="action" value="po_reject">Reject</button></div>
        </form>
      <?php elseif (in_array($view['status'], ['Issued', 'Partially received'], true) && hr_can('inventory.manage')): ?>
        <div class="hr-card-title">Receive delivery</div>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="receive"><input type="hidden" name="po_id" value="<?= hr_e($view['po_id']) ?>">
          <label class="hr-field"><span>Storeroom</span><select name="storeroom_id" required><?= log_storeroom_options() ?></select></label>
          <?php foreach ($lines as $l): $left = (float) $l['qty'] - (float) $l['qty_received'];
              if ($left <= 0.0005) {
                  continue;
              } ?>
            <label class="hr-field"><span><?= hr_e($l['description']) ?> · <?= log_qty($left) ?> <?= hr_e($l['unit']) ?> left</span>
              <input type="number" name="receive[<?= hr_e($l['line_id']) ?>]" min="0" max="<?= hr_e(log_qty($left)) ?>" step="0.001" value="<?= hr_e(log_qty($left)) ?>"></label>
          <?php endforeach; ?>
          <div class="hr-form-row">
            <label class="hr-field"><span>Date received</span><input type="date" name="received_date" max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>"></label>
            <label class="hr-field"><span>Delivery receipt no.</span><input name="delivery_receipt_no" maxlength="64"></label>
          </div>
          <label class="hr-field"><span>Quality</span><select name="quality_rating"><?= hr_options_map(['5' => '5 · Excellent', '4' => '4 · Good', '3' => '3 · Acceptable', '2' => '2 · Poor', '1' => '1 · Rejected items'], '5') ?></select></label>
          <label class="hr-field"><span>Notes</span><input name="notes" maxlength="255" placeholder="Damaged boxes, short delivery…"></label>
          <button class="ui-button ui-button-primary" type="submit">Save receiving report</button>
        </form>
      <?php else: ?>
        <div class="hr-card-title">Status</div>
        <p class="hr-muted"><?= hr_e(match ($view['status']) {
            'Pending approval' => 'Waiting for the Finance Manager.', 'Issued' => 'Sent to the supplier; waiting for delivery.', 'Partially received' => 'Part of the order was delivered.',
            'Received' => 'Fully received. Finance records the supplier invoice and pays it.', 'Closed' => 'Received, invoiced and paid.', default => 'Cancelled.'
        }) ?></p>
      <?php endif; ?>
      <?php if (in_array($view['status'], ['Pending approval', 'Issued'], true) && hr_can('purchase.order') && !$rrs): ?>
        <form method="post" class="hr-form" style="margin-top:16px"><?= hr_csrf_field() ?><input type="hidden" name="po_id" value="<?= hr_e($view['po_id']) ?>">
          <label class="hr-field"><span>Cancel reason</span><input name="note" maxlength="500"></label>
          <button class="ui-action ui-action-delete" name="action" value="po_cancel" data-ui-confirm="Cancel <?= hr_e($view['po_no']) ?>?" data-ui-confirm-accept="Cancel PO">Cancel PO</button></form>
      <?php endif; ?>
      <?php if (hr_can('logistics.documents.view')): ?><p style="margin-top:12px"><a class="hr-link" href="<?= hr_e(app_url('/log1/logistics/documents.php?q=' . rawurlencode($view['po_no']))) ?>">Documents and attachments</a></p><?php endif; ?>
    </aside>
  </div>

<?php else: ?>
  <section class="hr-card">
    <div class="hr-card-title">Purchase orders</div>
    <?php if ($tab === 'ready'): ?>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>PR</th><th>Department</th><th>Purpose</th><th class="hr-num">Estimate</th><th>Quotations</th><th></th></tr></thead><tbody>
      <?php foreach ($ready as $r): $needed = (float) $r['estimated_total'] >= $quotesFrom ? 3 : 1; ?>
        <tr><td data-label="PR"><strong><?= hr_e($r['pr_no']) ?></strong><?= $r['needed_by'] ? '<br><small class="hr-muted">Needed by ' . hr_date($r['needed_by']) . '</small>' : '' ?></td>
          <td data-label="Department"><?= hr_e($r['department_name']) ?></td><td data-label="Purpose"><?= hr_e($r['purpose']) ?></td>
          <td data-label="Estimate" class="hr-num"><?= hr_money($r['estimated_total']) ?></td><td data-label="Quotations"><?= (int) $r['quotes'] ?> of <?= $needed ?></td>
          <td data-label=""><a class="ui-action ui-action-edit" href="<?= hr_e(hr_self(['pr' => $r['pr_id']])) ?>">Order</a></td></tr>
      <?php endforeach; ?>
      <?php if (!$ready) {
          echo hr_empty(6, 'No approved purchase requests waiting.');
      } ?>
      </tbody></table></div>
    <?php else: ?>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>PO</th><th>Supplier</th><th>Department</th><th>Expected</th><th class="hr-num">Total</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($orders as $o): $late = $o['expected_date'] && $o['expected_date'] < date('Y-m-d') && in_array($o['status'], ['Issued', 'Partially received'], true); ?>
        <tr><td data-label="PO"><a class="hr-link" href="<?= hr_e(hr_self(['id' => $o['po_id']])) ?>"><strong><?= hr_e($o['po_no']) ?></strong></a><br><small class="hr-muted"><?= hr_date($o['order_date']) ?></small></td>
          <td data-label="Supplier"><?= hr_e($o['supplier']) ?></td><td data-label="Department"><?= hr_e($o['department_name']) ?></td>
          <td data-label="Expected"><?= hr_date($o['expected_date']) ?> <?= $late ? hr_badge('Overdue') : '' ?></td>
          <td data-label="Total" class="hr-num"><?= hr_money($o['total']) ?></td><td data-label="Status"><?= hr_badge($o['status']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$orders) {
          echo hr_empty(6, 'No purchase orders here.');
      } ?>
      </tbody></table></div>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
