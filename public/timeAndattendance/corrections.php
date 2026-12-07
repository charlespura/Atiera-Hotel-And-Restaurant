<?php
/**
 * HR3 Attendance corrections: every change to a recorded clock time goes through here, with the rules in
 * app/Support/hr3/exceptions.php (hr3_correction_file / _approve / _reject).
 *   File a correction     the employee picks one of their scheduled days in the open cut-off (up to
 *                         attendance_correction_days back), the right times and a reason; it waits (Pending) for the
 *                         approver and shows in My Approvals.
 *   Waiting               approvers (attendance.correction.approve, department or all; never their own) approve, or
 *                         reject with a note.
 *   File for an employee  HR (attendance.correction.approve, all) enters a correction for someone else (never
 *                         themselves): approved at once,
 *                         the employee is told. It replaces the old manual form of the Attendance log.
 *   History               every correction in the approver's scope, with the times before and after.
 * The day picker fills from correctionDays.php. Exceptions and Absences link here with ?for=1&employee=&date=&exception=.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr3/exceptions.php';
hr_require_any('attendance.correction.request', 'attendance.correction.approve');

$me = hr_me();
$canFile = hr_can('attendance.correction.request') && !empty($me['employee_id']);
$canApprove = in_array(hr_scope('attendance.correction.approve'), ['department', 'all'], true);
$canEnterForOthers = hr_scope('attendance.correction.approve') === 'all'; // HR: File for an employee
$days = (int) hr_setting('attendance_correction_days', 7);

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = [];
    if ($action === 'file') {
        $forOther = hr_in('employee_id') !== '';
        if ($forOther ? !$canEnterForOthers : !$canFile) {
            hr_forbidden();
        }
        $done = hr3_correction_file(['employee_id' => hr_in('employee_id'), 'work_date' => hr_in('work_date'), 'clock_in' => hr_in('clock_in'),
            'clock_out' => hr_in('clock_out'), 'reason_type' => hr_in('reason_type'), 'reason' => hr_in('reason'), 'exception_id' => hr_in('exception_id')]);
        if (!$done['ok']) { // back to the same form
            $back = array_filter(['for' => $forOther ? '1' : '', 'employee' => hr_in('employee_id'), 'date' => hr_in('work_date'), 'exception' => hr_in('exception_id')]);
        }
    } elseif ($action === 'cancel') {
        $done = hr3_correction_cancel(hr_in('correction_id'));
    } elseif ($action === 'approve') {
        $done = hr3_correction_approve(hr_in('correction_id'));
    } elseif ($action === 'reject') {
        $done = hr3_correction_reject(hr_in('correction_id'), hr_in('review_note'));
    } else {
        $done = ['ok' => false, 'message' => 'Choose an action.'];
    }
    hr_flash($done['ok'] ? 'success' : 'danger', $done['message']);
    hr_redirect(hr_self($back));
}

// ---- The form: your own, or (approvers) for an employee ----
$mode = $canEnterForOthers && (hr_get('for') === '1' || !$canFile) ? 'for' : ($canFile ? 'mine' : null);
$employees = [];
$formEmployee = '';
if ($mode === 'for') {
    [$where, $params] = hr_scope_filter('attendance.correction.approve');
    foreach (hr_all("SELECT e.employee_id, CONCAT(e.first_name, ' ', e.last_name) AS name, e.employee_code, d.name AS department_name
                       FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id
                      WHERE e.status = 1 AND e.user_id IS NOT NULL AND e.employee_id <> ? AND $where ORDER BY name", [$me['employee_id'] ?? '', ...$params]) as $e) {
        $employees[(string) $e['employee_id']] = $e['name'] . ' (' . trim(($e['employee_code'] ?? '') . ' · ' . ($e['department_name'] ?? ''), ' ·') . ')';
    }
    $formEmployee = isset($employees[hr_get('employee')]) ? hr_get('employee') : '';
}
$formDays = match (true) {
    $mode === 'mine' => hr3_correction_days((string) $me['employee_id'], false),
    $mode === 'for' && $formEmployee !== '' => hr3_correction_days($formEmployee, true),
    default => [],
};
$formDate = hr_date_in('date');
$chosen = null;
foreach ($formDays as $day) {
    if ($day['date'] === $formDate && !$day['pending']) {
        $chosen = $day;
    }
}
$chosen ??= array_values(array_filter($formDays, static fn (array $d): bool => !$d['pending']))[0] ?? null;
$formException = hr_get('exception');

// ---- Lists ----
$mine = $canFile ? hr_all("SELECT * FROM attendance_corrections WHERE employee_id = ? ORDER BY created_at DESC LIMIT 100", [$me['employee_id']]) : [];
$queue = [];
$history = [];
$historyFilters = ['q' => mb_substr(hr_get('q'), 0, 60), 'from' => hr_date_in('from') ?? date('Y-m-d', strtotime('-60 days')), 'to' => hr_date_in('to') ?? date('Y-m-d'),
    'status' => in_array(hr_get('status'), ['Pending', 'Approved', 'Rejected', 'Cancelled'], true) ? hr_get('status') : '',
    'source' => in_array(hr_get('source'), ['Employee', 'HR entry'], true) ? hr_get('source') : ''];
if ($canApprove) {
    [$where, $params] = hr_scope_filter('attendance.correction.approve');
    $queue = hr_all(
        "SELECT c.*, CONCAT(e.first_name, ' ', e.last_name) AS name, e.user_id, e.department_id, d.name AS department_name, s.name AS shift_name, s.start_time, s.end_time
                       FROM attendance_corrections c JOIN employees e ON e.employee_id = c.employee_id LEFT JOIN departments d ON d.department_id = e.department_id
                       JOIN employee_schedules es ON es.schedule_id = c.schedule_id LEFT JOIN shifts s ON s.shift_id = es.shift_id
                      WHERE c.status = 'Pending' AND c.employee_id <> ? AND c.requested_by <> ? AND $where ORDER BY c.work_date, c.created_at",
        [$me['employee_id'] ?? '', $me['user_id'] ?? '', ...$params]
    );

    $hw = [$where, 'c.work_date BETWEEN ? AND ?'];
    $hp = [...$params, $historyFilters['from'], $historyFilters['to']];
    if ($historyFilters['q'] !== '') {
        $hw[] = "(CONCAT(e.first_name, ' ', e.last_name) LIKE ? OR e.employee_code LIKE ?)";
        array_push($hp, '%' . $historyFilters['q'] . '%', '%' . $historyFilters['q'] . '%');
    }
    foreach (['status', 'source'] as $key) {
        if ($historyFilters[$key] !== '') {
            $hw[] = "c.$key = ?";
            $hp[] = $historyFilters[$key];
        }
    }
    $history = hr_all("SELECT c.*, CONCAT(e.first_name, ' ', e.last_name) AS name, e.employee_code,
                              COALESCE(CONCAT(fe.first_name, ' ', fe.last_name), fu.username) AS filed_by_name,
                              COALESCE(CONCAT(re.first_name, ' ', re.last_name), ru.username) AS reviewed_by_name
                         FROM attendance_corrections c JOIN employees e ON e.employee_id = c.employee_id
                         LEFT JOIN users fu ON fu.user_id = COALESCE(c.filed_by, c.requested_by) LEFT JOIN employees fe ON fe.user_id = COALESCE(c.filed_by, c.requested_by)
                         LEFT JOIN users ru ON ru.user_id = c.reviewed_by LEFT JOIN employees re ON re.user_id = c.reviewed_by
                        WHERE " . implode(' AND ', $hw) . ' ORDER BY c.work_date DESC, c.created_at DESC LIMIT 500', $hp);
}
$when = static fn (?string $value): string => $value ? date('M j, g:i A', strtotime($value)) : '—';
$time = static fn (?string $value): string => $value ? date('g:i A', strtotime($value)) : '—';
$reasonText = static fn (array $c): string => ($c['reason_type'] ? hr3_correction_reason_label($c['reason_type']) . ($c['reason'] !== hr3_correction_reason_label($c['reason_type']) ? ': ' . $c['reason'] : '') : $c['reason']);
$dayOptions = static function (array $list, ?array $chosen): string {
    $html = '';
    foreach ($list as $day) {
        $html .= '<option value="' . hr_e($day['date']) . '"' . ($chosen && $chosen['date'] === $day['date'] ? ' selected' : '') . ($day['pending'] ? ' disabled' : '')
            . ' data-in="' . hr_e($day['in']) . '" data-out="' . hr_e($day['out']) . '" data-shift="' . hr_e($day['shift']) . '"'
            . ' data-recorded="' . hr_e($day['recorded']) . '">'
            . hr_e($day['label'] . ($day['pending'] ? ' (correction pending)' : '')) . '</option>';
    }
    return $html;
};
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Attendance corrections'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Time & Attendance | Corrections', 'attendance'); ?>

<div class="<?= $mode ? 'hr-split hr-split-form' : '' ?>">
  <div>
    <?php if ($canApprove): ?>
    <section class="hr-card">
      <div class="hr-card-title">Waiting for your approval <small><?= count($queue) ?> correction(s)</small></div>
      <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr><th>Employee</th><th>Day and shift</th><th>Recorded</th><th>Asked for</th><th>Reason</th><th>Decision</th></tr></thead><tbody>
      <?php foreach ($queue as $c): ?>
        <tr>
          <td data-label="Employee"><strong><?= hr_e($c['name']) ?></strong><br><small class="hr-muted"><?= hr_e($c['department_name'] ?? '') ?></small></td>
          <td data-label="Day and shift"><?= hr_date($c['work_date'], 'D, M j') ?><br><small class="hr-muted"><?= hr_e(hr3n_shift($c['shift_name'], $c['start_time'], $c['end_time'])) ?></small></td>
          <td data-label="Recorded"><small>In <?= hr_e($when($c['old_clock_in'])) ?><br>Out <?= hr_e($when($c['old_clock_out'])) ?></small></td>
          <td data-label="Asked for"><small>In <strong><?= hr_e($c['clock_in'] ? $when($c['clock_in']) : 'no change') ?></strong><br>Out <strong><?= hr_e($c['clock_out'] ? $when($c['clock_out']) : 'no change') ?></strong></small></td>
          <td data-label="Reason"><?= hr_e($reasonText($c)) ?></td>
          <td data-label="Decision">
            <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="correction_id" value="<?= hr_e($c['correction_id']) ?>">
              <button class="ui-action ui-action-approve" name="action" value="approve">Approve</button></form>
            <details style="margin-top:6px"><summary class="ui-action ui-action-reject" style="cursor:pointer;display:inline-flex">Reject</summary>
              <form method="post" class="hr-form" style="margin-top:8px;gap:8px"><?= hr_csrf_field() ?><input type="hidden" name="action" value="reject">
                <input type="hidden" name="correction_id" value="<?= hr_e($c['correction_id']) ?>">
                <label class="hr-field"><span>Why? (the employee sees this)</span><textarea name="review_note" rows="2" maxlength="500" required></textarea></label>
                <button class="ui-action ui-action-reject" type="submit">Reject correction</button>
              </form>
            </details>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$queue) {
          echo hr_empty(6, 'Nothing waiting for you.');
      } ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>

    <?php if ($canFile): ?>
    <section class="hr-card">
      <div class="hr-card-title">My corrections</div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Day</th><th>Before</th><th>After</th><th>Reason</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($mine as $c): ?>
        <tr>
          <td data-label="Day" data-order="<?= hr_e($c['work_date']) ?>"><?= hr_date($c['work_date'], 'D, M j') ?></td>
          <td data-label="Before"><small>In <?= hr_e($time($c['old_clock_in'])) ?><br>Out <?= hr_e($time($c['old_clock_out'])) ?></small></td>
          <td data-label="After"><small>In <?= hr_e($c['clock_in'] ? $time($c['clock_in']) : 'no change') ?><br>Out <?= hr_e($c['clock_out'] ? $time($c['clock_out']) : 'no change') ?></small></td>
          <td data-label="Reason"><?= hr_e($reasonText($c)) ?><?= $c['review_note'] ? '<br><small class="hr-muted">Approver: ' . hr_e($c['review_note']) . '</small>' : '' ?><?= ($c['source'] ?? '') === 'HR entry' ? '<br><small class="hr-muted">Entered by HR</small>' : '' ?></td>
          <td data-label="Status"><?= hr_badge($c['status']) ?></td>
          <td data-label=""><?php if ($c['status'] === 'Pending'): ?>
            <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="correction_id" value="<?= hr_e($c['correction_id']) ?>">
              <button class="ui-action ui-action-delete" name="action" value="cancel" data-ui-confirm="Cancel this correction?" data-ui-confirm-accept="Cancel correction">Cancel</button></form>
          <?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$mine) {
          echo hr_empty(6, 'No corrections filed.');
      } ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>

    <?php if ($canApprove): ?>
    <section class="hr-card">
      <div class="hr-card-title">History <small>Every correction, with the times before and after</small></div>
      <form method="get" class="hr-filters">
        <label class="hr-field"><span>Employee</span><input type="search" name="q" value="<?= hr_e($historyFilters['q']) ?>" placeholder="Name or code"></label>
        <label class="hr-field"><span>From</span><input type="date" name="from" value="<?= hr_e($historyFilters['from']) ?>"></label>
        <label class="hr-field"><span>To</span><input type="date" name="to" value="<?= hr_e($historyFilters['to']) ?>"></label>
        <label class="hr-field"><span>Status</span><select name="status"><?= hr_options_map(['Pending' => 'Pending', 'Approved' => 'Approved', 'Rejected' => 'Rejected', 'Cancelled' => 'Cancelled'], $historyFilters['status'], true, 'All') ?></select></label>
        <label class="hr-field"><span>Filed by</span><select name="source"><?= hr_options_map(['Employee' => 'Employee', 'HR entry' => 'HR entry'], $historyFilters['source'], true, 'All') ?></select></label>
        <div class="hr-actions"><button class="ui-button ui-button-primary" type="submit">Filter</button><a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self()) ?>">Clear</a></div>
      </form>
      <div class="ui-table-scroll"><table class="ui-table" data-order='[[0, "desc"]]'><thead><tr><th>Day</th><th>Employee</th><th>Before</th><th>After</th><th>Reason</th><th>Filed</th><th>Status</th><th>Decided</th></tr></thead><tbody>
      <?php foreach ($history as $c): ?>
        <tr>
          <td data-label="Day" data-order="<?= hr_e($c['work_date']) ?>"><?= hr_date($c['work_date'], 'D, M j, Y') ?></td>
          <td data-label="Employee"><strong><?= hr_e($c['name']) ?></strong><br><small class="hr-muted"><?= hr_e($c['employee_code'] ?? '') ?></small></td>
          <td data-label="Before"><small>In <?= hr_e($when($c['old_clock_in'])) ?><br>Out <?= hr_e($when($c['old_clock_out'])) ?></small></td>
          <td data-label="After"><small>In <?= hr_e($c['clock_in'] ? $when($c['clock_in']) : 'no change') ?><br>Out <?= hr_e($c['clock_out'] ? $when($c['clock_out']) : 'no change') ?></small></td>
          <td data-label="Reason"><?= hr_e($reasonText($c)) ?></td>
          <td data-label="Filed"><?= hr_e($c['source'] ?? 'Employee') ?><br><small class="hr-muted"><?= hr_e($c['filed_by_name'] ?? '—') ?>, <?= hr_e($when($c['created_at'])) ?></small></td>
          <td data-label="Status"><?= hr_badge($c['status']) ?></td>
          <td data-label="Decided"><small><?= $c['reviewed_at'] ? hr_e(($c['reviewed_by_name'] ?? '—') . ', ' . $when($c['reviewed_at'])) : '—' ?><?= $c['review_note'] ? '<br>' . hr_e($c['review_note']) : '' ?></small></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$history) {
          echo hr_empty(8, 'No corrections for these filters.');
      } ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>
  </div>

  <?php if ($mode): ?>
  <aside class="hr-card" id="correctionForm">
    <div class="hr-card-title"><?= $mode === 'for' ? 'File for an employee' : 'File a correction' ?>
      <?php if ($canFile && $canEnterForOthers): ?><small><a class="hr-link" href="<?= hr_e(hr_self($mode === 'for' ? [] : ['for' => '1'])) ?>"><?= $mode === 'for' ? 'My own instead' : 'For an employee instead' ?></a></small><?php endif; ?>
    </div>
    <form method="post" class="hr-form" data-correction-form><?= hr_csrf_field() ?><input type="hidden" name="action" value="file">
      <input type="hidden" name="exception_id" value="<?= hr_e($formException) ?>">
      <?php if ($mode === 'for'): ?>
        <label class="hr-field"><span>Employee</span><select name="employee_id" required data-correction-employee><?= hr_options_map($employees, $formEmployee, true, 'Choose the employee…') ?></select></label>
      <?php endif; ?>
      <label class="hr-field"><span>Work day</span><select name="work_date" required data-correction-day>
        <?php if (!$formDays): ?><option value=""><?= $mode === 'for' && $formEmployee === '' ? 'Choose the employee first' : 'No scheduled days to correct' ?></option><?php endif; ?>
        <?= $dayOptions($formDays, $chosen) ?></select>
        <small data-correction-shift><?= $chosen ? hr_e($chosen['shift']) : '' ?></small></label>
      <p class="hr-muted" style="margin:0" data-correction-recorded><?= $chosen ? 'Recorded: ' . hr_e($chosen['recorded']) : '' ?></p>
      <div class="hr-form-row">
        <label class="hr-field"><span>Clock-in</span><input type="time" name="clock_in" value="<?= hr_e($chosen['in'] ?? '') ?>" data-correction-in></label>
        <label class="hr-field"><span>Clock-out</span><input type="time" name="clock_out" value="<?= hr_e($chosen['out'] ?? '') ?>" data-correction-out></label>
      </div>
      <small class="hr-muted">Change only what is wrong. For a night shift, a morning clock-out is saved on the next day.</small>
      <label class="hr-field"><span>Reason</span><select name="reason_type" required><?= hr_options_map(HR3_CORRECTION_REASONS, $formException !== '' ? 'forgot' : null, true, 'Choose…') ?></select></label>
      <label class="hr-field"><span>Note</span><textarea name="reason" rows="2" maxlength="500" placeholder="For example: the kiosk was down when I left at 5:00 PM (needed for Other)"></textarea></label>
      <p class="hr-muted" style="margin:0"><?= $mode === 'for'
          ? 'Saved and approved at once with you as the approver; the employee is told. The timesheet is recalculated.'
          : 'Only your scheduled days of the last ' . $days . ' days in an open cut-off. Your timesheet changes once your approver approves.' ?></p>
      <button class="ui-button ui-button-primary" type="submit"><?= $mode === 'for' ? 'Save correction' : 'Send for approval' ?></button>
    </form>
  </aside>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
<?php if ($mode): ?>
<script>
// Day picker: choosing the employee loads their correctable days (correctionDays.php); choosing a day shows its shift
// and recorded times and fills the time fields with them.
(function () {
  var form = document.querySelector('[data-correction-form]');
  if (!form) return;
  var employee = form.querySelector('[data-correction-employee]');
  var day = form.querySelector('[data-correction-day]');
  var shift = form.querySelector('[data-correction-shift]');
  var recorded = form.querySelector('[data-correction-recorded]');
  var clockIn = form.querySelector('[data-correction-in]');
  var clockOut = form.querySelector('[data-correction-out]');
  var url = <?= json_encode(app_url('/timeAndattendance/correctionDays.php')) ?>;
  function show() {
    var option = day.options[day.selectedIndex];
    var has = option && option.value;
    shift.textContent = has ? option.getAttribute('data-shift') : '';
    recorded.textContent = has ? 'Recorded: ' + option.getAttribute('data-recorded') : '';
    clockIn.value = has ? option.getAttribute('data-in') : '';
    clockOut.value = has ? option.getAttribute('data-out') : '';
  }
  function fill(days, message) {
    day.innerHTML = '';
    if (!days.length) {
      day.add(new Option(message, ''));
    }
    days.forEach(function (d) {
      var option = new Option(d.label + (d.pending ? ' (correction pending)' : ''), d.date);
      option.disabled = d.pending;
      option.setAttribute('data-in', d.in);
      option.setAttribute('data-out', d.out);
      option.setAttribute('data-shift', d.shift);
      option.setAttribute('data-recorded', d.recorded);
      day.add(option);
    });
    var first = Array.prototype.find.call(day.options, function (o) { return !o.disabled && o.value; });
    if (first) day.value = first.value;
    show();
  }
  day.addEventListener('change', show);
  if (employee) {
    employee.addEventListener('change', function () {
      if (!employee.value) { fill([], 'Choose the employee first'); return; }
      fill([], 'Loading…');
      fetch(url + '?employee_id=' + encodeURIComponent(employee.value), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then(function (response) { return response.json(); })
        .then(function (data) { fill(data.days || [], data.error || 'No scheduled days to correct'); })
        .catch(function () { fill([], 'Could not load the days. Try again.'); });
    });
  }
})();
</script>
<?php endif; ?>
</body>
</html>
