

<?php
include __DIR__ . '/../dbconnection/dbEmployee.php';
$empConn = $conn;
include __DIR__ . '/../dbconnection/mainDb.php';
$mainConn = $conn;

$viewStart = $_GET['view_period_start'] ?? null;
$viewEnd = $_GET['view_period_end'] ?? null;

if (!$viewStart || !$viewEnd) {
    echo "<p class='text-center text-gray-500'>Invalid period.</p>";
    exit;
}
$detailsQuery = $mainConn->prepare("
    SELECT 
        CONCAT(e.first_name, ' ', e.last_name) AS employee_name, 
        d.name AS department_name,
        p.title AS position_title,
        SUM(t.total_hours) AS total_hours,
        SUM(t.overtime_hours) AS overtime,
        SUM(t.undertime_hours) AS undertime,
        COUNT(DISTINCT DATE(t.period_start)) AS days_worked,
        t.status
    FROM hr3_maindbhr3.timesheet t
    LEFT JOIN hr3_employeedbhr3.employees e ON e.user_id = t.user_id
    LEFT JOIN hr3_employeedbhr3.departments d ON d.department_id = e.department_id
    LEFT JOIN hr3_employeedbhr3.positions p ON p.position_id = e.position_id
    WHERE DATE(t.period_start) BETWEEN ? AND ?
    GROUP BY t.user_id, t.status
    ORDER BY e.last_name ASC
");
$detailsQuery->bind_param("ss", $viewStart, $viewEnd);
$detailsQuery->execute();
$details = $detailsQuery->get_result();

if ($details->num_rows === 0) {
    echo "<p class='text-center text-gray-500 py-4'>No employee records found for this period.</p>";
    exit;
}
?>

<table class="w-full text-sm text-left text-gray-700">
  <thead class="bg-gray-50 text-gray-600 uppercase text-xs">
    <tr>
      <th class="px-4 py-3">Employee</th>
      <th class="px-4 py-3">Department</th>
      <th class="px-4 py-3">Position</th>
      <th class="px-4 py-3">Days Worked</th>
      <th class="px-4 py-3">Total Hours</th>
      <th class="px-4 py-3">Overtime</th>
      <th class="px-4 py-3">Undertime</th>
      <th class="px-4 py-3">Status</th>
    </tr>
  </thead>
  <tbody>
    <?php while ($emp = $details->fetch_assoc()): ?>
      <tr class="border-b hover:bg-gray-50">
        <td class="px-4 py-3"><?= htmlspecialchars($emp['employee_name']) ?></td>
        <td class="px-4 py-3"><?= htmlspecialchars($emp['department_name'] ?? 'N/A') ?></td>
        <td class="px-4 py-3"><?= htmlspecialchars($emp['position_title'] ?? 'N/A') ?></td>
        <td class="px-4 py-3 font-semibold text-gray-800"><?= $emp['days_worked'] ?> days</td>
        <td class="px-4 py-3"><?= number_format($emp['total_hours'], 2) ?> hrs</td>
        <td class="px-4 py-3 text-green-600"><?= number_format($emp['overtime'], 2) ?> hrs</td>
        <td class="px-4 py-3 text-red-600"><?= number_format($emp['undertime'], 2) ?> hrs</td>
        <td class="px-4 py-3"><?= htmlspecialchars($emp['status']) ?></td>
      </tr>
    <?php endwhile; ?>
  </tbody>
</table>
