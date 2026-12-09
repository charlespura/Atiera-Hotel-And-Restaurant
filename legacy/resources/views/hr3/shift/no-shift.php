<?php
/**
 * hr3/shift/no-shift.php, drawn by app/Http/Controllers/Hr3/Shift/NoShiftController.php.
 *
 * Values from the controller: $allDepartments, $byDate, $dates, $department, $departmentCount, $departments, $employee, $end, $error, $missingDays, $name, $people, $start.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('No shift'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Shift and schedule', 'shift'); ?>

<section class="hr-card">
  <div class="hr-card-title">Employees without a schedule <small><?= hr_e(hr_date($start)) ?> – <?= hr_e(hr_date($end)) ?></small></div>
  <form method="get" class="hr-filters">
    <label class="hr-field"><span>From</span><input type="date" name="start_date" value="<?= hr_e($start) ?>" required></label>
    <label class="hr-field"><span>To</span><input type="date" name="end_date" value="<?= hr_e($end) ?>" required></label>
    <?php if ($allDepartments): ?>
      <label class="hr-field"><span>Department</span><select name="department_id"><?= hr_options_map($departments, $department, true, 'All departments') ?></select></label>
    <?php endif; ?>
    <label class="hr-field"><span>Employee</span><select name="employee_id"><?= str_replace('Select employee…', 'All employees', hr_employee_options('schedule.manage', $employee, false)) ?></select></label>
    <div class="hr-actions"><button class="ui-button ui-button-primary" type="submit">Show</button><a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self()) ?>">This week</a></div>
  </form>
  <?php if ($error !== ''): ?><div class="hr-alert hr-alert-danger"><?= hr_e($error) ?></div><?php endif; ?>
</section>

<?php if ($error === ''): ?>
<div class="hr-grid hr-grid-4">
  <?= erp_stat('Employees without a shift', (string) count($people)) ?>
  <?= erp_stat('Days missing', (string) $missingDays, 'Employee-days with no shift or rest day') ?>
  <?= erp_stat('Departments', (string) $departmentCount) ?>
  <?= erp_stat('Dates checked', (string) count($dates)) ?>
</div>

<div class="hr-split">
  <section class="hr-card">
    <div class="hr-card-title">By employee <small><a class="hr-link" href="<?= hr_e(app_url('/hr3/shift/assign-shift.php')) ?>">Assign shifts</a></small></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Department</th><th>Position</th><th class="hr-num">Days</th><th>Dates without a schedule</th></tr></thead><tbody>
    <?php foreach ($people as $p): ?>
      <tr>
        <td data-label="Employee"><strong><?= hr_e($name($p)) ?></strong><?= $p['employee_code'] ? '<br><small class="hr-muted">' . hr_e($p['employee_code']) . '</small>' : '' ?></td>
        <td data-label="Department"><?= hr_e($p['department_name'] ?? 'Unassigned') ?></td>
        <td data-label="Position"><?= hr_e($p['position_title'] ?? '—') ?></td>
        <td data-label="Days" class="hr-num"><?= count($p['missing']) ?></td>
        <td data-label="Dates"><?= hr_e(implode(', ', array_map(static fn ($d) => date('M j', strtotime($d)), $p['missing']))) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$people) {
        echo hr_empty(5, 'Everyone has a shift or a rest day on these dates.');
    } ?>
    </tbody></table></div>
  </section>

  <aside class="hr-card">
    <div class="hr-card-title">By date</div>
    <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr><th>Date and who</th><th class="hr-num">Employees</th></tr></thead><tbody>
    <?php foreach ($byDate as $d => $list): ?>
      <tr>
        <td data-label="Date"><strong><?= hr_e(hr_date($d)) ?></strong> <small class="hr-muted"><?= date('l', strtotime($d)) ?></small>
          <br><small><?= hr_e(implode(', ', array_map($name, $list))) ?></small></td>
        <td data-label="Employees" class="hr-num"><?= count($list) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$byDate) {
        echo hr_empty(2, 'No missing days.');
    } ?>
    </tbody></table></div>
  </aside>
</div>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
