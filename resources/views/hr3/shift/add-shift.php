<?php
/**
 * hr3/shift/add-shift.php, drawn by app/Http/Controllers/Hr3/Shift/AddShiftController.php.
 *
 * Values from the controller: $active, $canEdit, $editing, $shiftDefaults, $shiftValues, $shifts, $time.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Shifts'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Shift and schedule', 'shift'); ?>

<div class="hr-grid hr-grid-3">
  <?= erp_stat('Shifts', (string) count($shifts)) ?>
  <?= erp_stat('Active', (string) $active) ?>
  <?= erp_stat('Switched off', (string) (count($shifts) - $active)) ?>
</div>

<div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="flex items-center justify-between gap-4"><div class="hr-card-title">All shifts<?php if (!$canEdit): ?> <small>Only HR changes shifts</small><?php endif; ?></div>
      <?php if ($canEdit): ?><a class="ui-button ui-button-primary" href="<?= hr_e(hr_self(['edit' => 'new'])) ?>"<?= hr_edit_attrs('shiftModal', 'Add shift', $shiftValues($shiftDefaults)) ?>>Add shift</a><?php endif; ?></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Code</th><th>Name</th><th>Time</th><th class="hr-num">Break</th><th>Overnight</th><th>Status</th><th class="hr-num">Schedules</th><th></th></tr></thead><tbody>
    <?php foreach ($shifts as $s): $on = (int) $s['is_active']; ?>
      <tr>
        <td data-label="Code"><?= $canEdit ? '<a class="hr-link" href="' . hr_e(hr_self(['edit' => $s['shift_id']])) . '"' . hr_edit_attrs('shiftModal', 'Edit shift: ' . $s['shift_code'], $shiftValues($s)) . '><strong>' . hr_e($s['shift_code']) . '</strong></a>' : '<strong>' . hr_e($s['shift_code']) . '</strong>' ?></td>
        <td data-label="Name"><?= hr_e($s['name']) ?></td>
        <td data-label="Time"><?= $time($s['start_time']) ?> – <?= $time($s['end_time']) ?></td>
        <td data-label="Break" class="hr-num"><?= (int) $s['break_minutes'] ?> min</td>
        <td data-label="Overnight"><?= (int) $s['is_overnight'] ? 'Yes' : 'No' ?></td>
        <td data-label="Status"><?= hr_badge($on ? 'Active' : 'Inactive') ?></td>
        <td data-label="Schedules" class="hr-num"><?= number_format((int) $s['used']) ?></td>
        <td data-label=""><?php if ($canEdit): ?>
          <div class="hr-actions">
            <a class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" aria-label="Edit <?= hr_e($s['shift_code']) ?>" title="Edit <?= hr_e($s['shift_code']) ?>" href="<?= hr_e(hr_self(['edit' => $s['shift_id']])) ?>"<?= hr_edit_attrs('shiftModal', 'Edit shift: ' . $s['shift_code'], $shiftValues($s)) ?>></a>
            <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="toggle_active"><input type="hidden" name="shift_id" value="<?= hr_e($s['shift_id']) ?>">
              <button class="ui-action <?= $on ? 'ui-action-reject' : 'ui-action-approve' ?>" type="submit"><?= $on ? 'Switch off' : 'Switch on' ?></button></form>
            <?php if (!(int) $s['used']): ?>
            <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="shift_id" value="<?= hr_e($s['shift_id']) ?>">
              <button class="ui-action ui-action-delete" type="submit" data-ui-confirm="Delete shift <?= hr_e($s['shift_code']) ?>?" data-ui-confirm-message="The shift will be permanently deleted." data-ui-confirm-accept="Delete">Delete</button></form>
            <?php endif; ?>
          </div>
        <?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$shifts) {
        echo hr_empty(8, 'No shifts yet.');
    } ?>
    </tbody></table></div>
  </section>

  <?php if ($canEdit): ?>
  <aside class="hr-card">
      <div class="hr-card-title">How shifts work</div>
      <ol class="hr-timeline">
        <li>Shifts are assigned to employees in <strong>Assign shift</strong>.</li>
        <li>A shift's times are used for late, undertime and overtime, so they can't change once it was worked.</li>
        <li>Switch a shift <strong>off</strong> to stop offering it; its history stays.</li>
      </ol>
  </aside>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
<?php if ($canEdit): $s = $editing ?: $shiftDefaults; ?>
<?php hr_edit_modal_open('shiftModal', $editing ? 'Edit shift: ' . $editing['shift_code'] : 'Add shift', $editing !== null); ?>
<form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="shift_id" value="<?= hr_e($s['shift_id'] ?? '') ?>">
  <div class="hr-form-row">
    <label class="hr-field"><span>Shift code</span><input name="shift_code" required maxlength="32" value="<?= hr_e($s['shift_code'] ?? '') ?>"></label>
    <label class="hr-field"><span>Shift name</span><input name="name" required maxlength="64" value="<?= hr_e($s['name'] ?? '') ?>"></label>
  </div>
  <div class="hr-form-row">
    <label class="hr-field"><span>Start time</span><input type="time" name="start_time" required value="<?= hr_e(substr((string) ($s['start_time'] ?? ''), 0, 5)) ?>"></label>
    <label class="hr-field"><span>End time</span><input type="time" name="end_time" required value="<?= hr_e(substr((string) ($s['end_time'] ?? ''), 0, 5)) ?>"></label>
  </div>
  <label class="hr-field"><span>Break (minutes)</span><input type="number" name="break_minutes" min="0" value="<?= (int) $s['break_minutes'] ?>"></label>
  <label class="hr-check"><input type="checkbox" name="is_overnight" value="1" <?= (int) $s['is_overnight'] ? 'checked' : '' ?>> <span>Overnight shift (ends the next day)</span></label>
  <div class="hr-alert hr-alert-info" data-edit-show="used"<?= $editing && (int) $editing['used'] ? '' : ' hidden' ?>>If this shift was already worked, only its code and name can change.</div>
  <?= hr_edit_modal_footer(hr_self(), 'Save shift') ?>
</form>
<?php hr_edit_modal_close(); endif; ?>
</body>
</html>
