<?php
/**
 * hr2/training/sessions.php, drawn by app/Http/Controllers/Hr2/Training/SessionsController.php.
 *
 * Values from the controller: $canManage, $conflicts, $me, $participants, $session, $sessions.
 */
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
    <dt>Trainer</dt><dd><?= hr_e($session['trainer'] ?: '—') ?></dd><dt>Capacity</dt><dd><?= count($participants) ?><?= $session['capacity'] ? ' / ' . (int) $session['capacity'] : '' ?></dd>
    <?php if ($session['facility_reservation_id']): $booking = hr_one('SELECT r.status, f.name FROM facility_reservations r JOIN facilities f ON f.facility_id = r.facility_id WHERE r.reservation_id = ?', [$session['facility_reservation_id']]); ?>
      <dt>Room (ADM)</dt><dd><?= hr_e($booking['name'] ?? '') ?> <?= hr_badge($booking['status'] ?? 'Cancelled') ?></dd><?php endif; ?>
    <?php if ((float) $session['estimated_cost'] > 0): $bill = hr_one('SELECT bill_no, gross_amount, status FROM fin_bills WHERE training_session_id = ? AND status <> \'Void\' LIMIT 1', [$session['session_id']]); ?>
      <dt>Cost (FIN)</dt><dd><?= hr_money($session['estimated_cost']) ?> estimated · <?= $bill ? 'billed ' . hr_e($bill['bill_no']) . ' ' . hr_money($bill['gross_amount']) . ' ' . hr_badge($bill['status'] === 'Open' ? 'Unpaid' : $bill['status']) : 'committed against the 5800 training budget' ?>
        <?= $session['budget_override_reason'] ? '<br>' . hr_badge('Over budget') . ' <small class="hr-muted">' . hr_e($session['budget_override_reason']) . '</small>' : '' ?></dd><?php endif; ?></dl>
  <?php if ($session['description']): ?><p class="hr-muted"><?= hr_e($session['description']) ?></p><?php endif; ?>
  <?php if ($conflicts): ?><div class="hr-alert hr-alert-warning" style="margin:12px 0">HR3 schedule conflicts: <?= count($conflicts) ?> participant(s) have a shift during this session. Update their shift in <a href="<?= hr_e(app_url('/hr3/shift/assign-shift.php')) ?>">Shift &amp; Schedule</a>.</div><?php endif; ?>

  <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="id" value="<?= hr_e($session['session_id']) ?>"><input type="hidden" name="action" value="attendance">
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Participant</th><th>HR3 shift</th><th>Attendance</th><th>Feedback</th><?php if ($canManage): ?><th></th><?php endif; ?></tr></thead><tbody>
    <?php foreach ($participants as $p): ?>
      <tr>
        <td data-label="Participant"><?= hr_e($p['name']) ?><br><small class="hr-muted"><?= hr_e($p['department_name']) ?></small></td>
        <td data-label="HR3 shift"><?= isset($conflicts[$p['employee_id']]) ? hr_badge('Conflict') . '<br><small>' . hr_e($conflicts[$p['employee_id']]) . '</small>' : '<span class="hr-muted">Free</span>' ?></td>
        <td data-label="Attendance"><?php if (hr_can('training.attendance.mark') && $session['status'] !== 'Cancelled'): ?><select class="hr-input" name="attendance[<?= hr_e($p['employee_id']) ?>]"><?= hr_options(['Invited', 'Present', 'Absent'], $p['attendance']) ?></select><?php else: ?><?= hr_badge($p['attendance']) ?><?php endif; ?></td>
        <td data-label="Feedback"><?= $p['rating'] ? (int) $p['rating'] . '/5 ' : '' ?><small class="hr-muted"><?= hr_e($p['feedback']) ?></small></td>
        <?php if ($canManage): ?><td data-label=""><button class="ui-action" data-ui-action="delete" form="remove-<?= hr_e($p['employee_id']) ?>">Remove</button></td><?php endif; ?>
      </tr>
    <?php endforeach; ?>
    <?php if (!$participants) {
        echo hr_empty(5, 'No participants yet.');
    } ?>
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
  <?php if (!$sessions) {
      echo hr_empty(5, 'No training sessions yet.');
  } ?>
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
      <label class="hr-field"><span>Capacity</span><input type="number" name="capacity" min="1"></label>
    </div>
    <label class="hr-field"><span>Room or hall (books ADM Facilities)</span><select name="facility_id"><?= hr_options_map(array_column(hr_all("SELECT facility_id, CONCAT(name, IF(capacity IS NULL, '', CONCAT(' · ', capacity, ' people'))) AS label FROM facilities WHERE type IN ('Room', 'Hall') AND is_active = 1 ORDER BY name"), 'label', 'facility_id'), null, true, 'No room needed / outside venue') ?></select></label>
    <label class="hr-field"><span>Other location (outside venue, online)</span><input name="location" maxlength="128"></label>
    <div class="hr-form-row">
      <label class="hr-field"><span>Estimated cost (trainer fee, materials)</span><input type="number" name="estimated_cost" min="0" step="0.01" value="0"></label>
      <label class="hr-field"><span>Paid by department (FIN budget)</span><select name="department_id"><?= hr_department_options($me['department_id']) ?></select></label>
    </div>
    <?php if (hr_can('budget.override')): ?><label class="hr-field"><span>Reason if over budget</span><input name="budget_reason" maxlength="500"></label><?php endif; ?>
    <p class="hr-muted" style="margin:0">The cost is checked against the department's 5800 Training and development budget. Finance links the trainer's bill to this session in FIN Payables.</p>
    <button class="ui-button ui-button-primary" type="submit"<?= hr_can('budget.override') ? ' data-step-up="override a training budget if needed"' : '' ?>>Create session</button>
  </form>
</aside>
<?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
