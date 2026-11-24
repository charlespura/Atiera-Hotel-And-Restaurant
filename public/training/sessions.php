<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once HR3_ROOT . '/app/Support/hr.php';
hr_require_any('training.session.manage', 'training.attendance.mark');

$me = hr_me();
$canManage = hr_can('training.session.manage');
$session = hr_in('id') !== '' ? hr_one('SELECT * FROM training_sessions WHERE session_id = ?', [hr_in('id')]) : null;

/** HR3 shifts that overlap the session, per employee: [employee_id => "MORNING 08:00–15:00"]. */
function training_shift_conflicts(array $session, array $employeeIds): array
{
    if (!$employeeIds) {
        return [];
    }
    $start = strtotime($session['starts_at']);
    $end = strtotime($session['ends_at']);
    $marks = implode(',', array_fill(0, count($employeeIds), '?'));
    $rows = hr_all(
        'SELECT es.employee_id, es.work_date, s.name, s.start_time, s.end_time, s.is_overnight
           FROM ' . hr_main() . '.employee_schedules es JOIN ' . hr_main() . ".shifts s ON s.shift_id = es.shift_id
          WHERE es.work_date BETWEEN DATE_SUB(?, INTERVAL 1 DAY) AND ? AND es.employee_id IN ($marks)",
        [date('Y-m-d', $start), date('Y-m-d', $end), ...$employeeIds]
    );
    $conflicts = [];
    foreach ($rows as $row) {
        $shiftStart = strtotime($row['work_date'] . ' ' . $row['start_time']);
        $shiftEnd = strtotime($row['work_date'] . ' ' . $row['end_time']);
        if ($row['is_overnight'] || $shiftEnd <= $shiftStart) {
            $shiftEnd += 86400;
        }
        if ($start < $shiftEnd && $end > $shiftStart) {
            $conflicts[$row['employee_id']] = $row['name'] . ' ' . substr($row['start_time'], 0, 5) . '–' . substr($row['end_time'], 0, 5) . ' on ' . hr_date($row['work_date']);
        }
    }
    return $conflicts;
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    if ($action === 'create') {
        hr_require('training.session.manage');
        $start = DateTime::createFromFormat('Y-m-d\TH:i', hr_in('starts_at'));
        $end = DateTime::createFromFormat('Y-m-d\TH:i', hr_in('ends_at'));
        if (hr_in('title') === '' || !$start || !$end || $end <= $start) {
            hr_flash('danger', 'Enter a title and an end time after the start time.');
            hr_redirect(hr_self());
        }
        $id = hr_uuid();
        hr_exec('INSERT INTO training_sessions (session_id, title, description, trainer, location, starts_at, ends_at, capacity, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, hr_in('title'), hr_in('description') ?: null, hr_in('trainer') ?: null, hr_in('location') ?: null,
             $start->format('Y-m-d H:i:00'), $end->format('Y-m-d H:i:00'), hr_in('capacity') !== '' ? (int) hr_in('capacity') : null, $me['user_id']]);
        hr_flash('success', 'Session created. Add participants next.');
        hr_redirect(hr_self(['id' => $id]));
    }
    if (!$session) {
        hr_redirect(hr_self());
    }
    $self = hr_self(['id' => $session['session_id']]);
    if ($action === 'add_participants') {
        hr_require('training.session.manage');
        $ids = array_values(array_filter((array) ($_POST['employees'] ?? []), 'is_string'));
        $current = (int) hr_val('SELECT COUNT(*) FROM training_participants WHERE session_id = ?', [$session['session_id']]);
        if ($session['capacity'] && $current + count($ids) > (int) $session['capacity']) {
            hr_flash('danger', 'That would exceed the session capacity of ' . (int) $session['capacity'] . '.');
            hr_redirect($self);
        }
        foreach ($ids as $employeeId) {
            if (hr_exec('INSERT IGNORE INTO training_participants (session_id, employee_id) SELECT ?, employee_id FROM employees WHERE employee_id = ?', [$session['session_id'], $employeeId])) {
                $userId = hr_val('SELECT user_id FROM employees WHERE employee_id = ?', [$employeeId]);
                if ($userId) {
                    hr_notify('employee', $userId, null, 'training_sessions', $session['session_id'], 'Training: ' . $session['title'], hr_datetime($session['starts_at']) . ' at ' . ($session['location'] ?: 'TBA'));
                }
            }
        }
        $conflicts = training_shift_conflicts($session, $ids);
        hr_flash($conflicts ? 'warning' : 'success', count($ids) . ' participant(s) added.' . ($conflicts ? ' ' . count($conflicts) . ' of them have an HR3 shift at the same time: adjust their schedule or the session.' : ''));
    }
    if ($action === 'remove') {
        hr_require('training.session.manage');
        hr_exec('DELETE FROM training_participants WHERE session_id = ? AND employee_id = ?', [$session['session_id'], hr_in('employee_id')]);
    }
    if ($action === 'attendance') {
        hr_require('training.attendance.mark');
        foreach ((array) ($_POST['attendance'] ?? []) as $employeeId => $value) {
            if (in_array($value, ['Invited', 'Present', 'Absent'], true)) {
                hr_exec('UPDATE training_participants SET attendance = ? WHERE session_id = ? AND employee_id = ?', [$value, $session['session_id'], (string) $employeeId]);
            }
        }
        hr_flash('success', 'Attendance saved.');
    }
    if (in_array($action, ['complete', 'cancel'], true)) {
        hr_require('training.session.manage');
        hr_exec('UPDATE training_sessions SET status = ? WHERE session_id = ?', [$action === 'complete' ? 'Completed' : 'Cancelled', $session['session_id']]);
        hr_flash('success', 'Session ' . ($action === 'complete' ? 'completed' : 'cancelled') . '.');
    }
    hr_redirect($self);
}

