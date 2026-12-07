<?php
/**
 * fin/financials/receivables.php, drawn by app/Http/Controllers/Fin/Financials/ReceivablesController.php.
 *
 * Values from the controller: $customerForm, $customerOptions, $customerTypes, $customerValues, $departments, $editingCustomer, $formCustomerId, $formError, $tab, $tabs, $view.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Receivables | ' . $tabs[$tab][0]); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Receivables | ' . $tabs[$tab][0], 'fin_receivables'); ?>

<?php if ($view): $lines = hr_all('SELECT l.*, d.name AS department_name FROM fin_invoice_lines l LEFT JOIN departments d ON d.department_id = l.department_id WHERE l.invoice_id = ?', [$view['invoice_id']]);
    $collections = hr_all('SELECT * FROM fin_collections WHERE invoice_id = ? ORDER BY received_date', [$view['invoice_id']]);
    $balance = (float) $view['total'] - (float) $view['paid_amount'];
    $overdue = $balance > 0 && $view['status'] !== 'Void' && $view['due_date'] < date('Y-m-d'); ?>
  <p><a class="hr-link" href="<?= hr_e(hr_self()) ?>">← Invoices</a></p>
  <div class="hr-split hr-split-form">
    <section class="hr-card">
      <div class="hr-card-title"><span><?= hr_e($view['invoice_no']) ?> <?= hr_badge($view['status']) ?> <?= $overdue ? hr_badge('Overdue') : '' ?></span><small><?= hr_e($view['customer']) ?> · due <?= hr_date($view['due_date']) ?></small></div>
      <p style="margin-top:0"><?= hr_e($view['description']) ?> · <?= hr_date($view['invoice_date']) ?><?= $view['customer_tin'] ? ' · TIN ' . hr_e($view['customer_tin']) : '' ?></p>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Description</th><th>Revenue account</th><th>Department</th><th class="hr-num">Amount</th></tr></thead><tbody>
      <?php foreach ($lines as $l): ?><tr><td data-label="Description"><?= hr_e($l['description']) ?></td><td data-label="Account"><?= hr_e($l['account_code'] . ' ' . fin_account_name($l['account_code'])) ?></td>
        <td data-label="Department"><?= hr_e($l['department_name'] ?? '') ?></td><td data-label="Amount" class="hr-num"><?= hr_money($l['amount']) ?></td></tr><?php endforeach; ?>
      </tbody><tfoot>
        <tr><th colspan="3">Before VAT</th><th class="hr-num"><?= hr_money($view['net_amount']) ?></th></tr>
        <tr><th colspan="3">VAT</th><th class="hr-num"><?= hr_money($view['vat_amount']) ?></th></tr>
        <tr><th colspan="3">Total</th><th class="hr-num"><?= hr_money($view['total']) ?></th></tr>
        <tr><th colspan="3">Paid</th><th class="hr-num"><?= hr_money($view['paid_amount']) ?></th></tr>
        <tr><th colspan="3">Balance</th><th class="hr-num"><?= hr_money($balance) ?></th></tr>
      </tfoot></table></div>
      <div class="hr-section-title" style="margin-top:16px">Payments</div>
      <?php foreach ($collections as $c): ?><div class="hr-tile"><strong><?= hr_e($c['receipt_no']) ?> · <?= hr_money($c['amount']) ?></strong><span><?= hr_date($c['received_date']) ?> · <?= hr_e($c['method']) ?><?= $c['reference_no'] ? ' · ' . hr_e($c['reference_no']) : '' ?></span></div><?php endforeach; ?>
      <?php if (!$collections): ?><p class="hr-muted">No payments yet.</p><?php endif; ?>
    </section>
    <aside class="hr-card">
      <?php if (in_array($view['status'], ['Unpaid', 'Partially paid'], true)): ?>
        <div class="hr-card-title">Record payment</div>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="collect"><input type="hidden" name="invoice_id" value="<?= hr_e($view['invoice_id']) ?>"><input type="hidden" name="customer_id" value="<?= hr_e($view['customer_id']) ?>">
          <label class="hr-field"><span>Amount</span><input type="number" name="amount" min="0.01" step="0.01" max="<?= hr_e(number_format($balance, 2, '.', '')) ?>" value="<?= hr_e(number_format($balance, 2, '.', '')) ?>" required></label>
          <div class="hr-form-row">
            <label class="hr-field"><span>Method</span><select name="method"><?= hr_options(FIN_COLLECTION_METHODS, 'Bank transfer') ?></select></label>
            <label class="hr-field"><span>Date received</span><input type="date" name="received_date" max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>"></label>
          </div>
          <label class="hr-field"><span>Reference (check / transfer no.)</span><input name="reference_no" maxlength="64"></label>
          <label class="hr-field"><span>Deposited to</span><select name="deposit_account"><?= fin_cash_account_options('1010') ?></select></label>
          <button class="ui-button ui-button-primary" type="submit">Issue official receipt</button>
        </form>
      <?php endif; ?>
      <?php if ($view['source'] !== 'Manual'): ?><p class="hr-muted" style="margin-top:16px">From <?= hr_e($view['source']) ?>: <?= $view['source'] === 'Core 1 folio' ? 'a guest folio moved to this account' : 'a banquet billed in CORE2' ?>.</p><?php endif; ?>
      <?php if ($view['status'] === 'Unpaid' && (float) $view['paid_amount'] == 0.0 && $view['source'] === 'Manual'): ?>
        <form method="post" class="hr-form" style="margin-top:16px"><?= hr_csrf_field() ?><input type="hidden" name="action" value="invoice_void"><input type="hidden" name="invoice_id" value="<?= hr_e($view['invoice_id']) ?>">
          <label class="hr-field"><span>Void reason</span><input name="reason" maxlength="200" required></label>
          <button class="ui-action ui-action-delete" type="submit" data-ui-confirm="Void <?= hr_e($view['invoice_no']) ?>?" data-ui-confirm-accept="Void invoice">Void invoice</button></form>
      <?php endif; ?>
    </aside>
  </div>

<?php elseif ($tab === 'collections'):
    $collections = hr_all('SELECT c.*, cu.name AS customer, i.invoice_no, u.username FROM fin_collections c JOIN fin_customers cu ON cu.customer_id = c.customer_id
                             LEFT JOIN fin_invoices i ON i.invoice_id = c.invoice_id LEFT JOIN users u ON u.user_id = c.received_by ORDER BY c.created_at DESC'); ?>
  <div class="hr-split hr-split-form">
    <section class="hr-card">
      <div class="hr-card-title">Receivables</div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Receipt</th><th>Customer</th><th>For</th><th>Method</th><th class="hr-num">Amount</th></tr></thead><tbody>
      <?php foreach ($collections as $c): ?>
        <tr><td data-label="Receipt"><strong><?= hr_e($c['receipt_no']) ?></strong><br><small class="hr-muted"><?= hr_date($c['received_date']) ?> · <?= hr_e($c['username'] ?? '') ?></small></td>
          <td data-label="Customer"><?= hr_e($c['customer']) ?></td>
          <td data-label="For"><?= $c['invoice_no'] ? '<a class="hr-link" href="' . hr_e(hr_self(['id' => $c['invoice_id']])) . '">' . hr_e($c['invoice_no']) . '</a>' : 'Advance payment / deposit' ?></td>
          <td data-label="Method"><?= hr_e($c['method']) ?><?= $c['reference_no'] ? '<br><small class="hr-muted">' . hr_e($c['reference_no']) . '</small>' : '' ?></td>
          <td data-label="Amount" class="hr-num"><?= hr_money($c['amount']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$collections) {
          echo hr_empty(5, 'No collections yet.');
      } ?>
      </tbody></table></div>
    </section>
    <aside class="hr-card">
      <div class="hr-card-title">Advance payment or deposit</div>
      <p class="hr-muted">For money received before an invoice exists (event deposits, prepaid stays). It is held in 2300 Guest deposits. Payments for invoices are recorded on the invoice.</p>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="collect"><input type="hidden" name="tab" value="collections">
        <label class="hr-field"><span>Customer</span><select name="customer_id" required><?= $customerOptions ?></select></label>
        <label class="hr-field"><span>Amount</span><input type="number" name="amount" min="0.01" step="0.01" required></label>
        <label class="hr-field"><span>Method</span><select name="method"><?= hr_options(FIN_COLLECTION_METHODS, 'Cash') ?></select></label>
        <label class="hr-field"><span>Reference</span><input name="reference_no" maxlength="64"></label>
        <label class="hr-field"><span>Deposited to</span><select name="deposit_account"><?= fin_cash_account_options('1000') ?></select></label>
        <label class="hr-field"><span>Notes</span><input name="notes" maxlength="255" placeholder="For example: 50% deposit, wedding on Feb 14"></label>
        <button class="ui-button ui-button-primary" type="submit">Issue official receipt</button>
      </form>
    </aside>
  </div>

<?php elseif ($tab === 'customers'):
    $customer = hr_get('customer') !== '' ? hr_one('SELECT * FROM fin_customers WHERE customer_id = ?', [hr_get('customer')]) : null;
    $customers = hr_all("SELECT c.*, (SELECT COALESCE(SUM(total - paid_amount), 0) FROM fin_invoices i WHERE i.customer_id = c.customer_id AND i.status IN ('Unpaid', 'Partially paid')) AS balance
                           FROM fin_customers c ORDER BY c.is_active DESC, c.name"); ?>
  <div class="hr-split hr-split-form">
    <section class="hr-card">
      <div class="flex items-center justify-between gap-4"><div class="hr-card-title">Receivables</div><?php if (!$customer): ?><button class="ui-button ui-button-primary" type="button" id="addCustomerButton"<?= hr_edit_attrs('customerModal', 'Add customer', $customerValues([])) ?>>Add customer</button><?php endif; ?></div>
      <?php if ($customer): $open = hr_all("SELECT * FROM fin_invoices WHERE customer_id = ? AND status <> 'Void' ORDER BY invoice_date DESC", [$customer['customer_id']]); ?>
        <p><a class="hr-link" href="<?= hr_e(hr_self(['tab' => 'customers'])) ?>">← All customers</a></p>
        <div class="hr-section-title"><?= hr_e($customer['name']) ?> <small class="hr-muted"><?= hr_e($customer['code']) ?> · <?= hr_e($customer['type']) ?> · balance <?= hr_money(customer_balance($customer['customer_id'])) ?><?= (float) $customer['credit_limit'] > 0 ? ' of ' . hr_money($customer['credit_limit']) . ' limit' : '' ?></small></div>
        <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Invoice</th><th>Due</th><th class="hr-num">Total</th><th class="hr-num">Balance</th><th>Status</th></tr></thead><tbody>
        <?php foreach ($open as $i): ?><tr><td data-label="Invoice"><a class="hr-link" href="<?= hr_e(hr_self(['id' => $i['invoice_id']])) ?>"><?= hr_e($i['invoice_no']) ?></a><br><small class="hr-muted"><?= hr_e($i['description']) ?></small></td>
          <td data-label="Due"><?= hr_date($i['due_date']) ?></td><td data-label="Total" class="hr-num"><?= hr_money($i['total']) ?></td><td data-label="Balance" class="hr-num"><?= hr_money((float) $i['total'] - (float) $i['paid_amount']) ?></td><td data-label="Status"><?= hr_badge($i['status']) ?></td></tr><?php endforeach; ?>
        <?php if (!$open) {
            echo hr_empty(5, 'No invoices yet.');
        } ?>
        </tbody></table></div>
      <?php else: ?>
        <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Customer</th><th>Type</th><th>Terms</th><th class="hr-num">Credit limit</th><th class="hr-num">Balance</th><th></th></tr></thead><tbody>
        <?php foreach ($customers as $c): ?><tr><td data-label="Customer"><a class="hr-link" href="<?= hr_e(hr_self(['tab' => 'customers', 'customer' => $c['customer_id']])) ?>"><strong><?= hr_e($c['name']) ?></strong></a> <?= $c['is_active'] ? '' : hr_badge('Inactive') ?><br><small class="hr-muted"><?= hr_e($c['code']) ?> · <?= hr_e($c['contact_person'] ?? '') ?></small></td>
          <td data-label="Type"><?= hr_e($c['type']) ?></td><td data-label="Terms"><?= (int) $c['terms_days'] ?> days</td><td data-label="Credit limit" class="hr-num"><?= (float) $c['credit_limit'] > 0 ? hr_money($c['credit_limit']) : '—' ?></td>
          <td data-label="Balance" class="hr-num"><?= hr_money($c['balance']) ?> <?= (float) $c['credit_limit'] > 0 && (float) $c['balance'] > (float) $c['credit_limit'] ? '<span class="hr-badge hr-badge-danger">Over limit</span>' : '' ?></td>
          <td data-label=""><button class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" type="button" aria-label="Edit <?= hr_e($c['name']) ?>" title="Edit <?= hr_e($c['name']) ?>"<?= hr_edit_attrs('customerModal', 'Edit customer: ' . $c['name'], $customerValues($c)) ?>></button></td></tr><?php endforeach; ?>
        <?php if (!$customers) {
            echo hr_empty(6, 'No customers yet.');
        } ?>
        </tbody></table></div>
      <?php endif; ?>
    </section>
  </div>

<?php else:
    $status = in_array(hr_get('status'), ['Unpaid', 'Partially paid', 'Paid', 'Void'], true) ? hr_get('status') : '';
    $invoices = hr_all('SELECT i.*, c.name AS customer FROM fin_invoices i JOIN fin_customers c ON c.customer_id = i.customer_id'
        . ($status !== '' ? ' WHERE i.status = ?' : " WHERE i.status IN ('Unpaid', 'Partially paid') OR i.invoice_date >= DATE_SUB(CURDATE(), INTERVAL 60 DAY)")
        . ' ORDER BY i.invoice_date DESC, i.invoice_no DESC', $status !== '' ? [$status] : []); ?>
  <div class="hr-split hr-split-form">
    <section class="hr-card">
      <div class="hr-card-title">Receivables</div>
      <div class="hr-pills" style="margin-bottom:12px"><?php foreach (['' => 'Open and recent', 'Unpaid' => 'Unpaid', 'Partially paid' => 'Partially paid', 'Paid' => 'Paid', 'Void' => 'Void'] as $value => $label): ?>
        <a class="hr-pill<?= $status === $value ? ' is-active' : '' ?>" href="<?= hr_e(hr_self(['tab' => 'invoices', 'status' => $value])) ?>"><?= hr_e($label) ?></a><?php endforeach; ?></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Invoice</th><th>Customer</th><th>Due</th><th class="hr-num">Total</th><th class="hr-num">Balance</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($invoices as $i): $balance = (float) $i['total'] - (float) $i['paid_amount'];
          $overdue = $balance > 0 && $i['status'] !== 'Void' && $i['due_date'] < date('Y-m-d'); ?>
        <tr><td data-label="Invoice"><a class="hr-link" href="<?= hr_e(hr_self(['id' => $i['invoice_id']])) ?>"><strong><?= hr_e($i['invoice_no']) ?></strong></a><br><small class="hr-muted"><?= hr_date($i['invoice_date']) ?> · <?= hr_e($i['description']) ?></small></td>
          <td data-label="Customer"><?= hr_e($i['customer']) ?></td><td data-label="Due"><?= hr_date($i['due_date']) ?> <?= $overdue ? hr_badge('Overdue') : '' ?></td>
          <td data-label="Total" class="hr-num"><?= hr_money($i['total']) ?></td><td data-label="Balance" class="hr-num"><?= hr_money($i['status'] === 'Void' ? 0 : $balance) ?></td><td data-label="Status"><?= hr_badge($i['status']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$invoices) {
          echo hr_empty(6, 'No invoices here.');
      } ?>
      </tbody></table></div>
    </section>
    <aside class="hr-card">
      <div class="hr-card-title">New sales invoice</div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="invoice_create">
        <label class="hr-field"><span>Customer</span><select name="customer_id" required><?= $customerOptions ?></select></label>
        <div class="hr-form-row">
          <label class="hr-field"><span>Invoice date</span><input type="date" name="invoice_date" required value="<?= date('Y-m-d') ?>"></label>
          <label class="hr-field"><span>Due (blank: terms)</span><input type="date" name="due_date"></label>
        </div>
        <label class="hr-field"><span>Description</span><input name="description" required maxlength="255" placeholder="For example: Corporate stay, Nov 20–22"></label>
        <?php $revenueOptions = fin_account_options('4000', ['Revenue'], false);
    for ($i = 0; $i < 3; $i++): ?>
          <fieldset class="hr-tile" style="display:grid;gap:6px;border:1px solid var(--border)"><legend class="hr-muted">Line <?= $i + 1 ?></legend>
            <input class="hr-input" name="lines[<?= $i ?>][description]" maxlength="255" placeholder="What was sold" aria-label="Line <?= $i + 1 ?> description">
            <div class="hr-form-row">
              <select class="hr-input" name="lines[<?= $i ?>][account]" aria-label="Line <?= $i + 1 ?> revenue account"><?= $revenueOptions ?></select>
              <input class="hr-input" type="number" name="lines[<?= $i ?>][amount]" min="0" step="0.01" placeholder="Before VAT" aria-label="Line <?= $i + 1 ?> amount">
            </div>
            <select class="hr-input" name="lines[<?= $i ?>][department_id]" aria-label="Line <?= $i + 1 ?> department"><?= $departments ?></select>
          </fieldset>
        <?php endfor; ?>
        <label class="hr-field"><span>VAT</span><select name="vat"><?= hr_options_map(['1' => 'Add 12% VAT', '0' => 'VAT-exempt / zero-rated'], '1') ?></select></label>
        <button class="ui-button ui-button-primary" type="submit">Record invoice</button>
      </form>
    </aside>
  </div>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
<?php if ($tab === 'customers'): ?>
<?php hr_edit_modal_open('customerModal', $formCustomerId !== '' || ($editingCustomer && !empty($editingCustomer['customer_id'])) ? 'Edit customer: ' . ($customerForm['name'] ?? '') : 'Add customer', $formError !== '' || is_array($editingCustomer), $formError); ?>
<form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="customer_save"><input type="hidden" name="customer_id" id="customer_id" value="<?= hr_e($formCustomerId ?: ($editingCustomer['customer_id'] ?? '')) ?>">
  <label class="hr-field"><span>Name</span><input name="name" id="customer_name" required maxlength="160" value="<?= hr_e($customerForm['name'] ?? '') ?>"></label>
  <label class="hr-field"><span>Type<?php if (hr_scope('receivables.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/shared/settings/configurable-types.php?group=customer_type')) ?>">Manage types</a><?php endif; ?></span><select name="type" id="customer_type"><?= hr_options($customerTypes, $customerForm['type'] ?? 'Corporate') ?></select></label>
  <label class="hr-field"><span>Contact person</span><input name="contact_person" id="customer_contact_person" maxlength="128" value="<?= hr_e($customerForm['contact_person'] ?? '') ?>"></label>
  <div class="hr-form-row">
    <label class="hr-field"><span>Email</span><input type="email" name="email" id="customer_email" maxlength="128" value="<?= hr_e($customerForm['email'] ?? '') ?>"></label>
    <label class="hr-field"><span>Phone</span><input name="phone" id="customer_phone" maxlength="40" value="<?= hr_e($customerForm['phone'] ?? '') ?>"></label>
  </div>
  <label class="hr-field"><span>Address</span><input name="address" id="customer_address" maxlength="255" value="<?= hr_e($customerForm['address'] ?? '') ?>"></label>
  <label class="hr-field"><span>TIN</span><input name="tin" id="customer_tin" maxlength="20" value="<?= hr_e($customerForm['tin'] ?? '') ?>"></label>
  <div class="hr-form-row">
    <label class="hr-field"><span>Credit limit</span><input type="number" name="credit_limit" id="customer_credit_limit" min="0" step="0.01" value="<?= hr_e($customerForm['credit_limit'] ?? '0') ?>"></label>
    <label class="hr-field"><span>Terms (days)</span><input type="number" name="terms_days" id="customer_terms_days" min="0" max="180" value="<?= hr_e($customerForm['terms_days'] ?? '30') ?>"></label>
  </div>
  <label class="hr-field"><span>Status</span><select name="is_active" id="customer_is_active"><?= hr_options_map(['1' => 'Active', '0' => 'Inactive'], (string) ($customerForm['is_active'] ?? '1')) ?></select></label>
  <?= hr_edit_modal_footer(hr_self(['tab' => 'customers']), 'Save customer') ?>
</form>
<?php hr_edit_modal_close(); ?>
<?php endif; ?>
</body>
</html>
