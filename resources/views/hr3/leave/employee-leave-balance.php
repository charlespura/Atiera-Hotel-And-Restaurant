<?php
/**
 * hr3/leave/employee-leave-balance.php, drawn by app/Http/Controllers/Hr3/Leave/EmployeeLeaveBalanceController.php.
 *
 * Values from the controller: $canManageBalance, $open, $people, $person, $sumTotal, $sumUsed, $thisYear, $year.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head($person ? $person['name'] . ' · leave balances' : 'Staff leave balances'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Leave management', 'leave'); ?>

<?php if ($person): ?>
  <p><a class="hr-link" href="<?= hr_e(hr_self(['year' => $year])) ?>">← Staff balances</a></p>
  <section class="hr-card">
    <div class="hr-card-title"><span><?= hr_e($person['name']) ?></span><small><?= hr_e($person['department'] ?? '') ?> · <?= $year ?> · <?= hr3_num($person['used']) ?> of <?= hr3_num($person['total']) ?> day(s) used</small></div>
    <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr><th>Leave type</th><th>Total days</th><th class="hr-num">Used</th><th class="hr-num">Remaining</th><th></th></tr></thead><tbody>
    <?php foreach ($person['rows'] as $b): $total = (float) $b['total_days'];
        $used = (float) $b['used_days'];
        $left = (float) $b['remaining_days']; ?>
      <tr>
        <td data-label="Leave type"><strong><?= hr_e($b['leave_name']) ?></strong>
          <?= (float) $b['carried_over'] > 0 ? '<br><small class="hr-muted">+' . hr3_num((float) $b['carried_over']) . ' carried over</small>' : '' ?>
          <?= $b['closed_at'] !== null ? ' ' . hr_badge('Closed') : '' ?></td>
        <td data-label="Total days">
          <?php if ($canManageBalance && $b['closed_at'] === null): ?>
            <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="update">
              <input type="hidden" name="balance_id" value="<?= (int) $b['balance_id'] ?>"><input type="hidden" name="year" value="<?= $year ?>"><input type="hidden" name="employee" value="<?= hr_e($open) ?>">
              <input class="hr-input" type="number" name="total_days" value="<?= hr_e(hr3_num($total)) ?>" min="<?= hr_e(hr3_num($used)) ?>" step="0.5" required style="width:96px" aria-label="Total days for <?= hr_e($b['leave_name']) ?>">
              <button class="ui-action ui-action-edit" type="submit">Save</button></form>
          <?php else: ?><?= hr3_num($total) ?><?php endif; ?></td>
        <td data-label="Used" class="hr-num"><?= hr3_num($used) ?></td>
        <td data-label="Remaining" class="hr-num"><span class="hr-badge <?= $left <= 0 ? 'hr-badge-danger' : ($left < 2 ? 'hr-badge-warning' : 'hr-badge-success') ?>"><?= hr3_num($left) ?> day(s)</span></td>
        <td data-label="">
          <?php if ($canManageBalance && $used == 0 && $b['closed_at'] === null): ?>
            <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="delete">
              <input type="hidden" name="balance_id" value="<?= (int) $b['balance_id'] ?>"><input type="hidden" name="year" value="<?= $year ?>"><input type="hidden" name="employee" value="<?= hr_e($open) ?>">
              <button class="ui-action ui-action-delete" type="submit" data-ui-confirm="Delete this leave balance?"
                data-ui-confirm-message="<?= hr_e($person['name'] . ' – ' . $b['leave_name'] . ' (' . $year . '). No days were used from it, so it can be removed.') ?>" data-ui-confirm-accept="Delete">Delete</button></form>
          <?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <p class="hr-muted" style="margin:12px 0 0">Carried-over days are included in the total. A total can't go below the days already used, and a closed year can't change.</p>
  </section>

<?php else: ?>
  <div class="hr-grid hr-grid-4">
    <?= erp_stat('Employees', (string) count($people), "With a $year balance") ?>
    <?= erp_stat('Days entitled', hr3_num($sumTotal), 'Carried-over days included') ?>
    <?= erp_stat('Days used', hr3_num($sumUsed), ($sumTotal > 0 ? round($sumUsed / $sumTotal * 100) : 0) . '% of entitlement') ?>
    <?= erp_stat('Days remaining', hr3_num($sumTotal - $sumUsed), 'Still available to file') ?>
  </div>

  <section class="hr-card">
    <div class="hr-card-title">Staff leave balances
      <form method="get" class="hr-inline-form"><label class="hr-muted" for="balanceYear">Year</label>
        <select id="balanceYear" class="hr-input" name="year" onchange="this.form.submit()"><?= hr_options(range($thisYear + 1, $thisYear - 3), $year) ?></select></form></div>
    <div class="ui-table-scroll"><table class="ui-table" data-page-length="25"><thead><tr><th>Employee</th><th class="hr-num">Leave types</th><th class="hr-num">Entitled</th><th>Used</th><th class="hr-num">Remaining</th></tr></thead><tbody>
    <?php foreach ($people as $id => $p): $left = $p['total'] - $p['used'];
        $pct = $p['total'] > 0 ? min(100, round($p['used'] / $p['total'] * 100)) : 0; ?>
      <tr>
        <td data-label="Employee"><a class="hr-link" href="<?= hr_e(hr_self(['year' => $year, 'employee' => $id])) ?>"><strong><?= hr_e($p['name']) ?></strong></a>
          <?= $p['over'] ? ' <span class="hr-badge hr-badge-danger" title="Leave types where more days were used than given">' . $p['over'] . ' overdrawn</span>' : '' ?>
          <br><small class="hr-muted"><?= hr_e($p['department'] ?? '') ?></small></td>
        <td data-label="Leave types" class="hr-num"><?= count($p['rows']) ?></td>
        <td data-label="Entitled" class="hr-num" data-order="<?= $p['total'] ?>"><?= hr3_num($p['total']) ?></td>
        <td data-label="Used" data-order="<?= $p['used'] ?>"><?= hr3_num($p['used']) ?> <span class="hr-muted">of <?= hr3_num($p['total']) ?></span>
          <div class="hr-progress" style="margin-top:6px"><span style="width: <?= $pct ?>%"></span></div></td>
        <td data-label="Remaining" class="hr-num" data-order="<?= $left ?>"><span class="hr-badge <?= $left <= 0 ? 'hr-badge-danger' : 'hr-badge-success' ?>"><?= hr3_num($left) ?> day(s)</span></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$people) {
        echo hr_empty(5, "No leave balances for $year.");
    } ?>
    </tbody></table></div>
    <?php if ($canManageBalance): ?><p style="margin:12px 0 0"><a class="ui-button ui-button-primary" href="<?= hr_e(app_url('/hr3/leave/leave-balance.php')) ?>">+ Give a leave balance</a></p><?php endif; ?>
  </section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
