<?php
/**
 * hr3/timesheet/timesheet.php, drawn by app/Http/Controllers/Hr3/Timesheet/TimesheetController.php.
 *
 * Values from the controller: $accessScope, $canEdit, $departmentMap, $employeeName, $endDate, $fmtHours, $pendingCount, $periodNote, $positionMap, $requestedId, $rows, $selectedDept, $selectedPos, $selectedStatus, $startDate, $totalEntries, $totalHoursSum, $totalOvertime.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Timesheets'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Timesheet', 'timesheet'); ?>

<div class="hr-grid hr-grid-4">
  <?= erp_stat('Timesheets', (string) $totalEntries, $periodNote) ?>
  <?= erp_stat('Total hours', number_format($totalHoursSum, 1) . 'h', 'Average ' . ($totalEntries ? number_format($totalHoursSum / $totalEntries, 1) : '0') . 'h a day') ?>
  <?= erp_stat('Pending', (string) $pendingCount, $canEdit ? 'Waiting for a decision' : 'In review') ?>
  <?= erp_stat('Overtime', number_format($totalOvertime, 1) . 'h', 'In these timesheets') ?>
</div>

<section class="hr-card">
  <div class="hr-card-title"><?= $accessScope === 'own' ? 'My timesheets' : 'Timesheets' ?>
    <small><?= $accessScope === 'own' ? 'Made from your attendance and approved leave' : 'Review and approve daily timesheets' ?></small></div>

  <form method="get" class="hr-filters">
    <?php if ($canEdit): ?>
      <label class="hr-field"><span>Employee</span><input type="search" name="employee_name" placeholder="Name" value="<?= hr_e($employeeName) ?>"></label>
      <?php if ($accessScope === 'all'): ?>
        <label class="hr-field"><span>Department</span><select name="department"><?= hr_options_map($departmentMap, $selectedDept, true, 'All departments') ?></select></label>
      <?php endif; ?>
      <label class="hr-field"><span>Position</span><select name="position"><?= hr_options_map($positionMap, $selectedPos, true, 'All positions') ?></select></label>
    <?php endif; ?>
    <label class="hr-field"><span>Status</span><select name="status"><?= hr_options_map(['Pending' => 'Pending', 'Approved' => 'Approved', 'Rejected' => 'Rejected'], $selectedStatus, true, 'All') ?></select></label>
    <label class="hr-field"><span>From</span><input type="date" name="start_date" value="<?= hr_e($startDate) ?>"></label>
    <label class="hr-field"><span>To</span><input type="date" name="end_date" value="<?= hr_e($endDate) ?>"></label>
    <div class="hr-actions"><button class="ui-button ui-button-primary" type="submit">Show</button><a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self()) ?>">Last 31 days</a></div>
  </form>

  <?php if ($canEdit): ?>
    <form method="post" id="bulkDecide" class="hr-actions" style="margin:4px 0 12px"><?= hr_csrf_field() ?>
      <input class="hr-input" name="review_note" maxlength="255" placeholder="Review note for the ticked (optional)" aria-label="Review note" style="flex:1 1 260px;max-width:420px;width:auto">
      <button class="ui-action ui-action-approve" type="submit" name="decision" value="Approved" data-ui-confirm="Approve the ticked timesheets?" data-ui-confirm-message="Only Pending timesheets you may decide are changed; the rest are skipped." data-ui-confirm-accept="Approve" data-ui-confirm-tone="success">Approve ticked</button>
      <button class="ui-action ui-action-reject" type="submit" name="decision" value="Rejected" data-ui-confirm="Reject the ticked timesheets?" data-ui-confirm-message="Only Pending timesheets you may decide are changed; the rest are skipped." data-ui-confirm-accept="Reject">Reject ticked</button>
    </form>
  <?php endif; ?>

  <div class="ui-table-scroll"><table class="ui-table" data-order='[[<?= $canEdit ? 2 : 1 ?>, "desc"]]'><thead><tr>
    <?php if ($canEdit): ?><th></th><?php endif; ?>
    <th>Employee</th><th>Period</th><th class="hr-num">Total hours</th><th class="hr-num">Overtime</th><th class="hr-num">Undertime</th><th class="hr-num">Break</th><th>Status</th><th>Remarks</th><?php if ($canEdit): ?><th></th><?php endif; ?>
  </tr></thead><tbody>
  <?php foreach ($rows as $row):
      $isHighlighted = $requestedId !== '' && ($row['timesheet_id'] === $requestedId || $row['schedule_id'] === $requestedId);
      $pending = $row['status'] === 'Pending';
      $ot = (float) ($row['overtime_hours'] ?? 0);
      $ut = (float) ($row['undertime_hours'] ?? 0); ?>
    <tr<?= $isHighlighted ? ' class="hr-row-highlight"' : '' ?>>
      <?php if ($canEdit): ?><td data-label=""><?php if ($pending): ?><input type="checkbox" name="timesheet_ids[]" form="bulkDecide" value="<?= hr_e($row['timesheet_id']) ?>" aria-label="Tick the timesheet of <?= hr_e($row['employee_name']) ?>"><?php endif; ?></td><?php endif; ?>
      <td data-label="Employee"><strong><?= hr_e($row['employee_name']) ?></strong><br><small class="hr-muted"><?= hr_e($row['department_name'] ?? 'N/A') ?> · <?= hr_e($row['position_title'] ?? 'N/A') ?></small></td>
      <td data-label="Period" style="white-space:nowrap" data-order="<?= hr_e($row['period_start']) ?>"><?= hr_e(hr_date($row['period_start'])) ?><?= $row['period_end'] && $row['period_end'] !== $row['period_start'] ? ' – ' . hr_e(hr_date($row['period_end'])) : '' ?></td>
      <td data-label="Total hours" class="hr-num" data-order="<?= (float) $row['total_hours'] ?>"><strong><?= $fmtHours($row['total_hours']) ?></strong></td>
      <td data-label="Overtime" class="hr-num" data-order="<?= $ot ?>"><?= number_format($ot, 2) ?> h</td>
      <td data-label="Undertime" class="hr-num" data-order="<?= $ut ?>"><?= number_format($ut, 2) ?> h</td>
      <td data-label="Break" class="hr-num"><?= number_format((float) ($row['break_hours'] ?? 0), 2) ?> h</td>
      <td data-label="Status"><?= hr_badge((string) $row['status']) ?></td>
      <td data-label="Remarks"><?= hr_e(($row['remarks'] ?? '') !== '' ? $row['remarks'] : '—') ?></td>
      <?php if ($canEdit): ?>
      <td data-label="">
        <?php if ($pending): ?>
        <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="timesheet_id" value="<?= hr_e($row['timesheet_id']) ?>">
          <button class="ui-action ui-action-approve" type="submit" name="decision" value="Approved" data-ui-confirm="Approve this timesheet?" data-ui-confirm-message="<?= hr_e($row['employee_name']) ?>, <?= hr_e(hr_date($row['period_start'])) ?>: <?= $fmtHours($row['total_hours']) ?>." data-ui-confirm-accept="Approve" data-ui-confirm-tone="success">Approve</button>
          <button class="ui-action ui-action-reject" type="submit" name="decision" value="Rejected" data-ui-confirm="Reject this timesheet?" data-ui-confirm-message="<?= hr_e($row['employee_name']) ?>, <?= hr_e(hr_date($row['period_start'])) ?>: <?= $fmtHours($row['total_hours']) ?>." data-ui-confirm-accept="Reject">Reject</button></form>
        <?php else: ?><span class="hr-muted">—</span><?php endif; ?>
      </td>
      <?php endif; ?>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows) {
      echo hr_empty($canEdit ? 10 : 8, 'No timesheets for these filters.');
  } ?>
  </tbody></table></div>
  <?php if ($accessScope === 'own'): ?><p class="hr-muted" style="margin:12px 0 0">Total hours worked: <strong><?= $fmtHours($totalHoursSum) ?></strong></p><?php endif; ?>
</section>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
