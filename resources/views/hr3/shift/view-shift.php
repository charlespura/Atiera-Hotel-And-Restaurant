<?php
/**
 * hr3/shift/view-shift.php, drawn by app/Http/Controllers/Hr3/Shift/ViewShiftController.php.
 *
 * Values from the controller: $canView, $scheduleScope, $stats.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php hr_head('Department schedule'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Shift and schedule', 'shift'); ?>


<?php if ($canView): ?>
<style>
  .vs-table td, .vs-table th { white-space: nowrap; }
  .vs-date strong { display: block; color: var(--text); }
  .vs-date small, .vs-sub { display: block; font-size: 12px; color: var(--muted); }
  .vs-time { font-variant-numeric: tabular-nums; }
  .vs-table tr:has(.vs-today-mark) > td { background: var(--accent-soft) !important; }
  .vs-table .vs-notes { display: block; white-space: normal; max-width: 260px; color: var(--muted); }
  div.dt-container:has(#shiftScheduleList) .dt-search { display: none; } /* the filters above replace the search box */
</style>

<div class="hr-grid hr-grid-4">
  <div class="hr-stat"><div class="hr-stat-label">Shifts today</div><div class="hr-stat-value"><?= (int) ($stats['today'] ?? 0) ?></div><div class="hr-stat-note"><?= date('D, M j, Y') ?></div></div>
  <div class="hr-stat"><div class="hr-stat-label">Next 7 days</div><div class="hr-stat-value"><?= (int) ($stats['week'] ?? 0) ?></div><div class="hr-stat-note">Scheduled from today</div></div>
  <div class="hr-stat"><div class="hr-stat-label">Employees</div><div class="hr-stat-value"><?= (int) ($stats['people'] ?? 0) ?></div><div class="hr-stat-note"><?= $scheduleScope === 'department' ? 'In your department' : 'All departments' ?></div></div>
  <div class="hr-stat"><div class="hr-stat-label">Rest days</div><div class="hr-stat-value"><?= (int) ($stats['rest'] ?? 0) ?></div><div class="hr-stat-note">Of <?= number_format((int) ($stats['total'] ?? 0)) ?> schedule rows</div></div>
</div>

<section class="hr-card">
  <div class="hr-card-title">
    Employee shift schedule
    <small>Today's rows are highlighted</small>
  </div>

  <form id="vsFilters" class="hr-filters" onsubmit="return false">
    <label class="hr-field"><span>Date</span><input type="date" name="date"></label>
    <label class="hr-field"><span>Employee</span><input type="search" name="employee" placeholder="Name"></label>
    <label class="hr-field"><span>Shift</span><input type="search" name="shift" placeholder="Code or name"></label>
    <label class="hr-field"><span>Status</span>
      <select name="status"><option value="">All</option><option value="scheduled">Scheduled</option><option value="rest_day">Rest day</option><option value="completed">Completed</option><option value="absent">Absent</option></select>
    </label>
    <label class="hr-field"><span>Notes</span><input type="search" name="notes" placeholder="Contains…"></label>
    <button type="reset" id="resetFilters" class="ui-button ui-button-secondary">Reset</button>
  </form>

  <div class="ui-table-scroll">
    <table id="shiftScheduleList" class="ui-table vs-table" data-dt-server="<?= htmlspecialchars(hr_self(['dt' => 1])) ?>" data-dt-form="#vsFilters" data-order='[[0, "desc"]]'>
      <thead>
        <tr><th>Date</th><th>Employee</th><th>Shift</th><th>Time</th><th>Status</th><th>Notes</th></tr>
      </thead>
      <tbody><tr><td colspan="6">No schedules match these filters.</td></tr></tbody>
    </table>
  </div>
</section>

<script>
// The table is a server-side DataTable (assets/js/datatables.js); a filter change asks the server again.
(function () {
  var form = document.getElementById('vsFilters');
  var timer = null;
  function reload() {
    var table = document.getElementById('shiftScheduleList');
    if (window.jQuery && jQuery.fn.dataTable.isDataTable(table)) jQuery(table).DataTable().draw();
  }
  form.addEventListener('change', reload);
  form.addEventListener('input', function (event) {
    if (event.target.type !== 'search') return;
    clearTimeout(timer);
    timer = setTimeout(reload, 350);
  });
  form.addEventListener('reset', function () { setTimeout(reload, 0); });
})();
</script>
<?php else: ?>
<div class="hr-card hr-empty">You don't have access to the department schedule.</div>
<?php endif; ?>
      <?php hr_shell_close(); ?>
  </div>
</body>
</html>

