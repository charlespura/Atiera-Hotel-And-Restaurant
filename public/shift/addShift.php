<?php
/**
 * HR3 Shifts (schedule.manage, department scope, can look). Shifts are company-wide: only HR (schedule.manage for
 * all departments) adds, changes, switches off or deletes them.
 *   Times of a shift already worked (a schedule on a past date) never change: the late, undertime and overtime of
 *   those days were worked out with them. Rename it, or switch it off and create a new shift for the new times.
 *   A switched-off shift keeps its history but is not offered for new schedules.
 *   A shift assigned to employees is never deleted.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
require_once APP_ROOT . '/app/Support/fin.php';
if (!hr_scope_at_least('schedule.manage', 'department')) {
    hr_forbidden();
}
$canEdit = hr_scope('schedule.manage') === 'all';

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $id = hr_in('shift_id');
    if (!$canEdit) {
        hr_flash('danger', 'Only HR can change shifts.');
        hr_redirect(hr_self());
    }
    $current = $id !== '' ? hr_one('SELECT * FROM shifts WHERE shift_id = ?', [$id]) : null;

    if ($action === 'save') {
        $row = [
            'shift_code' => mb_substr(hr_in('shift_code'), 0, 32),
            'name' => mb_substr(hr_in('name'), 0, 64),
            'start_time' => hr_in('start_time'),
            'end_time' => hr_in('end_time'),
            'break_minutes' => max(0, (int) hr_in('break_minutes', '0')),
            'is_overnight' => hr_in('is_overnight') !== '' ? 1 : 0,
        ];
        $back = hr_self(['edit' => $current ? $id : 'new']);
        $time = '/^\d{2}:\d{2}(:\d{2})?$/';
        if ($row['shift_code'] === '' || $row['name'] === '' || !preg_match($time, $row['start_time']) || !preg_match($time, $row['end_time'])) {
            hr_flash('danger', 'Please fill in all required fields.');
            hr_redirect($back);
        }
        if (hr_val('SELECT 1 FROM shifts WHERE shift_code = ? AND shift_id <> ?', [$row['shift_code'], $id])) {
            hr_flash('danger', 'Another shift already uses the code ' . $row['shift_code'] . '.');
            hr_redirect($back);
        }
        if ($current) {
            $timesChange = substr((string) $current['start_time'], 0, 5) !== substr($row['start_time'], 0, 5)
                || substr((string) $current['end_time'], 0, 5) !== substr($row['end_time'], 0, 5)
                || (int) $current['break_minutes'] !== $row['break_minutes'] || (int) $current['is_overnight'] !== $row['is_overnight'];
            if ($timesChange && hr_val('SELECT 1 FROM employee_schedules WHERE shift_id = ? AND work_date < CURDATE() LIMIT 1', [$id])) {
                hr_flash('warning', 'This shift was already worked, so its times cannot change (past late and overtime used them). '
                    . 'Create a new shift with the new times and assign it from now on; switch this one off.');
                hr_redirect($back);
            }
            hr_exec('UPDATE shifts SET shift_code = ?, name = ?, start_time = ?, end_time = ?, break_minutes = ?, is_overnight = ? WHERE shift_id = ?', [...array_values($row), $id]);
            app_audit('schedule.shift.update', ['description' => 'Changed the shift ' . $row['shift_code'], 'details' => ['shift_id' => $id],
                'before' => array_intersect_key($current, $row), 'after' => $row]);
            hr_flash('success', 'Shift updated.');
        } else {
            $id = bin2hex(random_bytes(16));
            hr_exec('INSERT INTO shifts (shift_id, shift_code, name, start_time, end_time, break_minutes, is_overnight) VALUES (?, ?, ?, ?, ?, ?, ?)', [$id, ...array_values($row)]);
            app_audit('schedule.shift.create', ['description' => 'Added the shift ' . $row['shift_code'], 'details' => ['shift_id' => $id]]);
            hr_flash('success', 'Shift added.');
        }
    }

    if ($action === 'toggle_active' && $current) {
        $on = (int) $current['is_active'] ? 0 : 1;
        hr_exec('UPDATE shifts SET is_active = ? WHERE shift_id = ?', [$on, $id]);
        hr_audit('schedule.shift.' . ($on ? 'on' : 'off'), ['description' => 'Switched the shift ' . $current['shift_code'] . ($on ? ' on' : ' off'), 'details' => ['shift_id' => $id]]);
        hr_flash('success', 'Shift switched ' . ($on ? 'on' : 'off') . '.');
    }

    if ($action === 'delete') {
        if (!$current) {
            hr_flash('danger', 'Shift not found.');
        } elseif ((int) hr_val('SELECT COUNT(*) FROM employee_schedules WHERE shift_id = ?', [$id]) > 0) {
            hr_flash('warning', 'Cannot delete shift. This shift is already assigned to employees; switch it off instead.');
        } else {
            hr_exec('DELETE FROM shifts WHERE shift_id = ?', [$id]);
            app_audit('schedule.shift.delete', ['description' => 'Deleted the shift ' . $current['shift_code'], 'details' => ['shift_id' => $id]]);
            hr_flash('success', 'Shift deleted.');
        }
    }
    hr_redirect(hr_self());
}

$shifts = hr_all('SELECT s.*, (SELECT COUNT(*) FROM employee_schedules es WHERE es.shift_id = s.shift_id) AS used FROM shifts s ORDER BY s.start_time');
$edit = hr_get('edit');
$editing = $canEdit && $edit !== '' ? ($edit === 'new' ? [] : (array_values(array_filter($shifts, static fn ($s) => $s['shift_id'] === $edit))[0] ?? null)) : null;
$time = static fn ($t): string => $t ? date('g:i A', strtotime((string) $t)) : '—';
$active = count(array_filter($shifts, static fn ($s) => (int) $s['is_active']));
// Values for the edit modal (hr_edit_attrs).
$shiftDefaults = ['break_minutes' => 0, 'is_overnight' => 0];
$shiftValues = static fn (array $s): array => ['shift_id' => $s['shift_id'] ?? '', 'shift_code' => $s['shift_code'] ?? '', 'name' => $s['name'] ?? '',
    'start_time' => substr((string) ($s['start_time'] ?? ''), 0, 5), 'end_time' => substr((string) ($s['end_time'] ?? ''), 0, 5),
    'break_minutes' => (int) $s['break_minutes'], 'is_overnight' => (int) $s['is_overnight'], '__show' => (int) ($s['used'] ?? 0) ? ['used'] : []];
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
