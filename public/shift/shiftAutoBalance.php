<?php
/**
 * HR3 Shift auto-balance (schedule.manage, department scope). A real rotation, checked by the HR3 schedule rules
 * (app/Support/hr3/time.php):
 *   * every employee gets one rest day a week, staggered so each day keeps about the same number of people;
 *   * each week everyone moves forward one shift (morning -> afternoon -> night), so the chosen shifts get
 *     an even share of the people and nobody changes shift in the middle of a week;
 *   * a day that would leave less than min_rest_hours of rest becomes a rest day instead;
 *   * approved leave, days with a clock-in, approved payroll and (unless "replace" is ticked) days that are
 *     already scheduled are left as they are. Demo and inactive shifts are not offered.
 * Managers balance their own department; HR any department.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
require_once __DIR__ . '/../../app/Support/hr3/notifications.php'; // schedule change messages
require_once __DIR__ . '/../../app/Support/hr3/time.php';
if (!hr_scope_at_least('schedule.manage', 'department')) {
    hr_forbidden();
}

$ownDepartment = hr_scope('schedule.manage') === 'department';
$userDepartment = (string) ($_SESSION['department_id'] ?? (hr_me()['department_id'] ?? ''));
$activeShifts = hr_all("SELECT * FROM shifts WHERE is_active = 1 AND shift_id NOT LIKE 'shift-%' ORDER BY is_overnight, start_time");
$staff = static fn (string $department, string $position): array => $department !== '' && $position !== ''
    ? hr_all('SELECT employee_id, first_name, last_name FROM employees WHERE department_id = ? AND position_id = ? AND status = 1 ORDER BY first_name, last_name', [$department, $position])
    : [];

if (hr_is_post()) {
    hr_csrf_check();
    $department_id = $ownDepartment ? $userDepartment : hr_in('department_id'); // managers balance their own department only
    $position_id   = hr_in('position_id');
    $start_date    = hr_in('start_date');
    $duration_days = max(0, min(31, (int) hr_in('duration_days')));
    $replace       = hr_in('replace_existing') !== '';
    $chosen        = array_values(array_filter($activeShifts, static fn ($sh) => in_array($sh['shift_id'], (array) ($_POST['shift_ids'] ?? []), true)));
    $back = hr_self(['department_id' => $department_id ?: null, 'position_id' => $position_id ?: null]);

    if (!$department_id || !$position_id || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date) || !$duration_days || !$chosen) {
        hr_flash('danger', 'Please choose the department, position, start date, number of days and at least one shift.');
        hr_redirect($back);
    }
    if ($start_date < date('Y-m-d')) {
        hr_flash('danger', 'Auto-balance plans from today forward. Past schedules are corrected by HR one day at a time.');
        hr_redirect($back);
    }
    $employees = $staff($department_id, $position_id);
    if (!$employees) {
        hr_flash('danger', 'No employees found for this department and position.');
        hr_redirect($back);
    }
    $k = count($chosen);
    $firstMonday = strtotime('monday this week', strtotime($start_date));
    $counts = ['shift' => 0, 'rest' => 0, 'kept' => 0, 'skipped' => 0];
    $reasons = [];

    foreach ($employees as $index => $emp) {
        $emp_id = $emp['employee_id'];
        $restWeekday = ($index % 7) + 1; // 1 = Monday ... 7 = Sunday, staggered
        $existing = hr3_schedule_rows($emp_id, $start_date, date('Y-m-d', strtotime("$start_date +" . ($duration_days - 1) . ' days')));
        for ($i = 0; $i < $duration_days; $i++) {
            $date = date('Y-m-d', strtotime("$start_date +$i days"));
            if (!$replace && hr3_day_kind($existing[$date] ?? null) !== 'none') {
                $counts['kept']++;
                continue;
            }
            $week = intdiv((int) ((strtotime($date) - $firstMonday) / 86400), 7);
            $shift = $chosen[($index + $week) % $k];
            $value = (int) date('N', strtotime($date)) === $restWeekday ? 'rest' : $shift['shift_id'];
            $saved = hr3_schedule_save($emp_id, $date, $value);
            if (!$saved['saved'] && $value !== 'rest') {
                // Too little rest after the previous shift (a change of shift at the week boundary): rest day instead.
                $restError = (bool) array_filter($saved['errors'], static fn ($e) => strpos($e, 'of rest') !== false);
                $saved = $restError ? hr3_schedule_save($emp_id, $date, 'rest') : $saved;
                $value = 'rest';
            }
            if (!$saved['saved']) {
                $counts['skipped']++;
                $reasons[$saved['errors'][0] ?? 'Skipped'] = true;
                continue;
            }
            hr3_schedule_changed($emp_id, $date); // one message per employee and week
            if ($value === 'rest') {
                $counts['rest']++;
                continue;
            }
            $counts['shift']++;
        }
    }


    // Employees hear about their new shifts through the schedule notifications (bell, email, Discord by the cron).
    app_audit('shift.autobalance', ['description' => "Auto-balanced $duration_days day(s) from $start_date", 'details' => ['department_id' => $department_id, 'position_id' => $position_id] + $counts]);
    hr_flash($counts['skipped'] && !$counts['shift'] ? 'danger' : 'success', "Auto-balance done from $start_date for $duration_days days: {$counts['shift']} shift(s), {$counts['rest']} rest day(s)"
        . ($counts['kept'] ? ", {$counts['kept']} day(s) already scheduled kept" : '')
        . ($counts['skipped'] ? ", {$counts['skipped']} skipped (" . implode(' ', array_keys($reasons)) . ')' : '') . '.');
    hr_redirect($back);
}

$departments = $ownDepartment ? hr_all('SELECT department_id, name FROM departments WHERE department_id = ?', [$userDepartment]) : hr_all('SELECT department_id, name FROM departments ORDER BY name');
$department = $ownDepartment ? $userDepartment : hr_get('department_id');
$positions = $department !== '' ? hr_all('SELECT DISTINCT p.position_id, p.title FROM positions p JOIN employees e ON e.position_id = p.position_id
                                           WHERE e.department_id = ? AND e.status = 1 ORDER BY p.title', [$department]) : [];
$position = in_array(hr_get('position_id'), array_column($positions, 'position_id'), true) ? hr_get('position_id') : '';
$people = $staff($department, $position);
$departmentMap = array_column($departments, 'name', 'department_id');
$positionMap = array_column($positions, 'title', 'position_id');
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
