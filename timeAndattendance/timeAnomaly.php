<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

include __DIR__ . '/../dbconnection/mainDb.php';

/* ---------------- FILTER LOGIC ---------------- */
$where = [];
$params = [];
$types = "";

/* Employee filter (Name OR ID) */
if (!empty($_GET['employee_id'])) {
    $where[] = "(a.employee_id LIKE ? 
              OR CONCAT(e.first_name, ' ', e.last_name) LIKE ?)";
    $params[] = "%".$_GET['employee_id']."%";
    $params[] = "%".$_GET['employee_id']."%";
    $types .= "ss";
}

/* Date filters */
if (!empty($_GET['date_from'])) {
    $where[] = "a.work_date >= ?";
    $params[] = $_GET['date_from'];
    $types .= "s";
}

if (!empty($_GET['date_to'])) {
    $where[] = "a.work_date <= ?";
    $params[] = $_GET['date_to'];
    $types .= "s";
}

/* ---------------- MAIN QUERY ---------------- */
$sql = "
SELECT 
    a.*,
    CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
    d.name AS department_name,
    p.title AS position_title
FROM attendance_anomalies a
LEFT JOIN hr3_employeedbhr3.employees e 
    ON a.employee_id = e.employee_id
LEFT JOIN hr3_employeedbhr3.departments d 
    ON e.department_id = d.department_id
LEFT JOIN hr3_employeedbhr3.positions p 
    ON e.position_id = p.position_id
";

/* Apply filters */
if ($where) {
    $sql .= " WHERE " . implode(" AND ", $where);
}

$sql .= " ORDER BY a.created_at DESC";

/* Execute */
$stmt = $conn->prepare($sql);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

/* Fetch results */
$anomalies = [];
while ($row = $result->fetch_assoc()) {
    $row['anomalies'] = json_decode($row['anomalies'], true);
    $anomalies[] = $row;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Time and Attendance | Anomalies</title>
  <link rel="icon" type="image/png" href="../picture/logo2.png" />
<script src="https://cdn.tailwindcss.com"></script>
<script src="https://unpkg.com/lucide@latest"></script>

<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>

</head>

<body class="h-screen overflow-hidden">

<div class="flex h-full">

<!-- Sidebar -->
<?php include '../sidebar.php'; ?>

<!-- Main -->
<div class="flex-1 flex flex-col overflow-y-auto">
<main class="p-6 space-y-4">

<!-- Header -->
<div class="flex items-center justify-between border-b">
    <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Attendance Anomalies</h2>
    <?php include '../profile.php'; ?>
</div>

<?php include 'timenavbar.php'; ?>

<div class="bg-white shadow-md rounded-2xl p-8 mt-8">

<?php if (!empty($_SESSION['flash_message'])): ?>
<div class="mb-4 p-3 rounded-lg 
<?= strpos($_SESSION['flash_message'], '✅') !== false ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
<?= $_SESSION['flash_message']; unset($_SESSION['flash_message']); ?>
</div>
<?php endif; ?>

<h3 class="text-lg font-semibold mb-4">Detected Anomalies</h3>

<!-- Run Checker -->
<form action="anomaly_checker.php" method="post" class="mb-6">
<button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
Run Anomaly Check
</button>
</form>

<!-- Filter + Export Section -->
<div class="flex flex-wrap items-center justify-between mb-6 space-y-2 bg-gray-50 p-4 rounded-lg">
  <!-- Filters -->
  <form id="filterForm" method="GET" class="flex flex-wrap items-center space-x-2 space-y-2 md:space-y-0">
    <input type="text" name="employee_id" placeholder="Employee Name or ID"
           value="<?= $_GET['employee_id'] ?? '' ?>"
           class="border px-3 py-2 rounded text-sm">

    <input type="date" name="date_from" value="<?= $_GET['date_from'] ?? '' ?>"
           class="border px-3 py-2 rounded text-sm">

    <input type="date" name="date_to" value="<?= $_GET['date_to'] ?? '' ?>"
           class="border px-3 py-2 rounded text-sm">

    <button type="submit"
            class="bg-gray-800 text-white rounded px-4 py-2 hover:bg-gray-900 text-sm">
      Apply Filter
    </button>
  </form>

  <!-- Export PDF Button -->
  <form id="exportPDFForm" method="POST" action="attendance_anomaly_report_pdf.php" target="_blank">
    <input type="hidden" name="employee_id" value="<?= $_GET['employee_id'] ?? '' ?>">
    <input type="hidden" name="date_from" value="<?= $_GET['date_from'] ?? '' ?>">
    <input type="hidden" name="date_to" value="<?= $_GET['date_to'] ?? '' ?>">

    <button type="submit" class="bg-red-600 text-white px-4 py-2 rounded hover:bg-red-700 text-sm">
      Export PDF Report
    </button>
  </form>

<!-- Export CSV -->
<form method="POST" action="attendance_anomaly_report_csv.php" target="_blank">
  <input type="hidden" name="employee_id" value="<?= $_GET['employee_id'] ?? '' ?>">
  <input type="hidden" name="date_from" value="<?= $_GET['date_from'] ?? '' ?>">
  <input type="hidden" name="date_to" value="<?= $_GET['date_to'] ?? '' ?>">
  <button type="submit" class="bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700 text-sm">
    Export CSV Report
  </button>
</form>

<!-- Export Excel -->
<form method="POST" action="attendance_anomaly_report_excel.php" target="_blank">
  <input type="hidden" name="employee_id" value="<?= $_GET['employee_id'] ?? '' ?>">
  <input type="hidden" name="date_from" value="<?= $_GET['date_from'] ?? '' ?>">
  <input type="hidden" name="date_to" value="<?= $_GET['date_to'] ?? '' ?>">
  <button type="submit" class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700 text-sm">
    Export Excel Report
  </button>
</form>
</div>


<!-- TABLE -->
<div class="overflow-x-auto">
<table id="anomaliesTable" class="min-w-full border border-gray-200 text-sm">
<thead class="bg-gray-100">
<tr>
<th class="px-4 py-2">Employee</th>

<th class="px-4 py-2">Work Date</th>
<th class="px-4 py-2">Anomalies</th>
<th class="px-4 py-2">Explanation</th>
</tr>
</thead>
<tbody>
<?php foreach ($anomalies as $row): ?>
<tr class="border-t">
<td class="px-4 py-2">
    <div class="font-semibold text-gray-900">
        <?= htmlspecialchars($row['employee_name'] ?? 'Unknown Employee') ?>
    </div>

    <div class="text-sm text-gray-600">
        <?= htmlspecialchars($row['position_title'] ?? '—') ?>
        • <?= htmlspecialchars($row['department_name'] ?? '—') ?>
    </div>

    <div class="text-xs text-gray-400">
        ID: <?= htmlspecialchars($row['employee_id']) ?>
    </div>
</td>

<td class="px-4 py-2"><?= htmlspecialchars($row['work_date']) ?></td>
<td class="px-4 py-2"><?= implode(", ", $row['anomalies']) ?></td>
<td class="px-4 py-2"><?= htmlspecialchars($row['explanation']) ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>

</div>
</main>
</div>
</div>

<script>
$(document).ready(function () {
    $('#anomaliesTable').DataTable({
        pageLength: 10,
        ordering: true,
        searching: true
    });
});
lucide.createIcons();
</script>

</body>
</html>
