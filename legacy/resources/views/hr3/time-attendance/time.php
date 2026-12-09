<?php
/**
 * hr3/time-attendance/time.php, drawn by app/Http/Controllers/Hr3/TimeAttendance/TimeController.php.
 *
 * Values from the controller: $accessScope, $attendanceFilter, $canEnter, $empCount, $heatmap_data, $inDept, $insights, $latest, $listFrom, $listTo, $myAttendance, $personalInsights, $personalPredictions, $predictions, $riskTone, $today, $tone, $totalAtt, $totalHours, $totalSched, $worked.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Attendance log'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Time and attendance', 'attendance'); ?>

<?php if ($accessScope !== 'own'): ?>
<div class="hr-grid hr-grid-4">
  <?= erp_stat('Employees', (string) $empCount, $inDept ? 'In your department' : 'All departments') ?>
  <?= erp_stat('Scheduled today', (string) $totalSched, hr_date($today)) ?>
  <?= erp_stat('Attendance today', (string) $totalAtt, 'Clock-ins on today\'s schedule') ?>
  <?= erp_stat('Hours worked today', (string) $totalHours, 'Recorded so far') ?>
</div>

<div>
  <?php if ($canEnter): ?>
    <p class="hr-alert hr-alert-info">To fix someone's clock times, use <a class="hr-link" href="<?= hr_e(app_url('/hr3/time-attendance/corrections.php?for=1')) ?>#correctionForm">Corrections → File for an employee</a>: it is saved with the times before and after, and the employee is told.</p>
  <?php endif; ?>
  <div>
    <section class="hr-card">
      <div class="hr-card-title">Attendance insights <small>Updated every 10 minutes</small></div>
      <div class="hr-grid hr-grid-3">
        <?php foreach ($insights as $insight): ?>
          <div class="hr-stat"><div class="hr-stat-label"><span class="hr-badge <?= $tone((string) ($insight['type'] ?? '')) ?>"><?= hr_e(ucfirst((string) ($insight['type'] ?? 'info'))) ?></span></div>
            <div style="font-weight:600;margin:8px 0 4px"><?= hr_e($insight['title']) ?></div><div class="hr-stat-note"><?= hr_e($insight['message']) ?></div></div>
        <?php endforeach; ?>
      </div>
    </section>

    <section class="hr-card">
      <div class="hr-card-title">Workforce presence now <small>By department</small></div>
      <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr><th>Department</th><th class="hr-num">Present</th><th class="hr-num">On break</th><th>Presence</th></tr></thead><tbody>
      <?php foreach ($heatmap_data['data'] as $dept): ?>
        <tr>
          <td data-label="Department"><strong><?= hr_e($dept['department']) ?></strong></td>
          <td data-label="Present" class="hr-num"><?= (int) $dept['present'] ?> / <?= (int) $dept['total'] ?></td>
          <td data-label="On break" class="hr-num"><?= (int) $dept['on_break'] ?></td>
          <td data-label="Presence"><div style="display:flex;align-items:center;gap:8px"><div style="flex:1;min-width:80px;height:8px;border-radius:99px;background:var(--border)" role="progressbar" aria-valuenow="<?= (int) $dept['percentage'] ?>" aria-valuemin="0" aria-valuemax="100" aria-label="<?= hr_e($dept['department']) ?> presence"><div style="height:8px;border-radius:99px;background:var(--accent);width:<?= (int) $dept['percentage'] ?>%"></div></div><span><?= (int) $dept['percentage'] ?>%</span></div></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$heatmap_data['data']) {
          echo hr_empty(4, 'No departments to show.');
      } ?>
      </tbody></table></div>
    </section>

    <?php if (!empty($predictions)): ?>
    <section class="hr-card">
      <div class="hr-card-title">Predictive alerts <small>From recent attendance patterns</small></div>
      <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr><th>About</th><th>Alert</th><th>Risk</th></tr></thead><tbody>
      <?php foreach ($predictions as $prediction): $type = $prediction['type'] ?? ''; ?>
        <?php if ($type === 'employee'): ?>
          <tr><td data-label="About"><strong><?= hr_e($prediction['employee'] ?? 'Unknown Employee') ?></strong><br><small class="hr-muted"><?= hr_e($prediction['department'] ?? 'N/A') ?></small></td>
            <td data-label="Alert"><?= hr_e($prediction['prediction'] ?? 'No prediction available') ?><?= isset($prediction['reason']) ? '<br><small class="hr-muted">' . hr_e($prediction['reason']) . '</small>' : '' ?></td>
            <td data-label="Risk"><span class="hr-badge <?= $riskTone($prediction['confidence'] ?? 0) ?>"><?= hr_e((string) ($prediction['confidence'] ?? 'N/A')) ?></span></td></tr>
        <?php elseif ($type === 'department'): ?>
          <tr><td data-label="About"><strong><?= hr_e($prediction['department'] ?? 'Unknown Department') ?></strong><br><small class="hr-muted">Department</small></td>
            <td data-label="Alert"><?= hr_e($prediction['prediction'] ?? 'No prediction available') ?><?= isset($prediction['recommendation']) ? '<br><small class="hr-muted">Recommendation: ' . hr_e($prediction['recommendation']) . '</small>' : '' ?></td>
            <td data-label="Risk"><span class="hr-badge hr-badge-warning">Department</span></td></tr>
        <?php elseif ($type === 'peak'): ?>
          <tr><td data-label="About"><strong>Peak hour</strong></td><td data-label="Alert"><?= hr_e($prediction['message'] ?? 'No message available') ?></td><td data-label="Risk"><span class="hr-badge hr-badge-info">Info</span></td></tr>
        <?php endif; ?>
      <?php endforeach; ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>
  </div>

</div>

<section class="hr-card">
  <div class="hr-card-title">Attendance records <small><?= hr_e(hr_date($listFrom)) ?> – <?= hr_e(hr_date($listTo)) ?></small></div>
  <form method="get" class="hr-filters">
    <label class="hr-field"><span>From</span><input type="date" name="from" value="<?= hr_e($listFrom) ?>"></label>
    <label class="hr-field"><span>To</span><input type="date" name="to" value="<?= hr_e($listTo) ?>"></label>
    <input type="hidden" name="filter" value="<?= hr_e($attendanceFilter) ?>">
    <div class="hr-actions"><button class="ui-button ui-button-primary" type="submit">Show</button><a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self()) ?>">Last 31 days</a>
      <a class="ui-button ui-button-secondary" href="<?= hr_e(app_url('/hr3/time-attendance/employee-attendance-report.php?' . http_build_query(['start' => $listFrom, 'end' => $listTo]))) ?>">Export PDF</a></div>
  </form>
  <?php $attendanceFilters = ['all' => 'All', 'late' => 'Late', 'missing_clock_out' => 'Missing clock-out', 'break_violation' => 'Break violations', 'no_photo' => 'No photo']; ?>
  <nav class="attendance-filter-buttons" aria-label="Filter attendance records">
    <?php foreach ($attendanceFilters as $filterValue => $filterLabel): ?>
      <a class="ui-action<?= $attendanceFilter === $filterValue ? ' attendance-filter-active' : '' ?>" href="<?= hr_e(hr_self(['from' => $listFrom, 'to' => $listTo, 'filter' => $filterValue])) ?>"<?= $attendanceFilter === $filterValue ? ' aria-current="page"' : '' ?>><?= hr_e($filterLabel) ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="ui-table-scroll">
    <table id="attendanceTable" class="ui-table attendance-logs-table" data-dt-server="<?= hr_e(hr_self(['dt' => 1, 'from' => $listFrom, 'to' => $listTo, 'filter' => $attendanceFilter])) ?>" data-order='[[1, "desc"]]'>
      <thead><tr><th>Employee</th><th>Date</th><th>Time</th><th>Break</th><th class="hr-num">Hours</th><th>Status</th><th data-orderable="false">Photos</th></tr></thead>
      <tbody><tr><td colspan="7">No attendance records found for these dates.</td></tr></tbody>
    </table>
  </div>
  <dialog id="attendancePhotoDialog" class="attendance-photo-dialog" aria-label="Attendance photo">
    <button class="attendance-photo-close" type="button" aria-label="Close photo">×</button>
    <img id="attendancePhotoDialogImage" src="" alt="">
  </dialog>
  <script>
  (function () {
    var dialog = document.getElementById('attendancePhotoDialog');
    var image = document.getElementById('attendancePhotoDialogImage');
    if (!dialog || !image) return;
    document.addEventListener('click', function (event) {
      var link = event.target.closest && event.target.closest('[data-attendance-photo]');
      if (link) {
        event.preventDefault();
        image.src = link.getAttribute('data-attendance-photo');
        image.alt = link.getAttribute('data-photo-label') || 'Attendance photo';
        if (typeof dialog.showModal === 'function') dialog.showModal();
        else window.open(image.src, '_blank', 'noopener');
        return;
      }
      if (event.target.closest && event.target.closest('.attendance-photo-close')) dialog.close();
    });
    dialog.addEventListener('click', function (event) {
      if (event.target === dialog) dialog.close();
    });
    dialog.addEventListener('close', function () { image.removeAttribute('src'); });
  })();
  </script>
</section>

<?php else: ?>
<div class="hr-grid hr-grid-3">
  <?= erp_stat("Today's status", !empty($latest['clock_in']) ? (empty($latest['clock_out']) ? 'Clocked in' : 'Clocked out') : 'Not clocked in',
      !empty($latest['clock_in']) ? 'Clocked in at ' . date('H:i', strtotime($latest['clock_in'])) : 'Latest attendance') ?>
  <?= erp_stat('Hours worked', formatHoursWorked(max(0, $worked) / 3600) ?: '0 min', 'Latest attendance, less the break') ?>
  <?= erp_stat(
      'Break',
      !empty($latest['break_in']) && empty($latest['break_out']) ? 'On break' : (!empty($latest['break_out']) ? 'Taken' : 'Not taken'),
      !empty($latest['break_in']) && empty($latest['break_out']) ? 'Since ' . date('H:i', strtotime($latest['break_in'])) : 'Latest attendance'
  ) ?>
</div>

<section class="hr-card">
  <div class="hr-card-title">My attendance insights <small>Updated every 10 minutes</small></div>
  <div class="hr-grid hr-grid-3">
    <?php foreach ($personalInsights as $insight): ?>
      <div class="hr-stat"><div style="font-weight:600;margin-bottom:4px"><?= hr_e($insight['title']) ?></div><div class="hr-stat-note"><?= hr_e($insight['message']) ?></div></div>
    <?php endforeach; ?>
    <?php if (!empty($personalPredictions[0]['prediction'])): ?>
      <div class="hr-stat"><div style="font-weight:600;margin-bottom:4px">Suggestion</div><div class="hr-stat-note"><?= hr_e($personalPredictions[0]['prediction']) ?></div></div>
    <?php endif; ?>
  </div>
</section>

<section class="hr-card">
  <div class="hr-card-title">My attendance <small>Break in and break out while you are clocked in</small></div>
  <form method="post" id="breakForm"><?= hr_csrf_field() ?></form>
  <div class="ui-table-scroll"><table class="ui-table" data-order='[[0, "desc"]]'><thead><tr><th>Work date</th><th>Clock in</th><th>Clock out</th><th>Break in</th><th>Break out</th><th>Break</th><th>Hours worked</th><th>Remarks</th></tr></thead><tbody>
  <?php foreach ($myAttendance as $row): ?>
    <tr>
      <td data-label="Work date" style="white-space:nowrap"><?= hr_e($row['work_date'] ?? '') ?></td>
      <td data-label="Clock in" style="white-space:nowrap"><?= hr_e($row['clock_in'] ?? '') ?></td>
      <td data-label="Clock out" style="white-space:nowrap"><?= hr_e($row['clock_out'] ?? '') ?></td>
      <td data-label="Break in" style="white-space:nowrap"><?= hr_e($row['break_in'] ?? 'Not Started') ?></td>
      <td data-label="Break out" style="white-space:nowrap"><?= hr_e($row['break_out'] ?? 'Not Ended') ?></td>
      <td data-label="Break">
        <?php if (!$row['break_in'] && $row['clock_in'] && !$row['clock_out']): ?>
          <button class="ui-action ui-action-approve" type="submit" form="breakForm" name="action" value="break_in">Break in</button>
        <?php elseif ($row['break_in'] && !$row['break_out']): ?>
          <button class="ui-action ui-action-reject" type="submit" form="breakForm" name="action" value="break_out">Break out</button>
        <?php else: ?><span class="hr-muted">Completed</span><?php endif; ?>
      </td>
      <td data-label="Hours worked"><?= hr_e(formatHoursWorked($row['hours_worked'])) ?></td>
      <td data-label="Remarks"><?= hr_e($row['remarks'] ?? '') ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$myAttendance) {
      echo hr_empty(8, 'No attendance records found.');
  } ?>
  </tbody></table></div>
</section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
