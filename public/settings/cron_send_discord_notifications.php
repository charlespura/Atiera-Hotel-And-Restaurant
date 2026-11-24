<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
// cron_send_discord_notifications.php - Run every minute
include __DIR__ . '/../../config/database/main.php';
$Main = $conn;

include __DIR__ . '/../../config/database/employee.php';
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

// Load environment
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
        }
    }
}
loadEnv(__DIR__ . '/../../../.env');

$bot_token = getenv('DISCORD_BOT_TOKEN');

// Function to send Discord DM
function sendDiscordDM($bot_token, $discord_id, $message) {
    // ... (same function as above)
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

// Get pending notifications not yet sent to Discord
$sql = "
    SELECT n.*, ed.discord_id, e.first_name, e.last_name
    FROM notifications n
    INNER JOIN $employeesTableRef e ON e.employee_id = n.recipient_id OR e.user_id = n.recipient_id
    INNER JOIN employee_discord ed ON ed.employee_id = e.employee_id
    LEFT JOIN notification_preferences np 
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
    LIMIT 20
";

$result = $Main->query($sql);
$successCount = 0;

while ($row = $result->fetch_assoc()) {
    $message = "📢 **Notification**\n**{$row['title']}**\n{$row['message']}\n🕒 " . date('Y-m-d H:i', strtotime($row['created_at']));
    $discordResult = sendDiscordDM($bot_token, $row['discord_id'], $message);
    $logStatus = $discordResult['success'] ? 'sent' : 'failed';
    $logError = $discordResult['success'] ? null : ($discordResult['error'] ?? 'Unknown');
    logDiscordAttempt(
        $Main,
        $row['notification_id'],
        [
            'discord_id' => $row['discord_id'] ?? null,
            'recipient_id' => $row['recipient_id'] ?? null,
            'recipient_role' => $row['recipient_role'] ?? null
        ],
        $logStatus,
        $logError,
        $row['title'] ?? 'Notification',
        $row['message'] ?? null
    );
    
    if ($discordResult['success']) {
        // Log the send without marking as read
        $logSql = "INSERT INTO discord_notification_log (notification_id, sent_at, status) VALUES (?, NOW(), 'sent')";
        $logStmt = $Main->prepare($logSql);
        $logStmt->bind_param("i", $row['notification_id']);
        $logStmt->execute();
        $logStmt->close();
        $successCount++;
    }
    
    usleep(500000); // Rate limiting
}

echo "Sent {$successCount} notifications\n";
?>
