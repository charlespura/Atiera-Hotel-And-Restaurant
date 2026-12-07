<?php
/**
 * hr3/timesheet/timesheet-report.php, drawn by app/Http/Controllers/Hr3/Timesheet/TimesheetReportController.php.
 *
 * Values from the controller: $approvedCount, $employeeMap, $endDate, $fmtHours, $rangeNote, $rows, $selectedName, $selectedUserId, $startDate, $sumOt, $sumUt, $totalHours.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Timesheet report'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Timesheet', 'timesheet'); ?>

<?php if ($selectedUserId !== ''): ?>
<div class="hr-grid hr-grid-4">
  <?= erp_stat('Total hours', $fmtHours($totalHours), count($rows) . ' timesheet(s)') ?>
  <?= erp_stat('Overtime', number_format($sumOt, 1) . 'h', $rangeNote) ?>
  <?= erp_stat('Undertime', number_format($sumUt, 1) . 'h', $rangeNote) ?>
  <?= erp_stat('Approved', $approvedCount . ' / ' . count($rows), 'Timesheets approved') ?>
</div>
<?php endif; ?>

<section class="hr-card">
  <div class="hr-card-title"><?= $selectedUserId !== '' ? hr_e($selectedName ?: 'Timesheet records') : 'Timesheet report' ?>
    <small><?= $selectedUserId !== '' ? hr_e($rangeNote) : 'Pick an employee and a date range' ?></small></div>
  <form method="get" class="hr-filters">
    <label class="hr-field"><span>Employee</span><select name="employee_id" required><?= hr_options_map($employeeMap, $selectedUserId, true, 'Select employee…') ?></select></label>
    <label class="hr-field"><span>From</span><input type="date" name="start_date" value="<?= hr_e($startDate) ?>"></label>
    <label class="hr-field"><span>To</span><input type="date" name="end_date" value="<?= hr_e($endDate) ?>"></label>
    <div class="hr-actions"><button class="ui-button ui-button-primary" type="submit">Show report</button></div>
  </form>

  <?php if ($selectedUserId !== ''): ?>
    <div class="ui-table-scroll"><table class="ui-table" data-order='[[0, "desc"]]'><thead><tr><th>Period</th><th class="hr-num">Total hours</th><th class="hr-num">Overtime</th><th class="hr-num">Undertime</th><th class="hr-num">Break</th><th>Status</th></tr></thead><tbody>
    <?php foreach ($rows as $row): $ot = (float) ($row['overtime_hours'] ?? 0);
        $ut = (float) ($row['undertime_hours'] ?? 0); ?>
      <tr>
        <td data-label="Period" data-order="<?= hr_e($row['period_start']) ?>" style="white-space:nowrap"><?= hr_e(hr_date($row['period_start'])) ?><?= $row['period_end'] && $row['period_end'] !== $row['period_start'] ? ' – ' . hr_e(hr_date($row['period_end'])) : '' ?></td>
        <td data-label="Total hours" class="hr-num" data-order="<?= (float) $row['total_hours'] ?>"><strong><?= $fmtHours($row['total_hours']) ?></strong></td>
        <td data-label="Overtime" class="hr-num" data-order="<?= $ot ?>"><?= number_format($ot, 2) ?> h</td>
        <td data-label="Undertime" class="hr-num" data-order="<?= $ut ?>"><?= number_format($ut, 2) ?> h</td>
        <td data-label="Break" class="hr-num"><?= number_format((float) ($row['break_hours'] ?? 0), 2) ?> h</td>
        <td data-label="Status"><?= hr_badge((string) $row['status']) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows) {
        echo hr_empty(6, 'No timesheets found for this employee and dates.');
    } ?>
    </tbody></table></div>
    <?php if ($rows): ?><p class="hr-muted" style="margin:12px 0 0">Total hours worked: <strong><?= $fmtHours($totalHours) ?></strong></p><?php endif; ?>
  <?php else: ?>
    <div class="hr-empty">No employee selected. Choose an employee and a date range above, then select Show report.</div>
  <?php endif; ?>
</section>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
