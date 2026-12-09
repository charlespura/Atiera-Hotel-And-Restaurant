<?php
/**
 * log1/logistics/suppliers.php, drawn by app/Http/Controllers/Log1/Logistics/SuppliersController.php.
 *
 * Values from the controller: $bills, $canManage, $contracts, $counts, $editing, $openBills, $orders, $q, $ratings, $status, $suppliers, $view.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Suppliers'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Suppliers', 'logistics'); ?>

<div class="hr-split hr-split-form">
  <div>
  <?php if ($view): $r = $ratings[$view['supplier_id']] ?? null; ?>
    <p><a class="hr-link" href="<?= hr_e(hr_self()) ?>">← All suppliers</a></p>
    <section class="hr-card">
      <div class="hr-card-title"><span><?= hr_e($view['name']) ?> <?= hr_badge($view['status']) ?></span>
        <?php if ($canManage): ?><small><a class="hr-link" data-ui-action="edit" href="<?= hr_e(hr_self(['edit' => $view['supplier_id']])) ?>">Edit details</a></small><?php endif; ?></div>
      <div class="hr-grid hr-grid-4" style="margin-bottom:12px">
        <?= erp_stat('Deliveries', (string) (int) ($r['deliveries'] ?? 0)) ?>
        <?= erp_stat('On time', $r ? round((float) $r['on_time']) . '%' : '—') ?>
        <?= erp_stat('Quality', $r ? number_format((float) $r['quality'], 1) . ' / 5' : '—', 'From receiving reports') ?>
        <?= erp_stat('Unpaid bills', hr_money($openBills)) ?>
      </div>
      <dl class="hr-kv">
        <dt>Code</dt><dd><?= hr_e($view['code']) ?></dd>
        <dt>Category</dt><dd><?= hr_e($view['category']) ?></dd>
        <dt>Contact</dt><dd><?= hr_e(trim(($view['contact_person'] ?? '') . ' · ' . ($view['phone'] ?? '') . ' · ' . ($view['email'] ?? ''), ' ·')) ?: '—' ?></dd>
        <dt>Address</dt><dd><?= hr_e($view['address'] ?? '—') ?></dd>
        <dt>TIN</dt><dd><?= hr_e($view['tin'] ?? 'Not given') ?> · <?= $view['vat_registered'] ? 'VAT-registered' : 'Non-VAT' ?> · EWT <?= hr_e(SUPPLIER_EWT[number_format((float) $view['ewt_rate'], 4)] ?? ((float) $view['ewt_rate'] * 100) . '%') ?></dd>
        <dt>Payment terms</dt><dd><?= (int) $view['payment_terms_days'] ?> days</dd>
        <?php if ($view['status_note'] || $view['reviewed_at']): ?><dt>Last review</dt><dd><?= hr_e($view['status_note'] ?? '') ?> <small class="hr-muted"><?= hr_e($view['reviewer'] ?? '') ?> · <?= hr_datetime($view['reviewed_at']) ?></small></dd><?php endif; ?>
      </dl>
    </section>

    <section class="hr-card">
      <div class="hr-card-title">Contracts and permits <small>From ADM Legal</small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Title</th><th>Type</th><th>Reference</th><th>Ends</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($contracts as $c): $expired = $c['end_date'] && $c['end_date'] < date('Y-m-d') && $c['status'] === 'Open'; ?>
        <tr><td data-label="Title"><?php if (hr_can('legal.view')): ?><a class="hr-link" href="<?= hr_e(app_url('/adm/administrative/legal.php?id=' . rawurlencode($c['matter_id']))) ?>"><?= hr_e($c['title']) ?></a><?php else: ?><?= hr_e($c['title']) ?><?php endif; ?></td>
          <td data-label="Type"><?= hr_e($c['type']) ?></td><td data-label="Reference"><?= hr_e($c['reference_no'] ?? '—') ?></td>
          <td data-label="Ends"><?= hr_date($c['end_date']) ?> <?= $expired ? hr_badge('Expired') : '' ?></td><td data-label="Status"><?= hr_badge($c['status']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$contracts) {
          echo hr_empty(5, 'No contract on file. The Administrative office records supplier contracts in ADM Legal.');
      } ?>
      </tbody></table></div>
    </section>

    <section class="hr-card">
      <div class="hr-card-title">Purchase orders and bills</div>
      <div class="hr-grid hr-grid-2">
        <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>PO</th><th>Date</th><th class="hr-num">Total</th><th>Status</th></tr></thead><tbody>
        <?php foreach ($orders as $o): ?>
          <tr><td data-label="PO"><a class="hr-link" href="<?= hr_e(erp_doc_url('purchase_orders', $o['po_id'])) ?>"><?= hr_e($o['po_no']) ?></a></td><td data-label="Date"><?= hr_date($o['order_date']) ?></td>
            <td data-label="Total" class="hr-num"><?= hr_money($o['total']) ?></td><td data-label="Status"><?= hr_badge($o['status']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$orders) {
            echo hr_empty(4, 'No purchase orders yet.');
        } ?>
        </tbody></table></div>
        <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Bill</th><th>Due</th><th class="hr-num">Amount</th><th>Status</th></tr></thead><tbody>
        <?php foreach ($bills as $b): ?>
          <tr><td data-label="Bill"><?= hr_can('payables.manage') ? '<a class="hr-link" href="' . hr_e(erp_doc_url('fin_bills', $b['bill_id'])) . '">' . hr_e($b['bill_no']) . '</a>' : hr_e($b['bill_no']) ?><br><small class="hr-muted">Invoice <?= hr_e($b['supplier_invoice_no']) ?></small></td>
            <td data-label="Due"><?= hr_date($b['due_date']) ?></td><td data-label="Amount" class="hr-num"><?= hr_money($b['gross_amount']) ?></td><td data-label="Status"><?= hr_badge($b['status'] === 'Open' ? 'Unpaid' : $b['status']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$bills) {
            echo hr_empty(4, 'No bills yet.');
        } ?>
        </tbody></table></div>
      </div>
    </section>
  <?php else: ?>
    <section class="hr-card">
      <div class="hr-card-title">Suppliers <small>Only accredited suppliers can receive purchase orders</small></div>
      <form method="get" class="hr-filters" style="margin-bottom:12px">
        <div class="hr-pills">
          <a class="hr-pill<?= $status === '' ? ' is-active' : '' ?>" href="<?= hr_e(hr_self(['q' => $q])) ?>">All<span class="hr-count"><?= array_sum($counts) ?></span></a>
          <?php foreach (SUPPLIER_STATUSES as $s): ?><a class="hr-pill<?= $status === $s ? ' is-active' : '' ?>" href="<?= hr_e(hr_self(['status' => $s, 'q' => $q])) ?>"><?= $s ?><span class="hr-count"><?= (int) ($counts[$s] ?? 0) ?></span></a><?php endforeach; ?>
        </div>
        <input class="hr-input" type="search" name="q" value="<?= hr_e($q) ?>" placeholder="Search name, code, contact or TIN" aria-label="Search suppliers">
        <?php if ($status): ?><input type="hidden" name="status" value="<?= hr_e($status) ?>"><?php endif; ?>
      </form>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Supplier</th><th>Category</th><th>Contact</th><th>Performance</th><th class="hr-num">Purchased</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($suppliers as $s): $r = $ratings[$s['supplier_id']] ?? null; ?>
        <tr>
          <td data-label="Supplier"><a class="hr-link" href="<?= hr_e(hr_self(['id' => $s['supplier_id']])) ?>"><strong><?= hr_e($s['name']) ?></strong></a><br><small class="hr-muted"><?= hr_e($s['code']) ?> · <?= (int) $s['payment_terms_days'] ?> days</small></td>
          <td data-label="Category"><?= hr_e($s['category']) ?></td>
          <td data-label="Contact"><?= hr_e($s['contact_person'] ?? '—') ?><br><small class="hr-muted"><?= hr_e($s['phone'] ?? '') ?></small></td>
          <td data-label="Performance"><?= $r ? round((float) $r['on_time']) . '% on time · ' . number_format((float) $r['quality'], 1) . '/5' : '<span class="hr-muted">No deliveries yet</span>' ?></td>
          <td data-label="Purchased" class="hr-num"><?= hr_money($s['purchased']) ?><br><small class="hr-muted"><?= (int) $s['po_count'] ?> PO</small></td>
          <td data-label="Status"><?= hr_badge($s['status']) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$suppliers) {
          echo hr_empty(6, $q !== '' || $status !== '' ? 'No supplier matches.' : 'No suppliers yet.');
      } ?>
      </tbody></table></div>
    </section>
  <?php endif; ?>
  </div>

  <aside class="hr-card">
    <?php if ($editing !== null): $s = $editing ?: []; ?>
      <div class="hr-card-title"><?= $s ? 'Edit supplier' : 'New supplier' ?></div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="supplier_id" value="<?= hr_e($s['supplier_id'] ?? '') ?>">
        <label class="hr-field"><span>Name</span><input name="name" required maxlength="160" value="<?= hr_e($s['name'] ?? '') ?>"></label>
        <label class="hr-field"><span>Category<?php if (hr_scope('supplier.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/shared/settings/configurable-types.php?group=supplier_category')) ?>">Manage types</a><?php endif; ?></span><select name="category"><?= hr_options(hr_configurable_type_values('supplier_category', (string) ($s['category'] ?? '')), $s['category'] ?? 'Food & beverage') ?></select></label>
        <label class="hr-field"><span>Contact person</span><input name="contact_person" maxlength="128" value="<?= hr_e($s['contact_person'] ?? '') ?>"></label>
        <div class="hr-form-row">
          <label class="hr-field"><span>Phone</span><input name="phone" maxlength="40" value="<?= hr_e($s['phone'] ?? '') ?>"></label>
          <label class="hr-field"><span>Email</span><input type="email" name="email" maxlength="128" value="<?= hr_e($s['email'] ?? '') ?>"></label>
        </div>
        <label class="hr-field"><span>Address</span><input name="address" maxlength="255" value="<?= hr_e($s['address'] ?? '') ?>"></label>
        <label class="hr-field"><span>TIN (from BIR 2303)</span><input name="tin" maxlength="20" value="<?= hr_e($s['tin'] ?? '') ?>" placeholder="000-000-000-000"></label>
        <div class="hr-form-row">
          <label class="hr-field"><span>VAT</span><select name="vat_registered"><?= hr_options_map(['1' => 'VAT-registered (12%)', '0' => 'Non-VAT'], (string) ($s['vat_registered'] ?? '1')) ?></select></label>
          <label class="hr-field"><span>Withholding (EWT)</span><select name="ewt_rate"><?= hr_options_map(SUPPLIER_EWT, number_format((float) ($s['ewt_rate'] ?? 0.01), 4)) ?></select></label>
        </div>
        <label class="hr-field"><span>Payment terms (days)</span><input type="number" name="payment_terms_days" min="0" max="180" value="<?= hr_e($s['payment_terms_days'] ?? 30) ?>"></label>
        <button class="ui-button ui-button-primary" type="submit">Save supplier</button>
        <a class="hr-link" href="<?= hr_e(hr_self($s ? ['id' => $s['supplier_id']] : [])) ?>">Cancel</a>
      </form>
    <?php elseif ($view && $canManage): ?>
      <div class="hr-card-title">Accreditation</div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="review"><input type="hidden" name="supplier_id" value="<?= hr_e($view['supplier_id']) ?>">
        <label class="hr-field"><span>Status</span><select name="status"><?= hr_options(SUPPLIER_STATUSES, $view['status']) ?></select></label>
        <label class="hr-field"><span>Note</span><textarea name="status_note" rows="3" maxlength="500" placeholder="Documents checked (BIR 2303, business permit), or why blacklisted"></textarea></label>
        <p class="hr-muted" style="margin:0">Accredit after checking the BIR 2303, business permit and a sample price list. Blacklisted suppliers cannot be picked again.</p>
        <button class="ui-button ui-button-primary" type="submit">Save status</button>
      </form>
    <?php else: ?>
      <div class="hr-card-title">How suppliers work</div>
      <ol class="hr-timeline">
        <li>Procurement adds the supplier with its TIN, VAT status and payment terms.</li>
        <li>After checking documents, Procurement accredits it. Only accredited suppliers get purchase orders.</li>
        <li>Each delivery is rated on time and quality when it is received.</li>
        <li>The Administrative office keeps the supplier's contract in ADM Legal; it shows here.</li>
      </ol>
      <?php if ($canManage): ?><a class="ui-button ui-button-primary" href="<?= hr_e(hr_self(['edit' => 'new'])) ?>">+ New supplier</a><?php endif; ?>
    <?php endif; ?>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
