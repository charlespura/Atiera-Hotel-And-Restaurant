<?php
/**
 * HR3 Budget summary: each department's budget, how much is allocated and how much is spent, per period
 * (department_budget_summary, also served to FIN by claimsSummary.php). A report: nothing changes here.
 * Opens after a password check; amounts stay hidden until the password is entered again
 * (app/Support/hr3/claims_lock.php).
 */
require_once __DIR__ . '/../../bootstrap/app.php'; // sign-in, form token, permissions, audit trail and page access
require_once APP_ROOT . '/app/Support/hr.php';
require_once APP_ROOT . '/app/Support/fin.php'; // erp_stat()
require_once APP_ROOT . '/app/Support/hr3/claims_lock.php';

$lock = hr3c_lock();
if ($lock['open'] && hr3c_amounts_post()) {
    hr_redirect(hr_self());
}
if (hr_is_post() && !$lock['open'] && !isset($_POST['verify_password'])) {
    hr_redirect(hr_self());
}

$budgetRows = $lock['open']
    ? hr_all('SELECT id, department_code, period, currency, total_budget, allocated, spent, updated_at FROM department_budget_summary ORDER BY department_code, period')
    : [];
$overSpent = count(array_filter($budgetRows, fn ($r) => (float) $r['total_budget'] > 0 && (float) $r['spent'] / (float) $r['total_budget'] > 0.9));
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Budget summary'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Claims and reimbursement', 'claims'); ?>

<?php if (!$lock['open']): hr3c_lock_render($lock);
else: ?>

<div class="hr-grid hr-grid-3">
  <?= erp_stat('Budget lines', (string) count($budgetRows), 'Department and period') ?>
  <?= erp_stat('Departments', (string) count(array_unique(array_column($budgetRows, 'department_code'))), 'With a budget') ?>
  <?= erp_stat('Over 90% spent', (string) $overSpent, 'Budget lines close to the limit') ?>
</div>

<section class="hr-card">
  <div class="hr-card-title">Department budget summary <small><?= hr3c_amounts_control() ?></small></div>
  <div class="ui-table-scroll"><table class="ui-table" data-order='[[0,"asc"]]'><thead><tr>
    <th>Department</th><th>Period</th><th>Currency</th><th class="hr-num">Total budget</th><th class="hr-num">Allocated</th><th class="hr-num">Spent</th><th>Used</th><th>Last updated</th></tr></thead><tbody>
  <?php foreach ($budgetRows as $row):
      $total = (float) $row['total_budget'];
      $allocatedPct = $total > 0 ? (float) $row['allocated'] / $total * 100 : 0;
      $spentPct = $total > 0 ? (float) $row['spent'] / $total * 100 : 0; ?>
    <tr>
      <td data-label="Department"><strong><?= hr_e($row['department_code']) ?></strong></td>
      <td data-label="Period"><?= hr_e(ucfirst((string) $row['period'])) ?></td>
      <td data-label="Currency"><?= hr_e($row['currency']) ?></td>
      <td data-label="Total budget" class="hr-num"><?= hr3c_amount($row['total_budget']) ?></td>
      <td data-label="Allocated" class="hr-num"><?= hr3c_amount($row['allocated']) ?> <small class="hr-muted"><?= round($allocatedPct) ?>%</small></td>
      <td data-label="Spent" class="hr-num"><?= hr3c_amount($row['spent']) ?></td>
      <td data-label="Used" data-order="<?= round($spentPct, 1) ?>">
        <div class="hr-progress"><span style="width:<?= min(100, round($spentPct)) ?>%<?= $spentPct > 90 ? ';background:var(--danger, #dc2626)' : ($spentPct > 70 ? ';background:var(--warning, #d97706)' : '') ?>"></span></div>
        <small class="hr-muted"><?= round($spentPct) ?>% spent</small>
      </td>
      <td data-label="Last updated"><?= hr_e(hr_datetime($row['updated_at'])) ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$budgetRows) {
      echo hr_empty(8, 'No department budgets yet.');
  } ?>
  </tbody></table></div>
</section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
