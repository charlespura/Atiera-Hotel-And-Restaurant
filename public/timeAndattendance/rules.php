<?php
/**
 * HR3 Attendance rules: the HR3 settings in one place for HR (attendance.correction.approve for everyone).
 * They are the same payroll_settings keys payroll reads (Payroll → Rates and tax table shows them too), so a
 * change here is used at once by the kiosk, timesheets, exceptions, leave and payroll.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr3/roster.php';
hr_require('attendance.correction.approve');
if (hr_scope('attendance.correction.approve') !== 'all') {
    hr_forbidden('Only HR changes the attendance rules.');
}

// key => [group, label, unit, min, max, step]. Labels say what the number does, in the order of the flow.
$rules = [
    'attendance_early_minutes' => ['Clock-in', 'Clock-in opens before the shift', 'minutes', 0, 120, 1],
    'attendance_grace_minutes' => ['Clock-in', 'Grace before a clock-in is late', 'minutes', 0, 30, 1],
    'attendance_clock_out_hours' => ['Clock-in', 'Clock-out accepted until after the shift', 'hours', 1, 12, 1],
    'attendance_kiosk_only' => ['Clock-in', 'Only registered kiosks, once one is registered', '1 = yes, 0 = no', 0, 1, 1],
    'overtime_min_minutes' => ['Overtime', 'Time after the shift counts as overtime from', 'minutes', 0, 120, 1],
    'overtime_requires_approval' => ['Overtime', 'Payroll pays only approved overtime', '1 = yes, 0 = no', 0, 1, 1],
    'min_rest_hours' => ['Schedules', 'Least rest between two shifts', 'hours', 0, 16, 0.5],
    'default_rest_day' => ['Schedules', 'Weekly rest day for dates not scheduled yet', '1 = Monday … 7 = Sunday, 0 = none', 0, 7, 1],
    'attendance_correction_days' => ['Exceptions', 'Corrections can be filed up to', 'days after the work day', 1, 31, 1],
    'attendance_face_review_below' => ['Exceptions', 'Weak face match below', '% (HR checks the photo)', 0, 99, 1],
    'attendance_late_pattern' => ['Exceptions', 'Late pattern: late arrivals in one cut-off', 'times (0 = off)', 0, 15, 1],
    'attendance_absence_pattern' => ['Exceptions', 'Absence pattern: unexcused absences next to a rest day or holiday', 'in one cut-off (0 = off)', 0, 10, 1],
    'absence_deduction' => ['Exceptions', 'Deduct unexcused absences in payroll', '1 = yes, 0 = no', 0, 1, 1],
    'leave_backdate_days' => ['Leave', 'Leave can be filed after it started, up to', 'days', 0, 90, 1],
    'leave_max_off_percent' => ['Leave', 'Warn the approver when more of a department would be off than', '%', 5, 100, 1],
];

if (hr_is_post()) {
    hr_csrf_check();
    $changed = [];
    $current = array_column(hr_all('SELECT setting_key, value FROM payroll_settings'), 'value', 'setting_key');
    foreach ($rules as $key => [, $label, , $min, $max]) {
        $raw = hr_in($key);
        if ($raw === '' || !is_numeric($raw)) {
            continue;
        }
        $value = max($min, min($max, (float) $raw));
        if (!isset($current[$key]) || abs((float) $current[$key] - $value) > 0.0001) {
            hr_exec('INSERT INTO payroll_settings (setting_key, value, label) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$key, $value, 'HR3: ' . $label]);
            $changed[$key] = ['from' => isset($current[$key]) ? (float) $current[$key] : null, 'to' => $value];
        }
    }
    $publishFrom = hr_date_in('roster_publish_from');
    $monday = $publishFrom ? hr3_week_start($publishFrom) : null;
    if ($monday && $monday !== hr3_roster_publish_from()) {
        hr_exec("INSERT INTO erp_settings (setting_key, value, description) VALUES ('roster_publish_from', ?, 'HR3: schedules from this Monday on are seen by staff only after the manager publishes the week')
                 ON DUPLICATE KEY UPDATE value = VALUES(value)", [$monday]);
        $changed['roster_publish_from'] = ['from' => hr3_roster_publish_from(), 'to' => $monday];
    }
    if ($changed) {
        hr_audit('hr3.rules.update', $changed, null, ['description' => 'Changed ' . count($changed) . ' HR3 attendance rule(s)']);
        hr_flash('success', count($changed) . ' rule(s) saved. They apply from now on; closed cut-offs and approved payrolls do not change.');
    } else {
        hr_flash('info', 'Nothing changed.');
    }
    hr_redirect(hr_self());
}

$values = array_column(hr_all('SELECT setting_key, value FROM payroll_settings'), 'value', 'setting_key');
$defaults = ['attendance_early_minutes' => 30, 'attendance_grace_minutes' => 5, 'attendance_clock_out_hours' => 6, 'attendance_kiosk_only' => 1, 'overtime_min_minutes' => 30,
    'overtime_requires_approval' => 0, 'min_rest_hours' => 8, 'default_rest_day' => 7, 'attendance_correction_days' => 7, 'attendance_face_review_below' => 50,
    'attendance_late_pattern' => 3, 'attendance_absence_pattern' => 2, 'absence_deduction' => 1, 'leave_backdate_days' => 30, 'leave_max_off_percent' => 30];
$groups = [];
foreach ($rules as $key => $rule) {
    $groups[$rule[0]][$key] = $rule;
}
$number = static fn ($value): string => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Attendance rules'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Time and Attendance | Attendance rules', 'attendance'); ?>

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