$participants = $session ? hr_all(
    "SELECT p.*, CONCAT(e.first_name, ' ', e.last_name) AS name, d.name AS department_name FROM training_participants p
       JOIN employees e ON e.employee_id = p.employee_id LEFT JOIN departments d ON d.department_id = e.department_id
      WHERE p.session_id = ? ORDER BY name", [$session['session_id']]) : [];
$conflicts = $session ? training_shift_conflicts($session, array_column($participants, 'employee_id')) : [];
$sessions = hr_all(
    "SELECT s.*, (SELECT COUNT(*) FROM training_participants p WHERE p.session_id = s.session_id) AS participants,
            (SELECT COUNT(*) FROM training_participants p WHERE p.session_id = s.session_id AND p.attendance = 'Present') AS present,
            (SELECT ROUND(AVG(p.rating), 1) FROM training_participants p WHERE p.session_id = s.session_id) AS avg_rating
       FROM training_sessions s ORDER BY s.starts_at < NOW(), ABS(TIMESTAMPDIFF(MINUTE, s.starts_at, NOW())) LIMIT 100"
);
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head($session ? $session['title'] : 'Training sessions'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Training', 'training'); ?>

<div class="hr-split hr-split-form">
<section class="hr-card">
<?php if ($session): ?>
  <div class="hr-card-title"><span><?= hr_e($session['title']) ?> <?= hr_badge($session['status']) ?></span><a class="hr-link" style="font-size:13px" href="<?= hr_e(hr_self()) ?>">← All sessions</a></div>
  <dl class="hr-kv"><dt>When</dt><dd><?= hr_datetime($session['starts_at']) ?> – <?= hr_date($session['ends_at'], 'g:i A') ?></dd><dt>Where</dt><dd><?= hr_e($session['location'] ?: '—') ?></dd>
    <dt>Trainer</dt><dd><?= hr_e($session['trainer'] ?: '—') ?></dd><dt>Capacity</dt><dd><?= count($participants) ?><?= $session['capacity'] ? ' / ' . (int) $session['capacity'] : '' ?></dd></dl>
  <?php if ($session['description']): ?><p class="hr-muted"><?= hr_e($session['description']) ?></p><?php endif; ?>
  <?php if ($conflicts): ?><div class="hr-alert hr-alert-warning" style="margin:12px 0">HR3 schedule conflicts: <?= count($conflicts) ?> participant(s) have a shift during this session. Update their shift in <a href="<?= hr_e(hr3_url('/shift/assignShift.php')) ?>">Shift &amp; Schedule</a>.</div><?php endif; ?>

  <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= hr_e($session['session_id']) ?>"><input type="hidden" name="action" value="attendance">
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Participant</th><th>HR3 shift</th><th>Attendance</th><th>Feedback</th><?php if ($canManage): ?><th></th><?php endif; ?></tr></thead><tbody>
    <?php foreach ($participants as $p): ?>
      <tr>
        <td data-label="Participant"><?= hr_e($p['name']) ?><br><small class="hr-muted"><?= hr_e($p['department_name']) ?></small></td>
        <td data-label="HR3 shift"><?= isset($conflicts[$p['employee_id']]) ? hr_badge('Conflict') . '<br><small>' . hr_e($conflicts[$p['employee_id']]) . '</small>' : '<span class="hr-muted">Free</span>' ?></td>
        <td data-label="Attendance"><?php if (hr_can('training.attendance.mark') && $session['status'] !== 'Cancelled'): ?><select class="hr-input" name="attendance[<?= hr_e($p['employee_id']) ?>]"><?= hr_options(['Invited', 'Present', 'Absent'], $p['attendance']) ?></select><?php else: ?><?= hr_badge($p['attendance']) ?><?php endif; ?></td>
        <td data-label="Feedback"><?= $p['rating'] ? (int) $p['rating'] . '/5 ' : '' ?><small class="hr-muted"><?= hr_e($p['feedback']) ?></small></td>
        <?php if ($canManage): ?><td data-label=""><button class="ui-action" form="remove-<?= hr_e($p['employee_id']) ?>">Remove</button></td><?php endif; ?>
      </tr>
    <?php endforeach; ?>
    <?php if (!$participants) echo hr_empty(5, 'No participants yet.'); ?>
    </tbody></table></div>
    <?php if ($participants && hr_can('training.attendance.mark') && $session['status'] !== 'Cancelled'): ?><button class="ui-button ui-button-primary" type="submit">Save attendance</button><?php endif; ?>
  </form>
  <?php foreach ($participants as $p): ?><form id="remove-<?= hr_e($p['employee_id']) ?>" method="post" hidden><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= hr_e($session['session_id']) ?>"><input type="hidden" name="action" value="remove"><input type="hidden" name="employee_id" value="<?= hr_e($p['employee_id']) ?>"></form><?php endforeach; ?>

  <?php if ($canManage && $session['status'] === 'Scheduled'): ?>
    <h3 class="hr-section-title">Add participants</h3>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= hr_e($session['session_id']) ?>"><input type="hidden" name="action" value="add_participants">
      <label class="hr-field"><span>Employees (hold Ctrl/Cmd to pick several)</span><select name="employees[]" multiple size="8" required><?= str_replace('<option value="">Select employee…</option>', '', hr_employee_options()) ?></select></label>
      <button class="ui-button ui-button-primary" type="submit">Add and notify</button>
    </form>
    <form method="post" class="hr-actions" style="margin-top:14px"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= hr_e($session['session_id']) ?>">
      <button class="ui-button ui-button-primary" name="action" value="complete">Mark completed</button><button class="ui-button ui-button-danger" name="action" value="cancel" data-ui-confirm="Cancel this session?" data-ui-confirm-message="Participants are kept on record, but the session is closed." data-ui-confirm-accept="Cancel session">Cancel session</button></form>
  <?php endif; ?>
<?php else: ?>
  <div class="hr-card-title">Training sessions <small>Classroom training; participants' HR3 shifts are checked for conflicts</small></div>
  <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Session</th><th>When</th><th>Participants</th><th>Rating</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($sessions as $s): ?>
    <tr>
      <td data-label="Session"><a class="hr-link" href="<?= hr_e(hr_self(['id' => $s['session_id']])) ?>"><?= hr_e($s['title']) ?></a><br><small class="hr-muted"><?= hr_e($s['location']) ?></small></td>
      <td data-label="When"><?= hr_datetime($s['starts_at']) ?></td>
      <td data-label="Participants"><?= (int) $s['present'] ?> present / <?= (int) $s['participants'] ?></td>
      <td data-label="Rating"><?= $s['avg_rating'] ? hr_e($s['avg_rating']) . '/5' : '—' ?></td>
      <td data-label="Status"><?= hr_badge($s['status']) ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$sessions) echo hr_empty(5, 'No training sessions yet.'); ?>
  </tbody></table></div>
<?php endif; ?>
</section>

<?php if ($canManage && !$session): ?>
<aside class="hr-card">
  <div class="hr-card-title">New session</div>
  <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="create">
    <label class="hr-field"><span>Title</span><input name="title" required maxlength="200"></label>
    <label class="hr-field"><span>Description</span><textarea name="description" rows="2"></textarea></label>
    <div class="hr-form-row">
      <label class="hr-field"><span>Starts</span><input type="datetime-local" name="starts_at" required></label>
      <label class="hr-field"><span>Ends</span><input type="datetime-local" name="ends_at" required></label>
    </div>
    <div class="hr-form-row">
      <label class="hr-field"><span>Trainer</span><input name="trainer" maxlength="128"></label>
      <label class="hr-field"><span>Location</span><input name="location" maxlength="128"></label>
      <label class="hr-field"><span>Capacity</span><input type="number" name="capacity" min="1"></label>
    </div>
    <button class="ui-button ui-button-primary" type="submit">Create session</button>
  </form>
</aside>
<?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
