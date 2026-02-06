<?php
session_start();

error_reporting(E_ALL);
ini_set('display_errors', 1);

// Include heartbeat file
require_once '../config/heartbeat.php';
updateModuleHeartbeat('HR3 Dashboard');

// ==========================
// SESSION DATA
// ==========================
$userId     = $_SESSION['user_id'] ?? null;
$employeeId = $_SESSION['employee_id'] ?? null;
$roles      = $_SESSION['roles'] ?? 'Employee';

// ==========================
// CONNECT TO BOTH DATABASES
// ==========================
include __DIR__ . '/../dbconnection/dbEmployee.php'; // employees DB
$empConn = $conn;

include __DIR__ . '/../dbconnection/mainDb.php';    // shifts/attendance DB
$shiftConn = $conn;

// ==========================
// GET MANAGER DEPARTMENT
// ==========================
$userDeptId = null;
if ($roles === 'Manager' && !empty($employeeId)) {
    $stmt = $empConn->prepare("SELECT department_id FROM employees WHERE employee_id = ? LIMIT 1");
    $stmt->bind_param("s", $employeeId);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        $userDeptId = $row['department_id'];
    }
    $stmt->close();
}

// ==========================
// HELPER: DEPARTMENT FILTERS
// ==========================
$deptFilter = ($roles === 'Manager' && !empty($userDeptId)) 
    ? " AND e.department_id = '".$empConn->real_escape_string($userDeptId)."' "
    : "";

// ==========================
// EMPLOYEES SUMMARY
// ==========================
$totalEmployees  = $empConn->query("SELECT COUNT(*) AS c FROM employees e WHERE 1=1" . ($roles === 'Manager' ? " AND e.department_id = '".$empConn->real_escape_string($userDeptId)."'" : ""))->fetch_assoc()['c'];
$activeEmployees = $empConn->query("SELECT COUNT(*) AS c FROM employees e WHERE e.status = 1" . ($roles === 'Manager' ? " AND e.department_id = '".$empConn->real_escape_string($userDeptId)."'" : ""))->fetch_assoc()['c'];
$inactiveEmployees = $empConn->query("SELECT COUNT(*) AS c FROM employees e WHERE e.status != 1" . ($roles === 'Manager' ? " AND e.department_id = '".$empConn->real_escape_string($userDeptId)."'" : ""))->fetch_assoc()['c'];

