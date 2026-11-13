<?php
require_once __DIR__ . '/../../app/Support/navigation.php';

require_once __DIR__ . '/../../bootstrap/app.php';

error_reporting(E_ALL);
ini_set('display_errors', 1);
?>


<?php if (session_status() === PHP_SESSION_NONE) { session_start(); } ?>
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
</head>
<body class="h-screen overflow-hidden">

  <!-- FLEX LAYOUT: Sidebar + Main -->
  <div class="flex h-full">

    <!-- Sidebar -->
    <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>

    <!-- Main Content -->
    <div class="flex-1 flex flex-col overflow-y-auto">

      <!-- Main Top Header (inside content) -->
      <main class="p-6 space-y-4">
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

<?php

if (in_array($roles, [ 'Admin'])): 
?>


<?php
// Include employee DB connection
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn; // Employee DB connection

// Include shift DB connection
include __DIR__ . '/../../config/database/main.php';
$shiftConn = $conn; // Shift DB connection

// Capture filters
$filter_date    = $_GET['filter_date']    ?? '';
$filter_emp     = $_GET['filter_emp']     ?? '';
$filter_shift   = $_GET['filter_shift']   ?? '';
$filter_status  = $_GET['filter_status']  ?? '';
$filter_notes   = $_GET['filter_notes']   ?? '';

// Build query with filters
$sql = "
    SELECT es.schedule_id, es.work_date, es.status, es.notes,
           e.first_name, e.last_name,
           s.shift_code, s.name AS shift_name, s.start_time, s.end_time
    FROM employee_schedules es
    JOIN hr3_employeedbhr3.employees e ON es.employee_id = e.employee_id
    JOIN shifts s ON es.shift_id = s.shift_id
    WHERE 1=1
";

if ($filter_date)   $sql .= " AND es.work_date = '" . $shiftConn->real_escape_string($filter_date) . "'";
if ($filter_emp)    $sql .= " AND (e.first_name LIKE '%" . $shiftConn->real_escape_string($filter_emp) . "%' 
                              OR e.last_name LIKE '%" . $shiftConn->real_escape_string($filter_emp) . "%')";
if ($filter_shift)  $sql .= " AND (s.shift_code LIKE '%" . $shiftConn->real_escape_string($filter_shift) . "%' 
                              OR s.name LIKE '%" . $shiftConn->real_escape_string($filter_shift) . "%')";
if ($filter_status) $sql .= " AND es.status LIKE '%" . $shiftConn->real_escape_string($filter_status) . "%'";
if ($filter_notes)  $sql .= " AND es.notes LIKE '%" . $shiftConn->real_escape_string($filter_notes) . "%'";

$sql .= " ORDER BY es.work_date DESC, e.first_name";
$result = $shiftConn->query($sql);
?>


<div class="bg-white shadow-md rounded-2xl p-10 w-full mx-auto mt-10 mb-10">
    <h2 class="text-2xl font-bold mb-6">Employee Shift Schedule</h2>

    <!-- DataTables CSS -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">

    <!-- Download PDF -->
    <a id="downloadPdf" 
       href="<?= hr3_url() ?>/shift/shiftSchedulereport.php" target="_blank"
       class="inline-block bg-green-500 text-white px-4 py-2 rounded mt-3">
       Download PDF
    </a>

   <!-- Filters -->
<div class="mb-4 grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-4">
  <input type="date" id="dateFilter" class="p-2 border rounded w-full" placeholder="Filter by Date">
  <input type="text" id="empFilter" class="p-2 border rounded w-full" placeholder="Filter by Employee">
  <input type="text" id="shiftFilter" class="p-2 border rounded w-full" placeholder="Filter by Shift">
  <input type="text" id="statusFilter" class="p-2 border rounded w-full" placeholder="Filter by Status">
  <input type="text" id="notesFilter" class="p-2 border rounded w-full" placeholder="Filter by Notes">
</div>


    <!-- Table Wrapper for horizontal scroll -->
    <div class="overflow-x-auto">
        <table id="scheduleTable" class="ui-table w-full border text-sm whitespace-nowrap">
            <thead class="bg-gray-100">
              <tr>
                <th class="p-2 border">Date</th>
                <th class="p-2 border">Employee</th>
                <th class="p-2 border">Shift</th>
                <th class="p-2 border">Time</th>
                <th class="p-2 border">Status</th>
                <th class="p-2 border">Notes</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($result && $result->num_rows > 0): ?>
                <?php while ($row = $result->fetch_assoc()): ?>
                <tr class="hover:bg-gray-50">
                  <td class="p-2 border"><?php echo htmlspecialchars($row['work_date']); ?></td>
                  <td class="p-2 border"><?php echo htmlspecialchars($row['first_name'] . ' ' . $row['last_name']); ?></td>
                  <td class="p-2 border"><?php echo htmlspecialchars($row['shift_code'] . " - " . $row['shift_name']); ?></td>
                  <td class="p-2 border"><?php echo substr($row['start_time'],0,5) . " - " . substr($row['end_time'],0,5); ?></td>
                  <td class="p-2 border"><?php echo htmlspecialchars($row['status']); ?></td>
                  <td class="p-2 border"><?= htmlspecialchars($row['notes'] ?? "No notes") ?></td>
                </tr>
                <?php endwhile; ?>
              <?php else: ?>
                <tr>
                  <td colspan="6" class="p-4 text-center text-gray-500">No schedules found.</td>
                </tr>
              <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- DataTables JS -->
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<!-- jQuery + DataTables JS -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>

