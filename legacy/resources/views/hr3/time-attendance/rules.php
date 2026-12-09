<?php
/**
 * hr3/time-attendance/rules.php, drawn by app/Http/Controllers/Hr3/TimeAttendance/RulesController.php.
 *
 * Values from the controller: $defaults, $groups, $label, $max, $min, $number, $step, $unit, $values.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Attendance rules'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Time & Attendance | Attendance rules', 'attendance'); ?>

<div class="hr-alert hr-alert-info">These rules drive the whole HR3 flow: the kiosk, timesheets, exceptions, leave and what payroll pays. A change applies from now on; closed cut-offs and approved payrolls keep what they had.</div>

<form method="post"><?= hr_csrf_field() ?>
<div class="hr-grid hr-grid-2">
  <?php foreach ($groups as $group => $items): ?>
  <section class="hr-card">
    <div class="hr-card-title"><?= hr_e($group) ?></div>
    <div class="hr-form">
      <?php foreach ($items as $key => [, $label, $unit, $min, $max, $step]): ?>
        <label class="hr-field"><span><?= hr_e($label) ?></span>
          <input type="number" name="<?= hr_e($key) ?>" value="<?= hr_e($number($values[$key] ?? $defaults[$key])) ?>" min="<?= $min ?>" max="<?= $max ?>" step="<?= $step ?>" required>
          <small><?= hr_e($unit) ?></small></label>
      <?php endforeach; ?>
      <?php if ($group === 'Schedules'): ?>
        <label class="hr-field"><span>Rosters must be published from the week of</span>
          <input type="date" name="roster_publish_from" value="<?= hr_e(hr3_roster_publish_from() === '9999-12-31' ? '' : hr3_roster_publish_from()) ?>">
          <small>Earlier weeks are seen by staff without publishing. Later weeks stay drafts until the manager publishes them.</small></label>
      <?php endif; ?>
    </div>
  </section>
  <?php endforeach; ?>
</div>
<p style="margin-top:16px"><button class="ui-button ui-button-primary" type="submit">Save the rules</button></p>
</form>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
