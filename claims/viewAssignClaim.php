<?php
session_start();
include __DIR__ . '/../dbconnection/mainDb.php';

// Must be logged in
if (!isset($_SESSION['user_id'])) {
    die("Please login first.");
}

// Must have NFC session
if (!isset($_SESSION['nfc_token'], $_SESSION['nfc_verified_at'], $_GET['token'])) {
    die("Please tap NFC tag.");
}

// Token must match session
if ($_SESSION['nfc_token'] !== $_GET['token']) {
    die("Invalid NFC session.");
}

// Expire NFC after 2 minutes
if (time() - $_SESSION['nfc_verified_at'] > 120) {
    unset($_SESSION['nfc_token'], $_SESSION['nfc_verified_at']);
    die("NFC session expired. Tap again.");
}

// Validate token in DB
$token = $_GET['token'];

$stmt = $conn->prepare("SELECT used FROM nfc_tokens WHERE token = ?");
$stmt->bind_param("s", $token);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();

if (!$row || $row['used'] == 1) {
    die("Token invalid or already used.");
}
?>
<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once '../config/heartbeat.php';

// Update heartbeat
updateModuleHeartbeat('Claims And Reimbursement');

session_start();

// ==========================
// AUTH CHECK
// ==========================
if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

// ==========================
// SESSION DATA
// ==========================
$userId     = $_SESSION['user_id'];
$employeeId = $_SESSION['employee_id'] ?? null;
$roles      = $_SESSION['roles'] ?? 'Employee';

// ==========================
// DB Connections
// ==========================
include __DIR__ . '/../dbconnection/dbEmployee.php';
$empConn = $conn;

include __DIR__ . '/../dbconnection/mainDb.php';
$shiftConn = $conn;

// ==========================
// GET MANAGER DEPARTMENT
// ==========================
// ==========================
// GET MANAGER DEPARTMENT (FIXED)
// ==========================
$userDeptId = null;

if ($roles === 'Manager') {

    if (empty($employeeId)) {
        // Safety: Manager without employee record sees nothing
        $userDeptId = null;
    } else {
        $stmt = $empConn->prepare(
            "SELECT department_id 
             FROM employees 
             WHERE employee_id = ? 
             LIMIT 1"
        );
        $stmt->bind_param("s", $employeeId);
        $stmt->execute();
        $res = $stmt->get_result();

        if ($row = $res->fetch_assoc()) {
            $userDeptId = $row['department_id'];
        }

        $stmt->close();
    }
}


// ==========================
// FILTERS
// ==========================
$filters = [
    'employee_name' => $_GET['employee_name'] ?? '',
    'reference_id'  => $_GET['reference_id'] ?? '',
    'event_type'    => $_GET['event_type'] ?? '',
    'status'        => $_GET['status'] ?? '',
    'from_date'     => $_GET['from_date'] ?? '',
    'to_date'       => $_GET['to_date'] ?? '',
    'current_only'  => isset($_GET['current_only'])
];

// ==========================
// BASE QUERY
// ==========================
$sql = "
    SELECT 
        c.claim_id,
        c.reference_id,
        CONCAT(e.first_name,' ',e.last_name) AS employee_name,
        et.event_name,
        c.currency_code,
        c.status,
        c.total_amount,
        DATE(c.created_at) AS submitted_date
    FROM hr3_maindbhr3.claims c
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
    LEFT JOIN hr3_maindbhr3.claim_event_types et ON et.event_type_id = c.event_type_id
    WHERE 1=1
";

$params = [];
$types  = "";

// ==========================
// ROLE-BASED VISIBILITY
// ==========================
// ==========================
// ROLE-BASED VISIBILITY (FIXED)
// ==========================
if ($roles === 'Manager') {

    if (empty($userDeptId)) {
        // Safety net: manager without department sees NOTHING
        $sql .= " AND 1=0 ";
    } else {
        $sql .= " AND e.department_id = ?";
        $params[] = $userDeptId;
        $types .= "i";
    }

} elseif ($roles === 'Employee') {

    $sql .= " AND c.employee_id = ?";
    $params[] = $employeeId;
    $types .= "s";

}
// Admin sees all

// Admin sees all (no restriction)

// ==========================
// APPLY FILTERS
// ==========================
if ($filters['employee_name'] !== '') {
    $sql .= " AND (e.first_name LIKE ? OR e.last_name LIKE ?)";
    $params[] = '%' . $filters['employee_name'] . '%';
    $params[] = '%' . $filters['employee_name'] . '%';
    $types .= "ss";
}

