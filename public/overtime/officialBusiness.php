<?php
/**
 * HR3 Official business (OB): work done outside the workplace (supplier visit, government office,
 * off-site event). Employees file it, their manager (or HR3 Admin) approves it.
 * Approved OB excuses the time: whole-day OB is not recorded as an absence
 * (timeAndattendance/cronjobAbsence.php), an absence already recorded that day (OB filed on return, or approved
 * after the shift ended) is excused or made smaller (hr3_absences_cover_ob()), and payroll does not deduct late or undertime covered by
 * OB on that date (hr4_excused_hours()). Attendance records stay exactly as clocked.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr3/requests.php';
hr_require_any('ob.request', 'ob.approve');

$me = hr_me();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');

    if ($action === 'request') {
        hr_require('ob.request');
        $date = hr_date_in('work_date');
        $wholeDay = hr_in('whole_day') === '1';
        $destination = mb_substr(hr_in('destination'), 0, 200);
        $purpose = mb_substr(hr_in('purpose'), 0, 500);
        $start = $end = false;
        if ($date && $wholeDay) {
            // Whole day = the scheduled shift, or a standard day when no shift is scheduled.
            $shift = !empty($me['employee_id']) ? hr3_shift_on($me['employee_id'], $date) : null;
            $start = strtotime($date . ' ' . ($shift['start_time'] ?? '08:00:00'));
            $end = strtotime($date . ' ' . ($shift['end_time'] ?? '17:00:00'));
        } elseif ($date && preg_match('/^\d{2}:\d{2}$/', hr_in('start_time')) && preg_match('/^\d{2}:\d{2}$/', hr_in('end_time'))) {
            $start = strtotime($date . ' ' . hr_in('start_time'));
            $end = strtotime($date . ' ' . hr_in('end_time'));
        }
        if ($start !== false && $end !== false && $end <= $start) {
            $end += 86400;
        }
        $breakHours = $wholeDay ? (($shift['break_minutes'] ?? 60) / 60) : 0;
        $hours = $start !== false && $end !== false ? round(max(0, ($end - $start) / 3600 - $breakHours), 2) : 0;
        $today = strtotime(date('Y-m-d'));
        $error = null;
        if (empty($me['employee_id'])) {
            $error = 'Your account is not linked to an employee record. Please contact HR.';
        } elseif (!$date || $start === false || $end === false) {
            $error = 'Enter the date, and either tick "Whole day" or enter the start and end time.';
        } elseif (strtotime($date) < $today - HR3_REQUEST_MAX_DAYS_BACK * 86400) {
            $error = 'Official business older than ' . HR3_REQUEST_MAX_DAYS_BACK . ' days cannot be filed here. Please talk to your manager.';
        } elseif (strtotime($date) > $today + HR3_REQUEST_MAX_DAYS_AHEAD * 86400) {
            $error = 'You can file official business up to ' . HR3_REQUEST_MAX_DAYS_AHEAD . ' days ahead.';
        } elseif ($hours < 0.5 || $hours > 16) {
            $error = 'Official business must be between 30 minutes and 16 hours.';
        } elseif ($destination === '' || $purpose === '') {
            $error = 'Enter where you are going and why.';
        } elseif (hr3_request_locked($date)) {
            $error = 'Payroll for this date is already approved, so official business can no longer be filed for it.';
        } elseif (hr_val(
            "SELECT 1 FROM ob_requests WHERE employee_id = ? AND status IN ('Pending', 'Approved') AND start_at < ? AND end_at > ?",
            [$me['employee_id'], date('Y-m-d H:i:s', $end), date('Y-m-d H:i:s', $start)]
        )) {
            $error = 'You already have official business filed for part of this time.';
        }
        if ($error) {
            hr_flash('danger', $error);
        } else {
            $id = hr_uuid();
            $late = $start < time();
            hr_exec(
                'INSERT INTO ob_requests (request_id, employee_id, work_date, whole_day, start_at, end_at, hours, destination, purpose, filed_late, requested_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $me['employee_id'], $date, $wholeDay ? 1 : 0, date('Y-m-d H:i:s', $start), date('Y-m-d H:i:s', $end), $hours, $destination, $purpose, $late ? 1 : 0, $me['user_id']]
            );
            hr_notify_permission(
                'ob.approve',
                $me['department_id'],
                'ob_requests',
                $id,
                'Official business request',
                $me['name'] . ' filed official business on ' . hr_date($date) . ' (' . ($wholeDay ? 'whole day' : hr3_hours($hours)) . ') at ' . $destination . '.'
            );
            hr_flash('success', 'Official business sent for approval: ' . hr_date($date) . ', ' . ($wholeDay ? 'whole day' : hr3_hours($hours)) . '.');
        }
    }

    if ($action === 'cancel') {
        $request = hr_one('SELECT * FROM ob_requests WHERE request_id = ? AND employee_id = ?', [hr_in('request_id'), $me['employee_id'] ?? '']);
        if (!$request || $request['status'] !== 'Pending') {
            hr_flash('warning', 'Only your own pending requests can be cancelled.');
        } else {
            hr_exec("UPDATE ob_requests SET status = 'Cancelled' WHERE request_id = ? AND status = 'Pending'", [$request['request_id']]);
            hr_flash('info', 'Official business request cancelled.');
        }
    }

    if (in_array($action, ['approve', 'reject'], true)) {
        $request = hr_one("SELECT o.*, e.department_id, e.user_id, CONCAT(e.first_name, ' ', e.last_name) AS name
                             FROM ob_requests o JOIN employees e ON e.employee_id = o.employee_id WHERE o.request_id = ?", [hr_in('request_id')]);
        $note = mb_substr(hr_in('review_note'), 0, 500);
        if (!$request || $request['status'] !== 'Pending') {
            hr_flash('warning', 'This request is no longer pending.');
        } else {
            hr_require('ob.approve', hr_target($request));
            if ($request['employee_id'] === $me['employee_id']) {
                hr_flash('danger', 'You cannot approve your own official business.');
            } elseif (hr3_request_locked($request['work_date'])) {
                hr_flash('danger', 'Payroll for this date is already approved, so this request can no longer change.');
            } elseif ($action === 'reject' && $note === '') {
                hr_flash('danger', 'Add a short note so the employee knows why it was rejected.');
            } else {
                $status = $action === 'approve' ? 'Approved' : 'Rejected';
                hr_exec(
                    "UPDATE ob_requests SET status = ?, reviewed_by = ?, reviewed_at = NOW(), review_note = ? WHERE request_id = ? AND status = 'Pending'",
                    [$status, $me['user_id'], $note ?: null, $request['request_id']]
                );
                if ($action === 'approve') {
                    require_once APP_ROOT . '/app/Support/hr3/time.php';
                    hr3_absences_cover_ob($request['request_id']); // an absence already recorded that day is excused
                }
                hr_audit('hr3.ob.' . $action, ['request_id' => $request['request_id'], 'employee_id' => $request['employee_id'],
                    'work_date' => $request['work_date'], 'hours' => (float) $request['hours']], $request['user_id']);
                if ($request['user_id']) {
                    hr_notify(
                        'employee',
                        $request['user_id'],
                        null,
                        'ob_requests',
                        $request['request_id'],
                        'Official business ' . strtolower($status),
                        'Your official business on ' . hr_date($request['work_date']) . ' was ' . strtolower($status) . ($note ? ": $note" : '.')
                    );
                }
                hr_flash('success', $request['name'] . "'s official business " . strtolower($status) . '.');
            }
        }
    }
    hr_redirect(hr_self());
}

$mine = hr_all('SELECT * FROM ob_requests WHERE employee_id = ? ORDER BY work_date DESC, start_at DESC', [$me['employee_id'] ?? '']);
$queue = [];
$decided = [];
if (hr_can('ob.approve')) {
    [$where, $params] = hr_scope_filter('ob.approve');
    $queue = hr_all(
        "SELECT o.*, CONCAT(e.first_name, ' ', e.last_name) AS name, e.user_id, d.name AS department_name
                       FROM ob_requests o JOIN employees e ON e.employee_id = o.employee_id LEFT JOIN departments d ON d.department_id = e.department_id
                      WHERE o.status = 'Pending' AND o.employee_id <> ? AND $where ORDER BY o.work_date, o.start_at",
        [$me['employee_id'] ?? '', ...$params]
    );
    foreach ($queue as &$row) {
        $row['context'] = hr3_day_context($row['employee_id'], $row['user_id'], $row['work_date']);
    }
    unset($row);
    $decided = hr_all("SELECT o.*, CONCAT(e.first_name, ' ', e.last_name) AS name
                         FROM ob_requests o JOIN employees e ON e.employee_id = o.employee_id
                        WHERE o.status IN ('Approved', 'Rejected') AND o.employee_id <> ? AND o.reviewed_at >= NOW() - INTERVAL 30 DAY AND $where
                        ORDER BY o.reviewed_at DESC LIMIT 30", [$me['employee_id'] ?? '', ...$params]);
}
$when = static fn (array $r) => $r['whole_day'] ? 'Whole day' : hr3_request_span($r);
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Official business'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Overtime & OB', 'overtime'); ?>

<div class="hr-split hr-split-form">
  <div>
    <?php if (hr_can('ob.approve')): ?>
    <section class="hr-card">
      <div class="hr-card-title">Waiting for your approval <small><?= count($queue) ?> request(s)</small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Official business</th><th>Scheduled · clocked</th><th>Where and why</th><th>Decision</th></tr></thead><tbody>
      <?php foreach ($queue as $r): ?>
        <tr>
          <td data-label="Employee"><strong><?= hr_e($r['name']) ?></strong><br><small class="hr-muted"><?= hr_e($r['department_name'] ?? '') ?></small></td>
          <td data-label="Official business"><?= hr_date($r['work_date']) ?> · <strong><?= $r['whole_day'] ? 'Whole day' : hr3_hours((float) $r['hours']) ?></strong>
            <br><small class="hr-muted"><?= hr_e(hr3_request_span($r)) ?></small><?= $r['filed_late'] ? '<br>' . hr_badge('Filed late') : '' ?></td>
          <td data-label="Scheduled · clocked"><small><?= $r['context'] ?></small></td>
          <td data-label="Where and why"><strong><?= hr_e($r['destination']) ?></strong><br><?= hr_e($r['purpose']) ?></td>
          <td data-label="Decision">
            <form method="post" class="hr-inline-form" style="flex-wrap:wrap"><?= hr_csrf_field() ?><input type="hidden" name="request_id" value="<?= hr_e($r['request_id']) ?>">
              <input class="hr-input" name="review_note" maxlength="500" placeholder="Note (needed to reject)" aria-label="Note for <?= hr_e($r['name']) ?>">
              <button class="ui-action ui-action-approve" name="action" value="approve">Approve</button>
              <button class="ui-action ui-action-reject" name="action" value="reject">Reject</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$queue) {
          echo hr_empty(5, 'Nothing waiting for you.');
      } ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>

    <?php if (hr_can('ob.request')): ?>
    <section class="hr-card">
      <div class="hr-card-title">My official business</div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Date</th><th>Time</th><th>Where and why</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($mine as $r): ?>
        <tr>
          <td data-label="Date"><?= hr_date($r['work_date']) ?></td>
          <td data-label="Time"><?= hr_e($when($r)) ?></td>
          <td data-label="Where and why"><strong><?= hr_e($r['destination']) ?></strong><br><?= hr_e($r['purpose']) ?><?= $r['review_note'] ? '<br><small class="hr-muted">Approver: ' . hr_e($r['review_note']) . '</small>' : '' ?></td>
          <td data-label="Status"><?= hr_badge($r['status']) ?></td>
          <td data-label=""><?php if ($r['status'] === 'Pending'): ?>
            <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="request_id" value="<?= hr_e($r['request_id']) ?>">
              <button class="ui-action ui-action-delete" name="action" value="cancel" data-ui-confirm="Cancel this official business request?" data-ui-confirm-accept="Cancel request">Cancel</button></form>
          <?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$mine) {
          echo hr_empty(5, 'No official business filed yet.');
      } ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>

    <?php if ($decided): ?>
    <section class="hr-card">
      <div class="hr-card-title">Decided in the last 30 days</div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Date</th><th>Time</th><th>Status</th><th>Note</th></tr></thead><tbody>
      <?php foreach ($decided as $r): ?>
        <tr><td data-label="Employee"><?= hr_e($r['name']) ?></td><td data-label="Date"><?= hr_date($r['work_date']) ?></td><td data-label="Time"><?= hr_e($when($r)) ?></td>
          <td data-label="Status"><?= hr_badge($r['status']) ?></td><td data-label="Note"><?= hr_e($r['review_note'] ?: '—') ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>
  </div>

  <?php if (hr_can('ob.request') && !empty($me['employee_id'])): ?>
  <aside class="hr-card">
    <div class="hr-card-title">File official business</div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="request">
      <label class="hr-field"><span>Date</span><input type="date" name="work_date" required value="<?= hr_e(hr_date_in('work_date') ?? date('Y-m-d')) ?>"
        min="<?= date('Y-m-d', strtotime('-' . HR3_REQUEST_MAX_DAYS_BACK . ' days')) ?>" max="<?= date('Y-m-d', strtotime('+' . HR3_REQUEST_MAX_DAYS_AHEAD . ' days')) ?>"></label>
      <label class="hr-check"><input type="checkbox" name="whole_day" value="1"><span>Whole day (uses my scheduled shift)</span></label>
      <label class="hr-field"><span>From</span><input type="time" name="start_time"><small class="hr-muted">Leave empty for a whole day.</small></label>
      <label class="hr-field"><span>To</span><input type="time" name="end_time"></label>
      <label class="hr-field"><span>Where</span><input name="destination" required maxlength="200" placeholder="For example: Supplier warehouse, Pasig"></label>
      <label class="hr-field"><span>Purpose</span><textarea name="purpose" rows="2" maxlength="500" required placeholder="For example: pick up banquet linens"></textarea></label>
      <p class="hr-muted" style="margin:0">Approved official business is not counted as absent, late or undertime, and payroll does not deduct it. File before you go; in an emergency, file within <?= HR3_REQUEST_MAX_DAYS_BACK ?> days.</p>
      <button class="ui-button ui-button-primary" type="submit">Send for approval</button>
    </form>
  </aside>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
