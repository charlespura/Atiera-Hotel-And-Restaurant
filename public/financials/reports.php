<?php
/**
 * FIN Financial reports, all computed from the posted journal (fin_journal / fin_journal_lines):
 * summary, trial balance, income statement (optionally per department), balance sheet,
 * receivables and payables aging, and VAT / expanded withholding (BIR 2307) per supplier.
 *   fin.reports.view
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/fin.php';
hr_require('fin.reports.view');

fin_sync_hr_vouchers();
$tabs = ['summary' => ['Summary', null], 'trial' => ['Trial balance', null], 'income' => ['Income statement', null], 'balance' => ['Balance sheet', null],
    'aging' => ['Aging', null], 'tax' => ['VAT and withholding', null]];
$tab = erp_current_tab($tabs);
$from = hr_date_in('from') ?: date('Y-01-01');
$to = hr_date_in('to') ?: date('Y-m-d');
$departmentId = hr_get('department');

/** Debit − credit per account for posted entries in a date range (from may be null = since the start). */
function report_balances(?string $from, string $to, ?string $departmentId = null): array
{
    $sql = "SELECT a.account_code, a.name, a.type, COALESCE(SUM(l.debit), 0) AS debit, COALESCE(SUM(l.credit), 0) AS credit
              FROM fin_accounts a JOIN fin_journal_lines l ON l.account_code = a.account_code JOIN fin_journal j ON j.entry_id = l.entry_id
             WHERE j.status = 'Posted' AND j.entry_date <= ?";
    $params = [$to];
    if ($from) {
        $sql .= ' AND j.entry_date >= ?';
        $params[] = $from;
    }
    if ($departmentId) {
        $sql .= ' AND l.department_id = ?';
        $params[] = $departmentId;
    }
    return hr_all($sql . ' GROUP BY a.account_code ORDER BY a.account_code', $params);
}

/** Sign so the normal balance is positive (assets and expenses: debit; others: credit). */
function report_natural(array $row): float
{
    $balance = (float) $row['debit'] - (float) $row['credit'];
    return in_array($row['type'], ['Asset', 'Expense'], true) ? $balance : -$balance;
}

function report_period_form(string $tab, string $from, string $to, bool $range = true, bool $department = false): string
{
    $html = '<form method="get" class="hr-filters" style="margin-bottom:12px"><input type="hidden" name="tab" value="' . hr_e($tab) . '">';
    if ($range) {
        $html .= '<label class="hr-muted">From <input class="hr-input" type="date" name="from" value="' . hr_e($from) . '"></label>';
    }
    $html .= '<label class="hr-muted">' . ($range ? 'To' : 'As of') . ' <input class="hr-input" type="date" name="to" value="' . hr_e($to) . '"></label>';
    if ($department) {
        $html .= '<select class="hr-input" name="department" aria-label="Department">' . hr_department_options(hr_get('department'), true) . '</select>';
    }
    return $html . '<button class="ui-button ui-button-secondary" type="submit">Show</button> <button class="ui-button ui-button-secondary" type="button" onclick="window.print()">Print</button></form>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Financial Reports | ' . $tabs[$tab][0]); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Financial Reports | ' . $tabs[$tab][0], 'fin_reports'); ?>

<section class="hr-card">
  <div class="hr-card-title">Financial reports</div>

