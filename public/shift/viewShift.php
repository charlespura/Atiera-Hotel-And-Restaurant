<?php
require_once __DIR__ . '/../../app/Support/navigation.php';

require_once __DIR__ . '/../../bootstrap/app.php';

error_reporting(E_ALL);
?>


<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Shift and Schedule | View Shift</title>
  <script src="https://unpkg.com/lucide@latest"></script>
  <link rel="icon" type="image/png" href="../picture/logo2.png" />

  <script>
    document.addEventListener("DOMContentLoaded", function () {
      lucide.createIcons();
    });
  </script>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
<link rel="stylesheet" href="../assets/css/hr-modules.css">
</head>
<body class="h-screen overflow-hidden">

  <!-- FLEX LAYOUT: Sidebar + Main -->
  <div class="flex h-full">

    <!-- Sidebar -->
    <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="flex-1 flex flex-col overflow-y-auto">

      <!-- Main Top Header (inside content) -->
      <main class="p-6 space-y-4 hr-page">
        <!-- Header -->
        <div class="flex items-center justify-between border-b">
          <!-- Left: Title -->
          <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Shift and Schedule | View Shift</h2>


          <!-- ito yung profile ng may login wag kalimutan lagyan ng session yung profile.php para madetect nya if may login or wala -->
<?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>

        </div>
<!-- Second Header: Submodules -->


<?php 
include __DIR__ . '/shiftnavbar.php'; ?>

<?php $scheduleScope = hr_scope('schedule.manage'); if (in_array($scheduleScope, ['department', 'all'], true)): ?>
<?php
include __DIR__ . '/../../config/database/main.php';
$shiftConn = $conn;

// Managers see their own department only.
$deptId = '';
if ($scheduleScope === 'department') {
    $deptId = (string) ($_SESSION['department_id'] ?? '');
    if ($deptId === '' && !empty($_SESSION['employee_id'])) {
        $deptId = (string) (hr_all('SELECT department_id FROM employees WHERE employee_id = ?', [(string) $_SESSION['employee_id']])[0]['department_id'] ?? '');
    }
    if ($deptId === '') { $deptId = '__none__'; } // no department found: show nothing rather than everyone
}
$sql = "SELECT es.work_date, es.status, es.notes, e.first_name, e.last_name, d.name AS department,
               s.shift_code, s.name AS shift_name, s.start_time, s.end_time
        FROM employee_schedules es
        JOIN employees e ON es.employee_id = e.employee_id
        JOIN shifts s ON es.shift_id = s.shift_id
        LEFT JOIN departments d ON d.department_id = e.department_id
        WHERE 1=1";
if ($deptId !== '') {
    $sql .= " AND e.department_id = '" . $shiftConn->real_escape_string($deptId) . "'";
}
$sql .= " ORDER BY es.work_date DESC, e.first_name";
$result = $shiftConn->query($sql);
$rows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];

$today = date('Y-m-d');
$weekEnd = date('Y-m-d', strtotime('+6 days'));
$todayCount = $weekCount = $restCount = 0;
$people = [];
foreach ($rows as $r) {
    $todayCount += $r['work_date'] === $today ? 1 : 0;
    $weekCount += ($r['work_date'] >= $today && $r['work_date'] <= $weekEnd) ? 1 : 0;
    $restCount += $r['status'] === 'rest_day' ? 1 : 0;
    $people[$r['first_name'] . ' ' . $r['last_name']] = true;
}
$statusBadge = static function (string $status): array {
    return match ($status) {
        'scheduled' => ['Scheduled', 'hr-badge-info'],
        'rest_day'  => ['Rest day', 'hr-badge-neutral'],
        'completed' => ['Completed', 'hr-badge-success'],
        'absent'    => ['Absent', 'hr-badge-danger'],
        default     => [ucwords(str_replace('_', ' ', $status)), 'hr-badge-neutral'],
    };
};
?>
<style>
  .vs-table td, .vs-table th { white-space: nowrap; }
  .vs-table .vs-notes { white-space: normal; max-width: 260px; color: var(--muted); }
  .vs-date strong { display: block; color: var(--text); }
  .vs-date small, .vs-sub { display: block; font-size: 12px; color: var(--muted); }
  .vs-time { font-variant-numeric: tabular-nums; }
  .vs-today > td { background: var(--accent-soft) !important; }
  #scheduleTable_wrapper .dataTables_filter { display: none; }
</style>

