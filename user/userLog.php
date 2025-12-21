<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

include '../dbconnection/mainDb.php';
$mainConn = $conn;
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>User Login Logs</title>
<script src="https://cdn.tailwindcss.com"></script>
<script src="https://unpkg.com/lucide@latest"></script>
<link rel="icon" type="image/png" href="../picture/logo2.png" />
<script>
    document.addEventListener("DOMContentLoaded", function () {
        lucide.createIcons();
    });
</script>
</head>
<body class="h-screen overflow-hidden">

<div class="flex h-full">

    <!-- Sidebar -->
    <?php include '../sidebar.php'; ?>

    <!-- Main Content -->
    <div class="flex-1 flex flex-col overflow-y-auto p-6">
        <div class="flex items-center justify-between border-b pb-4 mb-6">
            <h2 class="text-xl font-semibold text-gray-800">User Login Logs</h2>
            <?php include '../profile.php'; ?>
        </div>
        <?php include 'userNavbar.php'; ?>

<!-- Include jQuery and DataTables CSS/JS in the <head> or before </body> -->
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>


<div class="overflow-x-auto mt-6">
    <table id="userLogsTable" class="min-w-full text-sm border border-gray-200 divide-y divide-gray-200">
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
</body>
</html>
