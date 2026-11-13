<?php
require_once __DIR__ . '/../../app/Support/navigation.php';

require_once __DIR__ . '/../../bootstrap/app.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

error_reporting(E_ALL);
ini_set('display_errors', 1);

// ✅ Ensure the employee is logged in
if (!isset($_SESSION['employee_id'])) {
    header("Location: ../index.php");
    exit();
}

$employeeId = $_SESSION['employee_id'];

// ✅ Connect to both databases
include __DIR__ . '/../../config/database/employee.php'; // employees DB
$empConn = $conn;

include __DIR__ . '/../../config/database/main.php'; // attendance, claims, leave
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


<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>My Dashboard | HR3</title>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://unpkg.com/lucide@latest"></script>
<link rel="icon" type="image/png" href="<?= hr3_url() ?>/picture/logo2.png" />
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body class="h-screen overflow-hidden bg-gray-100">
<div class="flex h-full">
    <!-- SIDEBAR -->
   <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>

    <!-- MAIN CONTENT -->
    <div class="flex-1 flex flex-col overflow-y-auto">
        <main class="p-6 space-y-8">
            <!-- Header -->
            <div class="flex items-center justify-between border-b ">
                <h2 id="main-content-title" class="text-2xl font-semibold text-gray-800">
                    Welcome, <?= htmlspecialchars($employee['first_name']) ?>!
                </h2>
                <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
            </div>

            <!-- Personal Info -->
            <div class="page-panel bg-white shadow rounded-2xl p-6">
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
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
                <div class="stat-card bg-white rounded-xl p-6 flex items-center justify-between">
                    <div>
                        <h3 class="text-gray-500 text-sm font-medium">Total Attendance</h3>
                        <p class="text-2xl font-bold text-gray-800"><?= $totalAttendance ?></p>
                    </div>
                    <i data-lucide="calendar" class="w-10 h-10 text-blue-500"></i>
                </div>

                <div class="stat-card bg-white rounded-xl p-6 flex items-center justify-between">
                    <div>
                        <h3 class="text-gray-500 text-sm font-medium">This Month (Present)</h3>
                        <p class="text-2xl font-bold text-gray-800"><?= $presentThisMonth ?></p>
                    </div>
                    <i data-lucide="check-circle" class="w-10 h-10 text-green-500"></i>
                </div>

                <div class="stat-card bg-white rounded-xl p-6 flex items-center justify-between">
                    <div>
                        <h3 class="text-gray-500 text-sm font-medium">My Leave Requests</h3>
                        <p class="text-2xl font-bold text-gray-800"><?= $totalLeave ?></p>
                    </div>
                    <i data-lucide="file-text" class="w-10 h-10 text-orange-500"></i>
                </div>

                <div class="stat-card bg-white rounded-xl p-6 flex items-center justify-between">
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



</body>
</html>