<style>
/* Hide default DataTables search input since we use custom filters */
.dataTables_filter {
    display: none;
}
</style>

<script>
$(document).ready(function () {
    // Initialize DataTable with horizontal scroll and standard options
    var table = $('#scheduleTable').DataTable({
        responsive: false,       // keep all columns visible
        scrollX: true,           // horizontal scroll
        autoWidth: false,
        pageLength: 10,
        lengthMenu: [5, 10, 25, 50, 100],
        ordering: true,
        searching: true,
        language: {
            search: "🔍 Search:",
            lengthMenu: "Show _MENU_ entries",
            info: "Showing _START_ to _END_ of _TOTAL_ schedules",
            paginate: {
                first: "First",
                last: "Last",
                next: "Next",
                previous: "Prev"
            }
        }
    });

    // --- Column Filters ---
    $('#dateFilter').on('change', function () {
        var val = this.value;
        // Exact match for date
        table.column(0).search(val ? '^' + val + '$' : '', true, false).draw();
        updatePdfLink();
    });

    $('#empFilter').on('keyup change', function () {
        table.column(1).search(this.value).draw();
        updatePdfLink();
    });

    $('#shiftFilter').on('keyup change', function () {
        table.column(2).search(this.value).draw();
        updatePdfLink();
    });

    $('#statusFilter').on('keyup change', function () {
        table.column(4).search(this.value).draw();
        updatePdfLink();
    });

    $('#notesFilter').on('keyup change', function () {
        table.column(5).search(this.value).draw();
        updatePdfLink();
    });

    // --- Update PDF Link dynamically based on filters ---
    function updatePdfLink() {
        let baseUrl = '<?= hr3_url() ?>/shift/shiftSchedulereport.php';
        let params = new URLSearchParams({
            filter_date: $('#dateFilter').val(),
            filter_emp: $('#empFilter').val(),
            filter_shift: $('#shiftFilter').val(),
            filter_status: $('#statusFilter').val(),
            filter_notes: $('#notesFilter').val()
        });
        $('#downloadPdf').attr('href', baseUrl + '?' + params.toString());
    }

    // Initialize PDF link on page load
    updatePdfLink();
});
</script>

        <?php 
else: 
  
endif; 
?>

<?php

if (in_array($roles, [ 'Manager'])): 
?>


<?php
// Include employee DB connection
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn; // Employee DB connection

// Include shift DB connection
include __DIR__ . '/../../config/database/main.php';
$shiftConn = $conn; // Shift DB connection

// Capture filters
$filter_date    = $_GET['filter_date']    ?? '';
$filter_emp     = $_GET['filter_emp']     ?? '';
$filter_shift   = $_GET['filter_shift']   ?? '';
$filter_status  = $_GET['filter_status']  ?? '';
$filter_notes   = $_GET['filter_notes']   ?? '';
// Get logged-in user's department
$user_department_id = $_SESSION['department_id'] ?? '';

// Build query with department filter
$sql = "
    SELECT es.schedule_id, es.work_date, es.status, es.notes,
           e.first_name, e.last_name,
           s.shift_code, s.name AS shift_name, s.start_time, s.end_time
    FROM employee_schedules es
    JOIN hr3_employeedbhr3.employees e ON es.employee_id = e.employee_id
    JOIN shifts s ON es.shift_id = s.shift_id
    WHERE 1=1
";

// 🔹 Filter by the logged-in user's department
if ($user_department_id) {
    $sql .= " AND e.department_id = '" . $shiftConn->real_escape_string($user_department_id) . "'";
}

// 🔹 Other filters from GET
if ($filter_date)   $sql .= " AND es.work_date = '" . $shiftConn->real_escape_string($filter_date) . "'";
if ($filter_emp)    $sql .= " AND (e.first_name LIKE '%" . $shiftConn->real_escape_string($filter_emp) . "%' 
                              OR e.last_name LIKE '%" . $shiftConn->real_escape_string($filter_emp) . "%')";
if ($filter_shift)  $sql .= " AND (s.shift_code LIKE '%" . $shiftConn->real_escape_string($filter_shift) . "%' 
                              OR s.name LIKE '%" . $shiftConn->real_escape_string($filter_shift) . "%')";
if ($filter_status) $sql .= " AND es.status LIKE '%" . $shiftConn->real_escape_string($filter_status) . "%'";
if ($filter_notes)  $sql .= " AND es.notes LIKE '%" . $shiftConn->real_escape_string($filter_notes) . "%'";

$sql .= " ORDER BY es.work_date DESC, e.first_name";
$result = $shiftConn->query($sql);

