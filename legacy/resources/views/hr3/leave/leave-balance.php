<?php
/**
 * hr3/leave/leave-balance.php, drawn by app/Http/Controllers/Hr3/Leave/LeaveBalanceController.php.
 *
 * Values from the controller: $balanceScope, $balances, $canManageBalance, $leaveTypes, $thisYear, $year.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Leave balance'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Leave management', 'leave'); ?>

<div class="hr-split hr-split-form">
  <div>
    <section class="hr-card">
      <div class="hr-card-title">My leave balance
        <form method="get" class="hr-inline-form"><label class="hr-muted" for="balanceYear">Year</label>
          <select id="balanceYear" class="hr-input" name="year" onchange="this.form.submit()"><?= hr_options(range($thisYear + 1, $thisYear - 3), $year) ?></select></form></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Leave type</th><th class="hr-num">Total days</th><th class="hr-num">Used</th><th class="hr-num">Pending</th><th class="hr-num">Remaining</th></tr></thead><tbody>
      <?php foreach ($balances as $b): $left = (float) $b['remaining_days']; ?>
        <tr>
          <td data-label="Leave type"><strong><?= hr_e($b['leave_name']) ?></strong>
            <?= (float) $b['carried_over'] > 0 ? '<br><small class="hr-muted">+' . hr3_num((float) $b['carried_over']) . ' carried over</small>' : '' ?>
            <?= $b['closed_at'] !== null ? ' ' . hr_badge('Closed') : '' ?></td>
          <td data-label="Total days" class="hr-num"><?= hr3_num((float) $b['total_days']) ?></td>
          <td data-label="Used" class="hr-num"><?= hr3_num((float) $b['used_days']) ?></td>
          <td data-label="Pending" class="hr-num"><?= hr3_num((float) $b['pending_days']) ?></td>
          <td data-label="Remaining" class="hr-num"><span class="hr-badge <?= $left <= 0 ? 'hr-badge-danger' : 'hr-badge-success' ?>"><?= hr3_num($left) ?> day(s)</span></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$balances) {
          echo hr_empty(5, "No leave balances assigned for $year yet.");
      } ?>
      </tbody></table></div>
      <p class="hr-muted" style="margin:12px 0 0">Days waiting for approval are reserved: you can file only what is left after them.</p>
    </section>

    <?php if ($balanceScope === 'all'): ?>
    <section class="hr-card">
      <div class="hr-card-title">Leave year</div>
      <p class="hr-muted" style="margin-top:0">Start the next year in December so leave for January can be filed (each employee gets the yearly credit of each leave type).
        Close a year from January 1: unused days carry over up to each type's limit, and unused Service Incentive Leave is paid in cash in the next payroll.</p>
      <div class="hr-actions">
        <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="start_year"><input type="hidden" name="year" value="<?= $thisYear + 1 ?>">
          <button class="ui-button ui-button-primary" type="submit" data-ui-confirm="Start leave year <?= $thisYear + 1 ?>?" data-ui-confirm-message="Every employee gets the <?= $thisYear + 1 ?> leave credits." data-ui-confirm-accept="Start leave year">Start leave year <?= $thisYear + 1 ?></button></form>
        <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="close_year"><input type="hidden" name="year" value="<?= $thisYear - 1 ?>">
          <button class="ui-button ui-button-secondary" type="submit" data-ui-confirm="Close leave year <?= $thisYear - 1 ?>?" data-ui-confirm-message="Carry-over and SIL conversion cannot be undone." data-ui-confirm-accept="Close leave year">Close leave year <?= $thisYear - 1 ?></button></form>
      </div>
    </section>
    <?php endif; ?>
  </div>

  <?php if ($canManageBalance): ?>
  <aside class="hr-card">
    <div class="hr-card-title">Give a leave balance <small><?php if (hr_scope('leave.balance.manage') === 'all'): ?><a class="hr-link" href="<?= hr_e(app_url('/hr3/leave/leave-type.php')) ?>">Manage types</a> · <?php endif; ?><?php if (hr_scope_at_least('leave.view', 'department')): ?><a class="hr-link" href="<?= hr_e(app_url('/hr3/leave/employee-leave-balance.php')) ?>">Staff balances</a><?php endif; ?></small></div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="assign">
      <label class="hr-field"><span>Employee</span><select name="employee_id" required><?= hr_employee_options('leave.balance.manage') ?></select></label>
      <div class="hr-form-row">
        <label class="hr-field"><span>Year</span><select name="year"><?= hr_options([$thisYear, $thisYear + 1, $thisYear - 1], $thisYear) ?></select></label>
        <label class="hr-field"><span>Total days</span><input type="number" name="total_days" min="0" step="0.5" required></label>
      </div>
      <div class="hr-actions" style="gap:16px">
        <?php foreach ($leaveTypes as $t): ?>
          <label class="hr-check"><input type="checkbox" name="leave_type_id[]" value="<?= (int) $t['leave_type_id'] ?>">
            <span><?= hr_e($t['leave_name']) ?><?= $t['gender'] !== 'Both' ? ' <small class="hr-muted">(' . hr_e(strtolower($t['gender'])) . ')</small>' : '' ?></span></label>
        <?php endforeach; ?>
      </div>
      <p class="hr-muted" style="margin:0">An existing balance of that year is changed to the new total. It can't go below the days already used, a closed year can't change,
        and a leave type for one gender is skipped for the other.</p>
      <button class="ui-button ui-button-primary" type="submit">Save balance</button>
    </form>
  </aside>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
