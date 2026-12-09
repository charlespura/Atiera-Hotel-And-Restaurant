<?php
/**
 * hr3/shift/assign-shift.php, drawn by app/Http/Controllers/Hr3/Shift/AssignShiftController.php.
 *
 * Values from the controller: $allShifts, $department, $departments, $discord, $discordLink, $draftWeeks, $feedUrl, $icsUrl, $isManager, $keep, $mine, $monday, $monthHolidays, $monthStart, $myLeave, $next, $ownDepartment, $position, $positions, $prev, $published, $shiftLabel, $shifts, $stats, $week.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head($isManager ? 'Roster' : 'My schedule'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Shift and schedule', 'shift'); ?>

<?php if (!empty($discord['discord_id'])): ?>
  <div class="hr-alert hr-alert-success">Discord connected: you receive automatic shift notifications.</div>
<?php else: ?>
  <div class="hr-alert hr-alert-info">Get automatic shift notifications through Discord.
    <a class="hr-link" href="<?= hr_e($discordLink) ?>" target="_blank" rel="noopener noreferrer"><strong>Connect with Discord</strong></a></div>
<?php endif; ?>

<?php if ($isManager): ?>
<div class="hr-grid hr-grid-4">
  <?= erp_stat('Employees', (string) (int) ($stats['employees'] ?? 0), $ownDepartment ? 'In your department' : 'All departments') ?>
  <?= erp_stat('Scheduled today', (string) (int) ($stats['today'] ?? 0), 'No shift today: ' . max(0, (int) ($stats['employees'] ?? 0) - (int) ($stats['today'] ?? 0))) ?>
  <?= erp_stat('Scheduled this week', (string) (int) ($stats['week'] ?? 0), 'No shift this week: ' . max(0, (int) ($stats['employees'] ?? 0) - (int) ($stats['week'] ?? 0))) ?>
  <?= erp_stat('This roster', $department === '' ? '—' : ($published ? 'Published' : 'Draft'), $department === '' ? 'Choose a team' : 'Week of ' . hr_date($monday)) ?>
</div>

<section class="hr-card">
  <div class="hr-card-title">Weekly team roster <small><?= hr_e(hr_date($monday)) ?> – <?= hr_e(hr_date(date('Y-m-d', strtotime("$monday +6 days")))) ?></small></div>
  <form method="get" class="hr-filters">
    <label class="hr-field"><span>Department</span><select name="department" onchange="this.form.submit()" <?= $ownDepartment ? 'disabled' : '' ?>>
      <?= hr_options_map(array_column($departments, 'name', 'department_id'), $department, true, 'Select department…') ?></select></label>
    <label class="hr-field"><span>Position</span><select name="role" onchange="this.form.submit()">
      <?= hr_options_map(array_column($positions, 'title', 'position_id'), $position, true, $positions ? 'Select position…' : 'Choose a department first') ?></select></label>
    <label class="hr-field"><span>Week of</span><input type="date" name="week_start" value="<?= hr_e($monday) ?>" onchange="this.form.submit()"></label>
    <div class="hr-actions">
      <a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self($keep + ['week_start' => date('Y-m-d', strtotime("$monday -7 days"))])) ?>" aria-label="Previous week">‹ Previous</a>
      <a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self($keep)) ?>">This week</a>
      <a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self($keep + ['week_start' => date('Y-m-d', strtotime("$monday +7 days"))])) ?>" aria-label="Next week">Next ›</a>
    </div>
  </form>
  <?php if ($department !== '' && !$published): ?>
    <div class="hr-alert hr-alert-info">Draft: employees see this week once it is published. <a class="hr-link" href="<?= hr_e(app_url('/hr3/shift/publish.php')) ?>">Publish roster</a></div>
  <?php endif; ?>
</section>

<?php if ($week['employees']): ?>
<div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="hr-card-title">Schedule <small>
      <a class="hr-link" href="<?= hr_e(app_url('/hr3/shift/pdfreport.php') . '?' . http_build_query(['department' => $department, 'role' => $position, 'week_start' => $monday])) ?>" target="_blank" rel="noopener">PDF</a></small></div>
    <form method="post" id="rosterForm"><?= hr_csrf_field() ?>
      <input type="hidden" name="department" value="<?= hr_e($department) ?>"><input type="hidden" name="role" value="<?= hr_e($position) ?>"><input type="hidden" name="week_start" value="<?= hr_e($monday) ?>">
      <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr>
        <th style="min-width:180px">Employee</th>
        <?php foreach ($week['days'] as $d): $h = $week['holidays'][$d] ?? null; ?>
          <th style="min-width:150px<?= $h && preg_match('/^#[0-9a-fA-F]{6}$/', (string) $h['color_code']) ? ';border-top:3px solid ' . $h['color_code'] : '' ?>"><?= date('D', strtotime($d)) ?> <?= date('M j', strtotime($d)) ?>
            <?= $h ? '<br><small class="hr-muted">' . hr_e($h['holiday_name']) . ((int) $h['is_paid'] ? '' : ' (unpaid)') . '</small>' : '' ?></th>
        <?php endforeach; ?>
      </tr></thead><tbody>
      <?php foreach ($week['employees'] as $e): $id = (string) $e['employee_id']; ?>
        <tr>
          <td data-label="Employee"><label class="hr-check"><input type="checkbox" name="employees[]" value="<?= hr_e($id) ?>">
            <span><strong><?= hr_e($e['fullname']) ?></strong><?= $e['employee_code'] ? '<br><small class="hr-muted">' . hr_e($e['employee_code']) . '</small>' : '' ?></span></label></td>
          <?php foreach ($week['days'] as $d):
              $value = (string) ($week['cells'][$id][$d] ?? '');
              $locked = roster_locked($week, $id, $d);
              $h = $week['holidays'][$d] ?? null; ?>
            <td data-label="<?= date('D M j', strtotime($d)) ?>">
              <?php if ($locked): ?>
                <span class="hr-badge hr-badge-neutral"><?= !empty($week['leave'][$id][$d]) ? 'On leave' : 'Unpaid holiday' ?></span>
              <?php else: ?>
                <select class="hr-input" name="cell[<?= hr_e($id) ?>][<?= $d ?>]" aria-label="<?= hr_e($e['fullname']) ?> · <?= date('l M j', strtotime($d)) ?>">
                  <option value=""><?= $h ? 'Holiday · Off' : 'Off' ?></option>
                  <option value="rest" <?= $value === 'rest' ? 'selected' : '' ?>>Rest day</option>
                  <?php foreach ($shifts as $s): ?><option value="<?= hr_e($s['shift_id']) ?>" <?= $value === (string) $s['shift_id'] ? 'selected' : '' ?>><?= hr_e($shiftLabel($s)) ?></option><?php endforeach; ?>
                </select>
                <?= !empty($week['restWork'][$id][$d]) ? '<small class="hr-muted">Rest-day work</small>' : '' ?>
              <?php endif; ?>
              <input class="hr-input" name="note[<?= hr_e($id) ?>][<?= $d ?>]" maxlength="500" placeholder="Note" value="<?= hr_e($week['notes'][$id][$d] ?? '') ?>" aria-label="Note for <?= hr_e($e['fullname']) ?> on <?= date('M j', strtotime($d)) ?>" style="margin-top:4px;font-size:12px">
            </td>
          <?php endforeach; ?>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div>
      <div class="hr-actions" style="margin-top:12px"><button class="ui-button ui-button-primary" type="submit" name="action" value="save">Save changes</button>
        <span class="hr-muted">Only changed cells are saved. Each is checked: leave, clock-ins, payroll, rest between shifts.</span></div>
    </form>
  </section>

  <aside class="hr-card">
    <div class="hr-card-title">Quick fill</div>
    <div class="hr-form">
      <label class="hr-field"><span>Value</span><select name="fill_value" form="rosterForm"><option value="">Off / remove shift</option><option value="rest">Rest day</option>
        <?php foreach ($shifts as $s): ?><option value="<?= hr_e($s['shift_id']) ?>"><?= hr_e($shiftLabel($s)) ?></option><?php endforeach; ?></select></label>
      <fieldset class="hr-field"><span>Days</span><div class="hr-actions" style="gap:12px">
        <?php foreach ($week['days'] as $i => $d): ?><label class="hr-check"><input type="checkbox" name="fill_days[]" value="<?= $i ?>" form="rosterForm"> <span><?= date('D', strtotime($d)) ?></span></label><?php endforeach; ?>
      </div></fieldset>
      <p class="hr-muted" style="margin:0">Tick the employees in the grid. Unsaved changes in the grid are not kept.</p>
      <button class="ui-button ui-button-primary" type="submit" form="rosterForm" name="action" value="fill" data-ui-confirm="Fill the ticked cells?" data-ui-confirm-message="The value is saved for the ticked employees on the ticked days." data-ui-confirm-accept="Fill">Apply to ticked</button>
      <hr style="border:0;border-top:1px solid var(--border);margin:4px 0">
      <button class="ui-button ui-button-secondary" type="submit" form="rosterForm" name="action" value="copy" data-ui-confirm="Copy last week into this week?" data-ui-confirm-message="Every editable cell gets last week's value for the same day." data-ui-confirm-accept="Copy week">Copy previous week</button>
    </div>
  </aside>
</div>
<?php elseif ($position !== ''): ?>
  <div class="hr-card"><?= '<p class="hr-muted" style="margin:0">There are no employees in this department and position.</p>' ?></div>
<?php endif; ?>

<?php else: ?>
<section class="hr-card">
  <div class="hr-card-title"><?= date('F Y', strtotime($monthStart)) ?>
    <small class="hr-actions">
      <a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self(['month' => substr($prev, 5), 'year' => substr($prev, 0, 4)])) ?>">‹ Previous</a>
      <a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self(['month' => substr($next, 5), 'year' => substr($next, 0, 4)])) ?>">Next ›</a>
    </small></div>
  <?php if ($draftWeeks): ?>
    <div class="hr-alert hr-alert-info">Not published yet: the week<?= count($draftWeeks) > 1 ? 's' : '' ?> of <?= hr_e(implode(', ', array_map(static fn ($m) => date('M j', strtotime($m)), $draftWeeks))) ?>. Your manager sends your schedule when it is ready.</div>
  <?php endif; ?>
  <div class="hr-actions" style="margin-bottom:12px">
    <a class="ui-button ui-button-primary" href="<?= hr_e($icsUrl) ?>">Download ICS file</a>
    <?php if ($feedUrl): $webcal = preg_replace('/^https?:/', 'webcal:', $feedUrl); ?>
      <a class="ui-button ui-button-secondary" href="<?= hr_e('https://calendar.google.com/calendar/render?cid=' . rawurlencode($webcal)) ?>" target="_blank" rel="noopener noreferrer">Add to Google Calendar</a>
      <a class="ui-button ui-button-secondary" href="<?= hr_e($webcal) ?>">Sync to device</a>
    <?php endif; ?>
  </div>
  <?php if ($feedUrl): ?>
    <details style="margin-bottom:12px">
      <summary class="hr-muted">Your private calendar link</summary>
      <p class="hr-muted">Google Calendar and your phone read your published schedule (last month to two months ahead) from this link and update it by themselves. Anyone who has the link can see your schedule, so do not share it. If you did, reset it.</p>
      <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="reset_calendar_link">
        <input class="ui-input" type="text" readonly value="<?= hr_e($feedUrl) ?>" aria-label="Private calendar link" onfocus="this.select()" style="min-width:320px">
        <button class="ui-button ui-button-secondary" type="submit" onclick="return confirm('Reset your calendar link? Calendars that use the old link stop updating.')">Reset link</button>
      </form>
    </details>
  <?php endif; ?>
  <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr>
    <?php foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $wd): ?><th><?= $wd ?></th><?php endforeach; ?></tr></thead><tbody>
    <?php
      $cells = array_merge(array_fill(0, (int) date('w', strtotime($monthStart)), null), array_map(static fn ($i) => date('Y-m-d', strtotime("$monthStart +$i days")), range(0, (int) date('t', strtotime($monthStart)) - 1)));
foreach (array_chunk(array_pad($cells, (int) ceil(count($cells) / 7) * 7, null), 7) as $row): ?>
      <tr>
      <?php foreach ($row as $d): ?>
        <td style="vertical-align:top;min-width:110px<?= $d === date('Y-m-d') ? ';background:var(--accent-soft)' : '' ?>">
        <?php if ($d !== null):
            $s = $mine[$d] ?? null;
            $h = $monthHolidays[$d] ?? null; ?>
          <strong><?= (int) date('j', strtotime($d)) ?></strong><br>
          <?php if (!empty($myLeave[$d])): ?><span class="hr-badge hr-badge-info">On leave</span>
          <?php elseif ($h && !(int) $h['is_paid']): ?><span class="hr-badge hr-badge-neutral"><?= hr_e($h['holiday_name']) ?> (unpaid)</span>
          <?php elseif ($s && $s['status'] === 'scheduled' && isset($allShifts[$s['shift_id']])): $sh = $allShifts[$s['shift_id']]; ?>
            <span class="hr-badge hr-badge-success"><?= hr_e($sh['shift_code']) ?></span><br><small><?= date('g:i A', strtotime($sh['start_time'])) ?>–<?= date('g:i A', strtotime($sh['end_time'])) ?></small>
            <?= (int) $s['rest_day_work'] ? '<br><small class="hr-muted">Rest-day work</small>' : '' ?>
          <?php elseif ($s && $s['status'] === 'rest_day'): ?><span class="hr-badge hr-badge-neutral">Rest day</span>
          <?php else: ?><small class="hr-muted">Off</small><?php endif; ?>
          <?= $h && (int) $h['is_paid'] ? '<br><small class="hr-muted">' . hr_e($h['holiday_name']) . '</small>' : '' ?>
          <?= $s && $s['notes'] ? '<br><small>' . hr_e($s['notes']) . '</small>' : '' ?>
        <?php endif; ?>
        </td>
      <?php endforeach; ?>
      </tr>
    <?php endforeach; ?>
  </tbody></table></div>
</section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
