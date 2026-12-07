<?php
/**
 * hr3/timesheet/timesheet15day.php, drawn by app/Http/Controllers/Hr3/Timesheet/Timesheet15dayController.php.
 *
 * Values from the controller: $accessScope, $canEdit, $current, $currentPeriod, $decideForms, $detail, $detailRows, $pendingPeriods, $periodLabel, $periodStatus, $periods.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Cut-off review'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Timesheet', 'timesheet'); ?>

<?php if ($detail): $label = $periodLabel($detail['period_start_15'], $detail['period_end_15']); ?>
  <div class="hr-grid hr-grid-4">
    <?= erp_stat('Employees', (string) count($detailRows), $label) ?>
    <?= erp_stat('Timesheets', (string) (int) $detail['timesheets'], 'In this period') ?>
    <?= erp_stat('Pending', (string) (int) $detail['pending'], $canEdit ? 'Waiting for a decision' : 'In review') ?>
    <?= erp_stat('Total hours', number_format((float) $detail['hours'], 1) . 'h', 'All timesheets in the period') ?>
  </div>
  <section class="hr-card">
    <div class="hr-card-title"><?= hr_e($label) ?> <small><a class="hr-link" href="<?= hr_e(hr_self()) ?>">All periods</a></small></div>
    <?php if ($canEdit && (int) $detail['pending']): ?><div class="hr-actions" style="margin-bottom:12px"><?= $decideForms($detail, $label, 'detail') ?></div><?php endif; ?>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Department</th><th>Position</th><th class="hr-num">Days worked</th><th class="hr-num">Total hours</th><th class="hr-num">Overtime</th><th class="hr-num">Undertime</th><th>Status</th></tr></thead><tbody>
    <?php foreach ($detailRows as $emp): ?>
      <tr>
        <td data-label="Employee"><strong><?= hr_e($emp['employee_name']) ?></strong></td>
        <td data-label="Department"><?= hr_e($emp['department_name'] ?? 'N/A') ?></td>
        <td data-label="Position"><?= hr_e($emp['position_title'] ?? 'N/A') ?></td>
        <td data-label="Days worked" class="hr-num"><?= (int) $emp['days_worked'] ?> days</td>
        <td data-label="Total hours" class="hr-num"><?= number_format((float) $emp['total_hours'], 2) ?> hrs</td>
        <td data-label="Overtime" class="hr-num"><?= number_format((float) $emp['overtime'], 2) ?> hrs</td>
        <td data-label="Undertime" class="hr-num"><?= number_format((float) $emp['undertime'], 2) ?> hrs</td>
        <td data-label="Status"><?= hr_badge((string) $emp['status']) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$detailRows) {
        echo hr_empty(8, 'No employee records found for this period.');
    } ?>
    </tbody></table></div>
  </section>
<?php else: ?>
  <div class="hr-grid hr-grid-3">
    <?= erp_stat('Pay periods', (string) count($periods), ['all' => 'All departments', 'department' => 'My department', 'own' => 'My timesheets'][$accessScope]) ?>
    <?= erp_stat('With pending timesheets', (string) $pendingPeriods, $canEdit ? 'Waiting for a decision' : 'In review') ?>
    <?= erp_stat('This period', $currentPeriod ? $periodStatus((string) $currentPeriod['statuses']) : '—', $periodLabel($current, date('j') <= 15 ? date('Y-m-15') : date('Y-m-t'))) ?>
  </div>
  <section class="hr-card">
    <div class="hr-card-title">Pay periods <small>Approving or rejecting a period applies to its Pending timesheets. Open a period to review employee hours first.</small></div>
    <div class="ui-table-scroll"><table class="ui-table" data-order='[[0, "desc"]]'><thead><tr><th>Period</th><th class="hr-num">Employees</th><th class="hr-num">Timesheets</th><th class="hr-num">Pending</th><th class="hr-num">Total hours</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($periods as $p): $label = $periodLabel($p['period_start_15'], $p['period_end_15']);
        $status = $periodStatus((string) $p['statuses']); ?>
      <tr>
        <td data-label="Period" data-order="<?= hr_e($p['period_start_15']) ?>"><a class="hr-link" href="<?= hr_e(hr_self(['period' => $p['period_start_15']])) ?>"><strong><?= hr_e($label) ?></strong></a>
          <br><small class="hr-muted"><?= (int) ((strtotime($p['period_end_15']) - strtotime($p['period_start_15'])) / 86400) + 1 ?> calendar days</small></td>
        <td data-label="Employees" class="hr-num"><?= (int) $p['people'] ?></td>
        <td data-label="Timesheets" class="hr-num"><?= (int) $p['timesheets'] ?></td>
        <td data-label="Pending" class="hr-num"><?= (int) $p['pending'] ?></td>
        <td data-label="Total hours" class="hr-num"><?= number_format((float) $p['hours'], 1) ?>h</td>
        <td data-label="Status"><?= $status === 'Mixed' ? '<span class="hr-badge hr-badge-neutral" title="This period contains more than one approval status">Mixed</span>' : hr_badge($status) ?></td>
        <td data-label=""><div class="hr-actions"><a class="ui-action ui-action-view" href="<?= hr_e(hr_self(['period' => $p['period_start_15']])) ?>">View</a><?= $decideForms($p, $label, 'list') ?></div></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$periods) {
        echo hr_empty(7, 'No timesheet periods yet. Periods appear here when timesheet records are available.');
    } ?>
    </tbody></table></div>
  </section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
