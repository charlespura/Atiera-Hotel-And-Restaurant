<?php
/**
 * hr3/claims/employee-claims-detail.php, drawn by app/Http/Controllers/Hr3/Claims/EmployeeClaimsDetailController.php.
 *
 * Values from the controller: $claims, $counts, $employee, $employeeName, $lock.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Claims of ' . $employeeName); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Claims and reimbursement', 'claims'); ?>

<?php if (!$lock['open']): hr3c_lock_render($lock);
else: ?>

<section class="hr-card">
  <div class="hr-card-title"><?= hr_e($employeeName) ?> <small><a class="hr-link" href="<?= hr_e(app_url('/hr3/claims/view-assign-claim.php')) ?>">Back to claims</a></small></div>
  <dl class="hr-kv">
    <dt>Department</dt><dd><?= hr_e($employee['department_name'] ?? '—') ?></dd>
    <dt>Position</dt><dd><?= hr_e($employee['position_title'] ?? '—') ?></dd>
  </dl>
</section>

<div class="hr-grid hr-grid-4">
  <?= erp_stat('Total claims', (string) count($claims), 'All statuses') ?>
  <?= erp_stat('Waiting for approval', (string) (($counts['Submitted'] ?? 0) + ($counts['Endorsed'] ?? 0)), 'Submitted or endorsed') ?>
  <?= erp_stat('Approved', (string) ($counts['Approved'] ?? 0), ($counts['Paid'] ?? 0) . ' paid') ?>
  <?= erp_stat('Drafts', (string) ($counts['Initiated'] ?? 0), ($counts['Rejected'] ?? 0) . ' rejected, ' . ($counts['Cancelled'] ?? 0) . ' cancelled') ?>
</div>

<section class="hr-card">
  <div class="hr-card-title">Claim history <small><?= hr3c_amounts_control() ?></small></div>
  <div class="ui-table-scroll"><table class="ui-table" data-order='[[3,"desc"]]'><thead><tr>
    <th>Reference</th><th>Event</th><th>Currency</th><th>Created</th><th>Status</th><th class="hr-num">Amount</th><th>Remarks</th><th></th></tr></thead><tbody>
  <?php foreach ($claims as $c): ?>
    <tr>
      <td data-label="Reference"><strong><?= hr_e($c['reference_id']) ?></strong></td>
      <td data-label="Event"><?= hr_e($c['event_name'] ?? '—') ?></td>
      <td data-label="Currency"><?= hr_e($c['currency_code']) ?></td>
      <td data-label="Created" data-order="<?= hr_e((string) $c['submitted_date']) ?>"><?= hr_e(hr_date($c['submitted_date'])) ?></td>
      <td data-label="Status"><?= hr_badge($c['status']) ?></td>
      <td data-label="Amount" class="hr-num"><?= hr3c_amount($c['total_amount']) ?></td>
      <td data-label="Remarks"><?= hr_e((string) $c['remarks']) ?></td>
      <td data-label=""><a class="ui-action ui-action-view" href="<?= hr_e(app_url('/hr3/claims/claims.php?claim_id=' . urlencode($c['claim_id']))) ?>">Open</a></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$claims) {
      echo hr_empty(8, 'This employee has no claims.');
  } ?>
  </tbody></table></div>
  <p class="hr-muted">Total of all claims: <?= hr3c_amount(array_sum(array_column($claims, 'total_amount'))) ?></p>
</section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
