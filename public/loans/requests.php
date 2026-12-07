<?php
/**
 * HR4 Loans and cash advances (rules: app/Support/loans.php).
 *   HR head (loan.approve)          approves or rejects company loan requests; an approved loan
 *                                   becomes a FIN payment voucher (Finance pays it out)
 *   Payroll officer (loan.manage)   enters government loans from the agency's billing, sees every loan,
 *                                   stops deductions with a note
 * Nobody approves their own loan.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/loans.php';
require_once APP_ROOT . '/app/Support/fin.php';
hr_require_any('loan.approve', 'loan.manage');

$me = hr_me();
$governmentLoanTypes = array_column(loan_types('Government'), 'name');

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $loan = hr_one("SELECT l.*, e.department_id, e.user_id, CONCAT(e.first_name, ' ', e.last_name) AS name
                      FROM employee_loans l JOIN employees e ON e.employee_id = l.employee_id WHERE l.loan_id = ?", [hr_in('loan_id')]);
    $note = mb_substr(hr_in('note'), 0, 500);

    if (in_array($action, ['approve', 'reject'], true)) {
        if (!$loan || $loan['status'] !== 'Pending') {
            hr_flash('warning', 'This request is no longer pending.');
        } else {
            hr_require('loan.approve', hr_target($loan));
            if ($loan['employee_id'] === $me['employee_id']) {
                hr_flash('danger', 'You cannot approve your own loan.');
            } elseif ($action === 'reject' && $note === '') {
                hr_flash('danger', 'Add a short note so the employee knows why it was rejected.');
            } else {
                $status = $action === 'approve' ? 'Approved' : 'Rejected';
                hr_exec("UPDATE employee_loans SET status = ?, reviewed_by = ?, reviewed_at = NOW(), review_note = ?, closed_at = IF(? = 'Rejected', NOW(), NULL)
                          WHERE loan_id = ? AND status = 'Pending'", [$status, $me['user_id'], $note ?: null, $status, $loan['loan_id']]);
                hr_audit('hr4.loan.' . $action, ['loan_id' => $loan['loan_id'], 'loan_no' => $loan['loan_no'], 'amount' => (float) $loan['principal']], $loan['user_id']);
                if ($loan['user_id']) {
                    hr_notify(
                        'employee',
                        $loan['user_id'],
                        null,
                        'employee_loans',
                        $loan['loan_id'],
                        $loan['loan_type'] . ' ' . strtolower($status),
                        $loan['loan_no'] . ' (' . hr_money($loan['principal']) . ') was ' . strtolower($status) . ($action === 'approve' ? '. Finance will pay it out.' : ": $note")
                    );
                }
                if ($action === 'approve') {
                    fin_sync_hr_vouchers(); // the FIN payment voucher
                    $voucherId = (string) hr_val("SELECT voucher_id FROM fin_vouchers WHERE source_type = 'employee_loans' AND source_id = ?", [$loan['loan_id']]);
                    hr_notify_permission(
                        'disbursement.release',
                        null,
                        'fin_vouchers',
                        $voucherId,
                        'Loan approved: ready to pay out',
                        $loan['loan_type'] . ' ' . $loan['loan_no'] . ' of ' . hr_money($loan['principal']) . ' to ' . $loan['name'] . '. Release it in FIN → Payments.'
                    );
                }
                hr_flash('success', $loan['name'] . "'s " . strtolower($loan['loan_type']) . ' ' . strtolower($status) . '.' . ($action === 'approve' ? ' It now waits in FIN → Payments.' : ''));
            }
        }
    }

    if ($action === 'cancel') {
        if (!$loan || $loan['status'] !== 'Approved' || $loan['released_at']) {
            hr_flash('warning', 'Only an approved loan that Finance has not paid out yet can be cancelled.');
        } else {
            hr_require('loan.approve', hr_target($loan));
            hr_exec(
                "UPDATE employee_loans SET status = 'Cancelled', closed_at = NOW(), review_note = ? WHERE loan_id = ? AND status = 'Approved' AND released_at IS NULL",
                [$note ?: 'Cancelled by HR before it was paid out.', $loan['loan_id']]
            );
            fin_sync_hr_vouchers(); // voids the waiting voucher
            hr_audit('hr4.loan.cancel', ['loan_id' => $loan['loan_id'], 'loan_no' => $loan['loan_no']], $loan['user_id']);
            hr_flash('info', 'Loan ' . $loan['loan_no'] . ' cancelled; its FIN payment voucher was voided.');
        }
    }

    if ($action === 'stop') {
        if (!$loan || $loan['status'] !== 'Active') {
            hr_flash('warning', 'Only an active loan can be stopped.');
        } elseif ($note === '') {
            hr_flash('danger', 'Say why deductions stop (for example: paid in full at the cashier).');
        } else {
            hr_require('loan.manage', hr_target($loan));
            hr_exec("UPDATE employee_loans SET status = 'Stopped', closed_at = NOW(), review_note = ? WHERE loan_id = ? AND status = 'Active'", [$note, $loan['loan_id']]);
            hr_audit('hr4.loan.stop', ['loan_id' => $loan['loan_id'], 'loan_no' => $loan['loan_no'], 'balance' => loan_balance($loan), 'note' => $note], $loan['user_id']);
            if ($loan['user_id']) {
                hr_notify('employee', $loan['user_id'], null, 'employee_loans', $loan['loan_id'], 'Loan deductions stopped', $loan['loan_no'] . ': ' . $note);
            }
            hr_flash('info', 'Deductions for ' . $loan['loan_no'] . ' stopped. Recompute any open payroll that already took an installment.');
        }
    }

    if ($action === 'add_government') {
        hr_require('loan.manage');
        $employee = hr_employee(hr_in('employee_id'));
        $type = hr_in('loan_type');
        $monthly = round(hr_num('monthly_amortization'), 2);
        $months = (int) hr_num('months');
        $start = hr_date_in('start_date');
        $reference = mb_substr(hr_in('reference_no'), 0, 40);
        $error = null;
        if (!$employee || !hr_can('loan.manage', hr_target($employee))) {
            $error = 'Choose an employee.';
        } elseif (!in_array($type, $governmentLoanTypes, true)) {
            $error = 'Choose an active government loan type.';
        } elseif ($monthly <= 0 || $months < 1 || $months > 60) {
            $error = 'Enter the monthly amortization and the months still to pay (1 to 60) from the agency billing.';
        } elseif ($reference === '') {
            $error = 'Enter the agency loan number so the remittance report can list it.';
        } elseif (!$start) {
            $error = 'Choose the date of the first payroll that deducts it.';
        } elseif (hr_val("SELECT 1 FROM employee_loans WHERE employee_id = ? AND reference_no = ? AND status IN ('Active', 'Pending', 'Approved')", [$employee['employee_id'], $reference])) {
            $error = 'This loan number is already active for this employee.';
        }
        if ($error) {
            hr_flash('danger', $error);
        } else {
            $id = hr_uuid();
            $number = erp_next_no('LN');
            hr_exec(
                'INSERT INTO employee_loans (loan_id, loan_no, employee_id, loan_type, principal, installment, installments, reference_no, start_date, status, requested_by, reviewed_by, reviewed_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())',
                [$id, $number, $employee['employee_id'], $type, round($monthly * $months, 2), round($monthly / 2, 2), $months * 2, $reference, $start, 'Active', $me['user_id'], $me['user_id']]
            );
            hr_audit('hr4.loan.add_government', ['loan_id' => $id, 'loan_no' => $number, 'type' => $type, 'monthly' => $monthly, 'months' => $months], $employee['user_id']);
            if ($employee['user_id']) {
                hr_notify(
                    'employee',
                    $employee['user_id'],
                    null,
                    'employee_loans',
                    $id,
                    $type . ' added to payroll',
                    'Payroll deducts ' . hr_money($monthly / 2) . ' each payday (' . hr_money($monthly) . ' a month) for loan ' . $reference . ' from ' . hr_date($start) . '.'
                );
            }
            hr_flash('success', $type . ' ' . $reference . ' added for ' . $employee['full_name'] . ': ' . hr_money($monthly / 2) . ' per payroll.');
        }
    }
    hr_redirect(hr_self(array_filter(['show' => hr_get('show')])));
}

$paidSql = "(SELECT COALESCE(SUM(d.amount), 0) FROM employee_loan_deductions d LEFT JOIN payroll_periods pp ON pp.period_id = d.period_id
              WHERE d.loan_id = l.loan_id AND (d.separation_id IS NOT NULL OR pp.status = 'Released'))";
$select = "SELECT l.*, $paidSql AS paid, CONCAT(e.first_name, ' ', e.last_name) AS name, e.employee_code, e.salary_amount, e.user_id, d.name AS department_name
             FROM employee_loans l JOIN employees e ON e.employee_id = l.employee_id LEFT JOIN departments d ON d.department_id = e.department_id";

$queue = [];
$approved = [];
if (hr_can('loan.approve')) {
    [$where, $params] = hr_scope_filter('loan.approve');
    $queue = hr_all("$select WHERE l.status = 'Pending' AND $where ORDER BY l.created_at", $params);
    $approved = hr_all("$select WHERE l.status = 'Approved' AND l.released_at IS NULL AND $where ORDER BY l.reviewed_at", $params);
}
$show = in_array(hr_get('show'), ['open', 'closed', 'all'], true) ? hr_get('show') : 'open';
$all = [];
if (hr_can_any('loan.manage', 'loan.approve')) {
    [$where, $params] = hr_scope_filter(hr_can('loan.manage') ? 'loan.manage' : 'loan.approve');
    $statusSql = ['open' => "l.status IN ('Active')", 'closed' => "l.status IN ('Paid', 'Stopped', 'Rejected', 'Cancelled')", 'all' => '1 = 1'][$show];
    $all = hr_all("$select WHERE $statusSql AND $where ORDER BY l.status = 'Active' DESC, l.created_at DESC", $params);
}
$outstanding = ['company' => 0.0, 'government' => 0.0];
foreach (hr_all("SELECT l.loan_type, l.principal, $paidSql AS paid FROM employee_loans l WHERE l.status = 'Active'") as $row) {
    $outstanding[loan_is_company($row['loan_type']) ? 'company' : 'government'] += max(0, (float) $row['principal'] - (float) $row['paid']);
}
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
      <?php if (!$governmentLoanTypes): ?><p class="hr-muted">No active government loan types are configured. <?php if (hr_can('loan.manage') && hr_scope('loan.manage') === 'all'): ?><a class="hr-link" href="<?= hr_e(app_url('/loans/types.php')) ?>">Manage types</a><?php else: ?>Ask a company-wide payroll manager to add one.<?php endif; ?></p><?php else: ?>
      <label class="hr-field"><span>Loan type<?php if (hr_can('loan.manage') && hr_scope('loan.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/loans/types.php')) ?>">Manage types</a><?php endif; ?></span><select name="loan_type" required><?= hr_options($governmentLoanTypes) ?></select></label>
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
