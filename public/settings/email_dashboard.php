<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once HR3_ROOT . '/app/Support/hr.php'; // page shell (hr_head, hr_shell_open)

/**
 * email_dashboard.php
 * Dashboard to monitor email notification status
 */

error_reporting(E_ALL);

include __DIR__ . '/../../config/database/main.php';
$Main = $conn;

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Auth check
require_once __DIR__ . '/../../app/Support/rbac.php';
if (!isset($_SESSION['user_id']) || !hr_scope_at_least('user.manage', 'all')) {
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
        AND n.created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)"; // same window as the email job
$result = $Main->query($sql);
$pendingCount = $result->fetch_assoc()['pending'];
?>



<!DOCTYPE html>
<html lang="en">
<head>
<?php hr_head('Email Notification Dashboard'); ?>
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>

  <script>
    document.addEventListener("DOMContentLoaded", function () {
      lucide.createIcons();
    });
  </script>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Settings | Email Dashboard', 'settings'); ?>



            <!-- Stats Cards -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
                <div class="hr-stat">
                    <h3 class="hr-stat-label">Pending Notifications</h3>
                    <p class="hr-stat-value"><?= $pendingCount ?></p>
                    <p class="text-xs text-gray-500 mt-2">Awaiting email</p>
                </div>

                <div class="hr-stat">
                    <h3 class="hr-stat-label">Today</h3>
                    <p class="hr-stat-value"><?= $stats['today']['total'] ?? 0 ?></p>
                    <p class="text-xs text-gray-500 mt-2">
                        <span class="text-green-600"><?= $stats['today']['sent'] ?? 0 ?> sent</span> /
                        <span class="text-red-600"><?= $stats['today']['failed'] ?? 0 ?> failed</span>
                    </p>
                </div>

                <div class="hr-stat">
                    <h3 class="hr-stat-label">Last 7 Days</h3>
                    <p class="hr-stat-value"><?= $stats['week']['total'] ?? 0 ?></p>
                    <p class="text-xs text-gray-500 mt-2">
                        <span class="text-green-600"><?= $stats['week']['sent'] ?? 0 ?> sent</span> /
                        <span class="text-red-600"><?= $stats['week']['failed'] ?? 0 ?> failed</span>
                    </p>
                </div>

                <div class="hr-card">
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
            <div class="hr-card">
                <h2 class="hr-card-title">Latest Email Logs</h2>

                <table id="emailLogsTable" class="ui-table">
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
                                <span class="hr-badge <?= $log['status'] === 'sent' ? 'hr-badge-success' : '' ?> <?= $log['status'] === 'failed' ? 'hr-badge-danger' : '' ?> <?= $log['status'] === 'pending' ? 'hr-badge-warning' : '' ?>">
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
        <?php hr_shell_close(); ?>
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
