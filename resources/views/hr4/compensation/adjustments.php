<?php
/**
 * hr4/compensation/adjustments.php, drawn by app/Http/Controllers/Hr4/Compensation/AdjustmentsController.php.
 *
 * Values from the controller: $me, $rows.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Salary adjustments'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Compensation', 'compensation'); ?>

<div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="hr-card-title">Salary adjustments <small>Merit increases and corrections; approval updates the employee's salary for payroll</small></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th class="hr-num">Current → proposed</th><th>Reason</th><th>Effective</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $r): $pct = $r['current_salary'] > 0 ? round(($r['proposed_salary'] - $r['current_salary']) / $r['current_salary'] * 100, 1) : 0;
        $outside = $r['min_salary'] && ($r['proposed_salary'] < $r['min_salary'] || $r['proposed_salary'] > $r['max_salary']); ?>
      <tr><td data-label="Employee"><?= hr_e($r['name']) ?><br><small class="hr-muted"><?= hr_e($r['position_title']) ?><?= $r['grade'] ? ' · ' . hr_e($r['grade']) : '' ?></small></td>
        <td data-label="Salary" class="hr-num"><?= hr_money($r['current_salary']) ?> → <strong><?= hr_money($r['proposed_salary']) ?></strong><br><small class="hr-muted"><?= $pct >= 0 ? '+' : '' ?><?= $pct ?>%<?= $outside ? ' · outside grade range' : '' ?></small></td>
        <td data-label="Reason"><?= hr_e($r['reason']) ?><br><small class="hr-muted">by <?= hr_e($r['requester']) ?></small></td>
        <td data-label="Effective"><?= hr_date($r['effective_date']) ?></td>
        <td data-label="Status"><?= hr_badge($r['status']) ?></td>
        <td data-label=""><?php if ($r['status'] === 'Pending' && hr_can('compensation.approve') && $r['requested_by'] !== $me['user_id']): ?>
          <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="adjustment_id" value="<?= hr_e($r['adjustment_id']) ?>">
            <button class="ui-action ui-action-approve" name="action" value="approve">Approve</button><button class="ui-action ui-action-reject" name="action" value="reject">Reject</button></form>
        <?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows) {
        echo hr_empty(6, 'No salary adjustments yet.');
    } ?>
    </tbody></table></div>
  </section>
  <?php if (hr_can('compensation.manage')): ?>
  <aside class="hr-card">
    <div class="hr-card-title">Propose an adjustment</div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="propose">
      <label class="hr-field"><span>Employee</span><select name="employee_id" required><?= hr_employee_options() ?></select></label>
      <label class="hr-field"><span>New monthly salary</span><input type="number" step="0.01" min="1" name="proposed_salary" required></label>
      <label class="hr-field"><span>Effective date</span><input type="date" name="effective_date" value="<?= date('Y-m-d') ?>"></label>
      <label class="hr-field"><span>Reason</span><textarea name="reason" rows="2" required maxlength="500" placeholder="Annual merit increase, rating 4/5"></textarea></label>
      <button class="ui-button ui-button-primary" type="submit">Propose</button>
    </form>
  </aside>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