<?php if ($tab === 'summary'):
    $cash = (float) hr_val("SELECT COALESCE(SUM(l.debit - l.credit), 0) FROM fin_journal_lines l JOIN fin_journal j ON j.entry_id = l.entry_id JOIN fin_accounts a ON a.account_code = l.account_code WHERE j.status = 'Posted' AND a.is_cash = 1");
    $ar = (float) hr_val("SELECT COALESCE(SUM(total - paid_amount), 0) FROM fin_invoices WHERE status IN ('Unpaid', 'Partially paid')");
    $ap = (float) hr_val("SELECT COALESCE(SUM(gross_amount - ewt_amount), 0) FROM fin_bills WHERE status = 'Open'");
    $month = report_balances(date('Y-m-01'), date('Y-m-d'));
    $revenue = array_sum(array_map('report_natural', array_filter($month, static fn ($r) => $r['type'] === 'Revenue')));
    $expense = array_sum(array_map('report_natural', array_filter($month, static fn ($r) => $r['type'] === 'Expense')));
    $queues = fin_queue_counts();
    $hrDue = hr_all("SELECT payee_type, COUNT(*) n, SUM(net_amount) amount FROM fin_vouchers WHERE status = 'Approved' GROUP BY payee_type");
    $stock = (float) hr_val('SELECT COALESCE(SUM(s.qty * i.avg_cost), 0) FROM inventory_stock s JOIN inventory_items i ON i.item_id = s.item_id'); ?>
  <div class="hr-grid hr-grid-4">
    <?= erp_stat('Cash and bank', hr_money($cash)) ?>
    <?= erp_stat('Receivables', hr_money($ar), 'Unpaid customer invoices') ?>
    <?= erp_stat('Payables', hr_money($ap), 'Unpaid supplier bills (after EWT)') ?>
    <?= erp_stat('Stock value', hr_money($stock), 'LOG1 storerooms at average cost') ?>
  </div>
  <div class="hr-grid hr-grid-4" style="margin-top:12px">
    <?= erp_stat('Revenue this month', hr_money($revenue)) ?>
    <?= erp_stat('Expenses this month', hr_money($expense)) ?>
    <?= erp_stat('Net income this month', hr_money($revenue - $expense)) ?>
    <?= erp_stat('Waiting in FIN', (string) ($queues['to_approve'] + $queues['to_release'] + $queues['budget_checks'] + $queues['draft_entries']),
        $queues['to_approve'] . ' to approve · ' . $queues['to_release'] . ' to release · ' . $queues['budget_checks'] . ' budget checks · ' . $queues['draft_entries'] . ' drafts') ?>
  </div>
  <div class="hr-section-title" style="margin-top:16px">Approved payments waiting for release</div>
  <?php foreach ($hrDue as $d): ?><div class="hr-tile"><strong><?= hr_e($d['payee_type']) ?></strong><span><?= (int) $d['n'] ?> voucher(s) · <?= hr_money($d['amount']) ?></span></div><?php endforeach; ?>
  <?php if (!$hrDue): ?><p class="hr-muted">Nothing waiting.</p><?php endif; ?>
  <?php if (hr_can('disbursement.release') || hr_can('disbursement.approve')): ?><p><a class="hr-link" href="<?= hr_e(app_url('/financials/payables.php')) ?>">Go to payments</a></p><?php endif; ?>

<?php elseif ($tab === 'trial'):
    $rows = report_balances(null, $to);
    $dr = 0.0;
    $cr = 0.0; ?>
  <?= report_period_form('trial', $from, $to, false) ?>
  <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr><th>Account</th><th>Type</th><th class="hr-num">Debit</th><th class="hr-num">Credit</th></tr></thead><tbody>
  <?php foreach ($rows as $r): $b = (float) $r['debit'] - (float) $r['credit'];
      if (abs($b) < 0.005) {
          continue;
      } $b > 0 ? $dr += $b : $cr -= $b; ?>
    <tr><td data-label="Account"><?= hr_e($r['account_code'] . ' ' . $r['name']) ?></td><td data-label="Type"><?= hr_e($r['type']) ?></td>
      <td data-label="Debit" class="hr-num"><?= $b > 0 ? hr_money($b) : '' ?></td><td data-label="Credit" class="hr-num"><?= $b < 0 ? hr_money(-$b) : '' ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$rows) {
      echo hr_empty(4, 'No posted entries yet.');
  } ?>
  </tbody><tfoot><tr><th colspan="2">Total <?= abs($dr - $cr) < 0.01 ? hr_badge('Matched') : '<span class="hr-badge hr-badge-danger">Not balanced</span>' ?></th><th class="hr-num"><?= hr_money($dr) ?></th><th class="hr-num"><?= hr_money($cr) ?></th></tr></tfoot></table></div>
  <p class="hr-muted">As of <?= hr_date($to) ?>. Debits always equal credits because every entry is checked when it is posted.</p>

