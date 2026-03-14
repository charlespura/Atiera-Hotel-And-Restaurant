<?php
// discord_management_notification.php - Discord Notification Management Console
if(session_status() == PHP_SESSION_NONE) session_start();

include __DIR__ . '/../dbconnection/mainDb.php';
$Main = $conn;

include __DIR__ . '/../dbconnection/dbEmployee.php';
$empConn = $conn;

// Build a fully-qualified employees table reference for cross-DB joins.
$empDbName = null;
$empDbResult = $empConn->query("SELECT DATABASE()");
if ($empDbResult) {
    $empDbRow = $empDbResult->fetch_row();
    $empDbName = $empDbRow[0] ?? null;
    $empDbResult->free();
}
$employeesTable = $empConn->real_escape_string('employees');
$employeesTableRef = $employeesTable;
if ($empDbName) {
    $employeesTableRef = $empConn->real_escape_string($empDbName) . "." . $employeesTable;
}

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    die('Access denied - Please login');
}

// Check if user has admin/manager privileges
$userId = $_SESSION['user_id'];
$isAdmin = false;
$isManager = false;

// Get user roles from user_roles table (in main database)
$roleSql = "
    SELECT r.name as role_name 
    FROM user_roles ur
    INNER JOIN roles r ON r.role_id = ur.role_id
    WHERE ur.user_id = ?
";
$roleStmt = $Main->prepare($roleSql);
if ($roleStmt) {
    $roleStmt->bind_param("s", $userId);
    $roleStmt->execute();
    $roleResult = $roleStmt->get_result();
    
    while ($roleRow = $roleResult->fetch_assoc()) {
        $roleName = strtolower($roleRow['role_name']);
        if ($roleName === 'admin') {
            $isAdmin = true;
        }
        if ($roleName === 'manager') {
            $isManager = true;
        }
    }
    $roleStmt->close();
}

// Allow access if admin OR manager
if (!$isAdmin && !$isManager) {
    die('Access denied - Admin/Manager only');
}

// Load environment for Discord bot token
function loadEnv($path) {
    if (!file_exists($path)) return;
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if (!$line || strpos($line, '#') === 0) continue;
        if (strpos($line, '=') !== false) {
            list($name, $value) = explode('=', $line, 2);
            $value = trim($value);
            $value = preg_replace('/^["\'](.*)["\']$/', '$1', $value);
            putenv(trim($name) . "=" . $value);
            $_ENV[trim($name)] = $value;
        }
    }
}
loadEnv(__DIR__ . '/../../.env');

$bot_token = getenv('DISCORD_BOT_TOKEN');

// Create discord_notification_log table if it doesn't exist (in main database)
$createLogTable = "
    CREATE TABLE IF NOT EXISTS discord_notification_log (
        log_id INT AUTO_INCREMENT PRIMARY KEY,
        notification_id INT NOT NULL,
        sent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        status VARCHAR(20) DEFAULT 'sent',
        INDEX (notification_id),
        INDEX (sent_at)
    )
";
$Main->query($createLogTable);

// Create discord_log table if it doesn't exist (in main database)
$createDiscordLogTable = "
    CREATE TABLE IF NOT EXISTS discord_log (
        log_id INT AUTO_INCREMENT PRIMARY KEY,
        notification_id INT NULL,
        recipient_discord_id VARCHAR(64) NULL,
        recipient_id CHAR(36) NULL,
        recipient_role VARCHAR(32) NULL,
        subject VARCHAR(255) NULL,
        body TEXT NULL,
        status ENUM('sent','failed','pending') DEFAULT 'pending',
        error_message TEXT NULL,
        sent_at DATETIME NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX (notification_id),
        INDEX (recipient_id),
        INDEX (created_at)
    )
";
$Main->query($createDiscordLogTable);

