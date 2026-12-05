<?php
/**
 * HR3 Attendance corrections (app/Support/hr3/exceptions.php): the employee files the right clock-in and/or
 * clock-out of a scheduled work day (a missed clock-out, the kiosk was down, a wrong time), up to
 * attendance_correction_days after the day. The manager approves (attendance.correction.approve for the
 * department, or HR for everyone; never their own). Approving changes the attendance, sends the timesheet back
 * to Pending to be recalculated, removes an absence not yet deducted and checks the day's exceptions again.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr3/exceptions.php';
hr_require_any('attendance.correction.request', 'attendance.correction.approve');

$me = hr_me();
$canFile = hr_can('attendance.correction.request') && !empty($me['employee_id']);
$canApprove = in_array(hr_scope('attendance.correction.approve'), ['department', 'all'], true);
$days = (int) hr_setting('attendance_correction_days', 7);

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    if ($action === 'file') {
        hr_require('attendance.correction.request');
        $done = hr3_correction_file(['work_date' => hr_in('work_date'), 'clock_in' => hr_in('clock_in'), 'clock_out' => hr_in('clock_out'),
            'reason' => hr_in('reason'), 'exception_id' => hr_in('exception_id')]);
    } elseif ($action === 'cancel') {
        $done = hr3_correction_cancel(hr_in('correction_id'));
    } elseif (in_array($action, ['approve', 'reject'], true)) {
        $done = hr3_correction_decide(hr_in('correction_id'), $action === 'approve' ? 'Approved' : 'Rejected', hr_in('review_note'));
    } else {
        $done = ['ok' => false, 'message' => 'Choose an action.'];
    }
    hr_flash($done['ok'] ? 'success' : 'danger', $done['message']);
    hr_redirect(hr_self());
}

// The form can start from an exception ("File a correction") or a date.
$prefillDate = hr_date_in('date');
$prefillException = hr_get('exception');
$prefill = ['in' => '', 'out' => ''];
$shiftText = '';
if ($prefillDate && $canFile) {
    $schedule = hr3_schedule_rows((string) $me['employee_id'], $prefillDate, $prefillDate)[$prefillDate] ?? null;
    if (hr3_day_kind($schedule) === 'work') {
        [$from, $to] = hr3_window($prefillDate, $schedule['start_time'], $schedule['end_time'], (bool) $schedule['is_overnight']);
        $shiftText = $schedule['shift_name'] . ' ' . date('g:i A', $from) . '–' . date('g:i A', $to);
        $current = hr_one('SELECT clock_in, clock_out FROM attendance WHERE schedule_id = ? LIMIT 1', [$schedule['schedule_id']]);
        $prefill['in'] = date('Y-m-d\TH:i', $current['clock_in'] ? strtotime($current['clock_in']) : $from);
        $prefill['out'] = date('Y-m-d\TH:i', !empty($current['clock_out']) ? strtotime($current['clock_out']) : $to);
    }
}

$mine = $canFile ? hr_all("SELECT * FROM attendance_corrections WHERE employee_id = ? ORDER BY created_at DESC", [$me['employee_id']]) : [];
$queue = [];
$decided = [];
if ($canApprove) {
    [$where, $params] = hr_scope_filter('attendance.correction.approve');
    $queue = hr_all("SELECT c.*, CONCAT(e.first_name, ' ', e.last_name) AS name, e.user_id, d.name AS department_name, s.name AS shift_name, s.start_time, s.end_time, s.is_overnight
                       FROM attendance_corrections c JOIN employees e ON e.employee_id = c.employee_id LEFT JOIN departments d ON d.department_id = e.department_id
                       JOIN employee_schedules es ON es.schedule_id = c.schedule_id LEFT JOIN shifts s ON s.shift_id = es.shift_id
                      WHERE c.status = 'Pending' AND c.employee_id <> ? AND c.requested_by <> ? AND $where ORDER BY c.work_date, c.created_at",
        [$me['employee_id'] ?? '', $me['user_id'] ?? '', ...$params]);
    $decided = hr_all("SELECT c.*, CONCAT(e.first_name, ' ', e.last_name) AS name FROM attendance_corrections c JOIN employees e ON e.employee_id = c.employee_id
                        WHERE c.status IN ('Approved', 'Rejected') AND c.employee_id <> ? AND c.reviewed_at >= NOW() - INTERVAL 30 DAY AND $where
                        ORDER BY c.reviewed_at DESC LIMIT 30", [$me['employee_id'] ?? '', ...$params]);
}
$when = static fn (?string $value): string => $value ? date('M j, g:i A', strtotime($value)) : '—';
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Attendance corrections'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Time and Attendance | Corrections', 'attendance'); ?>

<div class="hr-split hr-split-form">
  <div>
    <?php if ($canApprove): ?>
    <section class="hr-card">
      <div class="hr-card-title">Waiting for your approval <small><?= count($queue) ?> correction(s)</small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Day and shift</th><th>Recorded</th><th>Asked for</th><th>Reason</th><th>Decision</th></tr></thead><tbody>
      <?php foreach ($queue as $c): ?>
        <tr>
          <td data-label="Employee"><strong><?= hr_e($c['name']) ?></strong><br><small class="hr-muted"><?= hr_e($c['department_name'] ?? '') ?></small></td>
          <td data-label="Day and shift"><?= hr_date($c['work_date'], 'D, M j') ?><br><small class="hr-muted"><?= hr_e(hr3n_shift($c['shift_name'], $c['start_time'], $c['end_time'])) ?></small></td>
          <td data-label="Recorded"><small>In <?= hr_e($when($c['old_clock_in'])) ?><br>Out <?= hr_e($when($c['old_clock_out'])) ?></small></td>
          <td data-label="Asked for"><small>In <strong><?= hr_e($c['clock_in'] ? $when($c['clock_in']) : 'no change') ?></strong><br>Out <strong><?= hr_e($c['clock_out'] ? $when($c['clock_out']) : 'no change') ?></strong></small></td>
          <td data-label="Reason"><?= hr_e($c['reason']) ?></td>
          <td data-label="Decision">
            <form method="post" class="hr-inline-form" style="flex-wrap:wrap"><?= hr_csrf_field() ?><input type="hidden" name="correction_id" value="<?= hr_e($c['correction_id']) ?>">
              <input class="hr-input" name="review_note" maxlength="500" placeholder="Note (needed to reject)" aria-label="Note for <?= hr_e($c['name']) ?>">
              <button class="ui-action ui-action-approve" name="action" value="approve">Approve</button>
              <button class="ui-action ui-action-reject" name="action" value="reject">Reject</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$queue) echo hr_empty(6, 'Nothing waiting for you.'); ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>

    <?php if ($canFile): ?>
    <section class="hr-card">
      <div class="hr-card-title">My corrections</div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Day</th><th>Asked for</th><th>Reason</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($mine as $c): ?>
        <tr>
          <td data-label="Day"><?= hr_date($c['work_date'], 'D, M j') ?></td>
          <td data-label="Asked for"><small><?= hr_e(hr3_correction_text($c['clock_in'], $c['clock_out'])) ?></small></td>
          <td data-label="Reason"><?= hr_e($c['reason']) ?><?= $c['review_note'] ? '<br><small class="hr-muted">Approver: ' . hr_e($c['review_note']) . '</small>' : '' ?></td>
          <td data-label="Status"><?= hr_badge($c['status']) ?></td>
          <td data-label=""><?php if ($c['status'] === 'Pending'): ?>
            <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="correction_id" value="<?= hr_e($c['correction_id']) ?>">
              <button class="ui-action ui-action-delete" name="action" value="cancel" data-ui-confirm="Cancel this correction?" data-ui-confirm-accept="Cancel correction">Cancel</button></form>
          <?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$mine) echo hr_empty(5, 'No corrections filed.'); ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>

    <?php if ($decided): ?>
    <section class="hr-card">
      <div class="hr-card-title">Decided in the last 30 days</div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Day</th><th>Asked for</th><th>Status</th><th>Note</th></tr></thead><tbody>
      <?php foreach ($decided as $c): ?>
        <tr><td data-label="Employee"><?= hr_e($c['name']) ?></td><td data-label="Day"><?= hr_date($c['work_date'], 'M j') ?></td>
          <td data-label="Asked for"><small><?= hr_e(hr3_correction_text($c['clock_in'], $c['clock_out'])) ?></small></td>
          <td data-label="Status"><?= hr_badge($c['status']) ?></td><td data-label="Note"><?= hr_e($c['review_note'] ?: '—') ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>
  </div>

  <?php if ($canFile): ?>
  <aside class="hr-card">
    <div class="hr-card-title">File a correction <?= $shiftText !== '' ? '<small>' . hr_e($shiftText) . '</small>' : '' ?></div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="file">
      <input type="hidden" name="exception_id" value="<?= hr_e($prefillException) ?>">
      <label class="hr-field"><span>Work day</span><input type="date" name="work_date" required value="<?= hr_e($prefillDate ?? date('Y-m-d')) ?>"
        min="<?= date('Y-m-d', strtotime("-$days days")) ?>" max="<?= date('Y-m-d') ?>"
        onchange="if (this.value) window.location.search = '?date=' + this.value"></label>
      <label class="hr-field"><span>Clock-in</span><input type="datetime-local" name="clock_in" value="<?= hr_e($prefill['in']) ?>"><small>Leave empty to keep the recorded clock-in.</small></label>
      <label class="hr-field"><span>Clock-out</span><input type="datetime-local" name="clock_out" value="<?= hr_e($prefill['out']) ?>"><small>Use the next day's date for a night shift.</small></label>
      <label class="hr-field"><span>Reason</span><textarea name="reason" rows="2" maxlength="500" required placeholder="For example: the kiosk was down when I left at 3:10 PM"></textarea></label>
      <p class="hr-muted" style="margin:0">For a day you worked that has a wrong or missing time. File within <?= $days ?> days. Your timesheet changes once your manager approves.</p>
      <button class="ui-button ui-button-primary" type="submit">Send for approval</button>
    </form>
  </aside>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
