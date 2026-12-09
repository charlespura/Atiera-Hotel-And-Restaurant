<?php
/**
 * core1/hotel/housekeeping.php, drawn by app/Http/Controllers/Core1/Hotel/HousekeepingController.php.
 *
 * Values from the controller: $attendants, $canManage, $date, $me, $roomOptions, $tab, $tabs, $tasks.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Housekeeping | ' . $tabs[$tab][0]); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Housekeeping | ' . $tabs[$tab][0], 'core1_housekeeping'); ?>

<div class="<?= $tab === 'plan' ? '' : 'hr-split hr-split-form' ?>">
  <section class="hr-card">
    <div class="hr-card-title"><span>Housekeeping</span>
      <form method="get" class="hr-inline-form"><input type="hidden" name="tab" value="<?= hr_e($tab) ?>"><label class="hr-muted">Day <input class="hr-input" type="date" name="date" value="<?= hr_e($date) ?>" onchange="this.form.submit()"></label></form></div>
    <?php if ($tab === 'plan'): ?>
      <div class="hr-card-title">Plan a task</div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="task_create"><input type="hidden" name="tab" value="plan"><input type="hidden" name="date" value="<?= hr_e($date) ?>">
        <label class="hr-field"><span>Room</span><select name="room_id" required><?= $roomOptions ?></select></label>
        <label class="hr-field"><span>Task<?php if (hr_scope('housekeeping.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/shared/settings/configurable-types.php?group=housekeeping_task')) ?>">Manage types</a><?php endif; ?></span><select name="kind"><?= hr_options(hr_configurable_type_values('housekeeping_task'), 'Deep clean') ?></select></label>
        <label class="hr-field"><span>Notes</span><input name="notes" maxlength="255"></label>
        <button class="ui-button ui-button-primary" type="submit">Add for <?= hr_date($date, 'M j') ?></button></form>
    <?php elseif ($tab === 'rooms'):
        $rooms = hr_all("SELECT rm.*, t.code, (SELECT 1 FROM hotel_reservations r WHERE r.room_id = rm.room_id AND r.status = 'Checked in' LIMIT 1) AS occupied
                           FROM hotel_rooms rm JOIN hotel_room_types t ON t.type_id = rm.type_id WHERE rm.is_active = 1 ORDER BY rm.floor, rm.room_no"); ?>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Room</th><th>Occupied</th><th>Status</th><th>Change</th></tr></thead><tbody>
      <?php foreach ($rooms as $r): ?>
        <tr><td data-label="Room"><strong><?= hr_e($r['room_no']) ?></strong> <small class="hr-muted"><?= hr_e($r['code']) ?> · floor <?= (int) $r['floor'] ?></small></td>
          <td data-label="Occupied"><?= $r['occupied'] ? 'Yes' : 'No' ?></td>
          <td data-label="Status"><?= hr_badge($r['housekeeping_status']) ?><?= $r['status_note'] ? '<br><small class="hr-muted">' . hr_e($r['status_note']) . '</small>' : '' ?></td>
          <td data-label="Change"><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="room_status"><input type="hidden" name="tab" value="rooms"><input type="hidden" name="room_id" value="<?= hr_e($r['room_id']) ?>">
            <select class="hr-input" name="status" aria-label="Status"><?= hr_options(['Inspected', 'Clean', 'Dirty', 'Out of order'], $r['housekeeping_status']) ?></select>
            <input class="hr-input" name="note" maxlength="255" placeholder="Reason if out of order" aria-label="Reason">
            <button class="ui-action" type="submit">Save</button></form></td></tr>
      <?php endforeach; ?>
      <?php if (!$rooms) {
          echo hr_empty(4, 'No rooms yet.');
      } ?>
      </tbody></table></div>
    <?php else: ?>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Room</th><th>Task</th><th>Attendant</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($tasks as $k): $mine = $k['employee_id'] === $me['employee_id']; ?>
        <tr><td data-label="Room"><strong><?= hr_e($k['room_no']) ?></strong> <small class="hr-muted"><?= hr_e($k['code']) ?></small>
              <?= $k['arrival_today'] ? '<br>' . hr_badge('Due') . ' <small>guest arriving today</small>' : '' ?><?= $k['guest'] ? '<br><small class="hr-muted">In house: ' . hr_e($k['guest']) . '</small>' : '' ?></td>
          <td data-label="Task"><?= hr_e($k['kind']) ?><?= $k['notes'] ? '<br><small class="hr-muted">' . hr_e($k['notes']) . '</small>' : '' ?></td>
          <td data-label="Attendant"><?php if ($canManage && in_array($k['status'], ['Pending', 'In progress'], true)): ?>
              <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="assign"><input type="hidden" name="task_id" value="<?= hr_e($k['task_id']) ?>">
                <select class="hr-input" name="employee_id" onchange="this.form.submit()" aria-label="Attendant"><?= wf_options($attendants, $date . ' 07:00:00', $date . ' 17:00:00', $k['employee_id'], 'Unassigned') ?></select></form>
            <?php else: ?><?= hr_e($k['attendant'] ?? '—') ?><?php endif; ?></td>
          <td data-label="Status"><?= hr_badge($k['status']) ?></td>
          <td data-label=""><form method="post" class="hr-inline-form" style="flex-wrap:wrap"><?= hr_csrf_field() ?><input type="hidden" name="task_id" value="<?= hr_e($k['task_id']) ?>">
            <?php if ($k['status'] === 'Pending' && ($mine || $canManage)): ?><button class="ui-action" name="action" value="start">Start</button><?php endif; ?>
            <?php if (in_array($k['status'], ['Pending', 'In progress'], true) && ($mine || $canManage)): ?><input class="hr-input" name="notes" maxlength="255" placeholder="Notes" aria-label="Notes" style="width:120px"><button class="ui-action ui-action-approve" name="action" value="done">Done</button><?php endif; ?>
            <?php if (in_array($k['status'], ['In progress', 'Done'], true) && ($mine || $canManage) && hr_can('lostfound.report')): ?><a class="ui-action" href="<?= hr_e(app_url('/core1/hotel/lost-found.php?tab=report&room_id=' . rawurlencode($k['room_id']))) ?>" title="Log an item left in this room (Lost &amp; Found)">Found item</a><?php endif; ?>
            <?php if ($k['status'] === 'Done' && $canManage): ?><input type="hidden" name="action" value="inspect"><select class="hr-input" name="result" aria-label="Inspection"><?= hr_options_map(['ok' => 'Passed', 'redo' => 'Redo'], 'ok') ?></select><input class="hr-input" name="notes" maxlength="240" placeholder="What to redo" aria-label="Redo notes" style="width:120px"><button class="ui-action ui-action-approve" type="submit">Inspect</button><?php endif; ?>
          </form></td></tr>
      <?php endforeach; ?>
      <?php if (!$tasks) {
          echo hr_empty(5, $canManage ? 'No tasks for this day. Check-outs create them automatically; the night audit plans stay-over cleaning.' : 'No rooms assigned to you for this day.');
      } ?>
      </tbody></table></div>
    <?php endif; ?>
  </section>
  <?php if ($tab === 'tasks'): ?>
  <aside class="hr-card">
    <div class="hr-card-title">Report a room problem</div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="report">
      <label class="hr-field"><span>Room</span><select name="room_id" required><?= $roomOptions ?></select></label>
      <label class="hr-field"><span>Problem</span><textarea name="issue" rows="2" maxlength="500" required placeholder="Leaking faucet, TV not working…"></textarea></label>
      <label class="hr-field"><span>Priority</span><select name="priority"><?= hr_options(['Low', 'Medium', 'High', 'Urgent'], 'Medium') ?></select></label>
      <button class="ui-button ui-button-secondary" type="submit">Send to maintenance (LOG1)</button></form>
    <?php if (hr_can('lostfound.report')): ?><p style="margin-top:16px"><a class="hr-link" href="<?= hr_e(app_url('/core1/hotel/lost-found.php?tab=report&area=Room')) ?>">Found something a guest left? Log it in Lost &amp; Found</a></p><?php endif; ?>
    <?php if (hr_can('inventory.request')): ?><p style="margin-top:16px"><a class="hr-link" href="<?= hr_e(app_url('/log1/logistics/inventory.php?tab=requests')) ?>">Request amenities and linen from the storeroom (LOG1)</a></p><?php endif; ?>
  </aside>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