// Function to send Discord DM
function sendDiscordDM($bot_token, $discord_id, $message) {
    if (!$bot_token) {
        return ['success' => false, 'error' => 'Bot token not configured'];
    }
    
    // Create DM channel
    $url = "https://discord.com/api/v10/users/@me/channels";
    $data = ['recipient_id' => $discord_id];
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bot $bot_token",
        "Content-Type: application/json"
    ]);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $res = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode !== 200) {
        return ['success' => false, 'error' => 'Failed to create DM channel', 'code' => $httpCode];
    }

    $res_data = json_decode($res, true);
    $channel_id = $res_data['id'] ?? null;

    if ($channel_id) {
        // Send message
        $url = "https://discord.com/api/v10/channels/$channel_id/messages";
        $data = ['content' => $message];
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Authorization: Bot $bot_token",
            "Content-Type: application/json"
        ]);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $msgRes = curl_exec($ch);
        $msgCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        return ['success' => ($msgCode === 200), 'error' => null, 'code' => $msgCode];
    }
    return ['success' => false, 'error' => 'No channel ID returned'];
}

// Log Discord notification attempts
function logDiscordAttempt($Main, $notificationId, $recipient, $status, $errorMsg = null, $subject = null, $body = null) {
    try {
        $allowedStatuses = ['sent', 'failed', 'pending'];
        if (!in_array($status, $allowedStatuses)) {
            $status = 'pending';
        }

        $sentAt = ($status === 'sent') ? date('Y-m-d H:i:s') : null;
        $recipientDiscordId = $recipient['discord_id'] ?? null;
        $recipientId = $recipient['employee_id'] ?? $recipient['recipient_id'] ?? null;
        $recipientRole = $recipient['recipient_role'] ?? null;

        $sql = "INSERT INTO discord_log
                (notification_id, recipient_discord_id, recipient_id, recipient_role,
                 subject, body, status, error_message, sent_at, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";

        $stmt = $Main->prepare($sql);
        if (!$stmt) {
            error_log("Failed to prepare discord log statement: " . $Main->error);
            return false;
        }

        $stmt->bind_param(
            "issssssss",
            $notificationId,
            $recipientDiscordId,
            $recipientId,
            $recipientRole,
            $subject,
            $body,
            $status,
            $errorMsg,
            $sentAt
        );

        $success = $stmt->execute();
        if (!$success) {
            error_log("Failed to execute discord log insert: " . $stmt->error);
        }
        $stmt->close();
        return $success;
    } catch (Exception $e) {
        error_log("Exception in logDiscordAttempt: " . $e->getMessage());
        return false;
    }
}

// Handle manual send actions
$actionMessage = '';
$actionType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['send_selected'])) {
        $selectedNotifications = $_POST['selected_notifications'] ?? [];
        $successCount = 0;
        $failCount = 0;
        
        foreach ($selectedNotifications as $notifId) {
            // Get notification details - using empConn for employee data
            $notifSql = "
                SELECT n.*, ed.discord_id, ed.username, e.first_name, e.last_name
                FROM " . $Main->real_escape_string('notifications') . " n
                INNER JOIN " . $employeesTableRef . " e 
                    ON e.employee_id = n.recipient_id OR e.user_id = n.recipient_id
                INNER JOIN " . $Main->real_escape_string('employee_discord') . " ed 
                    ON ed.employee_id = e.employee_id
                LEFT JOIN " . $Main->real_escape_string('notification_preferences') . " np 
                    ON np.employee_id = e.employee_id OR np.user_id = n.recipient_id OR np.user_id = e.user_id
                WHERE n.notification_id = ? 
                AND n.recipient_role = 'employee'
                AND ed.discord_id IS NOT NULL
                AND (np.is_discord_enabled = 1 OR np.is_discord_enabled IS NULL)
            ";
            
            $notifStmt = $Main->prepare($notifSql);
            $notifStmt->bind_param("i", $notifId);
            $notifStmt->execute();
            $notifResult = $notifStmt->get_result();
            
            if ($notifRow = $notifResult->fetch_assoc()) {
                $message = formatNotificationMessage($notifRow);
                $result = sendDiscordDM($bot_token, $notifRow['discord_id'], $message);
                $logStatus = $result['success'] ? 'sent' : 'failed';
                $logError = $result['success'] ? null : ($result['error'] ?? 'Unknown');
                logDiscordAttempt(
                    $Main,
                    $notifId,
                    [
                        'discord_id' => $notifRow['discord_id'] ?? null,
                        'employee_id' => $notifRow['recipient_id'] ?? null,
                        'recipient_role' => $notifRow['recipient_role'] ?? 'employee'
                    ],
                    $logStatus,
                    $logError,
                    $notifRow['title'] ?? 'Notification',
                    $notifRow['message'] ?? null
                );
                
                if ($result['success']) {
                    $successCount++;
                    // Log the send
                    $logSql = "INSERT INTO discord_notification_log (notification_id, sent_at, status) VALUES (?, NOW(), 'sent')";
                    $logStmt = $Main->prepare($logSql);
                    $logStmt->bind_param("i", $notifId);
                    $logStmt->execute();
                    $logStmt->close();
                } else {
                    $failCount++;
                }
            }
            $notifStmt->close();
            usleep(500000); // 0.5 second delay
        }
        
        $actionType = 'success';
        $actionMessage = "Sent {$successCount} notifications successfully. Failed: {$failCount}";
    }
    
    if (isset($_POST['send_all_pending'])) {
        // Get all pending notifications for employees with Discord
        $pendingSql = "
            SELECT n.notification_id
            FROM " . $Main->real_escape_string('notifications') . " n
            INNER JOIN " . $employeesTableRef . " e 
                ON e.employee_id = n.recipient_id OR e.user_id = n.recipient_id
            INNER JOIN " . $Main->real_escape_string('employee_discord') . " ed 
                ON ed.employee_id = e.employee_id
            LEFT JOIN " . $Main->real_escape_string('notification_preferences') . " np 
                ON np.employee_id = e.employee_id OR np.user_id = n.recipient_id OR np.user_id = e.user_id
            WHERE n.recipient_role = 'employee'
            AND n.recipient_id IS NOT NULL
            AND n.is_enabled = 1
            AND ed.discord_id IS NOT NULL
            AND (np.is_discord_enabled = 1 OR np.is_discord_enabled IS NULL)
            AND NOT EXISTS (
                SELECT 1 FROM discord_notification_log dnl 
                WHERE dnl.notification_id = n.notification_id
            )
            ORDER BY n.created_at ASC
        ";
        
        $pendingResult = $Main->query($pendingSql);
        $successCount = 0;
        $failCount = 0;
        
        while ($row = $pendingResult->fetch_assoc()) {
            // Process each notification
            $notifSql = "
                SELECT n.*, ed.discord_id, ed.username, e.first_name, e.last_name
                FROM " . $Main->real_escape_string('notifications') . " n
                INNER JOIN " . $employeesTableRef . " e 
                    ON e.employee_id = n.recipient_id OR e.user_id = n.recipient_id
                INNER JOIN " . $Main->real_escape_string('employee_discord') . " ed 
                    ON ed.employee_id = e.employee_id
                WHERE n.notification_id = ?
            ";
            
            $notifStmt = $Main->prepare($notifSql);
            $notifStmt->bind_param("i", $row['notification_id']);
            $notifStmt->execute();
            $notifResult = $notifStmt->get_result();
            
            if ($notifRow = $notifResult->fetch_assoc()) {
                $message = formatNotificationMessage($notifRow);
                $result = sendDiscordDM($bot_token, $notifRow['discord_id'], $message);
                $logStatus = $result['success'] ? 'sent' : 'failed';
                $logError = $result['success'] ? null : ($result['error'] ?? 'Unknown');
                logDiscordAttempt(
                    $Main,
                    $row['notification_id'],
                    [
                        'discord_id' => $notifRow['discord_id'] ?? null,
                        'employee_id' => $notifRow['recipient_id'] ?? null,
                        'recipient_role' => $notifRow['recipient_role'] ?? 'employee'
                    ],
                    $logStatus,
                    $logError,
                    $notifRow['title'] ?? 'Notification',
                    $notifRow['message'] ?? null
                );
                
                if ($result['success']) {
                    $successCount++;
                    $logSql = "INSERT INTO discord_notification_log (notification_id, sent_at, status) VALUES (?, NOW(), 'sent')";
                    $logStmt = $Main->prepare($logSql);
                    $logStmt->bind_param("i", $row['notification_id']);
                    $logStmt->execute();
                    $logStmt->close();
                } else {
                    $failCount++;
                }
            }
            $notifStmt->close();
            usleep(500000); // 0.5 second delay
        }
        
        $actionType = 'success';
        $actionMessage = "Sent all pending: {$successCount} successful, {$failCount} failed";
    }
    
    if (isset($_POST['send_test'])) {
        $testEmployeeId = $_POST['test_employee_id'] ?? '';
        $testMessage = $_POST['test_message'] ?? 'This is a test notification from the management console.';
        
        if ($testEmployeeId) {
            // Get Discord ID for test employee - using empConn for employee data
            $testSql = "
                SELECT ed.discord_id, ed.username, e.first_name, e.last_name
                FROM " . $Main->real_escape_string('employee_discord') . " ed
                INNER JOIN " . $employeesTableRef . " e ON e.employee_id = ed.employee_id
                WHERE ed.employee_id = ?
            ";
            $testStmt = $Main->prepare($testSql);
            $testStmt->bind_param("s", $testEmployeeId);
            $testStmt->execute();
            $testResult = $testStmt->get_result();
            
            if ($testRow = $testResult->fetch_assoc()) {
                $fullMessage = "🔧 **Test Notification**\n{$testMessage}\n🕒 Sent: " . date('Y-m-d H:i:s');
                $result = sendDiscordDM($bot_token, $testRow['discord_id'], $fullMessage);
                
                if ($result['success']) {
                    $actionType = 'success';
                    $actionMessage = "Test message sent to {$testRow['first_name']} {$testRow['last_name']}";
                } else {
                    $actionType = 'error';
                    $actionMessage = "Failed to send test message. Error: " . ($result['error'] ?? 'Unknown');
                }
            } else {
                $actionType = 'error';
                $actionMessage = "Employee not found or Discord not connected";
            }
            $testStmt->close();
        }
    }
}