if ($filters['reference_id'] !== '') {
    $sql .= " AND c.reference_id LIKE ?";
    $params[] = '%' . $filters['reference_id'] . '%';
    $types .= "s";
}

if ($filters['event_type'] !== '') {
    $sql .= " AND et.event_name = ?";
    $params[] = $filters['event_type'];
    $types .= "s";
}

if ($filters['status'] !== '') {
    $sql .= " AND c.status = ?";
    $params[] = $filters['status'];
    $types .= "s";
}

if ($filters['from_date'] !== '') {
    $sql .= " AND DATE(c.created_at) >= ?";
    $params[] = $filters['from_date'];
    $types .= "s";
}

if ($filters['to_date'] !== '') {
    $sql .= " AND DATE(c.created_at) <= ?";
    $params[] = $filters['to_date'];
    $types .= "s";
}

if ($filters['current_only']) {
    $sql .= " AND e.status = 'Active'";
}

// ==========================
// FINALIZE QUERY
// ==========================
$sql .= " ORDER BY c.created_at DESC";

$stmt = $shiftConn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
$claims = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ==========================
// EVENT TYPES (FILTER DROPDOWN)
// ==========================
$eventTypesRes = $shiftConn->query(
    "SELECT event_name FROM claim_event_types WHERE is_active = 1 ORDER BY event_name ASC"
);
$eventTypes = $eventTypesRes->fetch_all(MYSQLI_ASSOC);
?>


<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Claims | View Claims</title>
  <script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="/public_html/src/output.css">
  <script src="https://unpkg.com/lucide@latest"></script>
  
  <link rel="icon" type="image/png" href="../picture/logo2.png" />
  <script>document.addEventListener("DOMContentLoaded", () => lucide.createIcons());</script>
</head>
<body class="h-screen overflow-hidden bg-gray-50">
  <div class="flex h-full">

    <?php include '../sidebar.php'; ?>

    <div class="flex-1 flex flex-col overflow-y-auto">
      <main class="p-6 space-y-4">
        <div class="flex items-center justify-between border-b">
          <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Employee Claims</h2>
          <?php include '../profile.php'; ?>
        </div>

        <?php include 'claimsnavbar.php'; ?>

<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Make sure user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

$roles = $_SESSION['roles'] ?? 'Employee';
$loggedInUserId = $_SESSION['employee_id'] ?? null;

// DB Connections
include __DIR__ . '/../dbconnection/dbEmployee.php';
$empConn = $conn;
include __DIR__ . '/../dbconnection/mainDb.php';
$claimConn = $conn;

// ==========================
// GET MANAGER DEPARTMENT
// ==========================
$userDeptId = null;
if ($roles === 'Manager' && !empty($loggedInUserId)) {
    $stmt = $empConn->prepare("
        SELECT department_id 
        FROM employees 
        WHERE employee_id = ? 
        LIMIT 1
    ");
    $stmt->bind_param("s", $loggedInUserId);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        $userDeptId = $row['department_id'];
    }
    $stmt->close();
}

// Department filter for queries (safe even if not a manager)
$deptFilter = ($roles === 'Manager' && !empty($userDeptId)) 
    ? " AND e.department_id = '".$empConn->real_escape_string($userDeptId)."' "
    : "";

// ==========================
// DASHBOARD METRICS
// ==========================

