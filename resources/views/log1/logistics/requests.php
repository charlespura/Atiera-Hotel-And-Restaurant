<?php
/**
 * log1/logistics/requests.php, drawn by app/Http/Controllers/Log1/Logistics/RequestsController.php.
 *
 * Values from the controller: $checks, $expenseOptions, $itemOptions, $me, $prefill, $requests, $showForm, $tab, $tabs, $view, $year.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Purchase Requests | ' . $tabs[$tab][0]); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Purchase Requests | ' . $tabs[$tab][0], 'log1_requests'); ?>

<?php if ($view): $lines = pr_lines($view['pr_id']);
    $check = $checks[$view['pr_id']] ?? null;
    $po = hr_one("SELECT po_id, po_no, status FROM purchase_orders WHERE pr_id = ? AND status <> 'Cancelled' ORDER BY created_at DESC LIMIT 1", [$view['pr_id']]);
    $names = array_column(hr_all('SELECT user_id, username FROM users WHERE user_id IN (?, ?)', [(string) $view['manager_by'], (string) $view['budget_by']]), 'username', 'user_id'); ?>
  <p><a class="hr-link" href="<?= hr_e(hr_self()) ?>">← Purchase requests</a></p>
  <div class="hr-split hr-split-form">
    <section class="hr-card">
      <div class="hr-card-title"><span><?= hr_e($view['pr_no']) ?> <?= hr_badge($view['status']) ?> <?= $view['over_budget'] ? hr_badge('Over budget') : '' ?></span>
        <small><?= hr_e($view['department_name']) ?> · <?= hr_money($view['estimated_total']) ?></small></div>
      <p style="margin-top:0"><?= hr_e($view['purpose']) ?></p><?php if ($view['helpdesk_ticket_id'] && $relatedHelpdeskTicketVisible): ?><p><a class="hr-link" href="<?= hr_e(app_url('/shared/helpdesk/ticket.php?id=' . rawurlencode($view['helpdesk_ticket_id']))) ?>">Open related helpdesk ticket</a></p><?php endif; ?>
      <ol class="hr-timeline" style="display:flex;gap:24px;flex-wrap:wrap">
        <li style="border:0">Requested <time><?= hr_e($view['requester']) ?> · <?= hr_datetime($view['created_at']) ?></time></li>
        <li style="border:0">Department head <time><?= $view['manager_at'] ? hr_e($names[$view['manager_by']] ?? '') . ' · ' . hr_datetime($view['manager_at']) : 'waiting' ?></time></li>
        <li style="border:0">Finance budget check <time><?= $view['budget_at'] ? hr_e($names[$view['budget_by']] ?? '') . ' · ' . hr_datetime($view['budget_at']) : 'waiting' ?></time></li>
        <li style="border:0">Purchase order <time><?= $po ? '<a class="hr-link" href="' . hr_e(erp_doc_url('purchase_orders', $po['po_id'])) . '">' . hr_e($po['po_no']) . '</a> · ' . hr_e($po['status']) : 'not yet' ?></time></li>
      </ol>
      <?php if ($view['review_note']): ?><div class="hr-alert hr-alert-info">Note: <?= hr_e($view['review_note']) ?></div><?php endif; ?>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Item</th><th class="hr-num">Qty</th><th class="hr-num">Est. unit cost</th><th class="hr-num">Amount</th><th>Charged to</th></tr></thead><tbody>
      <?php foreach ($lines as $l): ?>
        <tr><td data-label="Item"><?= hr_e($l['description']) ?><?= $l['sku'] ? '<br><small class="hr-muted">' . hr_e($l['sku']) . ' · stock item</small>' : '' ?></td>
          <td data-label="Qty" class="hr-num"><?= log_qty($l['qty']) ?> <?= hr_e($l['unit']) ?></td><td data-label="Est. unit cost" class="hr-num"><?= hr_money($l['est_unit_cost']) ?></td>
          <td data-label="Amount" class="hr-num"><?= hr_money((float) $l['qty'] * (float) $l['est_unit_cost']) ?></td><td data-label="Charged to"><?= hr_e($l['account_code'] . ' ' . fin_account_name($l['account_code'])) ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    </section>

    <aside class="hr-card">
      <?php if ($view['status'] === 'Pending' && hr_can('purchase.approve', hr_target($view)) && !pr_is_mine($view, $me)): ?>
        <div class="hr-card-title">Department head approval</div>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="pr_id" value="<?= hr_e($view['pr_id']) ?>">
          <label class="hr-field"><span>Note (needed to reject)</span><input name="note" maxlength="500"></label>
          <div class="hr-actions"><button class="ui-button ui-button-primary" name="action" value="approve">Approve</button><button class="ui-button ui-button-secondary" name="action" value="reject">Reject</button></div>
        </form>
      <?php elseif ($check && hr_can('budget.check')): ?>
        <div class="hr-card-title">Budget check <?= hr_badge($check['ok'] ? 'Within budget' : 'Over budget') ?></div>
        <?php foreach ($check['lines'] as $line): ?>
          <div class="hr-tile"><strong><?= hr_e($line['account'] . ' ' . $line['name']) ?></strong>
            <span>Needs <?= hr_money($line['need']) ?> · left <?= hr_money($line['available']) ?> of <?= hr_money($line['budget']) ?> (<?= $year ?>)</span></div>
        <?php endforeach; ?>
        <?php if (pr_is_mine($view, $me)): ?><p class="hr-muted">You requested this purchase, so someone else in Finance must check it.</p><?php else: ?>
        <form method="post" class="hr-form" style="margin-top:12px"><?= hr_csrf_field() ?><input type="hidden" name="pr_id" value="<?= hr_e($view['pr_id']) ?>">
          <label class="hr-field"><span><?= $check['ok'] ? 'Note (needed to return)' : 'Reason (needed to approve over budget or return)' ?></span><textarea name="note" rows="2" maxlength="500"></textarea></label>
          <div class="hr-actions">
            <?php if ($check['ok']): ?><button class="ui-button ui-button-primary" name="action" value="budget_approve">Approve</button>
            <?php elseif (hr_can('budget.override')): ?><button class="ui-button ui-button-primary" name="action" value="budget_override" data-step-up="override this budget" data-ui-confirm="Approve over budget?" data-ui-confirm-message="The reason and your name are saved in the audit trail." data-ui-confirm-accept="Approve over budget" data-ui-confirm-tone="success">Approve over budget</button>
            <?php else: ?><span class="hr-muted">Over budget. Only a Finance Manager can approve it.</span><?php endif; ?>
            <button class="ui-button ui-button-secondary" name="action" value="budget_reject">Return</button>
          </div>
        </form>
        <?php endif; ?>
      <?php elseif ($view['status'] === 'Approved' && hr_can('purchase.order')): ?>
        <div class="hr-card-title">Next: quotations and PO</div>
        <p class="hr-muted">Record the suppliers' quotations and create the purchase order.</p>
        <a class="ui-button ui-button-primary" href="<?= hr_e(app_url('/log1/logistics/orders.php?pr=' . rawurlencode($view['pr_id']))) ?>">Get quotations and order</a>
      <?php else: ?>
        <div class="hr-card-title">Status</div>
        <p class="hr-muted"><?= hr_e(match ($view['status']) {
            'Pending' => 'Waiting for the department head.', 'Budget check' => 'Waiting for the Finance budget check.', 'Approved' => 'Approved. Procurement will order it.',
            'Ordered' => 'Ordered from the supplier.', 'Rejected' => 'Rejected.', default => 'Cancelled.'
        }) ?></p>
      <?php endif; ?>
      <?php if (in_array($view['status'], ['Pending', 'Budget check', 'Approved'], true) && (pr_is_mine($view, $me) || hr_can('purchase.approve', hr_target($view)))): ?>
        <form method="post" style="margin-top:12px"><?= hr_csrf_field() ?><input type="hidden" name="pr_id" value="<?= hr_e($view['pr_id']) ?>">
          <button class="ui-action ui-action-delete" name="action" value="cancel" data-ui-confirm="Cancel <?= hr_e($view['pr_no']) ?>?" data-ui-confirm-accept="Cancel request">Cancel request</button></form>
      <?php endif; ?>
      <?php if (hr_can('logistics.documents.view')): ?><p style="margin-top:12px"><a class="hr-link" href="<?= hr_e(app_url('/log1/logistics/documents.php?q=' . rawurlencode($view['pr_no']))) ?>">Documents and attachments</a></p><?php endif; ?>
    </aside>
  </div>

<?php else: ?>
  <?php if ($showForm): $rows = $prefill ?: array_fill(0, 5, []);
      while (count($rows) < 5) {
          $rows[] = [];
      } ?>
  <section class="hr-card">
    <div class="hr-card-title">New purchase request <small><a class="hr-link" href="<?= hr_e(hr_self()) ?>">Close</a></small></div>
    <?php if ($helpdeskTicket): ?><div class="hr-alert hr-alert-info">Prefilled from <?= hr_e($helpdeskTicket['ticket_no']) ?>. Add quantities, estimated unit cost and an account before sending it through the department and Finance approval steps.</div><?php elseif ($prefill): ?><div class="hr-alert hr-alert-info">Prefilled with the <?= count($prefill) ?> low-stock item(s). Adjust the quantities, then send.</div><?php endif; ?>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="create">
      <?php if ($helpdeskTicket): ?><input type="hidden" name="helpdesk_ticket_id" value="<?= hr_e($helpdeskTicket['ticket_id']) ?>"><?php endif; ?>
      <div class="hr-form-row">
        <?php if (hr_scope('purchase.request') === 'all'): ?>
          <label class="hr-field"><span>Department</span><select name="department_id" required><?= hr_department_options($helpdeskTicket['department_id'] ?? $me['department_id']) ?></select></label>
        <?php else: ?>
          <label class="hr-field"><span>Department</span><input value="<?= hr_e(hr_val('SELECT name FROM departments WHERE department_id = ?', [(string) $me['department_id']]) ?? 'Your department is not set') ?>" disabled></label>
        <?php endif; ?>
        <label class="hr-field"><span>Needed by</span><input type="date" name="needed_by" min="<?= date('Y-m-d') ?>"></label>
      </div>
      <label class="hr-field"><span>Purpose</span><input name="purpose" value="<?= hr_e($helpdeskTicket ? 'Helpdesk ' . $helpdeskTicket['ticket_no'] . ': ' . $helpdeskTicket['title'] : '') ?>" required maxlength="255" placeholder="For example: Weekly kitchen supplies for the banquet on Dec 5"></label>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Stock item</th><th>Or describe it</th><th>Qty</th><th>Unit</th><th>Est. unit cost</th><th>Account (non-stock)</th></tr></thead><tbody>
      <?php foreach ($rows as $i => $row): ?>
        <tr>
          <td data-label="Stock item"><select class="hr-input" name="lines[<?= $i ?>][item_id]" aria-label="Stock item, line <?= $i + 1 ?>"><?= $itemOptions($row['item_id'] ?? null) ?></select></td>
          <td data-label="Description"><input class="hr-input" name="lines[<?= $i ?>][description]" value="<?= hr_e($row['description'] ?? '') ?>" maxlength="255" placeholder="Service or equipment" aria-label="Description, line <?= $i + 1 ?>"></td>
          <td data-label="Qty"><input class="hr-input" type="number" name="lines[<?= $i ?>][qty]" min="0" step="0.001" style="width:90px" value="<?= hr_e(isset($row['qty']) ? log_qty($row['qty']) : '') ?>" aria-label="Quantity, line <?= $i + 1 ?>"></td>
          <td data-label="Unit"><input class="hr-input" name="lines[<?= $i ?>][unit]" value="<?= hr_e($row['unit'] ?? '') ?>" maxlength="16" style="width:70px" placeholder="pc" aria-label="Unit, line <?= $i + 1 ?>"></td>
          <td data-label="Est. unit cost"><input class="hr-input" type="number" name="lines[<?= $i ?>][cost]" min="0" step="0.01" style="width:110px" value="<?= hr_e(isset($row['cost']) && $row['cost'] !== '' ? number_format((float) $row['cost'], 2, '.', '') : '') ?>" aria-label="Estimated unit cost, line <?= $i + 1 ?>"></td>
          <td data-label="Account"><select class="hr-input" name="lines[<?= $i ?>][account]" aria-label="Account, line <?= $i + 1 ?>"><?= $expenseOptions ?></select></td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div>
      <p class="hr-muted" style="margin:0">Stock items are charged to their category's account (for example food to 5000 Cost of food sold); the account column is for services and equipment. Empty lines are ignored.</p>
      <button class="ui-button ui-button-primary" type="submit">Send to department head</button>
    </form>
  </section>
  <?php endif; ?>

  <?php if (!$showForm): ?>
  <div class="hr-split hr-split-form">
    <section class="hr-card">
      <div class="hr-card-title">Purchase requests</div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>PR</th><th>Department</th><th>Purpose</th><th class="hr-num">Estimate</th><th>Status</th><?= $tab === 'budget' ? '<th>Budget</th>' : '' ?></tr></thead><tbody>
      <?php foreach ($requests as $r): $c = $checks[$r['pr_id']] ?? null; ?>
        <tr>
          <td data-label="PR"><a class="hr-link" href="<?= hr_e(hr_self(['id' => $r['pr_id']])) ?>"><strong><?= hr_e($r['pr_no']) ?></strong></a><br><small class="hr-muted"><?= hr_date($r['created_at']) ?></small></td>
          <td data-label="Department"><?= hr_e($r['department_name']) ?><br><small class="hr-muted"><?= hr_e($r['requester']) ?></small></td>
          <td data-label="Purpose"><?= hr_e($r['purpose']) ?><?= $r['needed_by'] ? '<br><small class="hr-muted">Needed by ' . hr_date($r['needed_by']) . '</small>' : '' ?></td>
          <td data-label="Estimate" class="hr-num"><?= hr_money($r['estimated_total']) ?></td>
          <td data-label="Status"><?= hr_badge($r['status']) ?><?= $r['po_no'] ? '<br><small class="hr-muted">' . hr_e($r['po_no']) . '</small>' : '' ?></td>
          <?php if ($tab === 'budget'): ?><td data-label="Budget"><?= hr_badge($c && $c['ok'] ? 'Within budget' : 'Over budget') ?><?= $c && !$c['ok'] ? '<br><small class="hr-muted">' . hr_e(fin_budget_summary($c)) . '</small>' : '' ?></td><?php endif; ?>
        </tr>
      <?php endforeach; ?>
      <?php if (!$requests) {
          echo hr_empty($tab === 'budget' ? 6 : 5, $tab === 'list' ? 'No purchase requests yet.' : 'Nothing waiting here.');
      } ?>
      </tbody></table></div>
    </section>
  </div>
  <?php else: ?>
    <section class="hr-card">
      <div class="hr-card-title">How purchasing works</div>
      <ol class="hr-timeline">
        <li>The department sends a purchase request with estimated costs.</li>
        <li>The department head approves it.</li>
        <li>Finance checks the department's budget. Over budget needs a Finance Manager and a reason.</li>
        <li>Procurement gets quotations (3 from <?= hr_money(erp_amount_setting('three_quotes_from', 50000)) ?>) and sends the purchase order.</li>
        <li>The storeroom receives the delivery; Finance records the supplier's invoice and pays it.</li>
      </ol>
    </section>
  <?php endif; ?>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