// Get all employees with Discord connected - USING empConn FOR employees
$discordUsersSql = "
    SELECT 
        e.employee_id,
        e.first_name,
        e.last_name,
        e.personal_email,
        ed.discord_id,
        ed.username as discord_username,
        ed.created_at as discord_connected_at,
        COALESCE(np.is_discord_enabled, 1) as discord_notifications_enabled
    FROM " . $employeesTableRef . " e
    INNER JOIN " . $Main->real_escape_string('employee_discord') . " ed ON ed.employee_id = e.employee_id
    LEFT JOIN " . $Main->real_escape_string('notification_preferences') . " np ON np.employee_id = e.employee_id
    WHERE ed.discord_id IS NOT NULL
    ORDER BY e.first_name, e.last_name
";

// Execute the query using Main connection but with proper table prefixes
$discordUsers = $Main->query($discordUsersSql);

// Get pending notifications for Discord users
$pendingNotificationsSql = "
    SELECT 
        n.notification_id,
        n.title,
        n.message,
        n.source_table,
        n.source_id,
        n.created_at,
        n.is_read,
        e.employee_id,
        e.first_name,
        e.last_name,
        ed.discord_id,
        ed.username,
        CASE WHEN dnl.notification_id IS NOT NULL THEN 1 ELSE 0 END as already_sent_to_discord
    FROM " . $Main->real_escape_string('notifications') . " n
    INNER JOIN " . $employeesTableRef . " e 
        ON e.employee_id = n.recipient_id OR e.user_id = n.recipient_id
    INNER JOIN " . $Main->real_escape_string('employee_discord') . " ed 
        ON ed.employee_id = e.employee_id
    LEFT JOIN " . $Main->real_escape_string('notification_preferences') . " np 
        ON np.employee_id = e.employee_id OR np.user_id = n.recipient_id OR np.user_id = e.user_id
    LEFT JOIN discord_notification_log dnl ON dnl.notification_id = n.notification_id
    WHERE n.recipient_role = 'employee'
    AND n.recipient_id IS NOT NULL
    AND n.is_enabled = 1
    AND ed.discord_id IS NOT NULL
    AND (np.is_discord_enabled = 1 OR np.is_discord_enabled IS NULL)
    ORDER BY n.created_at DESC
    LIMIT 100
