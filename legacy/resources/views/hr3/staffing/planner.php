<?php
/**
 * hr3/staffing/planner.php, drawn by app/Http/Controllers/Hr3/Staffing/PlannerController.php.
 *
 * Values from the controller: $all, $areas, $departments, $mayPlan, $missing, $pickArea, $pickDate, $plan, $shifts, $start.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Staffing planner'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Shift & Schedule | Staffing planner', 'shift'); ?>

<?php if ($missing): ?><div class="hr-alert hr-alert-warning">Choose the HR department for <?= hr_e(implode(', ', array_column($missing, 0))) ?> in the settings on the right, so the planner can count and suggest staff.</div><?php endif; ?>

<div class="hr-split hr-split-form">
  <div>
    <section class="hr-card">
      <div class="hr-card-title"><span>Staff needed vs scheduled <small>From CORE1 occupancy and arrivals and CORE2 banquets</small></span>
        <form method="get" class="hr-inline-form"><label class="hr-muted">From <input class="hr-input" type="date" name="start" value="<?= hr_e($start) ?>" onchange="this.form.submit()"></label></form></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Day</th><th>Hotel</th><th>Banquets</th>
        <?php foreach ($areas as $key => [$label]): ?><th><?= hr_e($label) ?></th><?php endforeach; ?></tr></thead><tbody>
      <?php foreach ($plan as $date => $day): ?>
        <tr><td data-label="Day"><strong><?= hr_date($date, 'D, M j') ?></strong></td>
          <td data-label="Hotel"><?= (int) $day['in_house'] ?> in house · <?= (int) $day['to_clean'] ?> to clean<br><small class="hr-muted"><?= (int) $day['arrivals'] ?> arrivals · <?= (int) $day['departures'] ?> departures</small></td>
          <td data-label="Banquets"><?= $day['banquets'] ? (int) $day['banquets'] . ' · ' . (int) $day['banquet_guests'] . ' guests' : '—' ?></td>
          <?php foreach ($day['areas'] as $key => $a): ?>
            <td data-label="<?= hr_e($a['label']) ?>"><?= (int) $a['scheduled'] ?> / <?= (int) $a['need'] ?> <?= $a['department_id'] === '' ? '' : ($a['gap'] ? '<span class="hr-badge hr-badge-danger">' . (int) $a['gap'] . ' short</span>' : hr_badge('Ready')) ?>
              <?php if ($a['gap'] && $mayPlan($a['department_id']) && $date >= date('Y-m-d')): ?><br><a class="hr-link" href="<?= hr_e(hr_self(['start' => $start, 'date' => $date, 'area' => $key])) ?>">Fill</a><?php endif; ?></td>
          <?php endforeach; ?></tr>
      <?php endforeach; ?>
      </tbody></table></div>
      <p class="hr-muted">Scheduled / needed. <?= hr_e(implode(' · ', array_map(static fn ($a) => $a[0] . ': ' . $a[2], $areas))) ?>.</p>
    </section>

    <?php if ($pickDate && $pickArea): $area = $areas[$pickArea];
        $department = erp_setting($area[1]);
        $day = $plan[$pickDate]['areas'][$pickArea] ?? null;
        $free = $mayPlan($department) ? wf_free_employees($department, $pickDate) : []; ?>
    <section class="hr-card">
      <div class="hr-card-title"><span><?= hr_e($area[0]) ?> on <?= hr_date($pickDate, 'l, M j') ?></span><small><?= $day ? (int) $day['scheduled'] . ' scheduled of ' . (int) $day['need'] . ' needed' : '' ?> · <?= hr_e($departments[$department] ?? '') ?></small></div>
      <?php if (!$free): ?><p class="hr-muted">Nobody in this department is free that day (everyone is scheduled or on leave).</p><?php else: ?>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="assign"><input type="hidden" name="date" value="<?= hr_e($pickDate) ?>"><input type="hidden" name="area" value="<?= hr_e($pickArea) ?>">
        <label class="hr-field"><span>Shift</span><select name="shift_id" required><?= hr_options_map($shifts, null, true, 'Select shift…') ?></select></label>
        <div class="hr-section-title">Free employees <small class="hr-muted">The first <?= (int) ($day['gap'] ?? 0) ?> are suggested to fill the gap</small></div>
        <?php foreach ($free as $i => $f): ?>
          <label class="hr-check"><input type="checkbox" name="employees[]" value="<?= hr_e($f['employee_id']) ?>" <?= $i < (int) ($day['gap'] ?? 0) ? 'checked' : '' ?>> <?= hr_e($f['name']) ?> <small class="hr-muted"><?= hr_e($f['position'] ?? '') ?></small></label>
        <?php endforeach; ?>
        <button class="ui-button ui-button-primary" type="submit">Assign shifts</button>
      </form>
      <?php endif; ?>
    </section>
    <?php endif; ?>
  </div>
  <aside class="hr-card">
    <div class="hr-card-title">How it works</div>
    <ol class="hr-timeline">
      <li>Rooms to clean = rooms in house the night before (check-outs and stay-overs).</li>
      <li>Front desk needs grow with arrivals; Food &amp; Beverage with confirmed banquet guests.</li>
      <li>Scheduled = HR3 shifts of that department's employees on the day.</li>
      <li>Fill suggests people who are free and not on leave; you choose the shift and confirm.</li>
    </ol>
    <?php if ($all): ?>
      <div class="hr-card-title" style="margin-top:16px">Settings</div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="settings">
        <?php foreach ($areas as [$label, $setting]): ?>
          <label class="hr-field"><span><?= hr_e($label) ?> department</span><select name="<?= hr_e($setting) ?>"><?= hr_department_options(erp_setting($setting)) ?></select></label>
        <?php endforeach; ?>
        <div class="hr-form-row">
          <label class="hr-field"><span>Rooms per attendant</span><input type="number" name="staffing_rooms_per_attendant" min="1" max="40" value="<?= (int) erp_amount_setting('staffing_rooms_per_attendant', 14) ?>"></label>
          <label class="hr-field"><span>Front office per day</span><input type="number" name="staffing_frontoffice_base" min="0" max="20" value="<?= (int) erp_amount_setting('staffing_frontoffice_base', 3) ?>"></label>
        </div>
        <div class="hr-form-row">
          <label class="hr-field"><span>Arrivals per extra agent</span><input type="number" name="staffing_arrivals_per_agent" min="1" max="200" value="<?= (int) erp_amount_setting('staffing_arrivals_per_agent', 20) ?>"></label>
          <label class="hr-field"><span>Restaurant staff per day</span><input type="number" name="staffing_fnb_base" min="0" max="50" value="<?= (int) erp_amount_setting('staffing_fnb_base', 4) ?>"></label>
        </div>
        <label class="hr-field"><span>Banquet guests per server</span><input type="number" name="staffing_guests_per_server" min="1" max="100" value="<?= (int) erp_amount_setting('staffing_guests_per_server', 15) ?>"></label>
        <button class="ui-button ui-button-secondary" type="submit">Save settings</button></form>
    <?php endif; ?>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
