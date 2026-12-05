<?php
/**
 * FIN Receivables (city ledger): customers, sales invoices and collections (official receipts).
 *   receivables.manage: everything on this page.
 *   invoice     Dr 1110 Accounts receivable (total)  Cr revenue accounts (by department)  Cr 2200 Output VAT
 *   collection  Dr cash/bank  Cr 1110 (against an invoice) or Cr 2300 Guest deposits (advance payment)
 *   void        reversing entry; only for unpaid invoices
 * Core 1 (front office folios) and Core 2 (banquets) will post their charges here when they are built.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/fin.php';
hr_require('receivables.manage');

const FIN_COLLECTION_METHODS = ['Cash', 'Check', 'Bank transfer', 'Card', 'E-wallet'];
$me = hr_me();
$formError = '';
$formValues = [];
$formCustomerId = '';

function inv_load(string $id): ?array
{
    return hr_one('SELECT i.*, c.name AS customer, c.code AS customer_code, c.tin AS customer_tin, c.address AS customer_address
                     FROM fin_invoices i JOIN fin_customers c ON c.customer_id = i.customer_id WHERE i.invoice_id = ?', [$id]);
}

/** Open balance per customer. */
function customer_balance(string $customerId): float
{
    return (float) hr_val("SELECT COALESCE(SUM(total - paid_amount), 0) FROM fin_invoices WHERE customer_id = ? AND status IN ('Unpaid', 'Partially paid')", [$customerId]);
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = ['tab' => hr_in('tab') ?: 'invoices'];
    if ($action === 'customer_save') {
        $formCustomerId = hr_in('customer_id');
        foreach (['name', 'type', 'contact_person', 'email', 'phone', 'address', 'tin', 'credit_limit', 'terms_days', 'is_active'] as $field) {
            $formValues[$field] = isset($_POST[$field]) && is_string($_POST[$field]) ? $_POST[$field] : '';
        }
    }
    try {
        if ($action === 'customer_save') {
            $back = ['tab' => 'customers'];
            $id = hr_in('customer_id');
            $name = mb_substr(hr_in('name'), 0, 160);
            $oldCustomer = $id !== '' ? hr_one('SELECT customer_id, type FROM fin_customers WHERE customer_id = ?', [$id]) : null;
            $customerType = hr_in('type');
            if ($name === '') {
                throw new RuntimeException('Enter the customer name.');
            }
            if (!hr_configurable_type_is_active('customer_type', $customerType) && (!$oldCustomer || $customerType !== $oldCustomer['type'])) {
                throw new RuntimeException('Choose an active customer type.');
            }
            if (hr_val('SELECT 1 FROM fin_customers WHERE name = ? AND customer_id <> ?', [$name, $id])) {
                throw new RuntimeException('A customer with that name already exists.');
            }
            if (hr_in('email') !== '' && !filter_var(hr_in('email'), FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Enter a valid email address.');
            }
            $values = [$name, $customerType, mb_substr(hr_in('contact_person'), 0, 128) ?: null,
                hr_in('email') ?: null, mb_substr(hr_in('phone'), 0, 40) ?: null, mb_substr(hr_in('address'), 0, 255) ?: null,
                preg_replace('/[^0-9-]/', '', hr_in('tin')) ?: null, max(0, hr_num('credit_limit')), max(0, min(180, (int) hr_in('terms_days', '30'))), hr_in('is_active') === '0' ? 0 : 1];
            if ($oldCustomer) {
                hr_exec('UPDATE fin_customers SET name = ?, type = ?, contact_person = ?, email = ?, phone = ?, address = ?, tin = ?, credit_limit = ?, terms_days = ?, is_active = ? WHERE customer_id = ?', [...$values, $id]);
            } else {
                $id = hr_uuid();
                hr_exec('INSERT INTO fin_customers (name, type, contact_person, email, phone, address, tin, credit_limit, terms_days, is_active, customer_id, code) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [...$values, $id, erp_next_no('CUS')]);
            }
            hr_audit('fin.customer.save', ['customer_id' => $id, 'name' => $name]);
            hr_flash('success', 'Customer saved.');
            $back = ['tab' => 'customers', 'customer' => $id];
        }

        if ($action === 'invoice_create') {
            $customer = hr_one('SELECT * FROM fin_customers WHERE customer_id = ? AND is_active = 1', [hr_in('customer_id')]);
            $date = hr_date_in('invoice_date');
            $description = mb_substr(hr_in('description'), 0, 255);
            if (!$customer || !$date || $description === '') {
                throw new RuntimeException('Choose the customer, the invoice date and a description.');
            }
            $due = hr_date_in('due_date') ?: date('Y-m-d', strtotime($date . ' +' . (int) $customer['terms_days'] . ' days'));
            $revenue = array_column(fin_accounts(['Revenue']), 'account_code');
            $lines = [];
            foreach (array_slice(erp_rows('lines', ['description', 'account', 'department_id', 'amount']), 0, 10) as $row) {
                $amount = erp_number($row['amount']);
                if ($row['description'] === '' && !$amount) {
                    continue;
                }
                if ($row['description'] === '' || $amount <= 0 || !in_array($row['account'], $revenue, true)) {
                    throw new RuntimeException('Each line needs a description, a revenue account and an amount before VAT.');
                }
                $lines[] = [mb_substr($row['description'], 0, 255), $row['account'], $row['department_id'] ?: null, fin_round($amount)];
            }
            if (!$lines) {
                throw new RuntimeException('Add at least one line.');
            }
            $net = fin_round(array_sum(array_column($lines, 3)));
            $vat = fin_vat($net, hr_in('vat') !== '0');
            $total = fin_round($net + $vat);
            $id = hr_uuid();
            $no = erp_tx(static function () use ($id, $customer, $date, $due, $description, $net, $vat, $total, $lines, $me) {
                $no = erp_next_no('SI');
                hr_exec('INSERT INTO fin_invoices (invoice_id, invoice_no, customer_id, invoice_date, due_date, description, net_amount, vat_amount, total, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$id, $no, $customer['customer_id'], $date, $due, $description, $net, $vat, $total, $me['user_id']]);
                $journal = [fin_dr('1110', $total, null, $customer['name'])];
                foreach ($lines as $l) {
                    hr_exec('INSERT INTO fin_invoice_lines (line_id, invoice_id, description, account_code, department_id, amount) VALUES (?, ?, ?, ?, ?, ?)', [hr_uuid(), $id, ...$l]);
                    $journal[] = fin_cr($l[1], $l[3], $l[2], $l[0]);
                }
                $journal[] = fin_cr('2200', $vat, null, 'Output VAT');
                fin_post('Sales invoice', $id, $date, "$no to " . $customer['name'] . ": $description", $journal, 'Posted', $me['user_id']);
                return $no;
            });
            hr_audit('fin.invoice.create', ['invoice_no' => $no, 'customer' => $customer['name'], 'total' => $total]);
            hr_flash('success', "$no recorded: " . hr_money($total) . ' due ' . hr_date($due) . '.');
            if ((float) $customer['credit_limit'] > 0 && customer_balance($customer['customer_id']) > (float) $customer['credit_limit']) {
                hr_flash('warning', $customer['name'] . ' is now over its credit limit of ' . hr_money($customer['credit_limit']) . '. Ask for payment before extending more credit.');
            }
            $back = ['id' => $id];
        }

        if ($action === 'invoice_void') {
            $invoice = inv_load(hr_in('invoice_id'));
            $back = ['id' => hr_in('invoice_id')];
            if (!$invoice || $invoice['status'] !== 'Unpaid' || (float) $invoice['paid_amount'] > 0) {
                throw new RuntimeException('Only an invoice with no payments can be voided.');
            }
            if ($invoice['source'] !== 'Manual') {
                throw new RuntimeException('This invoice came from ' . $invoice['source'] . '; its revenue was posted there. Correct it in that module (folio or banquet), not here.');
            }
            $reason = mb_substr(hr_in('reason'), 0, 200);
            if ($reason === '') {
                throw new RuntimeException('Write why the invoice is voided.');
            }
            erp_tx(static function () use ($invoice, $reason) {
                hr_exec("UPDATE fin_invoices SET status = 'Void' WHERE invoice_id = ?", [$invoice['invoice_id']]);
                $entry = hr_val("SELECT entry_id FROM fin_journal WHERE source = 'Sales invoice' AND source_id = ?", [$invoice['invoice_id']]);
                if ($entry) {
                    fin_reverse($entry, date('Y-m-d'), 'Void ' . $invoice['invoice_no'] . ': ' . $reason);
                }
            });
            hr_audit('fin.invoice.void', ['invoice_no' => $invoice['invoice_no'], 'reason' => $reason]);
            hr_flash('info', $invoice['invoice_no'] . ' voided and reversed in the ledger.');
        }

        if ($action === 'collect') {
            $customer = hr_one('SELECT * FROM fin_customers WHERE customer_id = ?', [hr_in('customer_id')]);
            $invoice = hr_in('invoice_id') !== '' ? inv_load(hr_in('invoice_id')) : null;
            $amount = fin_round(erp_number(hr_in('amount')));
            $date = hr_date_in('received_date') ?: date('Y-m-d');
            $method = in_array(hr_in('method'), FIN_COLLECTION_METHODS, true) ? hr_in('method') : 'Cash';
            $deposit = hr_in('deposit_account') ?: ($method === 'Cash' ? '1000' : '1010');
            if ($invoice) {
                $customer = hr_one('SELECT * FROM fin_customers WHERE customer_id = ?', [$invoice['customer_id']]);
            }
            if (!$customer || $amount <= 0) {
                throw new RuntimeException('Choose the customer and enter the amount received.');
            }
            if ($date > date('Y-m-d')) {
                throw new RuntimeException('The date received cannot be in the future.');
            }
            if (!fin_is_cash_account($deposit)) {
                throw new RuntimeException('Choose the cash or bank account the money went into.');
            }
            if ($invoice && (!in_array($invoice['status'], ['Unpaid', 'Partially paid'], true) || $amount > fin_round($invoice['total'] - $invoice['paid_amount']) + 0.004)) {
                throw new RuntimeException('The amount is more than the invoice balance of ' . hr_money($invoice ? $invoice['total'] - $invoice['paid_amount'] : 0) . '.');
            }
            if ($method !== 'Cash' && hr_in('reference_no') === '') {
                throw new RuntimeException('Enter the check, transfer or card reference number.');
            }
            $id = hr_uuid();
            $no = erp_tx(static function () use ($id, $customer, $invoice, $amount, $date, $method, $deposit, $me) {
                $no = erp_next_no('OR');
                hr_exec('INSERT INTO fin_collections (collection_id, receipt_no, customer_id, invoice_id, received_date, amount, method, reference_no, deposit_account, notes, received_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$id, $no, $customer['customer_id'], $invoice['invoice_id'] ?? null, $date, $amount, $method, mb_substr(hr_in('reference_no'), 0, 64) ?: null, $deposit,
                     mb_substr(hr_in('notes'), 0, 255) ?: null, $me['user_id']]);
                fin_post('Collection', $id, $date, "$no from " . $customer['name'] . ($invoice ? ' for ' . $invoice['invoice_no'] : ' (advance payment)'),
                    [fin_dr($deposit, $amount, null, $method), fin_cr($invoice ? '1110' : '2300', $amount, null, $customer['name'])], 'Posted', $me['user_id']);
                if ($invoice) {
                    hr_exec("UPDATE fin_invoices SET paid_amount = paid_amount + ?, status = IF(paid_amount + 0.004 >= total, 'Paid', 'Partially paid') WHERE invoice_id = ?", [$amount, $invoice['invoice_id']]);
                }
                return $no;
            });
            hr_audit('fin.collection.create', ['receipt_no' => $no, 'customer' => $customer['name'], 'amount' => $amount]);
            hr_flash('success', "Official receipt $no: " . hr_money($amount) . ' from ' . $customer['name'] . '.');
            $back = $invoice ? ['id' => $invoice['invoice_id']] : ['tab' => 'collections'];
        }
    } catch (RuntimeException $error) {
        if ($action === 'customer_save') $formError = $error->getMessage();
        else hr_flash('danger', $error->getMessage());
    }
    if ($action !== 'customer_save' || $formError === '') hr_redirect(hr_self($back));
}

$tabs = [
    'invoices' => ['Invoices', (int) hr_val("SELECT COUNT(*) FROM fin_invoices WHERE status IN ('Unpaid', 'Partially paid')")],
    'collections' => ['Collections', null],
    'customers' => ['Customers', null],
];
$tab = erp_current_tab($tabs);
$view = hr_get('id') !== '' ? inv_load(hr_get('id')) : null;
$customerOptions = hr_options_map(array_column(hr_all('SELECT customer_id, name FROM fin_customers WHERE is_active = 1 ORDER BY name'), 'name', 'customer_id'), hr_get('customer'), true, 'Select customer…');
$editingCustomer = $formCustomerId !== '' ? hr_one('SELECT * FROM fin_customers WHERE customer_id = ?', [$formCustomerId]) : (!hr_is_post() && hr_get('edit') !== '' ? hr_one('SELECT * FROM fin_customers WHERE customer_id = ?', [hr_get('edit')]) : null);
$customerForm = $formValues ?: ($editingCustomer ?? []);
$activeCustomerTypes = hr_configurable_type_values('customer_type');
$customerTypes = hr_configurable_type_values('customer_type', $customerForm['type'] ?? null);
$departments = hr_department_options(null, true);
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Receivables | ' . $tabs[$tab][0]); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Receivables | ' . $tabs[$tab][0], 'fin_receivables'); ?>

<?php if ($view): $lines = hr_all('SELECT l.*, d.name AS department_name FROM fin_invoice_lines l LEFT JOIN departments d ON d.department_id = l.department_id WHERE l.invoice_id = ?', [$view['invoice_id']]);
    $collections = hr_all('SELECT * FROM fin_collections WHERE invoice_id = ? ORDER BY received_date', [$view['invoice_id']]); $balance = (float) $view['total'] - (float) $view['paid_amount'];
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
      <?php if (!$collections) echo hr_empty(5, 'No collections yet.'); ?>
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
      <div class="flex items-center justify-between gap-4"><div class="hr-card-title">Receivables</div><?php if (!$customer): ?><button class="ui-button ui-button-primary" type="button" id="addCustomerButton">Add customer</button><?php endif; ?></div>
      <?php if ($customer): $open = hr_all("SELECT * FROM fin_invoices WHERE customer_id = ? AND status <> 'Void' ORDER BY invoice_date DESC", [$customer['customer_id']]); ?>
        <p><a class="hr-link" href="<?= hr_e(hr_self(['tab' => 'customers'])) ?>">← All customers</a></p>
        <div class="hr-section-title"><?= hr_e($customer['name']) ?> <small class="hr-muted"><?= hr_e($customer['code']) ?> · <?= hr_e($customer['type']) ?> · balance <?= hr_money(customer_balance($customer['customer_id'])) ?><?= (float) $customer['credit_limit'] > 0 ? ' of ' . hr_money($customer['credit_limit']) . ' limit' : '' ?></small></div>
        <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Invoice</th><th>Due</th><th class="hr-num">Total</th><th class="hr-num">Balance</th><th>Status</th></tr></thead><tbody>
        <?php foreach ($open as $i): ?><tr><td data-label="Invoice"><a class="hr-link" href="<?= hr_e(hr_self(['id' => $i['invoice_id']])) ?>"><?= hr_e($i['invoice_no']) ?></a><br><small class="hr-muted"><?= hr_e($i['description']) ?></small></td>
          <td data-label="Due"><?= hr_date($i['due_date']) ?></td><td data-label="Total" class="hr-num"><?= hr_money($i['total']) ?></td><td data-label="Balance" class="hr-num"><?= hr_money((float) $i['total'] - (float) $i['paid_amount']) ?></td><td data-label="Status"><?= hr_badge($i['status']) ?></td></tr><?php endforeach; ?>
        <?php if (!$open) echo hr_empty(5, 'No invoices yet.'); ?>
        </tbody></table></div>
      <?php else: ?>
        <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Customer</th><th>Type</th><th>Terms</th><th class="hr-num">Credit limit</th><th class="hr-num">Balance</th><th></th></tr></thead><tbody>
        <?php foreach ($customers as $c): ?><tr><td data-label="Customer"><a class="hr-link" href="<?= hr_e(hr_self(['tab' => 'customers', 'customer' => $c['customer_id']])) ?>"><strong><?= hr_e($c['name']) ?></strong></a> <?= $c['is_active'] ? '' : hr_badge('Inactive') ?><br><small class="hr-muted"><?= hr_e($c['code']) ?> · <?= hr_e($c['contact_person'] ?? '') ?></small></td>
          <td data-label="Type"><?= hr_e($c['type']) ?></td><td data-label="Terms"><?= (int) $c['terms_days'] ?> days</td><td data-label="Credit limit" class="hr-num"><?= (float) $c['credit_limit'] > 0 ? hr_money($c['credit_limit']) : '—' ?></td>
          <td data-label="Balance" class="hr-num"><?= hr_money($c['balance']) ?> <?= (float) $c['credit_limit'] > 0 && (float) $c['balance'] > (float) $c['credit_limit'] ? '<span class="hr-badge hr-badge-danger">Over limit</span>' : '' ?></td>
          <td data-label=""><button class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" type="button" aria-label="Edit <?= hr_e($c['name']) ?>" title="Edit <?= hr_e($c['name']) ?>" data-edit-customer="<?= hr_e(json_encode($c, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG)) ?>"></button></td></tr><?php endforeach; ?>
        <?php if (!$customers) echo hr_empty(6, 'No customers yet.'); ?>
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
      <?php foreach ($invoices as $i): $balance = (float) $i['total'] - (float) $i['paid_amount']; $overdue = $balance > 0 && $i['status'] !== 'Void' && $i['due_date'] < date('Y-m-d'); ?>
        <tr><td data-label="Invoice"><a class="hr-link" href="<?= hr_e(hr_self(['id' => $i['invoice_id']])) ?>"><strong><?= hr_e($i['invoice_no']) ?></strong></a><br><small class="hr-muted"><?= hr_date($i['invoice_date']) ?> · <?= hr_e($i['description']) ?></small></td>
          <td data-label="Customer"><?= hr_e($i['customer']) ?></td><td data-label="Due"><?= hr_date($i['due_date']) ?> <?= $overdue ? hr_badge('Overdue') : '' ?></td>
          <td data-label="Total" class="hr-num"><?= hr_money($i['total']) ?></td><td data-label="Balance" class="hr-num"><?= hr_money($i['status'] === 'Void' ? 0 : $balance) ?></td><td data-label="Status"><?= hr_badge($i['status']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$invoices) echo hr_empty(6, 'No invoices here.'); ?>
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
        <?php $revenueOptions = fin_account_options('4000', ['Revenue'], false); for ($i = 0; $i < 3; $i++): ?>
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
<div id="customerModal" class="ui-modal-form fixed inset-0 bg-black/50 <?= $formError !== '' || is_array($editingCustomer) ? '' : 'hidden' ?> items-center justify-center z-50" data-ui-modal aria-labelledby="customerModalTitle" role="dialog" aria-modal="true" tabindex="-1">
  <div class="ui-modal-panel">
    <h2 class="ui-modal-header" id="customerModalTitle"><?= $formCustomerId !== '' || ($editingCustomer && !empty($editingCustomer['customer_id'])) ? 'Edit customer: ' . hr_e($customerForm['name'] ?? '') : 'Add customer' ?></h2>
    <?php if ($formError !== ''): ?><p class="hr-alert hr-alert-danger" role="alert"><?= hr_e($formError) ?></p><?php endif; ?>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="customer_save"><input type="hidden" name="customer_id" id="customer_id" value="<?= hr_e($formCustomerId ?: ($editingCustomer['customer_id'] ?? '')) ?>">
      <label class="hr-field"><span>Name</span><input name="name" id="customer_name" required maxlength="160" value="<?= hr_e($customerForm['name'] ?? '') ?>"></label>
      <label class="hr-field"><span>Type<?php if (hr_scope('receivables.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/settings/configurableTypes.php?group=customer_type')) ?>">Manage types</a><?php endif; ?></span><select name="type" id="customer_type"><?= hr_options($customerTypes, $customerForm['type'] ?? 'Corporate') ?></select></label>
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
      <div class="ui-modal-footer"><button class="ui-button ui-button-secondary" type="button" data-ui-modal-close onclick="closeCustomerModal()">Cancel</button><button class="ui-button ui-button-primary" type="submit">Save customer</button></div>
    </form>
  </div>
</div>
<script>
const activeCustomerTypes = <?= json_encode($activeCustomerTypes, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>;
function closeCustomerModal() { document.getElementById('customerModal').classList.add('hidden'); }
document.getElementById('addCustomerButton')?.addEventListener('click', function () {
  const modal = document.getElementById('customerModal');
  modal.querySelector('form').reset();
  modal.querySelector('[role="alert"]')?.remove();
  document.getElementById('customerModalTitle').textContent = 'Add customer';
  document.getElementById('customer_id').value = '';
  document.getElementById('customer_name').value = '';
  const type = document.getElementById('customer_type');
  type.replaceChildren(...activeCustomerTypes.map(function (value) { return new Option(value, value); }));
  type.value = activeCustomerTypes.includes('Corporate') ? 'Corporate' : (activeCustomerTypes[0] || '');
  ['contact_person', 'email', 'phone', 'address', 'tin'].forEach(function (field) { document.getElementById('customer_' + field).value = ''; });
  document.getElementById('customer_credit_limit').value = '0';
  document.getElementById('customer_terms_days').value = '30';
  document.getElementById('customer_is_active').value = '1';
  modal.classList.remove('hidden');
});
document.querySelectorAll('[data-edit-customer]').forEach(function (button) {
  button.addEventListener('click', function () {
    const record = JSON.parse(button.dataset.editCustomer);
    const modal = document.getElementById('customerModal');
    modal.querySelector('[role="alert"]')?.remove();
    document.getElementById('customerModalTitle').textContent = 'Edit customer: ' + record.name;
    document.getElementById('customer_id').value = record.customer_id;
    document.getElementById('customer_name').value = record.name;
    const type = document.getElementById('customer_type');
    if (!Array.from(type.options).some(function (option) { return option.value === record.type; })) type.add(new Option(record.type, record.type));
    type.value = record.type;
    ['contact_person', 'email', 'phone', 'address', 'tin'].forEach(function (field) { document.getElementById('customer_' + field).value = record[field] || ''; });
    document.getElementById('customer_credit_limit').value = record.credit_limit;
    document.getElementById('customer_terms_days').value = record.terms_days;
    document.getElementById('customer_is_active').value = Number(record.is_active) ? '1' : '0';
    modal.classList.remove('hidden');
  });
});
</script>
<?php endif; ?>
</body>
</html>
