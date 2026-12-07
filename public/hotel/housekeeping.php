<?php
/**
 * CORE1 Housekeeping.
 *   housekeeping.view (own): a room attendant sees and finishes the rooms assigned to them.
 *   housekeeping.manage:     plan and assign tasks, inspect finished rooms, set rooms out of order
 *                            (they stop being sold) and back in service.
 * Room status: check-out → Dirty → cleaned (Clean) → inspected (Inspected, ready to sell). Problems in a room
 * become LOG1 maintenance work orders; amenities and linen are requested from the LOG1 storerooms.
 * HR3: an attendant on approved leave that day cannot be assigned; one with no shift gets a warning.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/workforce.php'; // CORE1 helpers + HR3 leave and shift check
hr_require_any('housekeeping.view', 'housekeeping.manage');

$me = hr_me();
$canManage = hr_can('housekeeping.manage');
$date = hr_date_in('date') ?: date('Y-m-d');

function hk_task(string $id): ?array
{
    return hr_one('SELECT k.*, rm.room_no, rm.housekeeping_status FROM hotel_hk_tasks k JOIN hotel_rooms rm ON rm.room_id = k.room_id WHERE k.task_id = ?', [$id]);
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = ['date' => $date, 'tab' => hr_in('tab') ?: 'tasks'];
    try {
        if (in_array($action, ['start', 'done', 'inspect', 'assign'], true)) {
            $task = hk_task(hr_in('task_id'));
            if (!$task) {
                throw new RuntimeException('Task not found.');
            }
            $mine = $task['employee_id'] && $task['employee_id'] === $me['employee_id'];
            if (!$canManage && !$mine) {
                hr_forbidden('This room is assigned to someone else.');
            }
            if ($action === 'assign') {
                hr_require('housekeeping.manage');
                $employee = hr_in('employee_id') !== '' ? hr_employee(hr_in('employee_id')) : null;
                $availability = $employee ? wf_check($employee['employee_id'], $task['task_date'] . ' 07:00:00', $task['task_date'] . ' 17:00:00', $employee['full_name']) : ['block' => null, 'warn' => null];
                if ($availability['block']) {
                    throw new RuntimeException($availability['block'] . ' Assign someone else.');
                }
                if ($availability['warn']) {
                    hr_flash('warning', $availability['warn']);
                }
                hr_exec('UPDATE hotel_hk_tasks SET employee_id = ? WHERE task_id = ?', [$employee['employee_id'] ?? null, $task['task_id']]);
                if ($employee && $employee['user_id']) {
                    hr_notify('employee', $employee['user_id'], null, 'hotel_hk_tasks', $task['task_id'], 'Room ' . $task['room_no'] . ' to clean', $task['kind'] . ' on ' . hr_date($task['task_date']) . '.');
                }
                hr_flash('success', 'Room ' . $task['room_no'] . ($employee ? ' assigned to ' . $employee['full_name'] . '.' : ' unassigned.'));
            }
            if ($action === 'start' && $task['status'] === 'Pending') {
                hr_exec("UPDATE hotel_hk_tasks SET status = 'In progress', started_at = NOW(), employee_id = COALESCE(employee_id, ?) WHERE task_id = ?", [$me['employee_id'], $task['task_id']]);
                hr_flash('info', 'Room ' . $task['room_no'] . ' in progress.');
            }
            if ($action === 'done') {
                if (!in_array($task['status'], ['Pending', 'In progress'], true)) {
                    throw new RuntimeException('This task is already finished.');
                }
                erp_tx(static function () use ($task) {
                    hr_exec("UPDATE hotel_hk_tasks SET status = 'Done', done_at = NOW(), notes = COALESCE(NULLIF(?, ''), notes) WHERE task_id = ?", [mb_substr(hr_in('notes'), 0, 255), $task['task_id']]);
                    if (hr_configurable_type_behavior('housekeeping_task', $task['kind']) !== 'turndown') {
                        hr_exec("UPDATE hotel_rooms SET housekeeping_status = 'Clean' WHERE room_id = ? AND housekeeping_status = 'Dirty'", [$task['room_id']]);
                    }
                });
                hr_notify_permission('housekeeping.manage', null, 'hotel_hk_tasks', $task['task_id'], 'Room ' . $task['room_no'] . ' ready to inspect', $task['kind'] . ' finished.');
                hr_flash('success', 'Room ' . $task['room_no'] . ' done. A supervisor inspects it next.');
            }
            if ($action === 'inspect') {
                hr_require('housekeeping.manage');
                if ($task['status'] !== 'Done') {
                    throw new RuntimeException('Only a finished room can be inspected.');
                }
                if (hr_in('result') === 'redo') {
                    hr_exec("UPDATE hotel_hk_tasks SET status = 'In progress', notes = ? WHERE task_id = ?", ['Redo: ' . mb_substr(hr_in('notes'), 0, 240), $task['task_id']]);
                    hr_flash('warning', 'Room ' . $task['room_no'] . ' sent back to the attendant.');
                } else {
                    erp_tx(static function () use ($task, $me) {
                        hr_exec("UPDATE hotel_hk_tasks SET status = 'Inspected', inspected_by = ?, inspected_at = NOW() WHERE task_id = ?", [$me['user_id'], $task['task_id']]);
                        hr_exec("UPDATE hotel_rooms SET housekeeping_status = 'Inspected' WHERE room_id = ? AND housekeeping_status IN ('Clean', 'Dirty')", [$task['room_id']]);
                    });
                    hr_flash('success', 'Room ' . $task['room_no'] . ' inspected and ready to sell.');
                }
            }
        }

        if ($action === 'task_create') {
            hr_require('housekeeping.manage');
            $room = hr_one('SELECT * FROM hotel_rooms WHERE room_id = ? AND is_active = 1', [hr_in('room_id')]);
            $kind = hr_in('kind');
            if (!$room) {
                throw new RuntimeException('Choose the room.');
            }
            if (!hr_configurable_type_is_active('housekeeping_task', $kind)) {
                throw new RuntimeException('Choose an active housekeeping task type.');
            }
            hotel_hk_task($room['room_id'], $date, $kind, mb_substr(hr_in('notes'), 0, 255) ?: null);
            if (hr_configurable_type_behavior('housekeeping_task', $kind) === 'deep_clean') {
                hr_exec("UPDATE hotel_rooms SET housekeeping_status = 'Dirty' WHERE room_id = ? AND housekeeping_status IN ('Clean', 'Inspected')
                          AND NOT EXISTS (SELECT 1 FROM hotel_reservations r WHERE r.room_id = hotel_rooms.room_id AND r.status = 'Checked in')", [$room['room_id']]);
            }
            hr_flash('success', "$kind planned for room " . $room['room_no'] . '.');
        }

        if ($action === 'room_status') {
            hr_require('housekeeping.manage');
            $room = hr_one('SELECT * FROM hotel_rooms WHERE room_id = ?', [hr_in('room_id')]);
            $status = in_array(hr_in('status'), ['Clean', 'Dirty', 'Inspected', 'Out of order'], true) ? hr_in('status') : null;
            $note = mb_substr(hr_in('note'), 0, 255);
            if (!$room || !$status) {
                throw new RuntimeException('Choose the room and its status.');
            }
            if ($status === 'Out of order') {
                if ($note === '') {
                    throw new RuntimeException('Write why the room is out of order.');
                }
                if (hr_val("SELECT 1 FROM hotel_reservations WHERE room_id = ? AND status = 'Checked in'", [$room['room_id']])) {
                    throw new RuntimeException('A guest is in this room. Move the guest at the front desk first.');
                }
            }
            hr_exec('UPDATE hotel_rooms SET housekeeping_status = ?, status_note = ? WHERE room_id = ?', [$status, $status === 'Out of order' ? $note : null, $room['room_id']]);
            if ($status === 'Out of order') {
                $future = (int) hr_val("SELECT COUNT(*) FROM hotel_reservations WHERE room_id = ? AND status = 'Confirmed'", [$room['room_id']]);
                if ($future) {
                    hr_exec("UPDATE hotel_reservations SET room_id = NULL WHERE room_id = ? AND status = 'Confirmed'", [$room['room_id']]);
                    hr_notify_permission('reservation.manage', null, 'hotel_reservations', $room['room_id'], 'Room ' . $room['room_no'] . ' out of order', "$future reservation(s) lost their room assignment: $note");
                }
            }
            hr_audit('core1.room.status', ['room' => $room['room_no'], 'status' => $status, 'note' => $note]);
            hr_flash('success', 'Room ' . $room['room_no'] . ' is now ' . strtolower($status) . '.');
            $back['tab'] = 'rooms';
        }

        if ($action === 'report') {
            hr_require_any('housekeeping.view', 'housekeeping.manage');
            $room = hr_one('SELECT * FROM hotel_rooms WHERE room_id = ?', [hr_in('room_id')]);
            $issue = mb_substr(hr_in('issue'), 0, 500);
            if (!$room || $issue === '' || !$me['employee_id']) {
                throw new RuntimeException('Choose the room and describe the problem.');
            }
            $woId = hr_uuid();
            $woNo = erp_tx(static function () use ($woId, $room, $issue, $me) {
                $no = erp_next_no('WO');
                hr_exec(
                    'INSERT INTO maintenance_orders (wo_id, wo_no, location, department_id, employee_id, type, priority, issue) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [$woId, $no, 'Room ' . $room['room_no'], hotel_department(), $me['employee_id'], 'Repair', in_array(hr_in('priority'), ['Low', 'Medium', 'High', 'Urgent'], true) ? hr_in('priority') : 'Medium', $issue]
                );
                return $no;
            });
            hr_notify_permission('maintenance.manage', null, 'maintenance_orders', $woId, 'Room ' . $room['room_no'] . ' repair ' . $woNo, $issue);
            hr_flash('success', "$woNo sent to maintenance (LOG1).");
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($back));
}

$tabs = ['tasks' => [$canManage ? 'Tasks' : 'My rooms', null]];
if ($canManage) {
    $tabs['rooms'] = ['Room status', null];
    $tabs['plan'] = ['Plan a task', null];
}
$tab = erp_current_tab($tabs);
[$scopeSql, $scopeParams] = $canManage || hr_scope('housekeeping.view') === 'all' ? ['1 = 1', []] : ['k.employee_id = ?', [$me['employee_id'] ?? '']];
$tasks = hr_all("SELECT k.*, rm.room_no, rm.floor, rm.housekeeping_status, t.code, CONCAT(e.first_name, ' ', e.last_name) AS attendant,
                        (SELECT CONCAT(g.first_name, ' ', g.last_name) FROM hotel_reservations r JOIN hotel_guests g ON g.guest_id = r.guest_id WHERE r.room_id = k.room_id AND r.status = 'Checked in' LIMIT 1) AS guest,
                        (SELECT 1 FROM hotel_reservations r WHERE r.room_id = k.room_id AND r.status = 'Confirmed' AND r.arrival = k.task_date LIMIT 1) AS arrival_today
                   FROM hotel_hk_tasks k JOIN hotel_rooms rm ON rm.room_id = k.room_id JOIN hotel_room_types t ON t.type_id = rm.type_id
                   LEFT JOIN employees e ON e.employee_id = k.employee_id
                  WHERE k.task_date = ? AND $scopeSql ORDER BY arrival_today DESC, FIELD(k.status, 'In progress', 'Pending', 'Done', 'Inspected'), rm.room_no", [$date, ...$scopeParams]);
// Attendants for the picker: the housekeeping department (staffing setting) or every active employee.
$hkDepartment = erp_setting('staffing_dept_housekeeping');
$attendants = array_column(hr_all(
    "SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name FROM employees WHERE status IN (1, 2)" . ($hkDepartment !== '' ? ' AND department_id = ?' : '') . ' ORDER BY name',
    $hkDepartment !== '' ? [$hkDepartment] : []
), 'name', 'employee_id');
$roomOptions = hr_options_map(array_column(hr_all('SELECT room_id, room_no FROM hotel_rooms WHERE is_active = 1 ORDER BY room_no'), 'room_no', 'room_id'), null, true, 'Select room…');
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
        <label class="hr-field"><span>Task<?php if (hr_scope('housekeeping.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/settings/configurableTypes.php?group=housekeeping_task')) ?>">Manage types</a><?php endif; ?></span><select name="kind"><?= hr_options(hr_configurable_type_values('housekeeping_task'), 'Deep clean') ?></select></label>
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
    <?php if (hr_can('inventory.request')): ?><p style="margin-top:16px"><a class="hr-link" href="<?= hr_e(app_url('/logistics/inventory.php?tab=requests')) ?>">Request amenities and linen from the storeroom (LOG1)</a></p><?php endif; ?>
  </aside>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