";

$pendingNotifications = $Main->query($pendingNotificationsSql);

// Get sent notification history
$sentHistorySql = "
    SELECT 
        dnl.*,
        n.title,
        n.message,
        e.first_name,
        e.last_name
    FROM discord_notification_log dnl
    INNER JOIN " . $Main->real_escape_string('notifications') . " n ON n.notification_id = dnl.notification_id
    INNER JOIN " . $employeesTableRef . " e 
        ON e.employee_id = n.recipient_id OR e.user_id = n.recipient_id
    ORDER BY dnl.sent_at DESC
    LIMIT 50
";
$sentHistory = $Main->query($sentHistorySql);

// Calculate pending count
$pendingCount = 0;
if ($pendingNotifications) {
    while ($row = $pendingNotifications->fetch_assoc()) {
        if (!$row['already_sent_to_discord']) $pendingCount++;
    }
    $pendingNotifications->data_seek(0); // Reset pointer
}

// Get today's sent count
$todaySql = "SELECT COUNT(*) as count FROM discord_notification_log WHERE DATE(sent_at) = CURDATE()";
$todayResult = $Main->query($todaySql);
$todayCount = $todayResult->fetch_assoc()['count'];

// Get total sent count
$totalSql = "SELECT COUNT(*) as count FROM discord_notification_log";
$totalResult = $Main->query($totalSql);
$totalCount = $totalResult->fetch_assoc()['count'];

