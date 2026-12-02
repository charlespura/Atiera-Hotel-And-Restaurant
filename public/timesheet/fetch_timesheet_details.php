

<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
if (session_status() === PHP_SESSION_NONE) {
  session_start();
}

if (!isset($_SESSION['user_id'])) {
  http_response_code(401);
  echo "<p class='timesheet-details-feedback' role='alert'>Your session has expired. Sign in again to view timesheets.</p>";
  exit;
}

include __DIR__ . '/../../config/database/connection.php';
$empConn = $conn;
include __DIR__ . '/../../config/database/connection.php';
$mainConn = $conn;

$viewStart = $_GET['view_period_start'] ?? '';
$viewEnd = $_GET['view_period_end'] ?? '';

 $startDate = DateTimeImmutable::createFromFormat('!Y-m-d', $viewStart);
 $endDate = DateTimeImmutable::createFromFormat('!Y-m-d', $viewEnd);
if (!$startDate || !$endDate || $startDate->format('Y-m-d') !== $viewStart || $endDate->format('Y-m-d') !== $viewEnd || $startDate > $endDate) {
  http_response_code(400);
    echo "<p class='text-center text-gray-500'>Invalid period.</p>";
    exit;
}
require_once __DIR__ . '/../../app/Support/rbac.php'; // hr_view_scope(): access from permissions
$accessScope = hr_view_scope('timesheet.approve'); // from permissions: 'all', 'department' or 'own'
// Employees see their own row, department approvers their department (and themselves), HR everyone.
$employeeScope = $accessScope === 'own' ? ' AND t.user_id = ?' : ($accessScope === 'department' ? ' AND (e.department_id = ? OR t.user_id = ?)' : '');
$detailsQuery = $mainConn->prepare("
    SELECT 
        COALESCE(NULLIF(TRIM(CONCAT_WS(' ', NULLIF(e.first_name, ''), NULLIF(e.last_name, ''))), ''), 'N/A') AS employee_name,
        d.name AS department_name,
        p.title AS position_title,
        SUM(t.total_hours) AS total_hours,
        SUM(t.overtime_hours) AS overtime,
        SUM(t.undertime_hours) AS undertime,
        COUNT(DISTINCT DATE(t.period_start)) AS days_worked,
        CASE
          WHEN SUM(CASE WHEN t.status = 'Rejected' THEN 1 ELSE 0 END) > 0 THEN 'Rejected'
          WHEN SUM(CASE WHEN t.status = 'Pending' THEN 1 ELSE 0 END) > 0 THEN 'Pending'
          ELSE 'Approved'
        END AS status
    FROM timesheet t
    LEFT JOIN employees e ON e.user_id = t.user_id
    LEFT JOIN departments d ON d.department_id = e.department_id
    LEFT JOIN positions p ON p.position_id = e.position_id
    WHERE DATE(t.period_start) BETWEEN ? AND ?$employeeScope
    GROUP BY t.user_id, e.first_name, e.last_name, d.name, p.title
    ORDER BY e.last_name ASC
");
  $userId = $_SESSION['user_id'];
  if ($accessScope === 'own') {
    $detailsQuery->bind_param('sss', $viewStart, $viewEnd, $userId);
  } elseif ($accessScope === 'department') {
    $myDepartment = (string) ($_SESSION['department_id'] ?? '');
    $detailsQuery->bind_param('ssss', $viewStart, $viewEnd, $myDepartment, $userId);
  } else {
    $detailsQuery->bind_param('ss', $viewStart, $viewEnd);
  }
$detailsQuery->execute();
$details = $detailsQuery->get_result();

if ($details->num_rows === 0) {
    echo "<p class='text-center text-gray-500 py-4'>No employee records found for this period.</p>";
    exit;
}
?>

<div class="ui-table-scroll w-full overflow-x-auto">
<table class="ui-table timesheet-details-table w-full text-sm text-left text-gray-700">
  <caption class="sr-only">Employee timesheets for the selected pay period</caption>
  <thead class="bg-gray-50 text-gray-600 uppercase text-xs">
    <tr>
      <th class="px-4 py-3">Employee</th>
      <th class="px-4 py-3">Department</th>
      <th class="px-4 py-3">Position</th>
      <th class="px-4 py-3 timesheet-details-number">Days worked</th>
      <th class="px-4 py-3 timesheet-details-number">Total hours</th>
      <th class="px-4 py-3 timesheet-details-number">Overtime</th>
      <th class="px-4 py-3 timesheet-details-number">Undertime</th>
      <th class="px-4 py-3">Status</th>
    </tr>
  </thead>
  <tbody>
    <?php while ($emp = $details->fetch_assoc()): ?>
      <tr class="border-b hover:bg-gray-50">
        <td class="px-4 py-3"><?= htmlspecialchars((string) ($emp['employee_name'] ?? 'N/A'), ENT_QUOTES, 'UTF-8') ?></td>
        <td class="px-4 py-3"><?= htmlspecialchars($emp['department_name'] ?? 'N/A') ?></td>
        <td class="px-4 py-3"><?= htmlspecialchars($emp['position_title'] ?? 'N/A') ?></td>
        <td class="px-4 py-3 font-semibold text-gray-800 timesheet-details-number"><?= $emp['days_worked'] ?> days</td>
        <td class="px-4 py-3 timesheet-details-number"><?= number_format($emp['total_hours'], 2) ?> hrs</td>
        <td class="px-4 py-3 text-green-600 timesheet-details-number"><?= number_format($emp['overtime'], 2) ?> hrs</td>
        <td class="px-4 py-3 text-red-600 timesheet-details-number"><?= number_format($emp['undertime'], 2) ?> hrs</td>
        <td class="px-4 py-3"><span class="timesheet-period-status" data-status="<?= htmlspecialchars($emp['status']) ?>"><?= htmlspecialchars($emp['status']) ?></span></td>
      </tr>
    <?php endwhile; ?>
  </tbody>
</table>
</div>
