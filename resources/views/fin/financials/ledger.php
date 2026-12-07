<?php
/**
 * fin/financials/ledger.php, drawn by app/Http/Controllers/Fin/Financials/LedgerController.php.
 *
 * Values from the controller: $departments, $from, $journalQ, $journalSource, $me, $tab, $tabs, $to, $view.
 */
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
