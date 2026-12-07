<?php
/**
 * Self-Service → My loans: ask for an active company loan type, follow it, and see every company or agency loan
 * with what is left and the payrolls still to come.
 * Rules: app/Support/loans.php. HR approves on loans/requests.php; Finance pays out in FIN → Payments.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/loans.php';
hr_require('loan.request');

$me = hr_me();
$employee = hr_employee($me['employee_id'] ?? null);

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    if ($action === 'request') {
        $type = hr_in('loan_type');
        $amount = round(hr_num('amount'), 2);
        $installments = (int) hr_num('installments');
        $reason = mb_substr(hr_in('reason'), 0, 500);
        $error = loan_request_error($employee, $type, $amount, $installments) ?? ($reason === '' ? 'Tell HR briefly what the money is for.' : null);
        if ($error) {
            hr_flash('danger', $error);
        } else {
            $id = hr_uuid();
            require_once APP_ROOT . '/app/Support/fin.php';
            $number = erp_next_no('LN');
            hr_exec(
                'INSERT INTO employee_loans (loan_id, loan_no, employee_id, loan_type, principal, installment, installments, reason, status, requested_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $number, $employee['employee_id'], $type, $amount, loan_installment($amount, $installments), $installments, $reason, 'Pending', $me['user_id']]
            );
            hr_audit('hr4.loan.request', ['loan_id' => $id, 'loan_no' => $number, 'type' => $type, 'amount' => $amount, 'installments' => $installments]);
            hr_notify_permission(
                'loan.approve',
                $employee['department_id'],
                'employee_loans',
                $id,
                'Loan request',
                $employee['full_name'] . ' asks for a ' . strtolower($type) . ' of ' . hr_money($amount) . ' over ' . $installments . ' payroll(s).'
            );
            hr_flash('success', $type . ' request ' . $number . ' sent to HR. When it is approved, Finance pays it out and each payroll deducts ' . hr_money(loan_installment($amount, $installments)) . '.');
        }
    }
    if ($action === 'cancel') {
        $updated = hr_exec(
            "UPDATE employee_loans SET status = 'Cancelled', closed_at = NOW() WHERE loan_id = ? AND employee_id = ? AND status = 'Pending'",
            [hr_in('loan_id'), $me['employee_id'] ?? '']
        );
        hr_flash($updated ? 'info' : 'warning', $updated ? 'Request cancelled.' : 'Only your own pending requests can be cancelled.');
    }
    hr_redirect(hr_self());
}

$loans = hr_all("SELECT l.*, (SELECT COALESCE(SUM(d.amount), 0) FROM employee_loan_deductions d LEFT JOIN payroll_periods pp ON pp.period_id = d.period_id
                                WHERE d.loan_id = l.loan_id AND (d.separation_id IS NOT NULL OR pp.status = 'Released')) AS paid
                   FROM employee_loans l WHERE l.employee_id = ? ORDER BY FIELD(l.status, 'Pending', 'Approved', 'Active') DESC, l.created_at DESC", [$me['employee_id'] ?? '']);
$owed = 0.0;
foreach ($loans as &$loan) {
    $loan['balance'] = round(max(0, (float) $loan['principal'] - (float) $loan['paid']), 2);
    if ($loan['status'] === 'Active') {
        $owed += $loan['balance'];
    }
}
unset($loan);
$limits = $employee ? loan_limits($employee) : ['max_amount' => 0, 'max_installments' => 12];
$companyLoanTypes = array_column(loan_types('Company'), 'name');
$hasOpenCompany = (bool) array_filter($loans, static fn ($l) => loan_is_company($l['loan_type']) && in_array($l['status'], ['Pending', 'Approved', 'Active'], true));
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('My loans'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('My loans and cash advances', 'ess'); ?>

<div class="hr-grid hr-grid-3">
  <div class="hr-stat"><div class="hr-stat-label">Still to pay</div><div class="hr-stat-value"><?= hr_money($owed) ?></div><div class="hr-stat-note">Active loans, after released payrolls</div></div>
  <div class="hr-stat"><div class="hr-stat-label">You can borrow up to</div><div class="hr-stat-value"><?= hr_money($limits['max_amount']) ?></div><div class="hr-stat-note">No interest · up to <?= (int) $limits['max_installments'] ?> payrolls</div></div>
  <div class="hr-stat"><div class="hr-stat-label">Loans</div><div class="hr-stat-value"><?= count(array_filter($loans, static fn ($l) => $l['status'] === 'Active')) ?> active</div><div class="hr-stat-note"><?= count($loans) ?> in total</div></div>
</div>

<div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="hr-card-title">My loans <small>Government loans are added by Payroll from the agency billing</small></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Loan</th><th class="hr-num">Amount</th><th class="hr-num">Per payroll</th><th class="hr-num">Balance</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($loans as $l): ?>
      <tr>
        <td data-label="Loan"><strong><?= hr_e($l['loan_type']) ?></strong><br><small class="hr-muted"><?= hr_e($l['loan_no']) ?><?= $l['reference_no'] ? ' · ' . hr_e($l['reference_no']) : '' ?> · <?= hr_date($l['created_at']) ?></small>
          <?= $l['review_note'] ? '<br><small class="hr-muted">' . hr_e($l['review_note']) . '</small>' : '' ?></td>
        <td data-label="Amount" class="hr-num"><?= hr_money($l['principal']) ?></td>
        <td data-label="Per payroll" class="hr-num"><?= hr_money($l['installment']) ?><br><small class="hr-muted"><?= (int) $l['installments'] ?> payroll(s)</small></td>
        <td data-label="Balance" class="hr-num"><?= in_array($l['status'], ['Rejected', 'Cancelled'], true) ? '—' : hr_money($l['balance']) ?></td>
        <td data-label="Status"><?= hr_badge($l['status']) ?><?= $l['status'] === 'Approved' ? '<br><small class="hr-muted">Waiting for Finance to pay it out</small>' : '' ?></td>
        <td data-label="">
          <?php if ($l['status'] === 'Pending'): ?>
            <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="loan_id" value="<?= hr_e($l['loan_id']) ?>">
              <button class="ui-action ui-action-delete" name="action" value="cancel" data-ui-confirm="Cancel this request?" data-ui-confirm-accept="Cancel request">Cancel</button></form>
          <?php elseif ($l['status'] === 'Active'): ?>
            <details><summary class="hr-link">Schedule</summary>
              <table class="ui-table" style="margin-top:6px"><thead><tr><th>Payroll</th><th class="hr-num">Deducted</th><th class="hr-num">Left after</th></tr></thead><tbody>
              <?php foreach (loan_schedule($l, $l['balance']) as [$n, $amount, $after]): ?>
                <tr><td>Next <?= $n === 1 ? '' : '+' . ($n - 1) ?></td><td class="hr-num"><?= hr_money($amount) ?></td><td class="hr-num"><?= hr_money($after) ?></td></tr>
              <?php endforeach; ?>
              </tbody></table></details>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$loans) {
        echo hr_empty(6, 'No loans or cash advances.');
    } ?>
    </tbody></table></div>
  </section>

  <aside class="hr-card">
    <div class="hr-card-title">Ask for a cash advance or loan</div>
    <?php if (!$employee): ?>
    <p class="hr-muted">Your account is not linked to an employee record. Please contact HR.</p>
    <?php elseif ($hasOpenCompany): ?>
      <p class="hr-muted">You already have a company loan that is waiting or not yet paid. You can ask again once it is paid.</p>
    <?php elseif (!$companyLoanTypes): ?>
      <p class="hr-muted">There are no active company loan types available. Please contact HR.</p>
    <?php else: ?>
    <form method="post" class="hr-form" id="loan-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="request">
      <label class="hr-field"><span>Type</span><select name="loan_type" required><?= hr_options($companyLoanTypes, $companyLoanTypes[0]) ?></select></label>
      <label class="hr-field"><span>Amount</span><input type="number" name="amount" min="500" max="<?= hr_e($limits['max_amount']) ?>" step="0.01" required></label>
      <label class="hr-field"><span>Pay back over (payrolls)</span><input type="number" name="installments" min="1" max="<?= (int) $limits['max_installments'] ?>" value="2" required>
        <small class="hr-muted">Payroll is twice a month: 2 payrolls = 1 month.</small></label>
      <p class="hr-muted" style="margin:0" id="loan-preview" aria-live="polite"></p>
      <label class="hr-field"><span>What is it for?</span><textarea name="reason" rows="2" maxlength="500" required placeholder="For example: hospital bill of a family member"></textarea></label>
      <p class="hr-muted" style="margin:0">No interest. HR approves, then Finance pays it out. Each payroll deducts the same amount until it is paid; if you leave, what is left comes off your final pay.</p>
      <button class="ui-button ui-button-primary" type="submit">Send to HR</button>
    </form>
    <script>
      (function () {
        var form = document.getElementById('loan-form'), out = document.getElementById('loan-preview');
        function show() {
          var amount = parseFloat(form.amount.value), n = parseInt(form.installments.value, 10);
          out.textContent = amount > 0 && n > 0 ? 'About ₱' + (Math.ceil(amount * 100 / n) / 100).toLocaleString('en-PH', { minimumFractionDigits: 2 }) + ' per payroll.' : '';
        }
        form.addEventListener('input', show);
      })();
    </script>
    <?php endif; ?>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
