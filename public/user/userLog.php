<?php
require_once __DIR__ . '/../../bootstrap/app.php';

error_reporting(E_ALL);
ini_set('display_errors', 1);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

include __DIR__ . '/../../config/database/main.php';
$mainConn = $conn;
?>


<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>User Management | Login Logs</title>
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
          <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">User Management | Login Logs</h2>


          <!-- ito yung profile ng may login wag kalimutan lagyan ng session yung profile.php para madetect nya if may login or wala -->
<?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>

        </div>
<!-- Second Header: Submodules -->


<?php
include __DIR__ . '/userNavbar.php'; ?>
</main>
<!-- Include jQuery and DataTables CSS/JS in the <head> or before </body> -->
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>

<?php
// Fetch login counts and failed logins per day for the last 30 days
$days = 30;
$loginCounts = [];
$failedCounts = [];
for ($i = 0; $i < $days; $i++) {
    $loginCounts[$i] = 0;
    $failedCounts[$i] = 0;
}

$query = "
    SELECT DATE(login_time) AS login_date,
           SUM(login_status = 'SUCCESS') AS success_count,
           SUM(login_status = 'FAILED') AS failed_count
    FROM user_logins
    WHERE login_time >= CURDATE() - INTERVAL ? DAY
    GROUP BY login_date
";
if ($stmt = $mainConn->prepare($query)) {
    $stmt->bind_param("i", $days);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $diff = (int) ((strtotime(date('Y-m-d')) - strtotime($row['login_date'])) / 86400);
        if ($diff < $days) {
            $loginCounts[$diff] = $row['success_count'];
            $failedCounts[$diff] = $row['failed_count'];
        }
    }
    $stmt->close();
}

$maxLogins = max($loginCounts);
$maxFailed = max($failedCounts);
?>
<?php
// ... Your existing PHP logic for fetching counts ...

$totalSuccess = array_sum($loginCounts);
$totalFailed = array_sum($failedCounts);
$totalAttempts = $totalSuccess + $totalFailed;

// Success Rate Calculation
$successRate = $totalAttempts > 0
    ? number_format(($totalSuccess / $totalAttempts) * 100, 2)
    : "100.00";

// Failure Rate Calculation (Optional, used for the center of the failed chart)
$failureRate = $totalAttempts > 0
    ? number_format(($totalFailed / $totalAttempts) * 100, 2)
    : "0.00";
?>

<div class="bg-white shadow-md rounded-2xl p-4 sm:p-6 md:p-8 lg:p-10 w-full mx-auto mb-10">

<div class="p-6 mb-16 bg-white rounded-lg shadow-sm border border-gray-100 flex flex-col font-sans ">
    <div class="flex justify-between items-center mb-6 ">

        <div>
            <h3 class="text-lg font-semibold text-gray-800 leading-tight">Login Activity</h3>
            <p class="text-sm text-gray-500">Over the past 30 days</p>
        </div>
        <div class="text-emerald-500 font-medium text-sm px-3 py-1 bg-emerald-50 rounded-full">
            <?= $totalSuccess ?> Successful Logins
        </div>
    </div>

    <div class="flex items-end space-x-1 h-12">
        <?php
        foreach (array_reverse(array_keys($loginCounts)) as $i) {
            $success = $loginCounts[$i];
            $dateLabel = date('d M Y', strtotime("-$i days"));
            $height = $maxLogins > 0 ? max(4, ($success / $maxLogins) * 40) : 4;
            $barColor = $success > 0 ? '#10b981' : '#f3f4f6';
            ?>
            <div class="relative flex-1 group h-full flex flex-col justify-end">
                <div style="height:<?= $height ?>px; background-color:<?= $barColor ?>;" class="w-full rounded-sm transition-all duration-200 group-hover:opacity-75"></div>
                <div class="absolute top-full left-1/2 -translate-x-1/2 mt-3 hidden group-hover:block z-50">
                    <div class="w-3 h-3 bg-white border-l border-t border-gray-200 rotate-45 absolute -top-1.5 left-1/2 -translate-x-1/2"></div>
                    <div class="bg-white border border-gray-200 shadow-2xl rounded-lg p-3 text-center min-w-[140px]">
                        <p class="text-[10px] uppercase tracking-tighter text-gray-400 font-bold mb-1"><?= $dateLabel ?></p>
                        <p class="text-sm font-bold text-gray-800"><?= $success ?> logins</p>
                    </div>
                </div>
            </div>
        <?php } ?>
    </div>

    <div class="flex justify-between items-center text-xs text-gray-400 mt-4 pt-2 border-t border-gray-50">
        <span>30 days ago</span>
        <div class="h-px bg-gray-200 flex-grow mx-4"></div>
        <div class="flex items-baseline space-x-1 whitespace-nowrap">
            <span class="text-gray-900 font-bold text-lg"><?= $successRate ?>%</span>
            <span class="text-gray-400 font-normal">success</span>
        </div>
        <div class="h-px bg-gray-200 flex-grow mx-4"></div>
        <span>Today</span>
    </div>
</div>