// Total Claims
$totalClaimsRes = $claimConn->query("
    SELECT COUNT(*) AS total
    FROM claims c
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
    WHERE 1=1 $deptFilter
");
$totalClaims = $totalClaimsRes->fetch_assoc()['total'] ?? 0;

// Pending Claims
$pendingClaimsRes = $claimConn->query("
    SELECT COUNT(*) AS total
    FROM claims c
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
    WHERE c.status='Submitted' $deptFilter
");
$pendingClaims = $pendingClaimsRes->fetch_assoc()['total'] ?? 0;

// Approved Claims
$approvedClaimsRes = $claimConn->query("
    SELECT COUNT(*) AS total
    FROM claims c
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
    WHERE c.status='Approved' $deptFilter
");
$approvedClaims = $approvedClaimsRes->fetch_assoc()['total'] ?? 0;

// Paid Claims
$paidClaimsRes = $claimConn->query("
    SELECT COUNT(*) AS total
    FROM claims c
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
    WHERE c.status='Paid' $deptFilter
");
$paidClaims = $paidClaimsRes->fetch_assoc()['total'] ?? 0;

// Cancelled Claims
$cancelledClaimsRes = $claimConn->query("
    SELECT COUNT(*) AS total
    FROM claims c
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
    WHERE c.status='Cancelled' $deptFilter
");
$cancelledClaims = $cancelledClaimsRes->fetch_assoc()['total'] ?? 0;

// Total Amount Claimed
$totalAmountRes = $claimConn->query("
    SELECT IFNULL(SUM(c.total_amount),0) AS total
    FROM claims c
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
    WHERE 1=1 $deptFilter
");
$totalAmount = $totalAmountRes->fetch_assoc()['total'] ?? 0;

// Upcoming Claims (Created today)
$today = date("Y-m-d");
$upcomingClaimsRes = $claimConn->prepare("
    SELECT COUNT(*) AS total
    FROM claims c
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
    WHERE c.created_at >= ? AND c.status IN ('Submitted','Approved') $deptFilter
");
$upcomingClaimsRes->bind_param("s", $today);
$upcomingClaimsRes->execute();
$upcomingClaimsData = $upcomingClaimsRes->get_result()->fetch_assoc();
$upcomingClaims = $upcomingClaimsData['total'] ?? 0;
$upcomingClaimsRes->close();
?>




<?php
// Assume $roles contains the role of the currently logged-in user
// e.g., $roles = $_SESSION['user_role'];

if (in_array($roles, ['Admin', 'Manager'])): 
?>


<!-- Dashboard Cards -->
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mt-6">

    <!-- Total Claims -->
    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
        <div>
            <h3 class="text-gray-500 text-sm font-medium">Total Claims</h3>
            <p class="text-2xl font-bold text-gray-800"><?= $totalClaims ?></p>
        </div>
        <i data-lucide="file-text" class="w-10 h-10 text-purple-500"></i>
    </div>

    <!-- Pending Claims -->
    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
        <div>
            <h3 class="text-gray-500 text-sm font-medium">Pending Claims</h3>
            <p class="text-2xl font-bold text-gray-800"><?= $pendingClaims ?></p>
        </div>
        <i data-lucide="clock" class="w-10 h-10 text-yellow-500"></i>
    </div>

    <!-- Approved Claims -->
    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
        <div>
            <h3 class="text-gray-500 text-sm font-medium">Approved Claims</h3>
            <p class="text-2xl font-bold text-gray-800"><?= $approvedClaims ?></p>
        </div>
        <i data-lucide="check-circle" class="w-10 h-10 text-green-500"></i>
    </div>

    <!-- Paid Claims -->
    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
        <div>
            <h3 class="text-gray-500 text-sm font-medium">Paid Claims</h3>
            <p class="text-2xl font-bold text-gray-800"><?= $paidClaims ?></p>
        </div>
        <i data-lucide="dollar-sign" class="w-10 h-10 text-teal-500"></i>
    </div>

    <!-- Cancelled Claims -->
    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
        <div>
            <h3 class="text-gray-500 text-sm font-medium">Cancelled Claims</h3>
            <p class="text-2xl font-bold text-gray-800"><?= $cancelledClaims ?></p>
        </div>
        <i data-lucide="x-circle" class="w-10 h-10 text-red-500"></i>
    </div>

    <!-- Total Amount Claimed -->
    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
        <div>
            <h3 class="text-gray-500 text-sm font-medium">Total Amount Claimed</h3>
            <p class="text-2xl font-bold text-gray-800"><?= number_format($totalAmount, 2) ?></p>
        </div>
        <i data-lucide="trending-up" class="w-10 h-10 text-indigo-500"></i>
    </div>

</div>
 
<!-- FILTER FORM -->
<form id="filterForm" class="bg-white shadow-md rounded-2xl p-6 mt-6 space-y-4">

  <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
    <div>
      <label class="block text-sm font-medium mb-1">Employee Name</label>
      <input type="text" name="employee_name" value="<?= htmlspecialchars($filters['employee_name']) ?>" placeholder="Type for hints..." class="w-full border rounded-lg p-2.5">
    </div>
    <div>
      <label class="block text-sm font-medium mb-1">Reference ID</label>
      <input type="text" name="reference_id" value="<?= htmlspecialchars($filters['reference_id']) ?>" placeholder="Type for hints..." class="w-full border rounded-lg p-2.5">
    </div>
    <div>
      <label class="block text-sm font-medium mb-1">Event Name</label>
      <select name="event_type" class="w-full border rounded-lg p-2.5">
        <option value="">-- Select --</option>
        <?php foreach ($eventTypes as $event): ?>
          <option value="<?= htmlspecialchars($event['event_name']) ?>" <?= $filters['event_type'] == $event['event_name'] ? 'selected' : '' ?>>
            <?= htmlspecialchars($event['event_name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="block text-sm font-medium mb-1">Status</label>
      <select name="status" class="w-full border rounded-lg p-2.5">
        <option value="">-- Select --</option>
        <?php foreach (['Initiated','Submitted','Approved','Rejected','Paid','Cancelled'] as $st): ?>
          <option value="<?= $st ?>" <?= $filters['status'] == $st ? 'selected' : '' ?>><?= $st ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="block text-sm font-medium mb-1">From Date</label>
      <input type="date" name="from_date" value="<?= htmlspecialchars($filters['from_date']) ?>" class="w-full border rounded-lg p-2.5">
    </div>
    <div>
      <label class="block text-sm font-medium mb-1">To Date</label>
      <input type="date" name="to_date" value="<?= htmlspecialchars($filters['to_date']) ?>" class="w-full border rounded-lg p-2.5">
    </div>
  </div>

  <div class="flex items-center justify-between mt-4">
  
    <div class="space-x-2">
      <a href="viewAssignClaim.php" class="px-4 py-2 bg-gray-200 rounded-lg hover:bg-gray-300">Reset</a>
    </div>
  </div>
</form>

<script>
function fetchFilteredResults() {
    let formData = new FormData(document.getElementById("filterForm"));

    fetch("ajax_filter_claims.php", {
        method: "POST",
        body: formData
    })
    .then(res => res.text())
    .then(html => {
        let table = $("#claimsTable").DataTable();

        // Clear old rows
        table.clear().draw();

        // Inject new rows
        $("#claimsTable tbody").html(html);

        // If there are actual data rows (not the "No records found" row), add to DataTable
        if ($("#claimsTable tbody tr").find("td[colspan]").length === 0) {
            table.rows.add($("#claimsTable tbody tr")).draw();
        }
        // Otherwise, just leave the "No records found" row visible
    });
}

// --- Debounce function to avoid excessive requests ---
function debounce(func, delay = 500) {
    let timeout;
    return function(...args) {
        clearTimeout(timeout);
        timeout = setTimeout(() => func.apply(this, args), delay);
    };
}

let debouncedFetch = debounce(fetchFilteredResults, 600);

// Auto-search for text inputs
document.querySelectorAll('#filterForm input[type="text"]').forEach(input => {
    input.addEventListener('input', debouncedFetch);
});

// Auto-search for date & selects
document.querySelectorAll('#filterForm select, #filterForm input[type="date"]').forEach(item => {
    item.addEventListener('change', fetchFilteredResults);
});

</script>

       <?php 
else: 
  
endif; 
?>


<?php
date_default_timezone_set('Asia/Manila');

// --- DB CONNECTIONS ---
include __DIR__ . '/../dbconnection/dbEmployee.php'; // Employee DB
$empConn = $conn;

include __DIR__ . '/../dbconnection/mainDb.php';     // Claims DB
$claimConn = $conn;

// --- SESSION CHECK ---
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit();
}

// --- USER INFO ---
$emp_id = $_SESSION['user_id'];
$role   = strtolower($_SESSION['roles'] ?? 'employee');

// --- DATABASE NAMES ---
$employeeDB = 'hr3_employeedbhr3';
$claimsDB   = 'hr3_maindbhr3';

// --- CHECK IF event_types TABLE EXISTS ---
$eventTypesCheck = $claimConn->query("SHOW TABLES LIKE 'claim_event_types'");
$hasEventTypes = $eventTypesCheck && $eventTypesCheck->num_rows > 0;

// Select event labels
/* SELECT */
$eventSelect = $hasEventTypes ? "et.event_name AS event_name" : "c.event_type_id AS event_name";
$eventColumn = $hasEventTypes ? "et.event_name" : "c.event_type_id";

/* FILTERS */
if ($filters['event_type']) {
    $query .= " AND $eventColumn LIKE ?";
    $params[] = "%".$filters['event_type']."%";
    $types   .= "s";
}

$eventJoin = $hasEventTypes
    ? "LEFT JOIN {$claimsDB}.claim_event_types et ON c.event_type_id = et.event_type_id"
    : "";

// --- FIND EMPLOYEE UUID ---
$empUuid = null;

$stmtEmp = $empConn->prepare("
    SELECT employee_id 
    FROM employees 
    WHERE employee_id = ? OR employee_code = ? OR user_id = ?
");
$stmtEmp->bind_param("sss", $emp_id, $emp_id, $emp_id);
$stmtEmp->execute();
$res = $stmtEmp->get_result()->fetch_assoc();
$stmtEmp->close();

if ($res) {
    $empUuid = $res['employee_id'];
}


?>

<!-- ================== RESULTS ================== -->
<div class="bg-white shadow-md rounded-2xl p-6 mt-6">
  <div class="flex justify-between items-center mb-4">
    <h3 class="text-lg font-semibold text-gray-800">Employee Claims</h3>
    <span class="text-sm text-gray-600">(<?= count($claims) ?>) Records Found</span>
  </div>


<!-- Responsive Table Wrapper -->
<div class="overflow-x-auto w-full">
  <table id="claimsTable" class="min-w-full border border-gray-300 rounded-lg overflow-hidden text-sm md:text-base">
    <thead class="bg-gray-100 text-gray-700 uppercase text-xs md:text-sm">
      <tr>
        <th class="px-3 py-2 text-left">Reference ID</th>
        <th class="px-3 py-2 text-left">Employee Name</th>
        <th class="px-3 py-2 text-left">Event</th>
        <th class="px-3 py-2 text-left">Currency</th>
        <th class="px-3 py-2 text-left">Submitted Date</th>
        <th class="px-3 py-2 text-left">Status</th>
        <th class="px-3 py-2 text-right">Amount</th>
        <th class="px-3 py-2 text-center">Actions</th>
      </tr>
    </thead>
    <tbody class="bg-white divide-y divide-gray-200">
      <?php if (!empty($claims)): ?>
        <?php foreach ($claims as $row): ?>
          <tr class="hover:bg-gray-50 transition-colors">
            <td class="px-3 py-2 whitespace-nowrap"><?= htmlspecialchars($row['reference_id'] ?? '-') ?></td>
            <td class="px-3 py-2 whitespace-nowrap"><?= htmlspecialchars($row['employee_name'] ?? '-') ?></td>
            <td class="px-3 py-2 whitespace-nowrap"><?= htmlspecialchars($row['event_name'] ?? '-') ?></td>
            <td class="px-3 py-2 whitespace-nowrap"><?= htmlspecialchars($row['currency_code'] ?? '-') ?></td>
            <td class="px-3 py-2 whitespace-nowrap"><?= htmlspecialchars($row['submitted_date'] ?? '-') ?></td>
            <td class="px-3 py-2 whitespace-nowrap">
              <?php 
                $status = htmlspecialchars($row['status'] ?? '');
                $statusColor = match(strtolower($status)) {
                  'approved'  => 'bg-green-100 text-green-700',
                  'submitted' => 'bg-blue-100 text-blue-700',
                  'pending'   => 'bg-yellow-100 text-yellow-700',
                  'rejected'  => 'bg-red-100 text-red-700',
                  'cancelled' => 'bg-purple-100 text-purple-700',
                  default     => 'bg-gray-100 text-gray-700'
                };
              ?>
              <span class="px-2 py-1 rounded-full text-xs font-medium <?= $statusColor ?>">
                <?= $status ?: '-' ?>
              </span>
            </td>
            <td class="px-3 py-2 text-right whitespace-nowrap"><?= number_format($row['total_amount'] ?? 0, 2) ?></td>
            <td class="px-3 py-2 text-center whitespace-nowrap">
              <a href="claims.php?claim_id=<?= $row['claim_id'] ?? 0 ?>" 
                 class="text-blue-600 hover:underline font-medium">View</a>
            </td>
          </tr>
        <?php endforeach; ?>
      <?php else: ?>
        <tr>
          <td colspan="8" class="px-3 py-4 text-center text-gray-500">No claims found.</td>
        </tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<!-- jQuery + DataTables -->
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>

<script>
$(document).ready(function () {
    $('#claimsTable').DataTable({
        pageLength: 10,
        lengthMenu: [5, 10, 25, 50, 100],
        ordering: true,
        searching: false,
        scrollX: true, // horizontal scrolling for mobile
        autoWidth: false, // prevent auto column width issues
        language: {
            search: "🔍 Search:",
            lengthMenu: "Show _MENU_ entries",
            info: "Showing _START_ to _END_ of _TOTAL_ claims",
            infoEmpty: "No records found.",
            emptyTable: "No claims records found.",
            paginate: {
                first: "First",
                last: "Last",
                next: "Next",
                previous: "Prev"
            }
        },
        columnDefs: [
            { orderable: false, targets: -1 } // Actions column not sortable
        ],
        drawCallback: function(settings) {
            if (!settings.aoData.length) {
                const colspan = settings.aoColumns.length;
                $(settings.nTBody).html(
                    '<tr><td colspan="' + colspan + '" class="text-center text-gray-500 py-4">No claims records found.</td></tr>'
                );
            }
        }
    });
});
</script>




      </main>
    </div>
  </div>
</body>
</html>
