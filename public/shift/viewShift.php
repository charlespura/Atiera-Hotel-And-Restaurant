<?php
require_once __DIR__ . '/../../app/Support/navigation.php';

require_once __DIR__ . '/../../bootstrap/app.php';
require_once HR3_ROOT . '/app/Support/hr.php'; // page shell (hr_head, hr_shell_open)

error_reporting(E_ALL);
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once HR3_ROOT . '/app/Support/datatables.php';

$scheduleScope = hr_scope('schedule.manage');
$canView = in_array($scheduleScope, ['department', 'all'], true);

// Managers see their own department only.
$deptId = '';
if ($canView && $scheduleScope === 'department') {
    $deptId = (string) ($_SESSION['department_id'] ?? '');
    if ($deptId === '' && !empty($_SESSION['employee_id'])) {
        $deptId = (string) (hr_all('SELECT department_id FROM employees WHERE employee_id = ?', [(string) $_SESSION['employee_id']])[0]['department_id'] ?? '');
    }
    if ($deptId === '') { $deptId = '__none__'; } // no department found: show nothing rather than everyone
}
$scheduleFrom = 'employee_schedules es JOIN employees e ON es.employee_id = e.employee_id JOIN shifts s ON es.shift_id = s.shift_id
                 LEFT JOIN departments d ON d.department_id = e.department_id';
$scheduleWhere = ['1 = 1'];
$scheduleParams = [];
if ($deptId !== '') { $scheduleWhere[] = 'e.department_id = ?'; $scheduleParams[] = $deptId; }

$statusBadge = static function (string $status): array {
    return match ($status) {
        'scheduled' => ['Scheduled', 'hr-badge-info'],
        'rest_day'  => ['Rest day', 'hr-badge-neutral'],
        'completed' => ['Completed', 'hr-badge-success'],
        'absent'    => ['Absent', 'hr-badge-danger'],
        default     => [ucwords(str_replace('_', ' ', $status)), 'hr-badge-neutral'],
    };
};
$today = date('Y-m-d');
$weekEnd = date('Y-m-d', strtotime('+6 days'));

/* Rows for the schedule table: server-side DataTables (app/Support/datatables.php), one page at a time.
   The filter fields above the table come along with every request (data-dt-form). */
if (hr_dt_requested()) {
    if (!$canView) {
        http_response_code(403);
        hr_dt_send(['error' => "You don't have access to the department schedule."]);
    }
    $where = $scheduleWhere;
    $params = $scheduleParams;
    $date = hr_get('date');
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { $where[] = 'es.work_date = ?'; $params[] = $date; }
    $like = static fn (string $value): string => '%' . addcslashes(mb_substr($value, 0, 80), '%_\\') . '%';
    if (hr_get('employee') !== '') { $where[] = "CONCAT(e.first_name, ' ', e.last_name) LIKE ?"; $params[] = $like(hr_get('employee')); }
    if (hr_get('shift') !== '') { $where[] = '(s.shift_code LIKE ? OR s.name LIKE ?)'; array_push($params, $like(hr_get('shift')), $like(hr_get('shift'))); }
    if (in_array(hr_get('status'), ['scheduled', 'rest_day', 'completed', 'absent'], true)) { $where[] = 'es.status = ?'; $params[] = hr_get('status'); }
    if (hr_get('notes') !== '') { $where[] = 'es.notes LIKE ?'; $params[] = $like(hr_get('notes')); }
    hr_dt_send(hr_dt_query(
        'es.work_date, es.status, es.notes, e.first_name, e.last_name, d.name AS department, s.shift_code, s.name AS shift_name, s.start_time, s.end_time',
        $scheduleFrom, implode(' AND ', $where), $params,
        [
            ['order' => 'es.work_date', 'search' => null],
            ['order' => 'e.first_name, e.last_name', 'search' => "CONCAT(e.first_name, ' ', e.last_name)"],
            ['order' => 's.shift_code', 'search' => 's.shift_code'],
            ['order' => 's.start_time', 'search' => null],
            ['order' => 'es.status', 'search' => null],
            ['order' => 'es.notes', 'search' => 'es.notes'],
        ],
        'es.work_date DESC, e.first_name',
        static function (array $row) use ($statusBadge, $today): array {
            [$label, $tone] = $statusBadge((string) $row['status']);
            $ts = strtotime($row['work_date']);
            return [
                '<span class="vs-date' . ($row['work_date'] === $today ? ' vs-today-mark' : '') . '"><strong>' . date('M j, Y', $ts) . '</strong><small>' . date('l', $ts) . '</small></span>',
                htmlspecialchars($row['first_name'] . ' ' . $row['last_name']) . (!empty($row['department']) ? '<span class="vs-sub">' . htmlspecialchars($row['department']) . '</span>' : ''),
                '<strong>' . htmlspecialchars($row['shift_code']) . '</strong> <span class="vs-sub" style="display:inline">' . htmlspecialchars($row['shift_name']) . '</span>',
                '<span class="vs-time">' . date('g:i A', strtotime($row['start_time'])) . ' – ' . date('g:i A', strtotime($row['end_time'])) . '</span>',
                '<span class="hr-badge ' . $tone . '">' . htmlspecialchars($label) . '</span>',
                '<span class="vs-notes">' . ($row['notes'] !== null && $row['notes'] !== '' ? htmlspecialchars($row['notes']) : '—') . '</span>',
            ];
        }
    ));
}

// The tiles: counted by MySQL instead of loading every schedule into the page.
$stats = $canView ? (hr_one("SELECT COUNT(*) AS total, COALESCE(SUM(es.work_date = ?), 0) AS today,
                                    COALESCE(SUM(es.work_date BETWEEN ? AND ?), 0) AS week, COALESCE(SUM(es.status = 'rest_day'), 0) AS rest,
                                    COUNT(DISTINCT es.employee_id) AS people
                               FROM $scheduleFrom WHERE " . implode(' AND ', $scheduleWhere), array_merge([$today, $today, $weekEnd], $scheduleParams)) ?: []) : [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php hr_head('Shift and Schedule | View Shift'); ?>
  <script>
    document.addEventListener("DOMContentLoaded", function () {
      lucide.createIcons();
    });
  </script>
<link rel="stylesheet" href="../assets/css/hr-modules.css">
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Shift and Schedule | View Shift', 'shift'); ?>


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
  <h3 class="hr-card-title">
    <span class="flex items-center gap-2"><i data-lucide="calendar-days" class="w-5 h-5"></i> Employee Shift Schedule</span>
    <small>Today's rows are highlighted</small>
  </h3>

  <form id="vsFilters" class="hr-filters mb-4" onsubmit="return false">
    <label class="hr-field"><span>Date</span><input type="date" name="date"></label>
    <label class="hr-field"><span>Employee</span><input type="search" name="employee" placeholder="Name"></label>
    <label class="hr-field"><span>Shift</span><input type="search" name="shift" placeholder="Code or name"></label>
    <label class="hr-field"><span>Status</span>
      <select name="status"><option value="">All</option><option value="scheduled">Scheduled</option><option value="rest_day">Rest day</option><option value="completed">Completed</option><option value="absent">Absent</option></select>
    </label>
    <label class="hr-field"><span>Notes</span><input type="search" name="notes" placeholder="Contains…"></label>
    <button type="reset" id="resetFilters" class="ui-button ui-button-secondary"><i data-lucide="rotate-ccw" class="w-4 h-4"></i> Reset</button>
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

