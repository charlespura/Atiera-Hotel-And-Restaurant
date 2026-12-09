<?php
/**
 * hr4/loans/requests.php, drawn by app/Http/Controllers/Hr4/Loans/RequestsController.php.
 *
 * Values from the controller: $all, $approved, $governmentLoanTypes, $me, $outstanding, $queue, $show.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Loans and cash advances'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Loans and cash advances', 'loans'); ?>

<div class="hr-grid hr-grid-4">
  <div class="hr-stat"><div class="hr-stat-label">Waiting for approval</div><div class="hr-stat-value"><?= count($queue) ?></div></div>
  <div class="hr-stat"><div class="hr-stat-label">Waiting for Finance</div><div class="hr-stat-value"><?= count($approved) ?></div><div class="hr-stat-note">Approved, not paid out yet</div></div>
  <div class="hr-stat"><div class="hr-stat-label">Owed to the company</div><div class="hr-stat-value"><?= hr_money($outstanding['company']) ?></div><div class="hr-stat-note">Active company loan types</div></div>
  <div class="hr-stat"><div class="hr-stat-label">Government loans</div><div class="hr-stat-value"><?= hr_money($outstanding['government']) ?></div><div class="hr-stat-note">Still to deduct and remit</div></div>
</div>

<div class="hr-split hr-split-form">
  <div>
    <?php if (hr_can('loan.approve')): ?>
    <section class="hr-card">
      <div class="hr-card-title">Waiting for your approval <small><?= count($queue) ?> request(s)</small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Loan</th><th class="hr-num">Amount</th><th>Repayment</th><th>Reason</th><th>Decision</th></tr></thead><tbody>
      <?php foreach ($queue as $r): ?>
        <tr>
          <td data-label="Employee"><strong><?= hr_e($r['name']) ?></strong><br><small class="hr-muted"><?= hr_e($r['department_name'] ?? '') ?> · salary <?= hr_money($r['salary_amount']) ?></small></td>
          <td data-label="Loan"><?= hr_e($r['loan_type']) ?><br><small class="hr-muted"><?= hr_e($r['loan_no']) ?> · <?= hr_date($r['created_at']) ?></small></td>
          <td data-label="Amount" class="hr-num"><?= hr_money($r['principal']) ?></td>
          <td data-label="Repayment"><?= hr_money($r['installment']) ?> × <?= (int) $r['installments'] ?> payroll(s)</td>
          <td data-label="Reason"><?= hr_e($r['reason']) ?></td>
          <td data-label="Decision">
            <form method="post" class="hr-inline-form" style="flex-wrap:wrap"><?= hr_csrf_field() ?><input type="hidden" name="loan_id" value="<?= hr_e($r['loan_id']) ?>">
              <input class="hr-input" name="note" maxlength="500" placeholder="Note (needed to reject)" aria-label="Note for <?= hr_e($r['name']) ?>">
              <button class="ui-action ui-action-approve" name="action" value="approve" <?= $r['employee_id'] === $me['employee_id'] ? 'disabled title="Your own loan"' : '' ?>>Approve</button>
              <button class="ui-action ui-action-reject" name="action" value="reject">Reject</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$queue) {
          echo hr_empty(6, 'Nothing waiting for you.');
      } ?>
      </tbody></table></div>
    </section>

    <?php if ($approved): ?>
    <section class="hr-card">
      <div class="hr-card-title">Approved, waiting for Finance <small>Released in FIN → Payments; deductions start after that</small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Loan</th><th class="hr-num">Amount</th><th></th></tr></thead><tbody>
      <?php foreach ($approved as $r): ?>
        <tr><td data-label="Employee"><?= hr_e($r['name']) ?></td><td data-label="Loan"><?= hr_e($r['loan_type']) ?> · <?= hr_e($r['loan_no']) ?></td>
          <td data-label="Amount" class="hr-num"><?= hr_money($r['principal']) ?></td>
          <td data-label=""><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="loan_id" value="<?= hr_e($r['loan_id']) ?>">
            <button class="ui-action ui-action-delete" name="action" value="cancel" data-ui-confirm="Cancel this approved loan? Its FIN payment voucher is voided." data-ui-confirm-accept="Cancel loan">Cancel</button></form></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>
    <?php endif; ?>

    <section class="hr-card">
      <div class="hr-card-title">Loans
        <small><?php foreach (['open' => 'Active', 'closed' => 'Closed', 'all' => 'All'] as $key => $label): ?>
          <a class="hr-link" href="<?= hr_e(hr_self(['show' => $key])) ?>"<?= $show === $key ? ' aria-current="page" style="font-weight:700"' : '' ?>><?= $label ?></a><?= $key !== 'all' ? ' · ' : '' ?>
        <?php endforeach; ?></small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Loan</th><th class="hr-num">Amount</th><th class="hr-num">Paid</th><th class="hr-num">Balance</th><th class="hr-num">Per payroll</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($all as $r): $balance = max(0, (float) $r['principal'] - (float) $r['paid']); ?>
        <tr>
          <td data-label="Employee"><?= hr_e($r['name']) ?><br><small class="hr-muted"><?= hr_e($r['employee_code']) ?> · <?= hr_e($r['department_name'] ?? '') ?></small></td>
          <td data-label="Loan"><?= hr_e($r['loan_type']) ?><br><small class="hr-muted"><?= hr_e($r['loan_no']) ?><?= $r['reference_no'] ? ' · ' . hr_e($r['reference_no']) : '' ?></small>
            <?= $r['review_note'] && in_array($r['status'], ['Stopped', 'Paid', 'Rejected', 'Cancelled'], true) ? '<br><small class="hr-muted">' . hr_e($r['review_note']) . '</small>' : '' ?></td>
          <td data-label="Amount" class="hr-num"><?= hr_money($r['principal']) ?></td>
          <td data-label="Paid" class="hr-num"><?= hr_money($r['paid']) ?></td>
          <td data-label="Balance" class="hr-num"><strong><?= hr_money($balance) ?></strong></td>
          <td data-label="Per payroll" class="hr-num"><?= hr_money($r['installment']) ?></td>
          <td data-label="Status"><?= hr_badge($r['status']) ?></td>
          <td data-label=""><?php if ($r['status'] === 'Active' && hr_can('loan.manage')): ?>
            <details><summary class="ui-action">Stop</summary>
              <form method="post" class="hr-inline-form" style="margin-top:6px;flex-wrap:wrap"><?= hr_csrf_field() ?><input type="hidden" name="loan_id" value="<?= hr_e($r['loan_id']) ?>">
                <input class="hr-input" name="note" maxlength="500" required placeholder="Why (e.g. paid in full at the cashier)" aria-label="Why deductions stop">
                <button class="ui-action ui-action-delete" name="action" value="stop">Stop deductions</button></form></details>
          <?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$all) {
          echo hr_empty(8, $show === 'open' ? 'No active loans.' : 'No loans here.');
      } ?>
      </tbody></table></div>
    </section>
  </div>

  <?php if (hr_can('loan.manage')): ?>
  <aside class="hr-card">
      <div class="hr-card-title">Add a government loan</div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="add_government">
      <label class="hr-field"><span>Employee</span><select name="employee_id" required><?= hr_employee_options('loan.manage') ?></select></label>
      <?php if (!$governmentLoanTypes): ?><p class="hr-muted">No active government loan types are configured. <?php if (hr_can('loan.manage') && hr_scope('loan.manage') === 'all'): ?><a class="hr-link" href="<?= hr_e(app_url('/hr4/loans/types.php')) ?>">Manage types</a><?php else: ?>Ask a company-wide payroll manager to add one.<?php endif; ?></p><?php else: ?>
      <label class="hr-field"><span>Loan type<?php if (hr_can('loan.manage') && hr_scope('loan.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/hr4/loans/types.php')) ?>">Manage types</a><?php endif; ?></span><select name="loan_type" required><?= hr_options($governmentLoanTypes) ?></select></label>
      <label class="hr-field"><span>Loan number</span><input name="reference_no" maxlength="40" required placeholder="From the agency billing"></label>
      <label class="hr-field"><span>Monthly amortization</span><input type="number" name="monthly_amortization" min="1" step="0.01" required></label>
      <label class="hr-field"><span>Months still to pay</span><input type="number" name="months" min="1" max="60" value="24" required></label>
      <label class="hr-field"><span>First payroll ending on or after</span><input type="date" name="start_date" required value="<?= date('Y-m-d') ?>"></label>
      <p class="hr-muted" style="margin:0">Half of the monthly amortization is deducted from each semi-monthly payroll. SSS and Pag-IBIG types appear on their agency remittance reports; other agencies appear in Other loan remittances.</p>
      <button class="ui-button ui-button-primary" type="submit">Add to payroll</button>
      <?php endif; ?>
    </form>
  </aside>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