/**
 * Format notification message
 */
function formatNotificationMessage($notification) {
    $title = $notification['title'];
    $message = $notification['message'];
    $created_at = date('Y-m-d H:i', strtotime($notification['created_at']));
    $employee_name = $notification['first_name'] . ' ' . $notification['last_name'];
    
    $formatted = "📢 **Notification for {$employee_name}**\n";
    $formatted .= "**{$title}**\n";
    $formatted .= "{$message}\n";
    $formatted .= "🕒 Created: {$created_at}";
    
    return $formatted;
}
?>

<?php include __DIR__ . '/../include/theme-sync.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Setting | Discord Notification</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="/public_html/src/output.css">
    <link rel="icon" type="image/png" href="../picture/logo2.png" />
    <style>
        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-block;
        }
        .status-sent {
            background-color: #dbeafe;
            color: #1e40af;
        }
        .status-pending {
            background-color: #fef3c7;
            color: #92400e;
        }
        .status-enabled {
            background-color: #d1fae5;
            color: #065f46;
        }
        .status-disabled {
            background-color: #fee2e2;
            color: #991b1b;
        }
        .notification-card {
            transition: all 0.2s;
        }
        .notification-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1);
        }
    </style>
</head>
<body class="h-screen overflow-hidden bg-gray-50">
    <div class="flex h-full">
        <?php include '../sidebar.php'; ?>
        <div class="flex-1 flex flex-col overflow-y-auto">
            <main class="p-6 space-y-6">
                <div class="flex items-center justify-between border-b">
                    <h2 class="text-xl font-semibold text-gray-800">Setting | Discord Notification</h2>
                    <?php include '../profile.php'; ?>
                </div>
     <?php include '../user/settingNavbar.php'; ?>

                <!-- Action Messages -->
                <?php if ($actionMessage): ?>
                <div class="rounded-lg p-4 <?= $actionType === 'success' ? 'bg-green-100 border-green-400 text-green-700' : 'bg-red-100 border-red-400 text-red-700' ?> border">
                    <?= htmlspecialchars($actionMessage) ?>
                </div>
                <?php endif; ?>
<!-- Statistics Cards -->
<div class="grid grid-cols-1 md:grid-cols-4 gap-4">
    <!-- Card: Connected Employees -->
    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
        <div>
            <h3 class="text-gray-500 text-sm">Connected Employees</h3>
            <p class="text-2xl font-bold text-gray-800"><?= $discordUsers->num_rows ?></p>
        </div>
        <i data-lucide="users" class="w-8 h-8 text-blue-500"></i>
    </div>

    <!-- Card: Pending Notifications -->
    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
        <div>
            <h3 class="text-gray-500 text-sm">Pending Notifications</h3>
            <p class="text-2xl font-bold text-gray-800"><?= $pendingCount ?></p>
        </div>
        <i data-lucide="bell" class="w-8 h-8 text-yellow-500"></i>
    </div>

    <!-- Card: Sent Today -->
    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
        <div>
            <h3 class="text-gray-500 text-sm">Sent Today</h3>
            <p class="text-2xl font-bold text-gray-800"><?= $todayCount ?></p>
        </div>
        <i data-lucide="clock" class="w-8 h-8 text-green-500"></i>
    </div>

    <!-- Card: Total Sent -->
    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
        <div>
            <h3 class="text-gray-500 text-sm">Total Sent</h3>
            <p class="text-2xl font-bold text-gray-800"><?= $totalCount ?></p>
        </div>
        <i data-lucide="check-circle" class="w-8 h-8 text-purple-500"></i>
    </div>
