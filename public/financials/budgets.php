<?php
/**
 * FIN Budget management.
 *   budget.view (department / all): budgets and what is left; department heads see their own department.
 *   budget.manage: set budgets per department and account for a year; copy last year's budgets.
 * Usage = Committed (approved purchase requests and open POs) + Actual (supplier bills, payroll, claims,
 * final pay). Purchase requests, direct bills and HR1 manpower requisitions are checked against it;
 * going over needs a Finance Manager (budget.override) and a written reason, listed here.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/fin.php';
hr_require_any('budget.view', 'budget.manage');

$me = hr_me();
$canManage = hr_can('budget.manage');
$year = max(2020, min(2100, (int) (hr_in('year') ?: date('Y'))));
$allDepartments = hr_scope('budget.view') === 'all' || $canManage;

if (hr_is_post()) {
    hr_csrf_check();
    hr_require('budget.manage');
    $action = hr_in('action');
    try {
        if ($action === 'save') {
            $departmentId = hr_in('department_id');
            $account = hr_in('account_code');
            $amount = max(0, fin_round(hr_num('amount')));
            if (!hr_val('SELECT 1 FROM departments WHERE department_id = ?', [$departmentId]) || !in_array($account, array_column(fin_accounts(['Expense', 'Asset']), 'account_code'), true)) {
                throw new RuntimeException('Choose the department and an expense or asset account.');
            }
            $old = (float) hr_val('SELECT amount FROM fin_budgets WHERE fiscal_year = ? AND department_id = ? AND account_code = ?', [$year, $departmentId, $account]);
            hr_exec(
                'INSERT INTO fin_budgets (budget_id, fiscal_year, department_id, account_code, amount, notes, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE amount = VALUES(amount), notes = VALUES(notes), updated_by = VALUES(updated_by)',
                [hr_uuid(), $year, $departmentId, $account, $amount, mb_substr(hr_in('notes'), 0, 255) ?: null, $me['user_id']]
            );
            hr_audit('fin.budget.set', ['year' => $year, 'department_id' => $departmentId, 'account' => $account], null, ['before' => ['amount' => $old], 'after' => ['amount' => $amount]]);
            hr_flash('success', "Budget saved: $account " . fin_account_name($account) . ' ' . hr_money($amount) . " for $year.");
        }
        if ($action === 'copy') {
            $copied = hr_exec('INSERT IGNORE INTO fin_budgets (budget_id, fiscal_year, department_id, account_code, amount, notes, updated_by)
                               SELECT UUID(), ?, department_id, account_code, amount, CONCAT("Copied from ", fiscal_year), ? FROM fin_budgets WHERE fiscal_year = ?', [$year, $me['user_id'], $year - 1]);
            hr_audit('fin.budget.copy', ['from' => $year - 1, 'to' => $year, 'lines' => $copied]);
            hr_flash($copied ? 'success' : 'info', $copied ? "$copied budget line(s) copied from " . ($year - 1) . '. Adjust them as needed.' : 'Nothing new to copy.');
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self(['year' => $year]));
}

$deptWhere = $allDepartments ? '1 = 1' : 'x.department_id = ?';
$deptParams = $allDepartments ? [] : [$me['department_id'] ?? ''];
// Every department + account that has a budget or any usage this year.
$rows = hr_all("SELECT x.department_id, x.account_code, d.name AS department_name, a.name AS account_name,
                       COALESCE((SELECT SUM(amount) FROM fin_budgets b WHERE b.fiscal_year = ? AND b.department_id = x.department_id AND b.account_code = x.account_code), 0) AS budget,
                       COALESCE((SELECT SUM(amount) FROM fin_budget_usage u WHERE u.fiscal_year = ? AND u.department_id = x.department_id AND u.account_code = x.account_code AND u.kind = 'Committed'), 0) AS committed,
                       COALESCE((SELECT SUM(amount) FROM fin_budget_usage u WHERE u.fiscal_year = ? AND u.department_id = x.department_id AND u.account_code = x.account_code AND u.kind = 'Actual'), 0) AS actual
                  FROM (SELECT department_id, account_code FROM fin_budgets WHERE fiscal_year = ? UNION SELECT department_id, account_code FROM fin_budget_usage WHERE fiscal_year = ?) x
                  LEFT JOIN departments d ON d.department_id = x.department_id LEFT JOIN fin_accounts a ON a.account_code = x.account_code
                 WHERE $deptWhere ORDER BY d.name, x.account_code", [$year, $year, $year, $year, $year, ...$deptParams]);
$totals = ['budget' => 0, 'committed' => 0, 'actual' => 0];
foreach ($rows as $r) {
    foreach ($totals as $key => $_) {
        $totals[$key] += (float) $r[$key];
    }
}
$detail = hr_get('department') !== '' && hr_get('account') !== '' && ($allDepartments || hr_get('department') === ($me['department_id'] ?? null))
    ? hr_all('SELECT * FROM fin_budget_usage WHERE fiscal_year = ? AND department_id = ? AND account_code = ? ORDER BY created_at DESC', [$year, hr_get('department'), hr_get('account')]) : null;
$overrides = hr_all(
    'SELECT o.*, d.name AS department_name, u.username FROM fin_budget_overrides o LEFT JOIN departments d ON d.department_id = o.department_id
                       LEFT JOIN ' . "users u ON u.user_id = o.approved_by WHERE YEAR(o.created_at) = ?" . ($allDepartments ? '' : ' AND o.department_id = ?') . ' ORDER BY o.created_at DESC',
    $allDepartments ? [$year] : [$year, $me['department_id'] ?? '']
);

/** Link to the record behind a budget usage row. */
function usage_link(array $u): string
{
    $id = strtok($u['source_id'], ':');
    $label = match ($u['source']) {
        'purchase_requests' => 'Purchase request', 'purchase_orders' => 'Purchase order', 'fin_bills' => 'Supplier bill', 'fin_vouchers' => 'HR payment', 'fleet_fuel_logs' => 'Fuel (LOG2)', default => $u['source'],
    };
    $no = match ($u['source']) {
        'purchase_requests' => hr_val('SELECT pr_no FROM purchase_requests WHERE pr_id = ?', [$id]),
        'purchase_orders' => hr_val('SELECT po_no FROM purchase_orders WHERE po_id = ?', [$id]),
        'fin_bills' => hr_val('SELECT bill_no FROM fin_bills WHERE bill_id = ?', [$id]),
        'fin_vouchers' => hr_val('SELECT voucher_no FROM fin_vouchers WHERE voucher_id = ?', [$id]),
        default => null,
    };
    return '<a class="hr-link" href="' . hr_e(erp_doc_url($u['source'], $id)) . '">' . hr_e($label . ' ' . ($no ?? '')) . '</a>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Budgets ' . $year); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Budgets'); ?>

