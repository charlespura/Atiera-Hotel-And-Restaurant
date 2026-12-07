<?php
/**
 * hr3/claims/view-assign-claim.php, drawn by app/Http/Controllers/Hr3/Claims/ViewAssignClaimController.php.
 *
 * Values from the controller: $accessScope, $amountRanges, $claimAges, $currencies, $departments, $employees, $eventTypes, $filters, $lock, $metrics, $quick, $statuses.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head($accessScope === 'own' ? 'My claims' : 'Claims to review'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Claims and reimbursement', 'claims'); ?>

<?php if (!$lock['open']): hr3c_lock_render($lock);
else: ?>

<?php if ($metrics !== null): ?>
<div class="hr-grid hr-grid-4">
  <?= erp_stat('Employees with claims', (string) (int) $metrics['employees'], 'In your scope') ?>
  <?= erp_stat('Total claims', (string) (int) $metrics['total'], 'All statuses') ?>
  <?= erp_stat('Waiting for approval', (string) (int) $metrics['pending'], 'Submitted or endorsed') ?>
  <?= erp_stat('Approved', (string) (int) $metrics['approved'], 'Waiting for FIN to pay') ?>
  <?= erp_stat('Paid', (string) (int) $metrics['paid'], 'Paid by FIN') ?>
  <?= erp_stat('Cancelled', (string) (int) $metrics['cancelled'], 'By the employee or claims staff') ?>
  <?= erp_stat('Approval rate', $metrics['rate'] . '%', 'Approved of approved and waiting') ?>
  <?= erp_stat("Today's claims", (string) (int) $metrics['today'], 'Submitted or approved today') ?>
</div>
<?php endif; ?>

<section class="hr-card">
  <div class="hr-card-title">Filters <small><a class="hr-link" href="<?= hr_e(hr_self()) ?>">Clear</a></small></div>
  <div class="hr-pills">
    <?php foreach ($quick as $label => $query): ?>
      <a class="hr-pill<?= array_intersect_assoc($query, $filters) === $query ? ' is-active' : '' ?>" href="<?= hr_e(hr_self($query)) ?>"><?= hr_e($label) ?></a>
    <?php endforeach; ?>
  </div>
  <form method="get" class="hr-filters">
    <label class="hr-field"><span>Employee name</span><input name="employee_name" value="<?= hr_e($filters['employee_name']) ?>" placeholder="Search by name"></label>
    <label class="hr-field"><span>Reference</span><input name="reference_id" value="<?= hr_e($filters['reference_id']) ?>"></label>
    <?php if ($departments): ?>
      <label class="hr-field"><span>Department</span><select name="department_id"><?= hr_options_map(array_column($departments, 'name', 'department_id'), $filters['department_id'], true, 'All departments') ?></select></label>
    <?php endif; ?>
    <label class="hr-field"><span>Event<?php if (hr_scope_at_least('claims.approve', 'department')): ?> · <a class="hr-link" href="<?= hr_e(app_url('/shared/settings/configurable-types.php?group=claim_event_type')) ?>">Manage types</a><?php endif; ?></span><select name="event_type"><?php $names = array_column($eventTypes, 'event_name');
echo hr_options_map(array_combine($names, $names) ?: [], $filters['event_type'], true, 'All events'); ?></select></label>
    <label class="hr-field"><span>Status</span><select name="status"><?= hr_options_map(array_combine($statuses, $statuses), $filters['status'], true, 'All statuses') ?></select></label>
    <label class="hr-field"><span>From</span><input type="date" name="from_date" value="<?= hr_e($filters['from_date']) ?>"></label>
    <label class="hr-field"><span>To</span><input type="date" name="to_date" value="<?= hr_e($filters['to_date']) ?>"></label>
    <label class="hr-field"><span>Amount</span><select name="amount_range"><?= hr_options_map($amountRanges, $filters['amount_range'], true, 'Any amount') ?></select></label>
    <label class="hr-field"><span>Claim age</span><select name="claim_age"><?= hr_options_map($claimAges, $filters['claim_age'], true, 'Any age') ?></select></label>
    <label class="hr-field"><span>Currency</span><select name="currency"><?php $codes = array_column($currencies, 'currency_code');
echo hr_options_map(array_combine($codes, $codes) ?: [], $filters['currency'], true, 'All currencies'); ?></select></label>
    <label class="hr-check"><input type="checkbox" name="current_only" value="1"<?= $filters['current_only'] ? ' checked' : '' ?>> Current employees only</label>
    <button class="ui-button ui-button-primary" type="submit">Filter</button>
  </form>
</section>

<section class="hr-card">
  <div class="hr-card-title">Claims by employee <small><?= hr3c_amounts_control() ?></small></div>
  <div class="ui-table-scroll"><table class="ui-table" data-order='[[0,"asc"]]'><thead><tr>
    <th>Employee</th><th>Department</th><th class="hr-num">Total</th><th class="hr-num">Draft</th><th class="hr-num">Waiting</th><th class="hr-num">Approved</th>
    <th class="hr-num">Paid</th><th class="hr-num">Rejected</th><th class="hr-num">Cancelled</th><th class="hr-num">Amount</th><th></th></tr></thead><tbody>
  <?php foreach ($employees as $emp): ?>
    <tr>
      <td data-label="Employee"><strong><?= hr_e($emp['employee_name']) ?></strong></td>
      <td data-label="Department"><?= hr_e($emp['department_name'] ?? '—') ?></td>
      <td data-label="Total" class="hr-num"><?= (int) $emp['total_claims'] ?></td>
      <td data-label="Draft" class="hr-num"><?= (int) $emp['initiated_claims'] ?></td>
      <td data-label="Waiting" class="hr-num"><?= (int) $emp['pending_claims'] ? '<span class="hr-badge hr-badge-warning">' . (int) $emp['pending_claims'] . '</span>' : '0' ?></td>
      <td data-label="Approved" class="hr-num"><?= (int) $emp['approved_claims'] ?></td>
      <td data-label="Paid" class="hr-num"><?= (int) $emp['paid_claims'] ?></td>
      <td data-label="Rejected" class="hr-num"><?= (int) $emp['rejected_claims'] ?></td>
      <td data-label="Cancelled" class="hr-num"><?= (int) $emp['cancelled_claims'] ?></td>
      <td data-label="Amount" class="hr-num"><?= hr3c_amount($emp['total_amount']) ?></td>
      <td data-label=""><a class="ui-action ui-action-view" href="<?= hr_e(app_url('/hr3/claims/employee-claims-detail.php?employee_id=' . urlencode($emp['employee_id']))) ?>">View claims</a></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$employees) {
      echo hr_empty(11, 'No claims match these filters.');
  } ?>
  </tbody></table></div>
  <?php if ($metrics !== null): ?>
    <p class="hr-muted">Total amount in scope: <?= hr3c_amount($metrics['amount']) ?> · average per claim: <?= hr3c_amount($metrics['average']) ?></p>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
