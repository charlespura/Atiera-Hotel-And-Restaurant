<?php
/**
 * hr3/time-attendance/absence-management.php, drawn by app/Http/Controllers/Hr3/TimeAttendance/AbsenceManagementController.php.
 *
 * Values from the controller: $absences, $accessScope, $attendanceToday, $canDetect, $canManageAbsences, $creating, $deciding, $employeeCount, $employeeMap, $filters, $hoursMinutes, $leaveTypes, $scheduledToday, $search, $showAside, $statuses, $todayDate, $typeTone, $types.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Absences'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Time and attendance', 'attendance'); ?>

<div class="hr-grid hr-grid-4">
  <?= erp_stat('Active employees', (string) $employeeCount, 'Company-wide') ?>
  <?= erp_stat('Scheduled today', (string) $scheduledToday, hr_date($todayDate)) ?>
  <?= erp_stat('Clocked in today', (string) $attendanceToday, 'Attendance records') ?>
  <?= erp_stat('Hours worked today', number_format($hoursMinutes / 60, 2), 'Finished attendance') ?>
</div>

<div class="<?= $showAside ? 'hr-split hr-split-form' : '' ?>">
  <section class="hr-card">
    <div class="hr-card-title">Absence records <small><?= $accessScope === 'department' ? 'Your department' : 'All departments' ?></small></div>
    <form method="get" class="hr-filters">
      <label class="hr-field"><span>Employee</span><input type="search" name="employee_id" placeholder="Name or ID" value="<?= hr_e($search) ?>"></label>
      <label class="hr-field"><span>From</span><input type="date" name="date_from" value="<?= hr_e(hr_get('date_from')) ?>"></label>
      <label class="hr-field"><span>To</span><input type="date" name="date_to" value="<?= hr_e(hr_get('date_to')) ?>"></label>
      <label class="hr-field"><span>Status</span><select name="status"><?= hr_options_map(array_combine($statuses, $statuses), hr_get('status'), true, 'All statuses') ?></select></label>
      <label class="hr-field"><span>Type</span><select name="absence_type"><?= hr_options_map($types, hr_get('absence_type'), true, 'All types') ?></select></label>
      <label class="hr-field"><span>Source</span><select name="auto_detected"><?= hr_options_map(['1' => 'Auto-detected', '0' => 'Manual'], hr_get('auto_detected'), true, 'All') ?></select></label>
      <div class="hr-actions"><button class="ui-button ui-button-primary" type="submit">Apply filter</button><a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self()) ?>">Clear</a></div>
    </form>
    <div class="ui-table-scroll"><table class="ui-table" data-order='[[0, "desc"]]'><thead><tr><th>Date</th><th>Employee</th><th>Department</th><th>Type</th><th>Status</th><th>Source</th><th>Penalty</th><th class="hr-num">Deduction</th><?php if ($canManageAbsences): ?><th></th><?php endif; ?></tr></thead><tbody>
    <?php foreach ($absences as $row): ?>
      <tr<?= $deciding && (string) $deciding['absence_id'] === (string) $row['absence_id'] ? ' class="hr-row-highlight"' : '' ?>>
        <td data-label="Date" data-order="<?= hr_e($row['absence_date']) ?>" style="white-space:nowrap"><?= hr_e(hr_date($row['absence_date'])) ?><?= $row['leave_request_id'] ? '<br><span class="hr-badge hr-badge-success">Has leave</span>' : '' ?></td>
        <td data-label="Employee"><strong><?= hr_e($row['employee_name'] ?? 'Unknown') ?></strong><br><small class="hr-muted"><?= hr_e($row['position_title'] ?? '—') ?> · ID: <?= hr_e($row['employee_code'] ?? $row['employee_id']) ?></small></td>
        <td data-label="Department"><?= hr_e($row['department_name'] ?? '—') ?></td>
        <td data-label="Type"><span class="hr-badge <?= $typeTone[$row['absence_type']] ?? 'hr-badge-neutral' ?>"><?= hr_e($row['absence_type']) ?></span></td>
        <td data-label="Status"><?= hr_badge((string) $row['status']) ?></td>
        <td data-label="Source"><?= $row['auto_detected'] ? 'Auto' : 'Manual' ?></td>
        <td data-label="Penalty"><?= $row['penalty_applied'] ? '<strong>Yes</strong>' : '<span class="hr-muted">No</span>' ?></td>
        <td data-label="Deduction" class="hr-num">₱<?= number_format((float) $row['deducted_amount'], 2) ?></td>
        <?php if ($canManageAbsences): ?><td data-label=""><div class="hr-actions"><a class="ui-action ui-action-edit" href="<?= hr_e(hr_self($filters + ['decide' => $row['absence_id']])) ?>">Decide</a>
          <?php if (!$row['payroll_period_id'] && (string) $row['employee_id'] !== (string) ($_SESSION['employee_id'] ?? '')): ?>
            <a class="ui-action" title="They worked: enter the clock times (the absence goes away)" href="<?= hr_e(app_url('/hr3/time-attendance/corrections.php?' . http_build_query(['for' => 1, 'employee' => $row['employee_id'], 'date' => $row['absence_date']]))) ?>#correctionForm">Fix</a>
          <?php endif; ?></div></td><?php endif; ?>
      </tr>
    <?php endforeach; ?>
    <?php if (!$absences) {
        echo hr_empty($canManageAbsences ? 9 : 8, 'No absence records found.');
    } ?>
    </tbody></table></div>
  </section>

  <?php if ($showAside): ?>
  <aside class="hr-card">
    <?php if ($deciding): ?>
      <div class="hr-card-title">Decide the absence <small><a class="hr-link" href="<?= hr_e(hr_self($filters)) ?>">Close</a></small></div>
      <p class="hr-muted" style="margin-top:0"><strong><?= hr_e($deciding['employee_name'] ?? '') ?></strong>, <?= hr_e(hr_date($deciding['absence_date'])) ?> · <?= hr_e($deciding['absence_type']) ?> · <?= hr_e($deciding['status']) ?></p>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="decide"><input type="hidden" name="absence_id" value="<?= hr_e($deciding['absence_id']) ?>">
        <label class="hr-field"><span>Decision</span><select name="decision" required>
          <?= hr_options_map(['unexcused' => 'Unexcused: deducted in the next payroll', 'excused' => 'Excused: no deduction (give the reason)', 'leave' => 'Cover with leave: uses the leave balance'], $deciding['status'] === 'Excused' ? 'excused' : 'unexcused') ?></select></label>
        <label class="hr-field"><span>Leave type (when covered by leave)</span><select name="leave_type_id"><?= hr_options_map($leaveTypes) ?></select></label>
        <label class="hr-field"><span>Reason</span><input name="reason" maxlength="500" placeholder="For example: medical certificate received"></label>
        <p class="hr-muted" style="margin:0">The amount is worked out by payroll (one day's pay, half for a half day). Deducted absences and closed cut-offs are final.</p>
        <button class="ui-button ui-button-primary" type="submit">Save decision</button>
      </form>
    <?php elseif ($creating): ?>
      <div class="hr-card-title">Add a manual absence <small><a class="hr-link" href="<?= hr_e(hr_self($filters)) ?>">Close</a></small></div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="create">
        <label class="hr-field"><span>Employee</span><select name="employee_id" required><?= hr_options_map($employeeMap, null, true, 'Select employee…') ?></select></label>
        <label class="hr-field"><span>Absence date</span><input type="date" name="absence_date" required></label>
        <label class="hr-field"><span>Reason</span><textarea name="reason" rows="3"></textarea></label>
        <p class="hr-muted" style="margin:0">Recorded as unexcused, only on a scheduled shift with no clock-in. Then excuse it or cover it with leave from the list.</p>
        <button class="ui-button ui-button-primary" type="submit">Record absence</button>
      </form>
    <?php else: ?>
      <?php if ($canDetect): ?>
        <div class="hr-card-title">Run absence detection <small>At most 92 days</small></div>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="detect">
          <div class="hr-form-row">
            <label class="hr-field"><span>Start date</span><input type="date" name="start_date" required value="<?= date('Y-m-d', strtotime('-1 day')) ?>"></label>
            <label class="hr-field"><span>End date</span><input type="date" name="end_date" required value="<?= date('Y-m-d', strtotime('-1 day')) ?>"></label>
          </div>
          <p class="hr-muted" style="margin:0">A scheduled shift that has ended with no clock-in is an absence. Approved leave covers it; a holiday is excused. It also runs every hour on its own.</p>
          <button class="ui-button ui-button-primary" type="submit">Run detection now</button>
        </form>
      <?php endif; ?>
      <?php if ($canManageAbsences): ?>
        <div class="hr-actions" style="margin-top:16px"><a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self($filters + ['new' => 1])) ?>">+ Add manual absence</a></div>
      <?php endif; ?>
    <?php endif; ?>
  </aside>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
