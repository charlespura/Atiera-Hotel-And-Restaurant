<?php
/**
 * HR3 Leave blackout dates (HR: leave.approve for everyone). Peak dates when planned leave cannot be filed, for the
 * whole hotel or one department (for example Christmas to New Year, Holy Week, a big banquet). Leave types marked
 * "can be filed on blackout dates" (sick, maternity, paternity, bereavement, special leave for women) still can.
 * A request filed before a blackout was added only shows the approver a warning (app/Support/hr3/leave.php).
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr3/leave.php';
if (hr_scope('leave.approve') !== 'all') {
    hr_forbidden('Only HR sets blackout dates.');
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    if ($action === 'add') {
        $name = mb_substr(hr_in('name'), 0, 120);
        $start = hr_date_in('start_date');
        $end = hr_date_in('end_date');
        $department = hr_in('department_id');
        if ($name === '' || !$start || !$end || $end < $start) {
            hr_flash('danger', 'Enter a name and valid dates (the end cannot be before the start).');
        } elseif ((strtotime($end) - strtotime($start)) / 86400 > 31) {
            hr_flash('danger', 'A blackout can be at most 31 days.');
        } elseif ($department !== '' && !hr_val('SELECT 1 FROM departments WHERE department_id = ?', [$department])) {
            hr_flash('danger', 'Choose a department, or everyone.');
        } else {
            hr_exec(
                'INSERT INTO leave_blackouts (name, start_date, end_date, department_id, created_by) VALUES (?, ?, ?, ?, ?)',
                [$name, $start, $end, $department !== '' ? $department : null, $_SESSION['user_id'] ?? null]
            );
            $pending = (int) hr_val(
                "SELECT COUNT(*) FROM leave_requests lr JOIN employees e ON e.employee_id = lr.employee_id
                                     WHERE lr.status = 'Pending' AND lr.start_date <= ? AND lr.end_date >= ?" . ($department !== '' ? ' AND e.department_id = ?' : ''),
                $department !== '' ? [$end, $start, $department] : [$end, $start]
            );
            hr_audit('leave.blackout.add', ['name' => $name, 'start' => $start, 'end' => $end, 'department_id' => $department], null, ['description' => "Added the leave blackout $name"]);
            hr_flash('success', "Blackout added: $name." . ($pending ? " $pending pending request(s) fall on these dates: their approvers see a warning." : ''));
        }
    } elseif ($action === 'delete') {
        $row = hr_one('SELECT * FROM leave_blackouts WHERE blackout_id = ?', [(int) hr_in('blackout_id')]);
        if ($row) {
            hr_exec('DELETE FROM leave_blackouts WHERE blackout_id = ?', [(int) $row['blackout_id']]);
            hr_audit('leave.blackout.delete', $row, null, ['description' => 'Removed the leave blackout ' . $row['name']]);
            hr_flash('info', 'Blackout removed: ' . $row['name'] . '.');
        }
    } elseif ($action === 'exempt') {
        $exempt = array_map('intval', (array) ($_POST['exempt'] ?? []));
        foreach (hr_all('SELECT leave_type_id FROM leave_types') as $type) {
            hr_exec('UPDATE leave_types SET ignores_blackout = ? WHERE leave_type_id = ?', [in_array((int) $type['leave_type_id'], $exempt, true) ? 1 : 0, $type['leave_type_id']]);
        }
        hr_audit('leave.blackout.exempt', ['exempt' => $exempt], null, ['description' => 'Changed which leave types can be filed on blackout dates']);
        hr_flash('success', 'Saved which leave types can be filed on blackout dates.');
    }
    hr_redirect(hr_self());
}

$rows = hr_all("SELECT b.*, d.name AS department_name FROM leave_blackouts b LEFT JOIN departments d ON d.department_id = b.department_id
                 WHERE b.end_date >= CURDATE() - INTERVAL 90 DAY ORDER BY b.start_date");
$departments = hr_all('SELECT department_id, name FROM departments ORDER BY name');
$types = hr_all('SELECT leave_type_id, leave_name, ignores_blackout FROM leave_types ORDER BY leave_name');
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Leave blackout dates'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Leave management', 'leave'); ?>

<div class="hr-split hr-split-form">
  <div>
    <section class="hr-card">
      <div class="hr-card-title">Blackout dates <small>Planned leave cannot be filed on these days</small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Name</th><th>Dates</th><th>For</th><th></th></tr></thead><tbody>
      <?php foreach ($rows as $b): ?>
        <tr><td data-label="Name"><strong><?= hr_e($b['name']) ?></strong><?= $b['end_date'] < date('Y-m-d') ? ' <span class="hr-badge hr-badge-neutral">Past</span>' : '' ?></td>
          <td data-label="Dates"><?= hr_e(hr3n_dates_text($b['start_date'], $b['end_date'])) ?></td>
          <td data-label="For"><?= hr_e($b['department_name'] ?? 'Everyone') ?></td>
          <td data-label=""><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="blackout_id" value="<?= (int) $b['blackout_id'] ?>">
            <button class="ui-action ui-action-delete" type="submit" data-ui-confirm="Remove this blackout?" data-ui-confirm-accept="Remove">Remove</button></form></td></tr>
      <?php endforeach; ?>
      <?php if (!$rows) {
          echo hr_empty(4, 'No blackout dates. Add the hotel\'s peak dates on the right.');
      } ?>
      </tbody></table></div>
    </section>

    <section class="hr-card">
      <div class="hr-card-title">Leave that can still be filed on blackout dates <small><?php if (hr_scope('leave.balance.manage') === 'all'): ?><a class="hr-link" href="<?= hr_e(app_url('/leave/leaveType.php')) ?>">Manage types</a> · <?php endif; ?>Leave nobody can plan</small></div>
      <form method="post"><?= hr_csrf_field() ?><input type="hidden" name="action" value="exempt">
        <div class="hr-actions" style="gap:16px">
          <?php foreach ($types as $t): ?>
            <label class="hr-check"><input type="checkbox" name="exempt[]" value="<?= (int) $t['leave_type_id'] ?>" <?= (int) $t['ignores_blackout'] ? 'checked' : '' ?>> <span><?= hr_e($t['leave_name']) ?></span></label>
          <?php endforeach; ?>
        </div>
        <p style="margin-top:12px"><button class="ui-button ui-button-primary" type="submit">Save</button></p>
      </form>
    </section>
  </div>

  <aside class="hr-card">
    <div class="hr-card-title">Add a blackout</div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="add">
      <label class="hr-field"><span>Name</span><input name="name" maxlength="120" required placeholder="For example: Christmas and New Year peak"></label>
      <label class="hr-field"><span>From</span><input type="date" name="start_date" required></label>
      <label class="hr-field"><span>To</span><input type="date" name="end_date" required></label>
      <label class="hr-field"><span>For</span><select name="department_id"><option value="">Everyone</option>
        <?php foreach ($departments as $d): ?><option value="<?= hr_e($d['department_id']) ?>"><?= hr_e($d['name']) ?></option><?php endforeach; ?></select></label>
      <button class="ui-button ui-button-primary" type="submit">Add blackout</button>
    </form>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
