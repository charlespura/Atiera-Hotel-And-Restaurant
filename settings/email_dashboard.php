<?php
/**
 * email_dashboard.php
 * Dashboard to monitor email notification status
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

include __DIR__ . '/../dbconnection/mainDb.php';
$Main = $conn;

session_start();

// Auth check
if (!isset($_SESSION['user_id']) || strtolower($_SESSION['roles']) !== 'admin') {
    die('Access denied');
}

// Get statistics
$stats = [
    'today' => [],
    'week' => [],
    'month' => [],
    'latest' => []
];

// Today's stats
$sql = "SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as sent,
        SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed
        FROM email_log 
        WHERE DATE(created_at) = CURDATE()";
$result = $Main->query($sql);
$stats['today'] = $result->fetch_assoc();

// Week stats
$sql = "SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as sent,
        SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed
        FROM email_log 
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
$result = $Main->query($sql);
$stats['week'] = $result->fetch_assoc();

// Latest 50 logs
$sql = "SELECT el.*, n.title as notification_title, n.source_table 
        FROM email_log el
        LEFT JOIN notifications n ON el.notification_id = n.notification_id
        ORDER BY el.created_at DESC
        LIMIT 50";
$result = $Main->query($sql);
$stats['latest'] = $result->fetch_all(MYSQLI_ASSOC);

// Get pending notifications count
$sql = "SELECT COUNT(*) as pending 
        FROM notifications n
        LEFT JOIN email_log el ON n.notification_id = el.notification_id
        WHERE n.is_enabled = 1 
        AND el.log_id IS NULL
        AND n.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
$result = $Main->query($sql);
$pendingCount = $result->fetch_assoc()['pending'];
?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Email Notification Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
</head>
<body class="bg-gray-100">
    <div class="flex h-screen">
        <?php include '../sidebar.php'; ?>
        
        <div class="flex-1 overflow-auto p-8">
            <div class="mb-8 flex justify-between items-center">
                <h1 class="text-2xl font-bold">Email Notification Dashboard</h1>
                <div class="space-x-4">
                    <a href="emailNotification.php?trigger=send" 
                       class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
                        Trigger Manual Send
                    </a>
                    <a href="notificationManagement.php" 
                       class="bg-gray-600 text-white px-4 py-2 rounded hover:bg-gray-700">
                        Back to Notifications
                    </a>
                </div>
            </div>
            
            <!-- Stats Cards -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
                <div class="bg-white rounded-lg shadow p-6">
                    <h3 class="text-sm font-medium text-gray-500">Pending Notifications</h3>
                    <p class="text-3xl font-bold text-blue-600"><?= $pendingCount ?></p>
                    <p class="text-xs text-gray-500 mt-2">Awaiting email</p>
                </div>
                
                <div class="bg-white rounded-lg shadow p-6">
                    <h3 class="text-sm font-medium text-gray-500">Today</h3>
                    <p class="text-3xl font-bold text-gray-900"><?= $stats['today']['total'] ?? 0 ?></p>
                    <p class="text-xs text-gray-500 mt-2">
                        <span class="text-green-600"><?= $stats['today']['sent'] ?? 0 ?> sent</span> / 
                        <span class="text-red-600"><?= $stats['today']['failed'] ?? 0 ?> failed</span>
                    </p>
                </div>
                
                <div class="bg-white rounded-lg shadow p-6">
                    <h3 class="text-sm font-medium text-gray-500">Last 7 Days</h3>
                    <p class="text-3xl font-bold text-gray-900"><?= $stats['week']['total'] ?? 0 ?></p>
                    <p class="text-xs text-gray-500 mt-2">
                        <span class="text-green-600"><?= $stats['week']['sent'] ?? 0 ?> sent</span> / 
                        <span class="text-red-600"><?= $stats['week']['failed'] ?? 0 ?> failed</span>
                    </p>
                </div>
                
                <div class="bg-white rounded-lg shadow p-6">
                    <h3 class="text-sm font-medium text-gray-500">Success Rate</h3>
                    <?php 
                    $total = $stats['week']['total'] ?? 0;
                    $sent = $stats['week']['sent'] ?? 0;
                    $rate = $total > 0 ? round(($sent / $total) * 100, 1) : 0;
                    ?>
                    <p class="text-3xl font-bold <?= $rate > 90 ? 'text-green-600' : ($rate > 70 ? 'text-yellow-600' : 'text-red-600') ?>">
                        <?= $rate ?>%
                    </p>
                    <p class="text-xs text-gray-500 mt-2">Last 7 days</p>
                </div>
            </div>
            
            <!-- Latest Email Logs -->
            <div class="bg-white rounded-lg shadow p-6">
                <h2 class="text-lg font-semibold mb-4">Latest Email Logs</h2>
                
                <table id="emailLogsTable" class="min-w-full text-sm">
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>Notification</th>
                            <th>Recipient</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Error</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($stats['latest'] as $log): ?>
                        <tr>
                            <td><?= date('M d, H:i:s', strtotime($log['created_at'])) ?></td>
                            <td>
                                <div class="max-w-xs truncate" title="<?= htmlspecialchars($log['notification_title'] ?? '') ?>">
                                    <?= htmlspecialchars(substr($log['notification_title'] ?? 'N/A', 0, 40)) ?>
                                </div>
                                <div class="text-xs text-gray-500"><?= $log['source_table'] ?? '' ?></div>
                            </td>
                            <td><?= htmlspecialchars($log['recipient_email'] ?? 'N/A') ?></td>
                            <td><?= $log['recipient_role'] ?? 'N/A' ?></td>
                            <td>
                                <span class="px-2 py-1 text-xs rounded-full 
                                    <?= $log['status'] === 'sent' ? 'bg-green-100 text-green-800' : '' ?>
                                    <?= $log['status'] === 'failed' ? 'bg-red-100 text-red-800' : '' ?>
                                    <?= $log['status'] === 'pending' ? 'bg-yellow-100 text-yellow-800' : '' ?>
                                ">
                                    <?= $log['status'] ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($log['error_message']): ?>
                                <span class="text-xs text-red-600 cursor-help" title="<?= htmlspecialchars($log['error_message']) ?>">
                                    Error
                                </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <script>
    $(document).ready(function() {
        $('#emailLogsTable').DataTable({
            pageLength: 25,
            order: [[0, 'desc']],
            columnDefs: [
                { orderable: false, targets: [5] }
            ]
        });
        
        // Auto-refresh every 30 seconds
        setInterval(function() {
            location.reload();
        }, 30000);
    });
    </script>
</body>
</html>