<div class="hr-grid hr-grid-4">
  <div class="hr-stat"><div class="hr-stat-label">Shifts today</div><div class="hr-stat-value"><?= $todayCount ?></div><div class="hr-stat-note"><?= date('D, M j, Y') ?></div></div>
  <div class="hr-stat"><div class="hr-stat-label">Next 7 days</div><div class="hr-stat-value"><?= $weekCount ?></div><div class="hr-stat-note">Scheduled from today</div></div>
  <div class="hr-stat"><div class="hr-stat-label">Employees</div><div class="hr-stat-value"><?= count($people) ?></div><div class="hr-stat-note"><?= $scheduleScope === 'department' ? 'In your department' : 'All departments' ?></div></div>
  <div class="hr-stat"><div class="hr-stat-label">Rest days</div><div class="hr-stat-value"><?= $restCount ?></div><div class="hr-stat-note">Of <?= count($rows) ?> schedule rows</div></div>
</div>

<section class="hr-card">
  <h3 class="hr-card-title">
    <span class="flex items-center gap-2"><i data-lucide="calendar-days" class="w-5 h-5"></i> Employee Shift Schedule</span>
    <small>Today's rows are highlighted</small>
  </h3>

  <div class="hr-filters mb-4">
    <label class="hr-field"><span>Date</span><input type="date" id="dateFilter"></label>
    <label class="hr-field"><span>Employee</span><input type="search" id="empFilter" placeholder="Name"></label>
    <label class="hr-field"><span>Shift</span><input type="search" id="shiftFilter" placeholder="Code or name"></label>
    <label class="hr-field"><span>Status</span>
      <select id="statusFilter"><option value="">All</option><option>Scheduled</option><option>Rest day</option></select>
    </label>
    <label class="hr-field"><span>Notes</span><input type="search" id="notesFilter" placeholder="Contains…"></label>
    <button type="button" id="resetFilters" class="ui-button ui-button-secondary"><i data-lucide="rotate-ccw" class="w-4 h-4"></i> Reset</button>
  </div>

  <div class="ui-table-scroll">
    <table id="scheduleTable" class="ui-table vs-table w-full text-sm">
      <thead>
        <tr><th>Date</th><th>Employee</th><th>Shift</th><th>Time</th><th>Status</th><th>Notes</th></tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $row): [$label, $tone] = $statusBadge((string) $row['status']); $ts = strtotime($row['work_date']); ?>
        <tr class="<?= $row['work_date'] === $today ? 'vs-today' : '' ?>">
          <td class="vs-date" data-order="<?= htmlspecialchars($row['work_date']) ?>" data-search="<?= htmlspecialchars($row['work_date']) ?>">
            <strong><?= date('M j, Y', $ts) ?></strong><small><?= date('l', $ts) ?></small>
          </td>
          <td><?= htmlspecialchars($row['first_name'] . ' ' . $row['last_name']) ?>
            <?php if (!empty($row['department'])): ?><span class="vs-sub"><?= htmlspecialchars($row['department']) ?></span><?php endif; ?></td>
          <td><strong><?= htmlspecialchars($row['shift_code']) ?></strong> <span class="vs-sub" style="display:inline"><?= htmlspecialchars($row['shift_name']) ?></span></td>
          <td class="vs-time"><?= date('g:i A', strtotime($row['start_time'])) ?> – <?= date('g:i A', strtotime($row['end_time'])) ?></td>
          <td><span class="hr-badge <?= $tone ?>"><?= htmlspecialchars($label) ?></span></td>
          <td class="vs-notes"><?= $row['notes'] !== null && $row['notes'] !== '' ? htmlspecialchars($row['notes']) : '—' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script>
$(function () {
  var table = $('#scheduleTable').DataTable({
    autoWidth: false,
    pageLength: 10,
    lengthMenu: [10, 25, 50, 100],
    order: [[0, 'desc']],
    language: {
      lengthMenu: 'Show _MENU_ entries',
      info: 'Showing _START_ to _END_ of _TOTAL_ schedules',
      infoEmpty: 'No schedules',
      zeroRecords: 'No schedules match these filters.',
      emptyTable: 'No schedules found.',
      paginate: { previous: 'Prev', next: 'Next' }
    }
  });
  var esc = $.fn.dataTable.util.escapeRegex;
  $('#dateFilter').on('change', function () { table.column(0).search(this.value ? '^' + esc(this.value) + '$' : '', true, false).draw(); });
  $('#empFilter').on('input', function () { table.column(1).search(this.value).draw(); });
  $('#shiftFilter').on('input', function () { table.column(2).search(this.value).draw(); });
  $('#statusFilter').on('change', function () { table.column(4).search(this.value ? '^' + esc(this.value) + '$' : '', true, false).draw(); });
  $('#notesFilter').on('input', function () { table.column(5).search(this.value).draw(); });
  $('#resetFilters').on('click', function () {
    $('#dateFilter,#empFilter,#shiftFilter,#statusFilter,#notesFilter').val('');
    table.columns().search('').draw();
  });
});
</script>
<?php else: ?>
<div class="hr-card hr-empty">You don't have access to the department schedule.</div>
<?php endif; ?>
      </main>
    </div>
  </div>
</body>
</html>