<div class="p-6 mb-6 bg-white rounded-lg shadow-sm border border-gray-100 flex flex-col font-sans">
    <div class="flex justify-between items-center mb-6">
        <div>
            <h3 class="text-lg font-semibold text-red-600 leading-tight">Failed Login Activity</h3>
            <p class="text-sm text-gray-500">Security Monitoring</p>
        </div>
        <div class="text-red-500 font-medium text-sm px-3 py-1 bg-red-50 rounded-full">
            <?= $totalFailed ?> Failures Login
        </div>
    </div>

    <div class="flex items-end space-x-1 h-12">
        <?php
        foreach (array_reverse(array_keys($failedCounts)) as $i) {
            $failed = $failedCounts[$i];
            $dateLabel = date('d M Y', strtotime("-$i days"));
            $height = $maxFailed > 0 ? max(4, ($failed / $maxFailed) * 40) : 4;
            $barColor = $failed > 0 ? '#ef4444' : '#f3f4f6';
            ?>
            <div class="relative flex-1 group h-full flex flex-col justify-end">
                <div style="height:<?= $height ?>px; background-color:<?= $barColor ?>;" class="w-full rounded-sm transition-all duration-200 group-hover:opacity-75"></div>
                <div class="absolute top-full left-1/2 -translate-x-1/2 mt-3 hidden group-hover:block z-50">
                    <div class="w-3 h-3 bg-white border-l border-t border-gray-200 rotate-45 absolute -top-1.5 left-1/2 -translate-x-1/2"></div>
                    <div class="bg-white border border-gray-200 shadow-2xl rounded-lg p-3 text-center min-w-[140px]">
                        <p class="text-[10px] uppercase tracking-tighter text-gray-400 font-bold mb-1"><?= $dateLabel ?></p>
                        <p class="text-sm font-bold text-red-600"><?= $failed ?> failed</p>
                    </div>
                </div>
            </div>
        <?php } ?>
    </div>

    <div class="flex justify-between items-center text-xs text-gray-400 mt-4 pt-2 border-t border-gray-50">
        <span>30 days ago</span>
        <div class="h-px bg-gray-200 flex-grow mx-4"></div>
        <div class="flex items-baseline space-x-1 whitespace-nowrap">
            <span class="text-red-600 font-bold text-lg"><?= $failureRate ?>%</span>
            <span class="text-gray-400 font-normal">failure rate</span>
        </div>
        <div class="h-px bg-gray-200 flex-grow mx-4"></div>
        <span>Today</span>
    </div>
</div>


<div class="overflow-x mt-6 p-0 sm:p-6 md:p-8 lg:p-10">
    <table id="userLogsTable" class="ui-table min-w-full text-sm border border-gray-200 divide-y divide-gray-200">
        <thead class="bg-gray-100">
            <tr>
                <th class="px-2 py-1 text-left font-medium text-gray-600 uppercase">User Info</th>
                <th class="px-2 py-1 text-left font-medium text-gray-600 uppercase">Role</th>
                <th class="px-2 py-1 text-left font-medium text-gray-600 uppercase">Login Time</th>
                <th class="px-2 py-1 text-left font-medium text-gray-600 uppercase">Logout Time</th>
                <th class="px-2 py-1 text-left font-medium text-gray-600 uppercase">IP Address</th>
                <th class="px-2 py-1 text-left font-medium text-gray-600 uppercase">User Agent</th>
                <th class="px-2 py-1 text-left font-medium text-gray-600 uppercase">Status</th>
            </tr>
        </thead>
        <tbody class="bg-white divide-y divide-gray-200 text-xs">
        <?php
        $query = "
            SELECT u.user_id, u.username, p.first_name, p.last_name, r.name AS role_name,
                   l.login_time, l.logout_time, l.ip_address, l.user_agent, l.login_status
            FROM user_logins l
            LEFT JOIN users u ON l.user_id = u.user_id
            LEFT JOIN user_profiles p ON u.user_id = p.user_id
            LEFT JOIN user_roles ur ON u.user_id = ur.user_id
            LEFT JOIN roles r ON ur.role_id = r.role_id
            ORDER BY l.login_time DESC
        ";

        if ($stmt = $mainConn->prepare($query)) {
            $stmt->execute();
            $result = $stmt->get_result();

            while ($row = $result->fetch_assoc()) {
                echo "<tr class='hover:bg-gray-50'>";
                echo "<td class='px-2 py-1'>
                        <div>User ID: <span class='font-semibold'>{$row['user_id']}</span></div>
                        <div>Full Name: <span class='font-semibold'>{$row['first_name']} {$row['last_name']}</span></div>
                        <div>Username: <span class='font-semibold'>{$row['username']}</span></div>
                      </td>";
                echo "<td class='px-2 py-1'>{$row['role_name']}</td>";
                echo "<td class='px-2 py-1'>{$row['login_time']}</td>";
                echo "<td class='px-2 py-1'>" . ($row['logout_time'] ?? '-') . "</td>";
                echo "<td class='px-2 py-1'>{$row['ip_address']}</td>";
                echo "<td class='px-2 py-1 text-gray-600 truncate max-w-xs'>{$row['user_agent']}</td>";
                echo "<td class='px-2 py-1 font-semibold text-" . ($row['login_status'] === 'SUCCESS' ? 'green' : 'red') . "-600'>{$row['login_status']}</td>";
                echo "</tr>";
            }
            $stmt->close();
        } else {
            echo "<tr><td colspan='7' class='px-2 py-1 text-red-500'>Failed to fetch logs.</td></tr>";
        }
        ?>
        </tbody>
    </table>
</div>

<script>
$(document).ready(function() {
    $('#userLogsTable').DataTable({
        "order": [[ 2, "desc" ]],
        "pageLength": 10,
        "lengthMenu": [10, 25, 50, 100],
        "columnDefs": [
            { "orderable": false, "targets": 0 } // User Info column not sortable
        ],
        "autoWidth": false,
        "scrollX": true
    });
});
</script>

    </div>
</div>
   </div>
</body>
</html>