?>


<div class="bg-white shadow-md rounded-2xl p-10 w-full mx-auto mt-10 mb-10">
    <h2 class="text-2xl font-bold mb-6">Employee Shift Schedule</h2>

    <!-- DataTables CSS -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">

    <!-- Download PDF -->
    <a id="downloadPdf" 
       href="<?= hr3_url() ?>/shift/shiftSchedulereport.php" target="_blank"
       class="inline-block bg-green-500 text-white px-4 py-2 rounded mt-3">
       Download PDF
    </a>

   <!-- Filters -->
<div class="mb-4 grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-4">
  <input type="date" id="dateFilter" class="p-2 border rounded w-full" placeholder="Filter by Date">
  <input type="text" id="empFilter" class="p-2 border rounded w-full" placeholder="Filter by Employee">
  <input type="text" id="shiftFilter" class="p-2 border rounded w-full" placeholder="Filter by Shift">
  <input type="text" id="statusFilter" class="p-2 border rounded w-full" placeholder="Filter by Status">
  <input type="text" id="notesFilter" class="p-2 border rounded w-full" placeholder="Filter by Notes">
</div>


    <!-- Table Wrapper for horizontal scroll -->
    <div class="overflow-x-auto">
        <table id="scheduleTable" class="ui-table w-full border text-sm whitespace-nowrap">
            <thead class="bg-gray-100">
              <tr>
                <th class="p-2 border">Date</th>
                <th class="p-2 border">Employee</th>
                <th class="p-2 border">Shift</th>
                <th class="p-2 border">Time</th>
                <th class="p-2 border">Status</th>
                <th class="p-2 border">Notes</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($result && $result->num_rows > 0): ?>
                <?php while ($row = $result->fetch_assoc()): ?>
                <tr class="hover:bg-gray-50">
                  <td class="p-2 border"><?php echo htmlspecialchars($row['work_date']); ?></td>
                  <td class="p-2 border"><?php echo htmlspecialchars($row['first_name'] . ' ' . $row['last_name']); ?></td>
                  <td class="p-2 border"><?php echo htmlspecialchars($row['shift_code'] . " - " . $row['shift_name']); ?></td>
                  <td class="p-2 border"><?php echo substr($row['start_time'],0,5) . " - " . substr($row['end_time'],0,5); ?></td>
                  <td class="p-2 border"><?php echo htmlspecialchars($row['status']); ?></td>
                  <td class="p-2 border"><?= htmlspecialchars($row['notes'] ?? "No notes") ?></td>
                </tr>
                <?php endwhile; ?>
              <?php else: ?>
                <tr>
                  <td colspan="6" class="p-4 text-center text-gray-500">No schedules found.</td>
                </tr>
              <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- DataTables JS -->
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<!-- jQuery + DataTables JS -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>

<style>
/* Hide default DataTables search input since we use custom filters */
.dataTables_filter {
    display: none;
}
</style>

<script>
$(document).ready(function () {
    // Initialize DataTable with horizontal scroll and standard options
    var table = $('#scheduleTable').DataTable({
        responsive: false,       // keep all columns visible
        scrollX: true,           // horizontal scroll
        autoWidth: false,
        pageLength: 10,
        lengthMenu: [5, 10, 25, 50, 100],
        ordering: true,
        searching: true,
        language: {
            search: "🔍 Search:",
            lengthMenu: "Show _MENU_ entries",
            info: "Showing _START_ to _END_ of _TOTAL_ schedules",
            paginate: {
                first: "First",
                last: "Last",
                next: "Next",
                previous: "Prev"
            }
        }
    });

    // --- Column Filters ---
    $('#dateFilter').on('change', function () {
        var val = this.value;
        // Exact match for date
        table.column(0).search(val ? '^' + val + '$' : '', true, false).draw();
        updatePdfLink();
    });

    $('#empFilter').on('keyup change', function () {
        table.column(1).search(this.value).draw();
        updatePdfLink();
    });

    $('#shiftFilter').on('keyup change', function () {
        table.column(2).search(this.value).draw();
        updatePdfLink();
    });

    $('#statusFilter').on('keyup change', function () {
        table.column(4).search(this.value).draw();
        updatePdfLink();
    });

    $('#notesFilter').on('keyup change', function () {
        table.column(5).search(this.value).draw();
        updatePdfLink();
    });

    // --- Update PDF Link dynamically based on filters ---
    function updatePdfLink() {
        let baseUrl = '<?= hr3_url() ?>/shift/shiftSchedulereport.php';
        let params = new URLSearchParams({
            filter_date: $('#dateFilter').val(),
            filter_emp: $('#empFilter').val(),
            filter_shift: $('#shiftFilter').val(),
            filter_status: $('#statusFilter').val(),
            filter_notes: $('#notesFilter').val()
        });
        $('#downloadPdf').attr('href', baseUrl + '?' + params.toString());
    }

    // Initialize PDF link on page load
    updatePdfLink();
});
</script>

        <?php 
else: 
  
endif; 
?>




</body>
</html>