</div>

                <!-- Bot Token Status -->
                <div class="bg-<?= $bot_token ? 'green' : 'red' ?>-50 border border-<?= $bot_token ? 'green' : 'red' ?>-200 rounded-lg p-4">
                    <div class="flex items-center">
                        <div class="flex-1">
                            <span class="font-medium">Discord Bot Token:</span>
                            <?php if ($bot_token): ?>
                                <span class="text-green-600 ml-2">✓ Configured</span>
                            <?php else: ?>
                                <span class="text-red-600 ml-2">✗ Not configured - Add DISCORD_BOT_TOKEN to .env file</span>
                            <?php endif; ?>
                        </div>
                        <form method="POST" class="ml-4">
                            <button type="submit" name="send_all_pending" class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700" <?= (!$bot_token || $pendingCount === 0) ? 'disabled' : '' ?>>
                                Send All Notifications
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Test Message Form -->
                <div class="bg-white rounded-lg shadow p-6">
                    <h3 class="text-lg font-semibold mb-4">Send Test Message</h3>
                    <form method="POST" class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Select Employee</label>
                            <select name="test_employee_id" required class="w-full border rounded-lg px-3 py-2">
                                <option value="">Choose employee...</option>
                                <?php 
                                if ($discordUsers && $discordUsers->num_rows > 0) {
                                    $discordUsers->data_seek(0);
                                    while ($user = $discordUsers->fetch_assoc()): 
                                ?>
                                <option value="<?= htmlspecialchars($user['employee_id']) ?>">
                                    <?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) ?> 
                                    (<?= htmlspecialchars($user['discord_username']) ?>)
                                </option>
                                <?php 
                                    endwhile;
                                } 
                                ?>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Test Message</label>
                            <textarea name="test_message" rows="3" required class="w-full border rounded-lg px-3 py-2">This is a test notification from the management console.</textarea>
                        </div>
                        <button type="submit" name="send_test" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                            Send Test Message
                        </button>
                    </form>
                </div>

                <!-- Connected Employees List -->
                <div class="bg-white rounded-lg shadow overflow-hidden">
                    <div class="px-6 py-4 bg-gradient-to-r from-blue-50 to-indigo-50 border-b">
                        <h3 class="text-lg font-semibold">Connected Employees (<?= $discordUsers ? $discordUsers->num_rows : 0 ?>)</h3>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Employee</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Discord Username</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Connected Since</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Notifications</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php 
                                if ($discordUsers && $discordUsers->num_rows > 0) {
                                    $discordUsers->data_seek(0);
                                    while ($user = $discordUsers->fetch_assoc()): 
                                ?>
                                <tr class="hover:bg-gray-50">
                                    <td class="px-6 py-4">
                                        <div class="font-medium"><?= htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) ?></div>
                                        <div class="text-sm text-gray-500"><?= htmlspecialchars($user['personal_email'] ?? '') ?></div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="flex items-center">
                                            <span class="font-medium"><?= htmlspecialchars($user['discord_username']) ?></span>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-500">
                                        <?= date('Y-m-d H:i', strtotime($user['discord_connected_at'])) ?>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span class="status-badge <?= $user['discord_notifications_enabled'] ? 'status-enabled' : 'status-disabled' ?>">
                                            <?= $user['discord_notifications_enabled'] ? 'Enabled' : 'Disabled' ?>
                                        </span>
                                    </td>
                                </tr>
                                <?php 
                                    endwhile;
                                } else {
                                ?>
                                <tr>
                                    <td colspan="4" class="px-6 py-4 text-center text-gray-500">No employees connected to Discord</td>
                                </tr>
                                <?php } ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Pending Notifications -->
                <div class="bg-white rounded-lg shadow overflow-hidden">
                    <div class="px-6 py-4 bg-gradient-to-r from-yellow-50 to-orange-50 border-b flex justify-between items-center">
                        <h3 class="text-lg font-semibold">Pending Notifications (<?= $pendingCount ?>)</h3>
                        <form method="POST" class="inline">
                            <button type="submit" name="send_all_pending" class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700" <?= $pendingCount === 0 ? 'disabled' : '' ?>>
                                Send All Notifications
                            </button>
                        </form>
                    </div>
                    
                    <?php if ($pendingCount > 0): ?>
                    <form method="POST" id="notificationForm">
                        <div class="p-4 bg-gray-50 border-b flex items-center">
                            <button type="submit" name="send_selected" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                                Send Selected
                            </button>
                        </div>
                        <div class="divide-y divide-gray-200 max-h-96 overflow-y-auto">
                            <?php 
                            if ($pendingNotifications) {
                                $pendingNotifications->data_seek(0);
                                while ($notif = $pendingNotifications->fetch_assoc()): 
                                    if ($notif['already_sent_to_discord']) continue;
                            ?>
                            <div class="notification-card p-4 hover:bg-gray-50">
                                <div class="flex items-start space-x-3">
                                    <input type="checkbox" name="selected_notifications[]" value="<?= $notif['notification_id'] ?>" class="mt-1">
                                    <div class="flex-1">
                                        <div class="flex justify-between">
                                            <div>
                                                <span class="font-medium"><?= htmlspecialchars($notif['first_name'] . ' ' . $notif['last_name']) ?></span>
                                                <span class="text-sm text-gray-500 ml-2">@<?= htmlspecialchars($notif['username']) ?></span>
                                            </div>
                                            <span class="text-sm text-gray-500"><?= date('Y-m-d H:i', strtotime($notif['created_at'])) ?></span>
                                        </div>
                                        <div class="mt-2">
                                            <div class="font-medium text-blue-600"><?= htmlspecialchars($notif['title']) ?></div>
                                            <div class="text-sm text-gray-700 mt-1"><?= htmlspecialchars($notif['message']) ?></div>
                                            <div class="text-xs text-gray-500 mt-1">Source: <?= $notif['source_table'] ?></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php 
                                endwhile;
                            }
                            ?>
                        </div>
                    </form>
                    <?php else: ?>
                    <div class="p-8 text-center text-gray-500">
                        No pending notifications to send
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Sent History -->
                <div class="bg-white rounded-lg shadow overflow-hidden">
                    <div class="px-6 py-4 bg-gradient-to-r from-green-50 to-emerald-50 border-b">
                        <h3 class="text-lg font-semibold">Recently Sent (<?= $sentHistory->num_rows ?>)</h3>
                    </div>
                    <div class="divide-y divide-gray-200 max-h-96 overflow-y-auto">
                        <?php if ($sentHistory && $sentHistory->num_rows > 0): ?>
                            <?php while ($sent = $sentHistory->fetch_assoc()): ?>
                            <div class="p-4 hover:bg-gray-50">
                                <div class="flex justify-between">
                                    <div>
                                        <span class="font-medium"><?= htmlspecialchars($sent['first_name'] . ' ' . $sent['last_name']) ?></span>
                                        <span class="text-sm text-gray-500 ml-2"><?= htmlspecialchars($sent['title']) ?></span>
                                    </div>
                                    <span class="text-sm text-gray-500"><?= date('Y-m-d H:i', strtotime($sent['sent_at'])) ?></span>
                                </div>
                                <div class="text-sm text-gray-600 mt-1 line-clamp-2"><?= htmlspecialchars($sent['message']) ?></div>
                            </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                        <div class="p-8 text-center text-gray-500">
                            No notifications sent yet
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Instructions -->
                <div class="bg-blue-50 border border-blue-200 rounded-lg p-4">
                    <h4 class="font-medium text-blue-800 mb-2">How it works:</h4>
                    <ul class="list-disc list-inside text-sm text-blue-700 space-y-1">
                        <li>Notifications are stored in the <code class="bg-blue-100 px-1 rounded">notifications</code> table with <code class="bg-blue-100 px-1 rounded">is_read = 0</code> for in-app display</li>
                        <li>Discord notifications are tracked separately in <code class="bg-blue-100 px-1 rounded">discord_notification_log</code></li>
                        <li>Sending to Discord does NOT mark notifications as read - they remain unread for in-app display</li>
                        <li>Use the checkboxes above to manually send specific notifications</li>
                        <li>Set up a cron job to automatically send pending notifications every minute</li>
                    </ul>
                </div>
            </main>
        </div>
    </div>
</body>
</html>