<?php elseif ($tab === 'income'):
    $rows = report_balances($from, $to, $departmentId ?: null);
    $revenue = array_filter($rows, static fn ($r) => $r['type'] === 'Revenue');
    $expenses = array_filter($rows, static fn ($r) => $r['type'] === 'Expense');
    $totalRevenue = array_sum(array_map('report_natural', $revenue));
    $totalExpense = array_sum(array_map('report_natural', $expenses)); ?>
  <?= report_period_form('income', $from, $to, true, true) ?>
  <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><tbody>
    <tr><td colspan="2" class="hr-section-title" style="margin:0">Revenue</td></tr>
    <?php foreach ($revenue as $r): ?><tr><td><?= hr_e($r['account_code'] . ' ' . $r['name']) ?></td><td class="hr-num"><?= hr_money(report_natural($r)) ?></td></tr><?php endforeach; ?>
    <tr><th>Total revenue</th><th class="hr-num"><?= hr_money($totalRevenue) ?></th></tr>
    <tr><td colspan="2" class="hr-section-title" style="margin:0;padding-top:14px">Expenses</td></tr>
    <?php foreach ($expenses as $r): ?><tr><td><?= hr_e($r['account_code'] . ' ' . $r['name']) ?></td><td class="hr-num"><?= hr_money(report_natural($r)) ?></td></tr><?php endforeach; ?>
    <tr><th>Total expenses</th><th class="hr-num"><?= hr_money($totalExpense) ?></th></tr>
    <tr><th><?= $totalRevenue - $totalExpense >= 0 ? 'Net income' : 'Net loss' ?></th><th class="hr-num"><?= hr_money($totalRevenue - $totalExpense) ?></th></tr>
  </tbody></table></div>
  <p class="hr-muted"><?= hr_date($from) ?> to <?= hr_date($to) ?><?= $departmentId ? ' · one department (lines posted with a department)' : ' · whole hotel' ?>.</p>

<?php elseif ($tab === 'balance'):
    $rows = report_balances(null, $to);
    $sum = static fn (string $type) => array_sum(array_map('report_natural', array_filter($rows, static fn ($r) => $r['type'] === $type)));
    $earnings = $sum('Revenue') - $sum('Expense'); ?>
  <?= report_period_form('balance', $from, $to, false) ?>
  <div class="hr-grid hr-grid-2">
    <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><tbody>
      <tr><td colspan="2" class="hr-section-title" style="margin:0">Assets</td></tr>
      <?php foreach ($rows as $r): if ($r['type'] !== 'Asset' || abs(report_natural($r)) < 0.005) {
          continue;
      } ?><tr><td><?= hr_e($r['account_code'] . ' ' . $r['name']) ?></td><td class="hr-num"><?= hr_money(report_natural($r)) ?></td></tr><?php endforeach; ?>
      <tr><th>Total assets</th><th class="hr-num"><?= hr_money($sum('Asset')) ?></th></tr>
    </tbody></table></div>
    <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><tbody>
      <tr><td colspan="2" class="hr-section-title" style="margin:0">Liabilities</td></tr>
      <?php foreach ($rows as $r): if ($r['type'] !== 'Liability' || abs(report_natural($r)) < 0.005) {
          continue;
      } ?><tr><td><?= hr_e($r['account_code'] . ' ' . $r['name']) ?></td><td class="hr-num"><?= hr_money(report_natural($r)) ?></td></tr><?php endforeach; ?>
      <tr><th>Total liabilities</th><th class="hr-num"><?= hr_money($sum('Liability')) ?></th></tr>
      <tr><td colspan="2" class="hr-section-title" style="margin:0;padding-top:14px">Equity</td></tr>
      <?php foreach ($rows as $r): if ($r['type'] !== 'Equity' || abs(report_natural($r)) < 0.005) {
          continue;
      } ?><tr><td><?= hr_e($r['account_code'] . ' ' . $r['name']) ?></td><td class="hr-num"><?= hr_money(report_natural($r)) ?></td></tr><?php endforeach; ?>
      <tr><td>Earnings to date (revenue − expenses)</td><td class="hr-num"><?= hr_money($earnings) ?></td></tr>
      <tr><th>Total liabilities and equity</th><th class="hr-num"><?= hr_money($sum('Liability') + $sum('Equity') + $earnings) ?></th></tr>
    </tbody></table></div>
  </div>
  <p class="hr-muted">As of <?= hr_date($to) ?>. Assets = liabilities + equity <?= abs($sum('Asset') - $sum('Liability') - $sum('Equity') - $earnings) < 0.01 ? hr_badge('Matched') : '' ?></p>