// ==========================
// CLAIMS SUMMARY
// ==========================
$totalClaims = $shiftConn->query("
    SELECT COUNT(*) AS c
    FROM claims c
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
    WHERE 1=1 $deptFilter
")->fetch_assoc()['c'];

$cancelledClaims = $shiftConn->query("
    SELECT COUNT(*) AS c
    FROM claims c
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
    WHERE c.status = 'Cancelled' $deptFilter
")->fetch_assoc()['c'];

$activeClaims = $shiftConn->query("
    SELECT COUNT(*) AS c
    FROM claims c
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
    WHERE c.status != 'Cancelled' $deptFilter
")->fetch_assoc()['c'];

$totalClaimsAmount = $shiftConn->query("
    SELECT IFNULL(SUM(c.total_amount),0) AS total
    FROM claims c
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
    WHERE 1=1 $deptFilter
")->fetch_assoc()['total'];

$totalCancelledAmount = $shiftConn->query("
    SELECT IFNULL(SUM(c.total_amount),0) AS total
    FROM claims c
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
    WHERE c.status = 'Cancelled' $deptFilter
")->fetch_assoc()['total'];

// ==========================
// LEAVE SUMMARY
// ==========================
$totalLeave = $shiftConn->query("
    SELECT COUNT(*) AS c
    FROM leave_requests lr
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = lr.employee_id
    WHERE 1=1 $deptFilter
")->fetch_assoc()['c'];

$pendingLeave = $shiftConn->query("
    SELECT COUNT(*) AS c
    FROM leave_requests lr
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = lr.employee_id
    WHERE lr.status = 'Pending' $deptFilter
")->fetch_assoc()['c'];

$approvedLeave = $shiftConn->query("
    SELECT COUNT(*) AS c
    FROM leave_requests lr
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = lr.employee_id
    WHERE lr.status = 'Approved' $deptFilter
")->fetch_assoc()['c'];

$rejectedLeave = $shiftConn->query("
    SELECT COUNT(*) AS c
    FROM leave_requests lr
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = lr.employee_id
    WHERE lr.status = 'Rejected' $deptFilter
")->fetch_assoc()['c'];

$cancelledLeave = $shiftConn->query("
    SELECT COUNT(*) AS c
    FROM leave_requests lr
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = lr.employee_id
    WHERE lr.status = 'Cancelled' $deptFilter
")->fetch_assoc()['c'];

// ==========================
// ATTENDANCE / ANOMALIES
// ==========================
$totalAnomalies = $shiftConn->query("
    SELECT COUNT(*) AS c
    FROM attendance_anomalies aa
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = aa.employee_id
    WHERE 1=1 $deptFilter
")->fetch_assoc()['c'];

$totalAttendance = $shiftConn->query("
    SELECT COUNT(*) AS c
    FROM attendance a
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = a.user_id
    WHERE 1=1 $deptFilter
")->fetch_assoc()['c'];

$attendanceToday = $shiftConn->query("
    SELECT COUNT(*) AS c
    FROM attendance a
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = a.user_id
    WHERE DATE(a.clock_in) = CURDATE() $deptFilter
")->fetch_assoc()['c'];

// ==========================
// SALARY SUMMARY
// ==========================
$totalSalary = $empConn->query("
    SELECT IFNULL(SUM(salary_amount),0) AS s
    FROM employees e
    " . ($roles === 'Manager' && $userDeptId ? "WHERE e.department_id = '".$empConn->real_escape_string($userDeptId)."'" : "")
)->fetch_assoc()['s'];

// ==========================
// CHART DATA (attendance per day)
// ==========================
$chartData = [];
$res = $shiftConn->query("
    SELECT DATE(a.clock_in) AS d, COUNT(*) AS c
    FROM attendance a
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = a.user_id
    WHERE a.clock_in IS NOT NULL $deptFilter
    GROUP BY DATE(a.clock_in)
    ORDER BY d DESC
    LIMIT 7
");
while ($row = $res->fetch_assoc()) {
    $chartData[] = $row;
}
$chartData   = array_reverse($chartData);
$chartLabels = array_column($chartData, 'd');
$chartCounts = array_column($chartData, 'c');

// ==========================
// RECENT EMPLOYEES (last 5 hires)
// ==========================
$recentEmployees = $empConn->query("
    SELECT employee_code, first_name, last_name, hire_date, salary_amount
    FROM employees e
    " . ($roles === 'Manager' && $userDeptId ? "WHERE e.department_id = '".$empConn->real_escape_string($userDeptId)."'" : "") . "
    ORDER BY created_at DESC
    LIMIT 5
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>HR3 Dashboard</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="/public_html/src/output.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://unpkg.com/lucide@latest"></script>
  <link rel="icon" type="image/png" href="/public_html/picture/logo2.png" />

<script>
document.addEventListener("DOMContentLoaded", () => {
    lucide.createIcons();

    // 📈 Weekly Attendance Trend
    new Chart(document.getElementById('attendanceChart').getContext('2d'), {
        type: 'line',
        data: {
            labels: <?= json_encode($chartLabels) ?>,
            datasets: [{
                label: 'Attendance Records',
                data: <?= json_encode($chartCounts) ?>,
                borderColor: '#3b82f6',
                backgroundColor: 'rgba(59,130,246,0.25)',
                fill: true,
                tension: 0.3,
                pointRadius: 4
            }]
        },
        options: { plugins: { legend: { display: false } }, responsive: true }
    });

    // 🔹 Doughnut Leave Distribution
    new Chart(document.getElementById('donutLeave').getContext('2d'), {
        type: 'doughnut',
        data: {
            labels: ['Pending','Approved','Rejected'],
            datasets: [{
                data: [<?= (int)$pendingLeave ?>, <?= (int)$approvedLeave ?>, <?= (int)$rejectedLeave ?>],
                backgroundColor: ['#facc15','#22c55e','#ef4444']
            }]
        },
        options: { cutout: '70%' }
    });

    // 🔹 Pie Chart – Attendance Anomaly Ratio
    new Chart(document.getElementById('pieAnomaly').getContext('2d'), {
        type: 'pie',
        data: {
            labels: ['Normal','Anomalies'],
            datasets: [{
                data: [<?= (int)($totalAttendance - $totalAnomalies) ?>, <?= (int)$totalAnomalies ?>],
                backgroundColor: ['#3b82f6','#ef4444']
            }]
        },
        options: { responsive: true }
    });

    // 🔹 Bar Chart – Employee Status
    new Chart(document.getElementById('barStatus').getContext('2d'), {
        type: 'bar',
        data: {
            labels: ['Active','Inactive'],
            datasets: [{
                data: [<?= (int)$activeEmployees ?>, <?= (int)$inactiveEmployees ?>],
                backgroundColor: ['#22c55e','#9ca3af']
            }]
        },
        options: { scales: { y: { beginAtZero: true } } }
    });

// 🔹 Polar Area Chart – Leave Request Status
new Chart(document.getElementById('polarLeave').getContext('2d'), {
    type: 'polarArea',
    data: {
        labels: ['Pending','Approved','Rejected','Cancelled'],
        datasets: [{
            data: [<?= (int)$pendingLeave ?>, <?= (int)$approvedLeave ?>, <?= (int)$rejectedLeave ?>, <?= (int)$cancelledLeave ?>],
            backgroundColor: ['#facc15','#22c55e','#ef4444','#9ca3af']
        }]
    },
    options: { 
        responsive: true,
        maintainAspectRatio: false, // ✅ keeps it contained
        plugins: { legend: { position: 'bottom' } }
    }
});

});
</script>
</head>
<body class="h-screen overflow-hidden bg-gray-100">
<div class="flex h-full">

    <!-- SIDEBAR -->
    <?php include '../sidebar.php'; ?>

    <!-- MAIN CONTENT -->
    <div class="flex-1 flex flex-col overflow-y-auto">
        <main class="p-6 space-y-8">

            <!-- Header -->
            <div class="flex items-center justify-between border-b">
                   <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">HR Dashboard</h2>
            
                <?php include '../profile.php'; ?>
            </div>

<?php
// Assume $roles contains the role of the currently logged-in user
// e.g., $roles = $_SESSION['user_role'];

if (in_array($roles, ['Admin', 'Manager'])): 
?>

<!-- Dashboard Cards -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-6 mt-6">

  <!-- Card: Total Employees -->
  <a href="/public_html/employee/employee.php" 
     class="group block bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between 
            hover:bg-blue-50 transition duration-200">
    <div>
      <h3 class="text-gray-500 text-sm font-medium">Total Employees</h3>
      <p class="text-2xl font-bold text-gray-800"><?= $totalEmployees ?></p>
    </div>
    <i data-lucide="users" 
       class="w-10 h-10 text-blue-500 transform transition-transform duration-300 
              group-hover:-translate-y-1 group-hover:scale-110">
    </i>
  </a>

  <!-- Card: Total Claims -->
  <a href="/public_html/claims/viewAssignClaim.php"
     class="group block bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between 
            hover:bg-green-50 transition duration-200">
    <div>
      <h3 class="text-gray-500 text-sm font-medium">Total Claims</h3>
      <p class="text-2xl font-bold text-gray-800"><?= $totalClaims ?></p>
    </div>
    <i data-lucide="file-text" 
       class="w-10 h-10 text-green-500 transform transition-transform duration-300 
              group-hover:-translate-y-1 group-hover:scale-110"></i>
  </a>

  <!-- Card: Active Employees -->
  <a href="/public_html/employee/employee.php"
     class="group block bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between 
            hover:bg-green-50 transition duration-200">
    <div>
      <h3 class="text-gray-500 text-sm font-medium">Active Employees</h3>
      <p class="text-2xl font-bold text-gray-800"><?= $activeEmployees ?></p>
    </div>
    <i data-lucide="user-check" 
       class="w-10 h-10 text-green-500 transform transition-transform duration-300 
              group-hover:-translate-y-1 group-hover:scale-110"></i>
  </a>

  <!-- Card: Leave Requests -->
  <a href="/public_html/leave/assignLeave.php"
     class="group block bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between 
            hover:bg-orange-50 transition duration-200">
    <div>
      <h3 class="text-gray-500 text-sm font-medium">Leave Requests</h3>
      <p class="text-2xl font-bold text-gray-800"><?= $totalLeave ?></p>
    </div>
    <i data-lucide="file-text" 
       class="w-10 h-10 text-orange-500 transform transition-transform duration-300 
              group-hover:-translate-y-1 group-hover:scale-110"></i>
  </a>

  <!-- Card: Pending Leave
  <a href="/public_html/leave/assignLeave.php"
     class="group block bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between 
            hover:bg-yellow-50 transition duration-200">
    <div>
      <h3 class="text-gray-500 text-sm font-medium">Pending Leave</h3>
      <p class="text-2xl font-bold text-gray-800"><?= $pendingLeave ?></p>
    </div>
    <i data-lucide="clock" 
       class="w-10 h-10 text-yellow-500 transform transition-transform duration-300 
              group-hover:-translate-y-1 group-hover:scale-110"></i>
  </a> -->

  <!-- Card: Attendance Today -->
  <a href="/public_html/timeAndattendance/time.php"
     class="group block bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between 
            hover:bg-pink-50 transition duration-200">
    <div>
      <h3 class="text-gray-500 text-sm font-medium">Attendance Today</h3>
      <p class="text-2xl font-bold text-gray-800"><?= $attendanceToday ?></p>
    </div>
    <i data-lucide="check-square" 
       class="w-10 h-10 text-pink-500 transform transition-transform duration-300 
              group-hover:-translate-y-1 group-hover:scale-110"></i>
  </a>

  <!-- Card: Anomalies -->
  <a href="/public_html/timeAndattendance/timeAnomaly.php"
     class="group block bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between 
            hover:bg-red-50 transition duration-200">
    <div>
      <h3 class="text-gray-500 text-sm font-medium">Attendance Anomalies</h3>
      <p class="text-2xl font-bold text-gray-800"><?= $totalAnomalies ?></p>
    </div>
    <i data-lucide="alert-circle" 
       class="w-10 h-10 text-red-500 transform transition-transform duration-300 
              group-hover:-translate-y-1 group-hover:scale-110"></i>
  </a>

</div>

            <!-- 🔹 CHARTS SECTION -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
                <div class="bg-white rounded-2xl shadow p-4">
                    <h3 class="text-sm font-medium text-gray-700 mb-2">Leave Distribution</h3>
                    <canvas id="donutLeave" height="150"></canvas>
                </div>
                <div class="bg-white rounded-2xl shadow p-4">
                    <h3 class="text-sm font-medium text-gray-700 mb-2">Anomaly Ratio</h3>
                    <canvas id="pieAnomaly" height="150"></canvas>
                </div>
                <div class="bg-white rounded-2xl shadow p-4">
                    <h3 class="text-sm font-medium text-gray-700 mb-2">Employee Status</h3>
                    <canvas id="barStatus" height="150"></canvas>
                </div>
            </div>

            <!-- 📈 ATTENDANCE TREND -->
            <div class="bg-white rounded-2xl shadow p-6">
                <h3 class="text-lg font-semibold mb-4">Weekly Attendance Trend</h3>
                <canvas id="attendanceChart" height="100"></canvas>
            </div>

       <!-- 🌐 POLAR AREA CHART -->
<div class="bg-white rounded-2xl shadow p-6 max-w-sm">
    <h3 class="text-lg font-semibold mb-4">Leave Request Status</h3>
    <div class="flex justify-center">
        <canvas id="polarLeave" class="max-h-64 max-w-64"></canvas>
    </div>
</div>
<?php
// ================== Fetch Claims Data ================== //
$claimDataQuery = $shiftConn->query("
    SELECT DATE(created_at) AS claim_date, status, COUNT(*) AS total
    FROM claims
    GROUP BY DATE(created_at), status
    ORDER BY DATE(created_at) ASC
");

$chartData = [];
while($row = $claimDataQuery->fetch_assoc()){
    $date = $row['claim_date'];
    $status = $row['status'];
    $total = (int)$row['total'];

    $chartData[$status][$date] = $total;
}

// Prepare labels (dates)
$allDates = [];
foreach ($chartData as $statusDates) {
    $allDates = array_merge($allDates, array_keys($statusDates));
}
$labels = array_unique($allDates);
sort($labels);

// Prepare datasets
$statuses = ['Initiated','Submitted','Approved','Rejected','Paid','Cancelled'];
$colors = ['#FBBF24', '#60A5FA', '#34D399', '#dc0707ff', '#A78BFA', '#de710bff']; // Example colors
$datasets = [];

foreach($statuses as $i => $status){
    $data = [];
    foreach($labels as $date){
        $data[] = $chartData[$status][$date] ?? 0; // fill 0 if no claims
    }
    $datasets[] = [
        'label' => $status,
        'data' => $data,
        'borderColor' => $colors[$i],
        'fill' => false,
        'tension' => 0.3
    ];
}
?>
<div class="bg-white shadow-lg rounded-2xl p-6">
  <h3 class="text-gray-500 text-sm font-medium mb-4">Claims Over Time</h3>
  <canvas id="claimsLineChart"></canvas>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const ctx = document.getElementById('claimsLineChart').getContext('2d');

const claimsLineChart = new Chart(ctx, {
    type: 'line',
    data: {
        labels: <?= json_encode($labels) ?>,
        datasets: <?= json_encode($datasets) ?>
    },
    options: {
        responsive: true,
        interaction: {
            mode: 'index',
            intersect: false
        },
        plugins: {
            legend: {
                position: 'top',
            },
            tooltip: {
                mode: 'index',
                intersect: false
            }
        },
        scales: {
            x: {
                title: {
                    display: true,
                    text: 'Date'
                }
            },
            y: {
                title: {
                    display: true,
                    text: 'Number of Claims'
                },
                beginAtZero: true
            }
        }
    }
});
</script>



          

        </main>
    </div>
</div>

        <?php 
else: 
  
endif; 
?>



<?php
// Assume $roles contains the role of the currently logged-in user
// e.g., $roles = $_SESSION['user_role'];

if (in_array($roles, [ 'Employee'])): 
?>

<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

// ✅ Ensure the employee is logged in
if (!isset($_SESSION['employee_id'])) {
    header("Location: ../index.php");
    exit();
}

$employeeId = $_SESSION['employee_id'];

// ✅ Connect to both databases
include __DIR__ . '/../dbconnection/dbEmployee.php'; // employees DB
$empConn = $conn;

include __DIR__ . '/../dbconnection/mainDb.php'; // attendance, claims, leave
$shiftConn = $conn;

// ================== FETCH EMPLOYEE INFO ================== //
$empQuery = $empConn->query("
    SELECT 
        e.*, 
        d.name AS department_name, 
        p.title AS position_name, 
        c.name AS contract_name
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.department_id
    LEFT JOIN positions p ON e.position_id = p.position_id
    LEFT JOIN contract_types c ON e.contract_type_id = c.contract_type_id
    WHERE e.employee_id = '$employeeId'
");

$employee = $empQuery->fetch_assoc();

if (!$employee) {
    die('Employee record not found.');
}

$userId = $employee['user_id']; // ✅ from employees table

// ================== PERSONAL CLAIMS ================== //
$totalClaims = $shiftConn->query("
    SELECT COUNT(*) AS c FROM claims WHERE employee_id = '$employeeId'
")->fetch_assoc()['c'];

$pendingClaims = $shiftConn->query("
    SELECT COUNT(*) AS c FROM claims 
    WHERE employee_id = '$employeeId' AND status IN ('Initiated','Submitted')
")->fetch_assoc()['c'];

$approvedClaims = $shiftConn->query("
    SELECT COUNT(*) AS c FROM claims 
    WHERE employee_id = '$employeeId' AND status = 'Approved'
")->fetch_assoc()['c'];

$rejectedClaims = $shiftConn->query("
    SELECT COUNT(*) AS c FROM claims 
    WHERE employee_id = '$employeeId' AND status = 'Rejected'
")->fetch_assoc()['c'];

$totalClaimAmount = $shiftConn->query("
    SELECT IFNULL(SUM(total_amount),0) AS total 
    FROM claims WHERE employee_id = '$employeeId'
")->fetch_assoc()['total'];

// ================== PERSONAL LEAVE ================== //
$totalLeave = $shiftConn->query("
    SELECT COUNT(*) AS c FROM leave_requests WHERE employee_id = '$employeeId'
")->fetch_assoc()['c'];

$pendingLeave = $shiftConn->query("
    SELECT COUNT(*) AS c FROM leave_requests 
    WHERE employee_id = '$employeeId' AND status = 'Pending'
")->fetch_assoc()['c'];

$approvedLeave = $shiftConn->query("
    SELECT COUNT(*) AS c FROM leave_requests 
    WHERE employee_id = '$employeeId' AND status = 'Approved'
")->fetch_assoc()['c'];

$rejectedLeave = $shiftConn->query("
    SELECT COUNT(*) AS c FROM leave_requests 
    WHERE employee_id = '$employeeId' AND status = 'Rejected'
")->fetch_assoc()['c'];

// ================== ATTENDANCE ================== //
$totalAttendance = $shiftConn->query("
    SELECT COUNT(*) AS c FROM attendance WHERE user_id = '$userId'
")->fetch_assoc()['c'];

$presentThisMonth = $shiftConn->query("
    SELECT COUNT(*) AS c 
    FROM attendance 
    WHERE user_id = '$userId'
    AND MONTH(clock_in) = MONTH(CURDATE())
    AND YEAR(clock_in) = YEAR(CURDATE())
")->fetch_assoc()['c'];

$absentDays = date('t') - $presentThisMonth;

// ================== ATTENDANCE TREND ================== //
$chartData = [];
$res = $shiftConn->query("
    SELECT DATE(clock_in) AS d, COUNT(*) AS c
    FROM attendance
    WHERE user_id = '$userId'
    GROUP BY DATE(clock_in)
    ORDER BY d DESC
    LIMIT 7
");

while ($row = $res->fetch_assoc()) {
    $chartData[] = $row;
}
$chartData = array_reverse($chartData);
$chartLabels = array_column($chartData, 'd');
$chartCounts = array_column($chartData, 'c');
?>
            <!-- Header -->
            <div class="flex items-center justify-between border-b pb-4">
                <h2 class="text-2xl font-semibold text-gray-800">
                    Welcome, <?= htmlspecialchars($employee['first_name']) ?>!
                </h2>
          
            </div>

            <!-- Personal Info -->
            <div class="bg-white shadow rounded-2xl p-6">
                <h3 class="text-lg font-semibold text-gray-700 mb-4">My Profile</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 text-gray-700">
                    <p><strong>Employee Code:</strong> <?= htmlspecialchars($employee['employee_code']) ?></p>
                    <p><strong>Department:</strong> <?= htmlspecialchars($employee['department_name'] ?? 'N/A') ?></p>
                    <p><strong>Position:</strong> <?= htmlspecialchars($employee['position_name'] ?? 'N/A') ?></p>
                    <p><strong>Contract Type:</strong> <?= htmlspecialchars($employee['contract_name'] ?? 'N/A') ?></p>
                    <p><strong>Hire Date:</strong> <?= htmlspecialchars($employee['hire_date']) ?></p>
                    <p><strong>Status:</strong> <?= $employee['status'] == 1 ? 'Active' : 'Inactive' ?></p>
                </div>
            </div>

            <!-- Dashboard Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
                    <div>
                        <h3 class="text-gray-500 text-sm font-medium">Total Attendance</h3>
                        <p class="text-2xl font-bold text-gray-800"><?= $totalAttendance ?></p>
                    </div>
                    <i data-lucide="calendar" class="w-10 h-10 text-blue-500"></i>
                </div>

                <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
                    <div>
                        <h3 class="text-gray-500 text-sm font-medium">This Month (Present)</h3>
                        <p class="text-2xl font-bold text-gray-800"><?= $presentThisMonth ?></p>
                    </div>
                    <i data-lucide="check-circle" class="w-10 h-10 text-green-500"></i>
                </div>

                <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
                    <div>
                        <h3 class="text-gray-500 text-sm font-medium">My Leave Requests</h3>
                        <p class="text-2xl font-bold text-gray-800"><?= $totalLeave ?></p>
                    </div>
                    <i data-lucide="file-text" class="w-10 h-10 text-orange-500"></i>
                </div>

                <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
                    <div>
                        <h3 class="text-gray-500 text-sm font-medium">Total Claims</h3>
                        <p class="text-2xl font-bold text-gray-800"><?= $totalClaims ?></p>
                    </div>
                    <i data-lucide="dollar-sign" class="w-10 h-10 text-emerald-500"></i>
                </div>
            </div>

            <!-- Charts -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div class="bg-white shadow rounded-2xl p-6">
                    <h3 class="text-gray-700 text-sm mb-2 font-medium">My Attendance (Last 7 Days)</h3>
                    <canvas id="attendanceChart" height="150"></canvas>
                </div>

                <div class="bg-white shadow rounded-2xl p-6">
                    <h3 class="text-gray-700 text-sm mb-2 font-medium">My Leave Summary</h3>
                    <canvas id="leaveDonut" height="150"></canvas>
                </div>
            </div>
        </main>
    </div>
</div>

<script>
document.addEventListener("DOMContentLoaded", () => {
    lucide.createIcons();

    // Attendance Chart
    new Chart(document.getElementById('attendanceChart').getContext('2d'), {
        type: 'line',
        data: {
            labels: <?= json_encode($chartLabels) ?>,
            datasets: [{
                label: 'Days Attended',
                data: <?= json_encode($chartCounts) ?>,
                borderColor: '#3b82f6',
                backgroundColor: 'rgba(59,130,246,0.25)',
                fill: true,
                tension: 0.3
            }]
        },
        options: {
            plugins: { legend: { display: false } },
            responsive: true
        }
    });

    // Leave Donut
    new Chart(document.getElementById('leaveDonut').getContext('2d'), {
        type: 'doughnut',
        data: {
            labels: ['Pending', 'Approved', 'Rejected'],
            datasets: [{
                data: [<?= (int)$pendingLeave ?>, <?= (int)$approvedLeave ?>, <?= (int)$rejectedLeave ?>],
                backgroundColor: ['#facc15', '#22c55e', '#ef4444']
            }]
        },
        options: { cutout: '70%' }
    });
});
</script>



        <?php 
else: 
  
endif; 
?>
</body>
</html>




