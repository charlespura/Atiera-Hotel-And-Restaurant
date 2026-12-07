<?php
/**
 * hr3/shift/shift-auto-balance.php, drawn by app/Http/Controllers/Hr3/Shift/ShiftAutoBalanceController.php.
 *
 * Values from the controller: $activeShifts, $department, $departmentMap, $ownDepartment, $people, $position, $positionMap, $positions.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Shift auto-balance'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Shift and schedule', 'shift'); ?>

<div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="hr-card-title">Who will be balanced <small>Choose the department and position</small></div>
    <form method="get" class="hr-filters">
      <label class="hr-field"><span>Department</span><select name="department_id" onchange="this.form.submit()" <?= $ownDepartment ? 'disabled' : '' ?>>
        <?= hr_options_map($departmentMap, $department, true, 'Select department…') ?></select></label>
      <label class="hr-field"><span>Position</span><select name="position_id" onchange="this.form.submit()">
        <?= hr_options_map($positionMap, $position, true, $positions ? 'Select position…' : 'No positions') ?></select></label>
      <noscript><button class="ui-button ui-button-secondary" type="submit">Show</button></noscript>
    </form>
    <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr><th>#</th><th>Employee</th><th>Rest day</th></tr></thead><tbody>
    <?php foreach ($people as $i => $p): ?>
      <tr><td data-label="#"><?= $i + 1 ?></td><td data-label="Employee"><?= hr_e($p['first_name'] . ' ' . $p['last_name']) ?></td>
        <td data-label="Rest day"><?= date('l', strtotime('monday this week +' . ($i % 7) . ' days')) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$people) {
        echo hr_empty(3, $position === '' ? 'Choose a department and position to see who will be balanced.' : 'No active employees in this position.');
    } ?>
    </tbody></table></div>
  </section>

  <aside class="hr-card">
    <div class="hr-card-title">Balance the shifts</div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?>
      <input type="hidden" name="department_id" value="<?= hr_e($department) ?>"><input type="hidden" name="position_id" value="<?= hr_e($position) ?>">
      <div class="hr-form-row">
        <label class="hr-field"><span>Start date</span><input type="date" name="start_date" min="<?= date('Y-m-d') ?>" required></label>
        <label class="hr-field"><span>Duration</span><select name="duration_days"><?= hr_options_map(['7' => '1 week', '14' => '2 weeks', '21' => '3 weeks', '30' => '1 month'], '7') ?></select></label>
      </div>
      <fieldset class="hr-field"><span>Shifts to rotate through</span>
        <div class="hr-actions" style="gap:16px">
        <?php foreach ($activeShifts as $sh): ?>
          <label class="hr-check"><input type="checkbox" name="shift_ids[]" value="<?= hr_e($sh['shift_id']) ?>" checked>
            <span><?= hr_e($sh['shift_code'] . ' ' . $sh['name'] . ' (' . substr($sh['start_time'], 0, 5) . '–' . substr($sh['end_time'], 0, 5) . ')') ?></span></label>
        <?php endforeach; ?>
        </div></fieldset>
      <label class="hr-check"><input type="checkbox" name="replace_existing" value="1"> <span>Replace days that are already scheduled (approved leave and days with a clock-in are never changed)</span></label>
      <p class="hr-muted" style="margin:0">Everyone gets one rest day a week (staggered), the same shift for the whole week, and moves to the next shift each week.
        A day with less than 8 hours of rest after the last shift becomes a rest day.</p>
      <button class="ui-button ui-button-primary" type="submit" <?= $people ? '' : 'disabled' ?> data-ui-confirm="Balance <?= count($people) ?> employee(s)?" data-ui-confirm-message="Schedules are written and employees are told about their new shifts." data-ui-confirm-accept="Auto balance">Auto balance shifts</button>
    </form>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