<?php elseif ($tab === 'aging'):
    $buckets = static function (string $due, float $amount, array &$row) {
        $days = (int) floor((strtotime(date('Y-m-d')) - strtotime($due)) / 86400);
        $key = $days <= 0 ? 'current' : ($days <= 30 ? 'd30' : ($days <= 60 ? 'd60' : ($days <= 90 ? 'd90' : 'over')));
        $row[$key] = ($row[$key] ?? 0) + $amount;
        $row['total'] = ($row['total'] ?? 0) + $amount;
    };
    $ar = [];
    foreach (hr_all("SELECT c.name, i.due_date, i.total - i.paid_amount AS balance FROM fin_invoices i JOIN fin_customers c ON c.customer_id = i.customer_id WHERE i.status IN ('Unpaid', 'Partially paid')") as $r) {
        $ar[$r['name']] = $ar[$r['name']] ?? [];
        $buckets($r['due_date'], (float) $r['balance'], $ar[$r['name']]);
    }
    $ap = [];
    foreach (hr_all("SELECT s.name, b.due_date, b.gross_amount - b.ewt_amount AS balance FROM fin_bills b JOIN suppliers s ON s.supplier_id = b.supplier_id WHERE b.status = 'Open'") as $r) {
        $ap[$r['name']] = $ap[$r['name']] ?? [];
        $buckets($r['due_date'], (float) $r['balance'], $ap[$r['name']]);
    }
    $cols = ['current' => 'Not yet due', 'd30' => '1–30 days', 'd60' => '31–60', 'd90' => '61–90', 'over' => 'Over 90', 'total' => 'Total'];
    foreach (['Receivables (customers)' => $ar, 'Payables (suppliers)' => $ap] as $title => $data): ?>
    <div class="hr-section-title" style="margin-top:8px"><?= hr_e($title) ?></div>
    <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr><th>Name</th><?php foreach ($cols as $label): ?><th class="hr-num"><?= hr_e($label) ?></th><?php endforeach; ?></tr></thead><tbody>
    <?php foreach ($data as $name => $row): ?><tr><td data-label="Name"><?= hr_e($name) ?></td><?php foreach ($cols as $key => $label): ?><td data-label="<?= hr_e($label) ?>" class="hr-num"><?= isset($row[$key]) ? hr_money($row[$key]) : '—' ?></td><?php endforeach; ?></tr><?php endforeach; ?>
    <?php if (!$data) {
        echo hr_empty(7, 'Nothing outstanding.');
    } ?>
    </tbody></table></div>
  <?php endforeach; ?>

<?php else:
    $vat = report_balances($from, $to);
    $input = 0.0;
    $output = 0.0;
    foreach ($vat as $r) {
        if ($r['account_code'] === '1300') {
            $input = (float) $r['debit'] - (float) $r['credit'];
        }
        if ($r['account_code'] === '2200') {
            $output = (float) $r['credit'] - (float) $r['debit'];
        }
    }
    $ewt = hr_all("SELECT s.name, s.tin, COUNT(*) AS payments, SUM(b.net_amount) AS base, SUM(b.ewt_amount) AS withheld
                     FROM fin_vouchers v JOIN fin_bills b ON b.bill_id = v.source_id AND v.source_type = 'fin_bills' JOIN suppliers s ON s.supplier_id = b.supplier_id
                    WHERE v.status = 'Released' AND DATE(v.released_at) BETWEEN ? AND ? AND b.ewt_amount > 0 GROUP BY s.supplier_id ORDER BY s.name", [$from, $to]); ?>
  <?= report_period_form('tax', $from, $to) ?>
  <div class="hr-grid hr-grid-3">
    <?= erp_stat('Output VAT (sales)', hr_money($output)) ?>
    <?= erp_stat('Input VAT (purchases)', hr_money($input)) ?>
    <?= erp_stat($output - $input >= 0 ? 'VAT payable' : 'Excess input VAT', hr_money(abs($output - $input)), 'For the BIR 2550Q') ?>
  </div>
  <div class="hr-section-title" style="margin-top:16px">Expanded withholding tax per supplier <small class="hr-muted">Issue a BIR 2307 to each; total goes to the 1601-EQ</small></div>
  <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr><th>Supplier</th><th>TIN</th><th class="hr-num">Payments</th><th class="hr-num">Income payment</th><th class="hr-num">Tax withheld</th></tr></thead><tbody>
  <?php foreach ($ewt as $e): ?><tr><td data-label="Supplier"><?= hr_e($e['name']) ?></td><td data-label="TIN"><?= hr_e($e['tin'] ?? 'Missing') ?></td><td data-label="Payments" class="hr-num"><?= (int) $e['payments'] ?></td>
    <td data-label="Income payment" class="hr-num"><?= hr_money($e['base']) ?></td><td data-label="Tax withheld" class="hr-num"><?= hr_money($e['withheld']) ?></td></tr><?php endforeach; ?>
  <?php if (!$ewt) {
      echo hr_empty(5, 'No tax withheld in this period.');
  } ?>
  </tbody><tfoot><tr><th colspan="4">Total withheld</th><th class="hr-num"><?= hr_money(array_sum(array_column($ewt, 'withheld'))) ?></th></tr></tfoot></table></div>
<?php endif; ?>
</section>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
