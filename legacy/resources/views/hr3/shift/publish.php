<?php
/**
 * hr3/shift/publish.php, drawn by app/Http/Controllers/Hr3/Shift/PublishController.php.
 *
 * Values from the controller: $dates, $departmentId, $departments, $monday, $needsPublishing, $publication, $publishFrom, $sunday, $upcoming, $week.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Publish roster'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Shift & Schedule | Publish roster', 'shift'); ?>

<section class="hr-card">
  <form method="get" class="hr-filters">
    <label class="hr-field"><span>Department</span><select name="department" onchange="this.form.submit()">
      <?php foreach ($departments as $d): ?><option value="<?= hr_e($d['department_id']) ?>" <?= $departmentId === $d['department_id'] ? 'selected' : '' ?>><?= hr_e($d['name']) ?></option><?php endforeach; ?></select></label>
    <label class="hr-field"><span>Week of</span><input type="date" name="week" value="<?= hr_e($monday) ?>" onchange="this.form.submit()"></label>
  </form>
  <div class="hr-actions" style="margin-top:12px">
    <?php foreach ($upcoming as $u): ?>
      <a class="ui-action<?= $u['monday'] === $monday ? ' is-active' : '' ?>" href="<?= hr_e(hr_self(['department' => $departmentId, 'week' => $u['monday']])) ?>">
        <?= hr_e(date('M j', strtotime($u['monday']))) ?> · <?= $u['publication'] ? 'Published' : ($u['published'] ? 'Visible' : 'Draft') ?></a>
    <?php endforeach; ?>
  </div>
</section>

<div class="hr-grid hr-grid-4">
  <div class="hr-stat"><div class="hr-stat-label">Week</div><div class="hr-stat-value" style="font-size:22px"><?= hr_e(date('M j', strtotime($monday)) . ' – ' . date('M j', strtotime($sunday))) ?></div><div class="hr-stat-note"><?= count($week['people']) === 1 ? '1 person' : count($week['people']) . ' people' ?> in the department</div></div>
  <div class="hr-stat"><div class="hr-stat-label">Status</div><div class="hr-stat-value" style="font-size:22px"><?= $publication ? 'Published' : ($needsPublishing ? 'Draft' : 'Visible') ?></div>
    <div class="hr-stat-note"><?= $publication ? 'By ' . hr_e($publication['published_by_name'] ?? 'a manager') . ', ' . hr_e(hr_datetime($publication['published_at'])) . ' · ' . (int) $publication['people_notified'] . ' told'
        : ($needsPublishing ? 'Staff do not see this week yet' : 'Made before publishing started') ?></div></div>
  <div class="hr-stat"><div class="hr-stat-label">Shifts</div><div class="hr-stat-value"><?= (int) $week['shifts'] ?></div><div class="hr-stat-note"><?= (int) $week['rest_days'] ?> rest day(s) set</div></div>
  <div class="hr-stat"><div class="hr-stat-label">No schedule</div><div class="hr-stat-value"><?= count($week['no_schedule']) ?></div><div class="hr-stat-note">People with nothing that week</div></div>
</div>

<?php if ($week['no_schedule']): ?>
  <div class="hr-alert hr-alert-warning"><?= count($week['no_schedule']) ?> employee(s) have nothing scheduled this week: <?= hr_e(implode(', ', array_slice($week['no_schedule'], 0, 8))) ?><?= count($week['no_schedule']) > 8 ? '…' : '' ?>.
    <a class="hr-link" href="<?= hr_e(app_url('/hr3/shift/no-shift.php')) ?>">Assign them</a> or give rest days.</div>
<?php endif; ?>
<?php if ($week['gaps']): ?>
  <div class="hr-alert hr-alert-warning">The staffing planner needs more people on
    <?= hr_e(implode('; ', array_map(static fn (string $date, array $gaps): string => date('D M j', strtotime($date)) . ': ' . implode(', ', array_map(static fn (array $g): string => "$g[0] $g[2] of $g[1]", $gaps)), array_keys($week['gaps']), $week['gaps']))) ?>.
    <a class="hr-link" href="<?= hr_e(app_url('/hr3/staffing/planner.php?start=' . $monday)) ?>">Open the planner</a></div>
<?php endif; ?>

<section class="hr-card">
  <div class="hr-card-title"><span>The week <small>Shift codes, rest days and approved leave</small></span>
    <a class="hr-link" data-ui-action="edit" href="<?= hr_e(app_url('/hr3/shift/assign-shift.php')) ?>">Edit on the roster board</a></div>
  <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th>
    <?php foreach ($dates as $d): ?><th><?= hr_e(date('D j', strtotime($d))) ?></th><?php endforeach; ?></tr></thead><tbody>
  <?php foreach ($week['people'] as $p): ?>
    <tr><td data-label="Employee"><strong><?= hr_e($p['name']) ?></strong><br><small class="hr-muted"><?= hr_e($p['position'] ?? '') ?></small></td>
      <?php foreach ($dates as $d): $v = $p['days'][$d] ?? ''; ?>
        <td data-label="<?= hr_e(date('D j', strtotime($d))) ?>"><?= $v === '' ? '<span class="hr-muted">—</span>' : ($v === 'Rest' ? '<span class="hr-badge hr-badge-neutral">Rest</span>' : ($v === 'Leave' ? '<span class="hr-badge hr-badge-info">Leave</span>' : '<strong>' . hr_e($v) . '</strong>')) ?></td>
      <?php endforeach; ?></tr>
  <?php endforeach; ?>
  <?php if (!$week['people']) {
      echo hr_empty(8, 'No active employees in this department.');
  } ?>
  </tbody></table></div>
</section>

<section class="hr-card">
  <?php if ($publication): ?>
    <p>This week is published. Any change now sends the employee their updated week at once; staff ask for changes with <a class="hr-link" href="<?= hr_e(app_url('/hr3/shift/req-shift.php')) ?>">shift requests</a>.</p>
  <?php elseif (!$needsPublishing): ?>
    <p class="hr-muted">Staff already see this week: rosters are published from the week of <?= hr_e(hr_date($publishFrom)) ?> (Attendance rules).</p>
  <?php elseif ($sunday < date('Y-m-d')): ?>
    <p class="hr-muted">This week is over.</p>
  <?php else: ?>
    <form method="post" class="hr-actions"><?= hr_csrf_field() ?><input type="hidden" name="action" value="publish">
      <input type="hidden" name="department" value="<?= hr_e($departmentId) ?>"><input type="hidden" name="week" value="<?= hr_e($monday) ?>">
      <button class="ui-button ui-button-primary" type="submit" <?= $week['shifts'] === 0 ? 'disabled' : '' ?>
        data-ui-confirm="Publish this week? Each employee gets their schedule now." data-ui-confirm-accept="Publish">Publish the week</button>
      <span class="hr-muted">Staff see the week and each person gets one message with their shifts. Until then, changes send nothing.</span>
    </form>
  <?php endif; ?>
</section>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