<div class="hr-grid hr-grid-4">
  <?= erp_stat('Budget ' . $year, hr_money($totals['budget'])) ?>
  <?= erp_stat('Committed', hr_money($totals['committed']), 'Approved requests and open POs') ?>
  <?= erp_stat('Spent', hr_money($totals['actual']), 'Bills, payroll, claims') ?>
  <?= erp_stat('Left', hr_money($totals['budget'] - $totals['committed'] - $totals['actual'])) ?>
</div>

<div class="hr-split hr-split-form">
  <div>
    <section class="hr-card">
      <div class="hr-card-title"><span>Budgets <?= $year ?> <?= $allDepartments ? '' : '<small>· your department</small>' ?></span>
        <div class="hr-pills"><?php foreach ([$year - 1, (int) date('Y'), $year + 1] as $y): ?><a class="hr-pill<?= $y === $year ? ' is-active' : '' ?>" href="<?= hr_e(hr_self(['year' => $y])) ?>"><?= $y ?></a><?php endforeach; ?></div></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Department</th><th>Account</th><th class="hr-num">Budget</th><th class="hr-num">Committed</th><th class="hr-num">Spent</th><th class="hr-num">Left</th><th>Used</th></tr></thead><tbody>
      <?php foreach ($rows as $r): $left = (float) $r['budget'] - (float) $r['committed'] - (float) $r['actual'];
          $pct = (float) $r['budget'] > 0 ? ((float) $r['committed'] + (float) $r['actual']) / (float) $r['budget'] * 100 : 100; ?>
        <tr><td data-label="Department"><?= hr_e($r['department_name'] ?? 'Unknown') ?></td>
          <td data-label="Account"><a class="hr-link" href="<?= hr_e(hr_self(['year' => $year, 'department' => $r['department_id'], 'account' => $r['account_code']])) ?>"><?= hr_e($r['account_code'] . ' ' . $r['account_name']) ?></a></td>
          <td data-label="Budget" class="hr-num"><?= hr_money($r['budget']) ?></td><td data-label="Committed" class="hr-num"><?= hr_money($r['committed']) ?></td>
          <td data-label="Spent" class="hr-num"><?= hr_money($r['actual']) ?></td><td data-label="Left" class="hr-num"><?= hr_money($left) ?> <?= $left < 0 ? hr_badge('Over budget') : '' ?></td>
          <td data-label="Used"><div class="hr-progress" role="img" aria-label="<?= round($pct) ?>% used"><span style="width:<?= min(100, max(0, round($pct))) ?>%;<?= $pct > 100 ? 'background:var(--danger, #b42318)' : ($pct > 85 ? 'background:var(--warning, #b54708)' : '') ?>"></span></div><small class="hr-muted"><?= round($pct) ?>%</small></td></tr>
      <?php endforeach; ?>
      <?php if (!$rows) {
          echo hr_empty(7, "No budgets for $year yet." . ($canManage ? ' Add them on the right, or copy last year\'s.' : ''));
      } ?>
      </tbody></table></div>
    </section>

    <?php if ($detail !== null): ?>
    <section class="hr-card">
      <div class="hr-card-title">What used this budget <small><?= hr_e(hr_get('account') . ' ' . fin_account_name(hr_get('account'))) ?></small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Record</th><th>Kind</th><th class="hr-num">Amount</th><th>When</th></tr></thead><tbody>
      <?php foreach ($detail as $u): ?><tr><td data-label="Record"><?= usage_link($u) ?></td><td data-label="Kind"><?= hr_e($u['kind']) ?></td><td data-label="Amount" class="hr-num"><?= hr_money($u['amount']) ?></td><td data-label="When"><?= hr_datetime($u['created_at']) ?></td></tr><?php endforeach; ?>
      <?php if (!$detail) {
          echo hr_empty(4, 'Nothing has used this budget yet.');
      } ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>

    <section class="hr-card">
      <div class="hr-card-title">Approved over budget <small>Finance Manager decisions, <?= $year ?></small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>When</th><th>Department / account</th><th class="hr-num">Needed</th><th class="hr-num">Left then</th><th>Reason</th></tr></thead><tbody>
      <?php foreach ($overrides as $o): ?><tr><td data-label="When"><?= hr_datetime($o['created_at']) ?><br><small class="hr-muted"><?= hr_e($o['username'] ?? '') ?></small></td>
        <td data-label="Department"><?= hr_e(($o['department_name'] ?? '') . ' · ' . $o['account_code']) ?><br><?= usage_link(['source' => $o['source'], 'source_id' => $o['source_id']]) ?></td>
        <td data-label="Needed" class="hr-num"><?= hr_money($o['amount']) ?></td><td data-label="Left then" class="hr-num"><?= hr_money($o['available']) ?></td><td data-label="Reason"><?= hr_e($o['reason']) ?></td></tr><?php endforeach; ?>
      <?php if (!$overrides) {
          echo hr_empty(5, 'No over-budget approvals.');
      } ?>
      </tbody></table></div>
    </section>
  </div>

  <aside class="hr-card">
    <?php if ($canManage): ?>
      <div class="hr-card-title">Set a budget for <?= $year ?></div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="year" value="<?= $year ?>">
        <label class="hr-field"><span>Department</span><select name="department_id" required><?= hr_department_options(hr_get('department') ?: null) ?></select></label>
        <label class="hr-field"><span>Account</span><select name="account_code" required><?= fin_account_options(hr_get('account') ?: '5000', ['Expense', 'Asset'], false) ?></select></label>
        <label class="hr-field"><span>Amount for the year</span><input type="number" name="amount" min="0" step="0.01" required></label>
        <label class="hr-field"><span>Notes</span><input name="notes" maxlength="255"></label>
        <button class="ui-button ui-button-primary" type="submit">Save budget</button>
      </form>
      <form method="post" style="margin-top:16px"><?= hr_csrf_field() ?><input type="hidden" name="action" value="copy"><input type="hidden" name="year" value="<?= $year ?>">
        <button class="ui-button ui-button-secondary" type="submit">Copy <?= $year - 1 ?> budgets into <?= $year ?></button></form>
    <?php endif; ?>
    <div class="hr-card-title" style="margin-top:<?= $canManage ? 20 : 0 ?>px">How the budget check works</div>
    <ol class="hr-timeline">
      <li>An approved purchase request commits its estimate; the PO replaces it with the ordered amount.</li>
      <li>When the supplier's invoice is recorded, the committed amount becomes spent.</li>
      <li>Payroll, claims and final pay count as spent when FIN releases them.</li>
      <li>If a request needs more than is left, it is blocked until a Finance Manager approves it over budget with a reason.</li>
    </ol>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
