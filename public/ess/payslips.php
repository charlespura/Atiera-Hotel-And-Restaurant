<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr4.php';
hr_require('payslip.view');

$me = hr_me();
$payslip = hr_get('id') !== '' ? hr4_payslip(hr_get('id')) : null;
if ($payslip) {
    hr_require('payslip.view', hr_target($payslip));
    // Employees only see payslips after payroll is released; payroll staff can preview earlier.
    if ($payslip['period_status'] !== 'Released' && !hr_scope_at_least('payslip.view', 'all')) {
        hr_forbidden('This payslip is not released yet.');
    }
}
$list = hr_all("SELECT ps.payslip_id, ps.gross_pay, ps.total_deductions, ps.net_pay, pp.name, pp.pay_date FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
                 WHERE ps.employee_id = ? AND pp.status = 'Released' ORDER BY pp.end_date DESC", [$me['employee_id'] ?? '']);
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head($payslip ? 'Payslip ' . $payslip['period_name'] : 'My payslips'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open($payslip && $payslip['employee_id'] !== $me['employee_id'] ? 'Payroll' : 'Self-Service', $payslip && $payslip['employee_id'] !== $me['employee_id'] ? 'payroll' : 'ess'); ?>

<?php if ($payslip): ?>
  <p class="hr-no-print"><a class="hr-link" href="<?= hr_e($payslip['employee_id'] === $me['employee_id'] ? hr_self() : app_url('/payroll/periods.php?id=' . rawurlencode($payslip['period_id']))) ?>">← Back</a>
    · <button class="ui-action" type="button" onclick="window.print()">Print / save as PDF</button>
    <?= $payslip['period_status'] !== 'Released' ? hr_badge('Draft') . ' <span class="hr-muted">preview: not released to the employee yet</span>' : '' ?></p>
  <?= hr4_payslip_html($payslip) ?>
<?php else: ?>
  <section class="hr-card">
    <div class="hr-card-title">My payslips <small>Released by Finance after HR approval</small></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Period</th><th>Pay date</th><th>Gross</th><th>Deductions</th><th>Net pay</th><th></th></tr></thead><tbody>
    <?php foreach ($list as $p): ?>
      <tr><td data-label="Period"><?= hr_e($p['name']) ?></td><td data-label="Pay date"><?= hr_date($p['pay_date']) ?></td>
        <td data-label="Gross" class="hr-num"><?= hr_money($p['gross_pay']) ?></td><td data-label="Deductions" class="hr-num"><?= hr_money($p['total_deductions']) ?></td>
        <td data-label="Net" class="hr-num"><strong><?= hr_money($p['net_pay']) ?></strong></td>
        <td data-label=""><a class="ui-action" href="<?= hr_e(hr_self(['id' => $p['payslip_id']])) ?>">View</a></td></tr>
    <?php endforeach; ?>
    <?php if (!$list) {
        echo hr_empty(6, 'No payslips released yet.');
    } ?>
    </tbody></table></div>
  </section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
