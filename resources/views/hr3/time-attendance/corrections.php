<?php
/**
 * hr3/time-attendance/corrections.php, drawn by app/Http/Controllers/Hr3/TimeAttendance/CorrectionsController.php.
 *
 * Values from the controller: $canApprove, $canEnterForOthers, $canFile, $chosen, $dayOptions, $days, $employees, $formDays, $formEmployee, $formException, $history, $historyFilters, $mine, $mode, $queue, $reasonText, $time, $when.
 */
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
// Day picker: choosing the employee loads their correctable days (correction-days.php); choosing a day shows its shift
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
  var url = <?= json_encode(app_url('/hr3/time-attendance/correction-days.php')) ?>;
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
