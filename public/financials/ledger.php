<?php
/**
 * FIN General ledger.
 *   ledger.view:     journal, entry details, chart of accounts with balances, account ledger.
 *   ledger.post:     prepare manual journal entries (saved as Draft).
 *   ledger.approve:  post a Draft prepared by someone else, reverse a posted manual entry,
 *                    and manage the chart of accounts.
 * System entries (payroll, claims, receiving, bills, payments, invoices, collections, stock) are written by
 * fin_post() from the module that caused them; correct those in their module, not here.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/fin.php';
hr_require_any('ledger.view', 'ledger.post');

/** Accounts the system posts to automatically: they can be renamed but not deactivated. */
const FIN_SYSTEM_ACCOUNTS = ['1000', '1010', '1110', '1200', '1210', '1220', '1230', '1300', '2000', '2010', '2110', '2120', '2130', '2140', '2150', '2160',
    '2200', '2300', '3000', '5000', '5010', '5100', '5105', '5140', '5200', '5210', '5300', '5310', '5500', '5900', '5910'];
$me = hr_me();

/** Where the event behind a system entry can be seen. */
function je_source_link(array $entry): ?string
{
    $id = (string) $entry['source_id'];
    return match ($entry['source']) {
        'Receiving' => erp_doc_url('receiving_reports', $id),
        'Supplier bill' => erp_doc_url('fin_bills', $id),
        'Payment' => erp_doc_url('fin_vouchers', $id),
        'Sales invoice', 'Invoice void' => erp_doc_url('fin_invoices', $id),
        'Reversal' => erp_doc_url('fin_journal', $id),
        'Payroll' => app_url('/payroll/periods.php?id=' . rawurlencode($id)),
        'Folio' => ($res = hr_val('SELECT reservation_id FROM hotel_folio_items WHERE item_id = ?', [$id])) ? erp_doc_url('hotel_reservations', (string) $res) : null,
        'Deposit applied', 'Cancellation fee', 'Refund' => hr_val('SELECT 1 FROM rest_events WHERE event_id = ?', [$id]) ? erp_doc_url('rest_events', $id) : erp_doc_url('hotel_reservations', $id),
        'POS sale', 'POS cost of sales' => erp_doc_url('rest_orders', $id),
        'Fuel' => erp_doc_url('fleet_fuel_logs', $id),
        'Final pay' => app_url('/separation/requests.php?id=' . rawurlencode($id)),
        default => null,
    };
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = ['tab' => hr_in('tab') ?: 'journal'];
    try {
        if ($action === 'je_create') {
            hr_require('ledger.post');
            $date = hr_date_in('entry_date');
            $description = mb_substr(hr_in('description'), 0, 255);
            if (!$date || $description === '') {
                throw new RuntimeException('Enter the date and a description.');
            }
            $lines = [];
            foreach (array_slice(erp_rows('lines', ['account', 'department_id', 'debit', 'credit', 'memo']), 0, 20) as $row) {
                $debit = erp_number($row['debit']);
                $credit = erp_number($row['credit']);
                if ($row['account'] === '' && !$debit && !$credit) {
                    continue;
                }
                if ($row['account'] === '' || ($debit > 0) === ($credit > 0)) {
                    throw new RuntimeException('Each line needs an account and either a debit or a credit (not both).');
                }
                $lines[] = $debit > 0 ? fin_dr($row['account'], $debit, $row['department_id'] ?: null, $row['memo'] ?: null) : fin_cr($row['account'], $credit, $row['department_id'] ?: null, $row['memo'] ?: null);
            }
            if (count($lines) < 2) {
                throw new RuntimeException('A journal entry needs at least two lines.');
            }
            $id = fin_post('Manual', null, $date, $description, $lines, 'Draft', $me['user_id']);
            hr_audit('fin.journal.draft', ['entry_id' => $id, 'description' => $description]);
            hr_notify_permission('ledger.approve', null, 'fin_journal', $id, 'Journal entry to post', $me['name'] . " prepared a journal entry: $description.");
            hr_flash('success', 'Journal entry saved as Draft. Another person with posting rights must post it.');
            $back = ['id' => $id];
        }

        if (in_array($action, ['je_post', 'je_delete', 'je_reverse'], true)) {
            $entry = hr_one('SELECT * FROM fin_journal WHERE entry_id = ?', [hr_in('entry_id')]);
            $back = ['id' => hr_in('entry_id')];
            if (!$entry) {
                throw new RuntimeException('Journal entry not found.');
            }
            if ($action === 'je_post') {
                hr_require('ledger.approve');
                hr_step_up_require('post a journal entry');
                if ($entry['status'] !== 'Draft') {
                    throw new RuntimeException('Only a Draft can be posted.');
                }
                if ($entry['created_by'] === $me['user_id']) {
                    throw new RuntimeException('You prepared this entry, so someone else must post it.');
                }
                hr_exec("UPDATE fin_journal SET status = 'Posted', approved_by = ?, posted_at = NOW() WHERE entry_id = ? AND status = 'Draft'", [$me['user_id'], $entry['entry_id']]);
                hr_audit('fin.journal.post', ['entry_no' => $entry['entry_no']]);
                hr_flash('success', $entry['entry_no'] . ' posted.');
            }
            if ($action === 'je_delete') {
                if ($entry['status'] !== 'Draft' || ($entry['created_by'] !== $me['user_id'] && !hr_can('ledger.approve'))) {
                    throw new RuntimeException('Only the preparer or a poster can delete a Draft.');
                }
                hr_exec("DELETE FROM fin_journal WHERE entry_id = ? AND status = 'Draft'", [$entry['entry_id']]);
                hr_audit('fin.journal.delete_draft', ['entry_no' => $entry['entry_no']]);
                hr_flash('info', 'Draft deleted.');
                $back = ['tab' => 'journal'];
            }
            if ($action === 'je_reverse') {
                hr_require('ledger.approve');
                hr_step_up_require('reverse a journal entry');
                if ($entry['status'] !== 'Posted' || $entry['source'] !== 'Manual') {
                    throw new RuntimeException('Only a posted manual entry can be reversed here. Correct system entries in the module that made them.');
                }
                if (hr_val("SELECT 1 FROM fin_journal WHERE source = 'Reversal' AND source_id = ?", [$entry['entry_id']])) {
                    throw new RuntimeException('This entry was already reversed.');
                }
                $reversal = fin_reverse($entry['entry_id'], date('Y-m-d'), 'Reversal of ' . $entry['entry_no'] . ': ' . mb_substr(hr_in('reason') ?: $entry['description'], 0, 200));
                hr_audit('fin.journal.reverse', ['entry_no' => $entry['entry_no'], 'reason' => hr_in('reason')]);
                hr_flash('success', 'Reversing entry posted.');
                $back = ['id' => $reversal];
            }
        }

        if ($action === 'account_save') {
            hr_require('ledger.approve');
            $back = ['tab' => 'accounts'];
            $code = preg_replace('/\D/', '', hr_in('account_code'));
            $name = mb_substr(hr_in('name'), 0, 128);
            $type = in_array(hr_in('type'), FIN_ACCOUNT_TYPES, true) ? hr_in('type') : null;
            $existing = hr_one('SELECT * FROM fin_accounts WHERE account_code = ?', [$code]);
            if (strlen($code) < 4 || $name === '' || !$type) {
                throw new RuntimeException('Enter a code of at least 4 digits, a name and a type.');
            }
            $active = hr_in('is_active') === '0' ? 0 : 1;
            if (!$active && in_array($code, FIN_SYSTEM_ACCOUNTS, true)) {
                throw new RuntimeException("The system posts to $code automatically, so it cannot be deactivated. You can rename it.");
            }
            if ($existing && $existing['type'] !== $type && hr_val('SELECT 1 FROM fin_journal_lines WHERE account_code = ? LIMIT 1', [$code])) {
                throw new RuntimeException('This account already has entries, so its type cannot change.');
            }
            hr_exec(
                'INSERT INTO fin_accounts (account_code, name, type, is_cash, is_active, description) VALUES (?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE name = VALUES(name), type = VALUES(type), is_cash = VALUES(is_cash), is_active = VALUES(is_active), description = VALUES(description)',
                [$code, $name, $type, $type === 'Asset' && hr_in('is_cash') === '1' ? 1 : 0, $active, mb_substr(hr_in('description'), 0, 255) ?: null]
            );
            hr_audit('fin.account.save', ['account_code' => $code, 'name' => $name]);
            hr_flash('success', "Account $code saved.");
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($back));
}

$tabs = [];
if (hr_can('ledger.view')) {
    $tabs['journal'] = ['Journal', (int) hr_val("SELECT COUNT(*) FROM fin_journal WHERE status = 'Draft'") ?: null];
}
if (hr_can('ledger.post')) {
    $tabs['new'] = ['New journal entry', null];
}
if (hr_can('ledger.view')) {
    $tabs['accounts'] = ['Chart of accounts', null];
    $tabs['gl'] = ['Account ledger', null];
}
$tab = erp_current_tab($tabs);
$view = hr_get('id') !== '' && hr_can('ledger.view') ? hr_one('SELECT j.*, c.username AS preparer, a.username AS poster FROM fin_journal j LEFT JOIN users c ON c.user_id = j.created_by
                                                                LEFT JOIN users a ON a.user_id = j.approved_by WHERE j.entry_id = ?', [hr_get('id')]) : null;
$from = hr_date_in('from') ?: date('Y-m-01');
$to = hr_date_in('to') ?: date('Y-m-d');
$departments = hr_department_options(null, true);

/* Journal entries: the filters below, and one page at a time for the table (server-side DataTables, app/Support/datatables.php). */
$journalSource = hr_get('source');
$journalQ = mb_substr(hr_get('q'), 0, 80);
$journalWhere = ['(j.status = "Draft" OR j.entry_date BETWEEN ? AND ?)'];
$journalParams = [$from, $to];
if ($journalSource !== '') {
    $journalWhere[] = 'j.source = ?';
    $journalParams[] = $journalSource;
}
if ($journalQ !== '') {
    $journalWhere[] = '(j.entry_no LIKE ? OR j.description LIKE ?)';
    array_push($journalParams, "%$journalQ%", "%$journalQ%");
}
require_once APP_ROOT . '/app/Support/datatables.php';
if (hr_dt_requested() && hr_can('ledger.view')) {
    hr_dt_send(hr_dt_query(
        'j.entry_id, j.entry_no, j.entry_date, j.source, j.description, j.status, (SELECT SUM(debit) FROM fin_journal_lines l WHERE l.entry_id = j.entry_id) AS amount',
        'fin_journal j',
        implode(' AND ', $journalWhere),
        $journalParams,
        [
            ['order' => 'j.entry_no', 'search' => 'j.entry_no'],
            ['order' => 'j.entry_date', 'search' => null],
            ['order' => 'j.source', 'search' => 'j.source'],
            ['order' => 'j.description', 'search' => 'j.description'],
            ['order' => 'amount', 'search' => null],
            ['order' => 'j.status', 'search' => 'j.status'],
        ],
        'j.status = "Draft" DESC, j.entry_date DESC, j.entry_no DESC',
        static fn (array $e): array => [
            '<a class="hr-link" href="' . hr_e(hr_self(['id' => $e['entry_id']])) . '"><strong>' . hr_e($e['entry_no']) . '</strong></a>',
            hr_date($e['entry_date']),
            hr_e($e['source']),
            hr_e($e['description']),
            hr_money($e['amount']),
            hr_badge($e['status']),
        ]
    ));
}
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('General Ledger | ' . $tabs[$tab][0]); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('General Ledger | ' . $tabs[$tab][0], 'fin_ledger'); ?>

<?php if ($view): $lines = hr_all('SELECT l.*, a.name AS account_name, d.name AS department_name FROM fin_journal_lines l JOIN fin_accounts a ON a.account_code = l.account_code
                                     LEFT JOIN departments d ON d.department_id = l.department_id WHERE l.entry_id = ? ORDER BY l.credit > 0, l.account_code', [$view['entry_id']]);
    $link = je_source_link($view);
    $reversedBy = hr_one("SELECT entry_id, entry_no FROM fin_journal WHERE source = 'Reversal' AND source_id = ?", [$view['entry_id']]); ?>
  <p><a class="hr-link" href="<?= hr_e(hr_self(['tab' => 'journal'])) ?>">← Journal</a></p>
  <section class="hr-card">
    <div class="hr-card-title"><span><?= hr_e($view['entry_no']) ?> <?= hr_badge($view['status']) ?></span><small><?= hr_date($view['entry_date']) ?> · <?= hr_e($view['source']) ?><?= $link ? ' · <a class="hr-link" href="' . hr_e($link) . '">open source</a>' : '' ?></small></div>
    <p style="margin-top:0"><?= hr_e($view['description']) ?></p>
    <p class="hr-muted"><?= $view['created_by'] ? 'Prepared by ' . hr_e($view['preparer'] ?? '') : 'Written by the system' ?><?= $view['poster'] ? ' · posted by ' . hr_e($view['poster']) : '' ?><?= $view['posted_at'] ? ' · ' . hr_datetime($view['posted_at']) : '' ?>
      <?= $reversedBy ? ' · reversed by <a class="hr-link" href="' . hr_e(hr_self(['id' => $reversedBy['entry_id']])) . '">' . hr_e($reversedBy['entry_no']) . '</a>' : '' ?></p>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Account</th><th>Department</th><th>Memo</th><th class="hr-num">Debit</th><th class="hr-num">Credit</th></tr></thead><tbody>
    <?php foreach ($lines as $l): ?>
      <tr><td data-label="Account"><a class="hr-link" href="<?= hr_e(hr_self(['tab' => 'gl', 'account' => $l['account_code'], 'from' => date('Y-01-01', strtotime($view['entry_date'])), 'to' => date('Y-m-d')])) ?>"><?= hr_e($l['account_code'] . ' ' . $l['account_name']) ?></a></td>
        <td data-label="Department"><?= hr_e($l['department_name'] ?? '') ?></td><td data-label="Memo"><?= hr_e($l['memo'] ?? '') ?></td>
        <td data-label="Debit" class="hr-num"><?= (float) $l['debit'] ? hr_money($l['debit']) : '' ?></td><td data-label="Credit" class="hr-num"><?= (float) $l['credit'] ? hr_money($l['credit']) : '' ?></td></tr>
    <?php endforeach; ?>
    </tbody><tfoot><tr><th colspan="3">Total</th><th class="hr-num"><?= hr_money(array_sum(array_column($lines, 'debit'))) ?></th><th class="hr-num"><?= hr_money(array_sum(array_column($lines, 'credit'))) ?></th></tr></tfoot></table></div>
    <form method="post" class="hr-actions" style="margin-top:12px"><?= hr_csrf_field() ?><input type="hidden" name="entry_id" value="<?= hr_e($view['entry_id']) ?>">
      <?php if ($view['status'] === 'Draft' && hr_can('ledger.approve') && $view['created_by'] !== $me['user_id']): ?><button class="ui-button ui-button-primary" name="action" value="je_post" data-step-up>Post entry</button><?php endif; ?>
      <?php if ($view['status'] === 'Draft' && ($view['created_by'] === $me['user_id'] || hr_can('ledger.approve'))): ?><button class="ui-button ui-button-danger" name="action" value="je_delete" data-ui-action="delete" data-ui-confirm="Delete this draft?" data-ui-confirm-accept="Delete">Delete draft</button><?php endif; ?>
      <?php if ($view['status'] === 'Posted' && $view['source'] === 'Manual' && !$reversedBy && hr_can('ledger.approve')): ?>
        <input class="hr-input" name="reason" maxlength="200" placeholder="Why reverse it?" aria-label="Reason">
        <button class="ui-button ui-button-secondary" name="action" value="je_reverse" data-step-up data-ui-confirm="Post a reversing entry?" data-ui-confirm-accept="Reverse">Reverse</button><?php endif; ?>
    </form>
  </section>

<?php elseif ($tab === 'new'): ?>
  <section class="hr-card">
    <div class="hr-card-title">Financials</div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="je_create"><input type="hidden" name="tab" value="new">
      <div class="hr-form-row">
        <label class="hr-field"><span>Date</span><input type="date" name="entry_date" required value="<?= date('Y-m-d') ?>"></label>
        <label class="hr-field"><span>Description</span><input name="description" required maxlength="255" placeholder="For example: Accrue December electricity"></label>
      </div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Account</th><th>Department</th><th>Debit</th><th>Credit</th><th>Memo</th></tr></thead><tbody>
      <?php $accountOptions = fin_account_options(null, [], true, '—');
    for ($i = 0; $i < 6; $i++): ?>
        <tr><td data-label="Account"><select class="hr-input" name="lines[<?= $i ?>][account]" aria-label="Account, line <?= $i + 1 ?>"><?= $accountOptions ?></select></td>
          <td data-label="Department"><select class="hr-input" name="lines[<?= $i ?>][department_id]" aria-label="Department, line <?= $i + 1 ?>"><?= $departments ?></select></td>
          <td data-label="Debit"><input class="hr-input" type="number" name="lines[<?= $i ?>][debit]" min="0" step="0.01" style="width:120px" aria-label="Debit, line <?= $i + 1 ?>"></td>
          <td data-label="Credit"><input class="hr-input" type="number" name="lines[<?= $i ?>][credit]" min="0" step="0.01" style="width:120px" aria-label="Credit, line <?= $i + 1 ?>"></td>
          <td data-label="Memo"><input class="hr-input" name="lines[<?= $i ?>][memo]" maxlength="255" aria-label="Memo, line <?= $i + 1 ?>"></td></tr>
      <?php endfor; ?>
      </tbody></table></div>
      <p class="hr-muted" style="margin:0">Debits must equal credits. The entry is saved as a Draft; another person with posting rights posts it.</p>
      <button class="ui-button ui-button-primary" type="submit">Save draft</button>
    </form>
  </section>

<?php elseif ($tab === 'accounts'):
    $balances = array_column(hr_all("SELECT l.account_code, SUM(l.debit - l.credit) AS balance FROM fin_journal_lines l JOIN fin_journal j ON j.entry_id = l.entry_id WHERE j.status = 'Posted' GROUP BY l.account_code"), 'balance', 'account_code');
    $accounts = fin_accounts([], false);
    $editing = hr_can('ledger.approve') && hr_get('edit') !== '' ? (hr_get('edit') === 'new' ? [] : (hr_one('SELECT * FROM fin_accounts WHERE account_code = ?', [hr_get('edit')]) ?: [])) : null;
    // Values for the edit modal (hr_edit_attrs): an existing account keeps its code.
    $accountValues = static fn (array $a): array => ['account_code' => $a['account_code'] ?? '', 'name' => $a['name'] ?? '', 'type' => $a['type'] ?? 'Expense',
        'is_cash' => (string) (int) ($a['is_cash'] ?? 0), 'is_active' => (string) (int) ($a['is_active'] ?? 1), 'description' => $a['description'] ?? '',
        '__lock' => !empty($a['account_code']) ? ['account_code'] : []]; ?>
  <div class="hr-split hr-split-form">
    <section class="hr-card">
      <div class="flex items-center justify-between gap-4"><div class="hr-card-title">Financials</div>
        <?php if (hr_can('ledger.approve')): ?><a class="ui-button ui-button-primary" href="<?= hr_e(hr_self(['tab' => 'accounts', 'edit' => 'new'])) ?>"<?= hr_edit_attrs('accountModal', 'Add account', $accountValues([])) ?>>Add account</a><?php endif; ?></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Code</th><th>Account</th><th>Type</th><th class="hr-num">Balance</th><th></th></tr></thead><tbody>
      <?php $type = null;
foreach ($accounts as $a): $balance = (float) ($balances[$a['account_code']] ?? 0);
    $natural = in_array($a['type'], ['Asset', 'Expense'], true) ? $balance : -$balance;
    if ($a['type'] !== $type): $type = $a['type']; ?><tr><td colspan="5" class="hr-section-title" style="margin:0;padding-top:14px"><?= hr_e($type) ?></td></tr><?php endif; ?>
        <tr><td data-label="Code"><?= hr_e($a['account_code']) ?></td>
          <td data-label="Account"><a class="hr-link" href="<?= hr_e(hr_self(['tab' => 'gl', 'account' => $a['account_code']])) ?>"><?= hr_e($a['name']) ?></a> <?= $a['is_cash'] ? '<span class="hr-badge hr-badge-info">Cash</span>' : '' ?> <?= $a['is_active'] ? '' : hr_badge('Inactive') ?>
            <?= $a['description'] ? '<br><small class="hr-muted">' . hr_e($a['description']) . '</small>' : '' ?></td>
          <td data-label="Type"><?= hr_e($a['type']) ?></td><td data-label="Balance" class="hr-num"><?= hr_money($natural) ?></td>
          <td data-label=""><?php if (hr_can('ledger.approve')): ?><a class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" aria-label="Edit <?= hr_e($a['account_code'] . ' ' . $a['name']) ?>" title="Edit <?= hr_e($a['name']) ?>" href="<?= hr_e(hr_self(['tab' => 'accounts', 'edit' => $a['account_code']])) ?>"<?= hr_edit_attrs('accountModal', 'Edit account: ' . $a['account_code'] . ' · ' . $a['name'], $accountValues($a)) ?>></a><?php endif; ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    </section>
    <aside class="hr-card">
      <div class="hr-card-title">Code ranges</div><p class="hr-muted">1 assets · 2 liabilities · 3 equity · 4 revenue · 5 expenses.</p>
    </aside>
  </div>

<?php elseif ($tab === 'gl'):
    $account = hr_get('account') ?: '1010';
    $opening = fin_account_balance($account, date('Y-m-d', strtotime("$from -1 day")));
    $rows = hr_all("SELECT j.entry_id, j.entry_no, j.entry_date, j.description, j.source, l.debit, l.credit, l.memo, d.name AS department_name
                      FROM fin_journal_lines l JOIN fin_journal j ON j.entry_id = l.entry_id LEFT JOIN departments d ON d.department_id = l.department_id
                     WHERE j.status = 'Posted' AND l.account_code = ? AND j.entry_date BETWEEN ? AND ? ORDER BY j.entry_date, j.entry_no LIMIT 1000", [$account, $from, $to]);
    $running = $opening; ?>
  <section class="hr-card">
    <div class="hr-card-title">Financials</div>
    <form method="get" class="hr-filters" style="margin-bottom:12px"><input type="hidden" name="tab" value="gl">
      <select class="hr-input" name="account" aria-label="Account"><?= fin_account_options($account, [], false) ?></select>
      <label class="hr-muted">From <input class="hr-input" type="date" name="from" value="<?= hr_e($from) ?>"></label>
      <label class="hr-muted">To <input class="hr-input" type="date" name="to" value="<?= hr_e($to) ?>"></label>
      <button class="ui-button ui-button-secondary" type="submit">Show</button>
    </form>
    <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr><th>Date</th><th>Entry</th><th>Description</th><th class="hr-num">Debit</th><th class="hr-num">Credit</th><th class="hr-num">Balance</th></tr></thead><tbody>
      <tr><td colspan="5"><strong>Opening balance</strong></td><td class="hr-num"><strong><?= hr_money($opening) ?></strong></td></tr>
    <?php foreach ($rows as $r): $running += (float) $r['debit'] - (float) $r['credit']; ?>
      <tr><td data-label="Date"><?= hr_date($r['entry_date']) ?></td><td data-label="Entry"><a class="hr-link" href="<?= hr_e(hr_self(['id' => $r['entry_id']])) ?>"><?= hr_e($r['entry_no']) ?></a><br><small class="hr-muted"><?= hr_e($r['source']) ?></small></td>
        <td data-label="Description"><?= hr_e($r['description']) ?><?= $r['department_name'] || $r['memo'] ? '<br><small class="hr-muted">' . hr_e(trim(($r['department_name'] ?? '') . ' ' . ($r['memo'] ?? ''))) . '</small>' : '' ?></td>
        <td data-label="Debit" class="hr-num"><?= (float) $r['debit'] ? hr_money($r['debit']) : '' ?></td><td data-label="Credit" class="hr-num"><?= (float) $r['credit'] ? hr_money($r['credit']) : '' ?></td>
        <td data-label="Balance" class="hr-num"><?= hr_money($running) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows) {
        echo hr_empty(6, 'No entries in this period.');
    } ?>
    </tbody></table></div>
    <p class="hr-muted">Balance is debit minus credit. For liabilities, equity and revenue a negative balance is normal.</p>
  </section>

<?php else:
    $source = $journalSource;
    $q = $journalQ;
    $sources = array_column(hr_all('SELECT DISTINCT source FROM fin_journal ORDER BY source'), 'source'); ?>
  <section class="hr-card">
    <div class="hr-card-title">Financials</div>
    <form method="get" class="hr-filters" style="margin-bottom:12px"><input type="hidden" name="tab" value="journal">
      <label class="hr-muted">From <input class="hr-input" type="date" name="from" value="<?= hr_e($from) ?>"></label>
      <label class="hr-muted">To <input class="hr-input" type="date" name="to" value="<?= hr_e($to) ?>"></label>
      <select class="hr-input" name="source" aria-label="Source"><?= hr_options($sources, $source, true, 'All sources') ?></select>
      <input class="hr-input" type="search" name="q" value="<?= hr_e($q) ?>" placeholder="Entry no. or description" aria-label="Search entries">
      <button class="ui-button ui-button-secondary" type="submit">Show</button>
    </form>
    <div class="ui-table-scroll"><table class="ui-table" data-dt-server="<?= hr_e(hr_self(array_filter(['tab' => 'journal', 'from' => $from, 'to' => $to, 'source' => $source, 'q' => $q, 'dt' => 1], static fn ($v) => $v !== ''))) ?>">
      <thead><tr><th>Entry</th><th>Date</th><th>Source</th><th>Description</th><th class="hr-num">Amount</th><th>Status</th></tr></thead>
      <tbody><?= hr_empty(6, 'No journal entries in this period.') ?></tbody></table></div>
  </section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
<?php if ($tab === 'accounts' && hr_can('ledger.approve')): $a = $editing ?? []; ?>
<?php hr_edit_modal_open('accountModal', $a ? 'Edit account: ' . $a['account_code'] . ' · ' . $a['name'] : 'Add account', $editing !== null); ?>
<form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="account_save"><input type="hidden" name="tab" value="accounts">
  <label class="hr-field"><span>Code</span><input name="account_code" required pattern="\d{4,10}" maxlength="10" value="<?= hr_e($a['account_code'] ?? '') ?>" <?= $a ? 'readonly' : '' ?>></label>
  <label class="hr-field"><span>Name</span><input name="name" required maxlength="128" value="<?= hr_e($a['name'] ?? '') ?>"></label>
  <label class="hr-field"><span>Type</span><select name="type"><?= hr_options(FIN_ACCOUNT_TYPES, $a['type'] ?? 'Expense') ?></select></label>
  <label class="hr-field"><span>Cash or bank account?</span><select name="is_cash"><?= hr_options_map(['0' => 'No', '1' => 'Yes (payments can be made from it)'], (string) ($a['is_cash'] ?? '0')) ?></select></label>
  <label class="hr-field"><span>Status</span><select name="is_active"><?= hr_options_map(['1' => 'Active', '0' => 'Inactive'], (string) ($a['is_active'] ?? '1')) ?></select></label>
  <label class="hr-field"><span>Description</span><input name="description" maxlength="255" value="<?= hr_e($a['description'] ?? '') ?>"></label>
  <?= hr_edit_modal_footer(hr_self(['tab' => 'accounts']), 'Save account') ?>
</form>
<?php hr_edit_modal_close(); endif; ?>
</body>
</html>
