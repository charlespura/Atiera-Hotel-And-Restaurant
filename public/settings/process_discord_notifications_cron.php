<?php
/**
 * The Discord job: sends each new notification (alerts on, last day) as a DM to people who connected Discord,
 * once. The server's cron runs it every minute with php tools/cron/discord_notifications.php.
 * Opened in a browser it runs only for a signed-in HR administrator (it used to run for anyone who opened the
 * address, and its output lists notification and employee IDs).
 */
if (PHP_SAPI !== 'cli') {
    require_once __DIR__ . '/../../bootstrap/app.php';
    $discordJobAllowed = !empty($_SESSION['permissions']) ? hr_can('user.manage') : (($_SESSION['roles'] ?? '') === 'Admin');
    if (!$discordJobAllowed) {
        hr_forbidden('Only HR administrators can run the Discord job.');
    }
    header('Content-Type: text/plain; charset=utf-8');
}
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
require_once __DIR__ . '/../../app/Support/notification_preferences.php';
error_reporting(E_ALL);
ini_set('max_execution_time', 300); // 5 minutes max

require_once __DIR__ . '/../../config/database/main.php';
$Main = $conn;

require_once __DIR__ . '/../../config/database/employee.php';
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

require_once __DIR__ . '/send_discord_notification.php';

// hr3_env() reads the project's .env the same way from the web and from cron.
$bot_token = hr3_env('DISCORD_BOT_TOKEN') ?: getenv('DISCORD_BOT_TOKEN');

if (!$bot_token) {
    die("Missing Discord bot token\n");
}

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

function logDiscordAttempt($Main, $notificationId, $recipient, $status, $errorMsg = null, $subject = null, $body = null) {
    $allowedStatuses = ['sent', 'failed', 'pending'];
    if (!in_array($status, $allowedStatuses)) {
        $status = 'pending';
    }

    $sentAt = ($status === 'sent') ? date('Y-m-d H:i:s') : null;
    $recipientDiscordId = $recipient['discord_id'] ?? null;
    $recipientId = $recipient['recipient_id'] ?? null;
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
}

// Process notifications that haven't been sent to Discord
$sql = "
    SELECT 
        n.*,
        ed.discord_id,
        ed.username,
        np.is_discord_enabled,
        COALESCE(np.is_discord_enabled, 1) as discord_preference
    FROM notifications n
    LEFT JOIN $employeesTableRef e ON e.employee_id = n.recipient_id OR e.user_id = n.recipient_id
    LEFT JOIN employee_discord ed ON ed.employee_id = e.employee_id
    LEFT JOIN notification_preferences np 
        ON np.employee_id = e.employee_id OR np.user_id = n.recipient_id OR np.user_id = e.user_id
    WHERE n.recipient_role = 'employee' 
    AND n.recipient_id IS NOT NULL
    AND n.is_enabled = 1
    AND n.created_at >= NOW() - INTERVAL 1 DAY
    AND ed.discord_id IS NOT NULL
    AND (np.is_discord_enabled = 1 OR np.is_discord_enabled IS NULL)
    AND NOT EXISTS (
        SELECT 1 FROM discord_notification_log dnl
        WHERE dnl.notification_id = n.notification_id
    )
    ORDER BY n.created_at ASC
    LIMIT 50
";

$result = $Main->query($sql);

if ($result->num_rows > 0) {
    $handled = [];
    while ($notification = $result->fetch_assoc()) {
        if (isset($handled[$notification['notification_id']])) {
            continue; // the preference join can match two rows for one person: send once
        }
        $handled[$notification['notification_id']] = true;
        $employee_id = $notification['recipient_id'];
        $discord_id = $notification['discord_id'];
        $notification_id = $notification['notification_id'];

        // Discord turned off for this notification's department (Settings → Notification Preferences):
        // recorded as skipped, so the next run does not look at it again.
        if (!app_notification_channel_on($Main, (string) $notification['recipient_id'], (string) $notification['source_table'], 'discord')) {
            $skipStmt = $Main->prepare("INSERT INTO discord_notification_log (notification_id, sent_at, status) VALUES (?, NOW(), 'skipped')");
            if ($skipStmt) {
                $skipStmt->bind_param('i', $notification_id);
                $skipStmt->execute();
                $skipStmt->close();
            }
            echo "Skipped notification ID {$notification_id}: Discord is off for its department\n";
            continue;
        }

        // Format message based on source table
        $message = formatNotificationMessage($notification);
        
        // Send Discord DM
        $sent = sendDiscordDM($bot_token, $discord_id, $message);
        $logStatus = $sent ? 'sent' : 'failed';
        logDiscordAttempt(
            $Main,
            $notification_id,
            [
                'discord_id' => $discord_id ?? null,
                'recipient_id' => $notification['recipient_id'] ?? null,
                'recipient_role' => $notification['recipient_role'] ?? null
            ],
            $logStatus,
            $sent ? null : 'Send failed',
            $notification['title'] ?? 'Notification',
            $notification['message'] ?? null
        );
        
        // Recorded after one attempt, sent or failed: the query above skips logged notifications, so the next run
        // neither sends it again nor keeps retrying a DM that Discord refuses (blocked DMs, left the server).
        $logStmt = $Main->prepare("INSERT INTO discord_notification_log (notification_id, sent_at, status) VALUES (?, NOW(), ?)");
        if ($logStmt) {
            $logStmt->bind_param('is', $notification_id, $logStatus);
            $logStmt->execute();
            $logStmt->close();
        }
        if ($sent) {
            echo "Sent notification ID {$notification_id} to employee {$employee_id}\n";
        } else {
            echo "Failed to send notification ID {$notification_id} to employee {$employee_id}\n";
        }
        
        // Small delay to avoid rate limiting
        usleep(500000); // 0.5 seconds
    }
} else {
    echo "No pending notifications to process\n";
}

/**
 * Format notification message based on source table
 */
function formatNotificationMessage($notification) {
    $title = $notification['title'];
    $message = $notification['message'];
    $created_at = date('Y-m-d H:i', strtotime($notification['created_at']));
    
    switch ($notification['source_table']) {
        case 'employee_schedules':
            return "📅 **Schedule Update**\n**{$title}**\n{$message}\n🕒 Received: {$created_at}";
            
        case 'leave_requests':
            return "✈️ **Leave Request Update**\n**{$title}**\n{$message}\n🕒 Received: {$created_at}";
            
        case 'overtime_requests':
            return "⏱️ **Overtime Update**\n**{$title}**\n{$message}\n🕒 Received: {$created_at}";
            
        case 'employee_shifts':
            return "🔄 **Shift Update**\n**{$title}**\n{$message}\n🕒 Received: {$created_at}";
            
        default:
            return "📢 **Notification**\n**{$title}**\n{$message}\n🕒 Received: {$created_at}";
    }
}

$Main->close();
?>
