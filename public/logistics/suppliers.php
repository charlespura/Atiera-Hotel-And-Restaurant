<?php
/**
 * LOG1 Suppliers: supplier list, accreditation and performance.
 *   supplier.manage:  add and edit suppliers; accredit (needs a TIN), blacklist (needs a reason) or deactivate.
 *                     Only accredited suppliers can receive purchase orders.
 *   purchase.order / payables.manage / logistics.documents.view: view suppliers.
 * Performance comes from receiving reports (on time, quality 1–5). Contracts and permits come from
 * ADM Legal (legal_matters.supplier_id), purchase orders from LOG1 and bills from FIN.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/log1.php';
hr_require_any('supplier.manage', 'purchase.order', 'payables.manage', 'logistics.documents.view');

const SUPPLIER_STATUSES = ['Pending', 'Accredited', 'Blacklisted', 'Inactive'];
const SUPPLIER_EWT = ['0.0100' => '1% (goods)', '0.0200' => '2% (services)', '0.0000' => 'None'];
$me = hr_me();
$canManage = hr_can('supplier.manage');

if (hr_is_post()) {
    hr_csrf_check();
    hr_require('supplier.manage');
    $action = hr_in('action');
    $id = hr_in('supplier_id');

    if ($action === 'save') {
        $name = mb_substr(hr_in('name'), 0, 160);
        $email = hr_in('email');
        $category = hr_in('category');
        $existing = $id !== '' ? hr_one('SELECT supplier_id, category FROM suppliers WHERE supplier_id = ?', [$id]) : null;
        $tin = preg_replace('/[^0-9-]/', '', hr_in('tin'));
        $error = null;
        if ($name === '') {
            $error = 'Enter the supplier name.';
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid email address.';
        } elseif (hr_val('SELECT 1 FROM suppliers WHERE name = ? AND supplier_id <> ?', [$name, $id])) {
            $error = 'A supplier with that name already exists.';
        } elseif (!hr_configurable_type_is_active('supplier_category', $category) && (!$existing || $category !== $existing['category'])) {
            $error = 'Choose an active supplier category.';
        }
        if ($error) {
            hr_flash('danger', $error);
            hr_redirect(hr_self(['edit' => $id ?: 'new']));
        }
        $values = [$name, $category,
            mb_substr(hr_in('contact_person'), 0, 128) ?: null, mb_substr(hr_in('phone'), 0, 40) ?: null, $email ?: null,
            mb_substr(hr_in('address'), 0, 255) ?: null, $tin ?: null, hr_in('vat_registered') === '0' ? 0 : 1,
            isset(SUPPLIER_EWT[hr_in('ewt_rate')]) ? (float) hr_in('ewt_rate') : 0.01, max(0, min(180, (int) hr_in('payment_terms_days', '30')))];
        if ($existing) {
            hr_exec('UPDATE suppliers SET name = ?, category = ?, contact_person = ?, phone = ?, email = ?, address = ?, tin = ?, vat_registered = ?, ewt_rate = ?, payment_terms_days = ?
                      WHERE supplier_id = ?', [...$values, $id]);
            hr_audit('log1.supplier.update', ['supplier_id' => $id, 'name' => $name]);
            hr_flash('success', 'Supplier saved.');
        } else {
            $id = hr_uuid();
            hr_exec('INSERT INTO suppliers (name, category, contact_person, phone, email, address, tin, vat_registered, ewt_rate, payment_terms_days, supplier_id, code, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$values, $id, erp_next_no('SUP'), $me['user_id']]);
            hr_audit('log1.supplier.create', ['supplier_id' => $id, 'name' => $name]);
            hr_flash('success', 'Supplier added. Accredit it before sending purchase orders.');
        }
        hr_redirect(hr_self(['id' => $id]));
    }

    if ($action === 'review') {
        $supplier = hr_one('SELECT * FROM suppliers WHERE supplier_id = ?', [$id]);
        $status = in_array(hr_in('status'), SUPPLIER_STATUSES, true) ? hr_in('status') : null;
        $note = mb_substr(hr_in('status_note'), 0, 500);
        if (!$supplier || !$status) {
            hr_flash('danger', 'Choose a status.');
        } elseif ($status === 'Accredited' && !$supplier['tin']) {
            hr_flash('danger', 'Add the supplier\'s TIN (from their BIR 2303) before accrediting.');
        } elseif ($status === 'Blacklisted' && $note === '') {
            hr_flash('danger', 'Write why the supplier is blacklisted.');
        } else {
            hr_exec('UPDATE suppliers SET status = ?, status_note = ?, reviewed_by = ?, reviewed_at = NOW() WHERE supplier_id = ?', [$status, $note ?: null, $me['user_id'], $id]);
            hr_audit('log1.supplier.' . strtolower($status), ['supplier_id' => $id, 'name' => $supplier['name'], 'note' => $note]);
            $open = (int) hr_val("SELECT COUNT(*) FROM purchase_orders WHERE supplier_id = ? AND status IN ('Pending approval', 'Issued', 'Partially received')", [$id]);
            hr_flash('success', $supplier['name'] . ' is now ' . strtolower($status) . '.');
            if ($open && $status !== 'Accredited') {
                hr_flash('warning', "$open open purchase order(s) with this supplier are not affected. Cancel them in Purchase orders if needed.");
            }
        }
        hr_redirect(hr_self(['id' => $id]));
    }
    hr_redirect(hr_self());
}

$ratings = log_supplier_ratings();
$view = hr_get('id') !== '' ? hr_one('SELECT s.*, u.username AS reviewer FROM suppliers s LEFT JOIN users u ON u.user_id = s.reviewed_by WHERE s.supplier_id = ?', [hr_get('id')]) : null;
$editing = $canManage && hr_get('edit') !== '' ? (hr_get('edit') === 'new' ? [] : hr_one('SELECT * FROM suppliers WHERE supplier_id = ?', [hr_get('edit')])) : null;

if ($view) {
    $orders = hr_all('SELECT po_no, po_id, order_date, total, status FROM purchase_orders WHERE supplier_id = ? ORDER BY order_date DESC, po_no DESC LIMIT 20', [$view['supplier_id']]);
    $bills = hr_all('SELECT bill_id, bill_no, supplier_invoice_no, invoice_date, due_date, gross_amount, status FROM fin_bills WHERE supplier_id = ? ORDER BY invoice_date DESC LIMIT 20', [$view['supplier_id']]);
    $contracts = hr_all("SELECT matter_id, type, title, reference_no, end_date, status FROM legal_matters
                          WHERE supplier_id = ? OR (supplier_id IS NULL AND counterparty = ?) ORDER BY status = 'Open' DESC, end_date", [$view['supplier_id'], $view['name']]);
    $openBills = (float) hr_val("SELECT COALESCE(SUM(gross_amount), 0) FROM fin_bills WHERE supplier_id = ? AND status = 'Open'", [$view['supplier_id']]);
}

$status = in_array(hr_get('status'), SUPPLIER_STATUSES, true) ? hr_get('status') : '';
$q = mb_substr(hr_get('q'), 0, 80);
$where = ['1 = 1'];
$params = [];
if ($status !== '') {
    $where[] = 's.status = ?';
    $params[] = $status;
}
if ($q !== '') {
    $where[] = '(s.name LIKE ? OR s.code LIKE ? OR s.contact_person LIKE ? OR s.tin LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
}
$suppliers = hr_all('SELECT s.*, (SELECT COUNT(*) FROM purchase_orders po WHERE po.supplier_id = s.supplier_id AND po.status NOT IN ("Cancelled")) AS po_count,
                            (SELECT COALESCE(SUM(po.total), 0) FROM purchase_orders po WHERE po.supplier_id = s.supplier_id AND po.status NOT IN ("Cancelled", "Pending approval")) AS purchased
                       FROM suppliers s WHERE ' . implode(' AND ', $where) . ' ORDER BY FIELD(s.status, "Accredited", "Pending", "Inactive", "Blacklisted"), s.name', $params);
$counts = array_column(hr_all('SELECT status, COUNT(*) n FROM suppliers GROUP BY status'), 'n', 'status');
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
        <tr><td data-label="Title"><?php if (hr_can('legal.view')): ?><a class="hr-link" href="<?= hr_e(app_url('/administrative/legal.php?id=' . rawurlencode($c['matter_id']))) ?>"><?= hr_e($c['title']) ?></a><?php else: ?><?= hr_e($c['title']) ?><?php endif; ?></td>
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
        <label class="hr-field"><span>Category<?php if (hr_scope('supplier.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/settings/configurableTypes.php?group=supplier_category')) ?>">Manage types</a><?php endif; ?></span><select name="category"><?= hr_options(hr_configurable_type_values('supplier_category', (string) ($s['category'] ?? '')), $s['category'] ?? 'Food & beverage') ?></select></label>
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
