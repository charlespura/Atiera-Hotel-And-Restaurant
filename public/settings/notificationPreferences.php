<?php
require_once __DIR__ . '/../../app/Support/navigation.php';

require_once __DIR__ . '/../../bootstrap/app.php';

// notificationPreferences.php - GLOBAL VERSION (No notification types)
if(session_status() == PHP_SESSION_NONE) session_start();

include __DIR__ . '/../../config/database/main.php';
$Main = $conn;

include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    die('Access denied - Please login');
}

$userId = $_SESSION['user_id'];
$employeeId = null;

// Get employee info
$sql = "SELECT employee_id FROM employees WHERE user_id = ?";
$stmt = $empConn->prepare($sql);
if ($stmt) {
    $stmt->bind_param("s", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $employeeId = $row['employee_id'];
    }
    $stmt->close();
}

// Handle preference updates - SINGLE ROW PER USER
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_preferences'])) {
    $globalEmailEnabled = isset($_POST['global_email']) ? 1 : 0;
    $globalInAppEnabled = isset($_POST['global_inapp']) ? 1 : 0;
    $globalDiscordEnabled = isset($_POST['global_discord']) ? 1 : 0;
    
    // Check if preference exists for this user
    $checkSql = "SELECT preference_id FROM notification_preferences WHERE user_id = ?";
    $checkStmt = $Main->prepare($checkSql);
    $checkStmt->bind_param("s", $userId);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    
    // First check if the is_discord_enabled column exists, if not add it
    $columnCheck = $Main->query("SHOW COLUMNS FROM notification_preferences LIKE 'is_discord_enabled'");
    if ($columnCheck->num_rows == 0) {
        $alterSql = "ALTER TABLE notification_preferences ADD COLUMN is_discord_enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER is_in_app_enabled";
        $Main->query($alterSql);
    }
    
    if ($checkResult->num_rows > 0) {
        // Update existing preference
        $updateSql = "UPDATE notification_preferences 
                     SET is_email_enabled = ?, is_in_app_enabled = ?, is_discord_enabled = ?,
                         employee_id = ?, updated_at = NOW()
                     WHERE user_id = ?";
        $updateStmt = $Main->prepare($updateSql);
        $updateStmt->bind_param("iiiss", $globalEmailEnabled, $globalInAppEnabled, $globalDiscordEnabled, $employeeId, $userId);
        $updateStmt->execute();
        $updateStmt->close();
    } else {
        // Insert new preference
        $insertSql = "INSERT INTO notification_preferences 
                     (user_id, employee_id, is_email_enabled, is_in_app_enabled, is_discord_enabled) 
                     VALUES (?, ?, ?, ?, ?)";
        $insertStmt = $Main->prepare($insertSql);
        $insertStmt->bind_param("ssiii", $userId, $employeeId, $globalEmailEnabled, $globalInAppEnabled, $globalDiscordEnabled);
        $insertStmt->execute();
        $insertStmt->close();
    }
    $checkStmt->close();
    
    $successMessage = "Global notification preferences updated successfully!";
}

// Get current preferences (SINGLE ROW)
$globalEmailEnabled = 1; // Default ON
$globalInAppEnabled = 1; // Default ON
$globalDiscordEnabled = 1; // Default ON
$discordConnected = false;
$discordUsername = '';

// First check if the is_discord_enabled column exists
$columnCheck = $Main->query("SHOW COLUMNS FROM notification_preferences LIKE 'is_discord_enabled'");
if ($columnCheck->num_rows == 0) {
    $alterSql = "ALTER TABLE notification_preferences ADD COLUMN is_discord_enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER is_in_app_enabled";
    $Main->query($alterSql);
}

// Get Discord connection status
$discordSql = "SELECT discord_id, username FROM employee_discord WHERE employee_id = ?";
$discordStmt = $Main->prepare($discordSql);
if ($discordStmt) {
    $discordStmt->bind_param("s", $employeeId);
    $discordStmt->execute();
    $discordResult = $discordStmt->get_result();
    if ($row = $discordResult->fetch_assoc()) {
        $discordConnected = !empty($row['discord_id']);
        $discordUsername = $row['username'] ?? '';
    }
    $discordStmt->close();
}

// Get notification preferences
$sql = "SELECT is_email_enabled, is_in_app_enabled, is_discord_enabled 
        FROM notification_preferences 
        WHERE user_id = ? 
        LIMIT 1";
$stmt = $Main->prepare($sql);
if ($stmt) {
    $stmt->bind_param("s", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $globalEmailEnabled = $row['is_email_enabled'];
        $globalInAppEnabled = $row['is_in_app_enabled'];
        $globalDiscordEnabled = isset($row['is_discord_enabled']) ? $row['is_discord_enabled'] : 1;
    }
    $stmt->close();
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Settings | Notification Preferences</title>
    <link rel="icon" type="image/png" href="../picture/logo2.png" />
    <style>
        .notification-settings { width: 100%; max-width: 42rem; min-width: 0; margin-inline: auto; }
        .notification-settings-card { border: 1px solid var(--border); background: var(--surface); color: var(--text); }
        .notification-settings-header { padding: 20px 24px; background: var(--surface-muted); border-bottom: 1px solid var(--border); }
        .notification-settings-header h3 { color: var(--text); }
        .notification-settings-header p { color: var(--muted); }
        .notification-setting-row { flex-wrap: wrap; gap: 16px; }
        .notification-setting-label { min-width: 0; gap: 12px; }
        .notification-setting-label > div:first-child { flex-shrink: 0; }
        .notification-setting-label > :is(span, div:last-child) { overflow-wrap: anywhere; }
        .notification-setting-controls { display: flex; align-items: center; flex: 0 0 auto; gap: 16px; margin-left: auto; }
        .toggle-switch {
            position: relative;
            display: inline-block;
            flex: 0 0 60px;
            width: 60px;
            height: 30px;
        }
        .toggle-switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }
        .toggle-slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: var(--border);
            transition: .3s;
            border-radius: 30px;
        }
        .toggle-slider:before {
            position: absolute;
            content: "";
            height: 24px;
            width: 24px;
            left: 3px;
            bottom: 3px;
            background-color: var(--surface);
            transition: .3s;
            border-radius: 50%;
        }
        input:checked + .toggle-slider {
            background-color: var(--accent-strong);
        }
        input:checked + .toggle-slider:before {
            transform: translateX(30px);
        }
        .toggle-switch input:focus-visible + .toggle-slider {
            outline: 2px solid var(--accent);
            outline-offset: 3px;
        }
        input:disabled + .toggle-slider {
            background-color: #e5e7eb;
            cursor: not-allowed;
        }
        input:disabled + .toggle-slider:before {
            background-color: #9ca3af;
        }
        .status-badge {
            font-size: 14px;
            font-weight: 600;
            padding: 4px 12px;
            border-radius: 20px;
            min-width: 60px;
            display: inline-block;
            text-align: center;
        }
        .status-on {
            background-color: var(--info-bg);
            color: var(--info-text);
        }
        .status-off {
            background-color: var(--surface-muted);
            color: var(--muted);
        }
        .discord-connected {
            background-color: var(--success-bg);
            color: var(--success-text);
        }
        .discord-disconnected {
            background-color: var(--danger-bg);
            color: var(--danger-text);
        }
        .discord-badge {
            font-size: 12px;
            padding: 2px 8px;
            border-radius: 12px;
            display: inline-block;
        }
    </style>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body class="h-screen overflow-hidden bg-gray-50">
    <div class="flex h-full">
        <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>
        <div class="flex-1 flex flex-col overflow-y-auto">
            <main class="p-6 space-y-6">
                <div class="flex items-center justify-between border-b ">
                    <h2 class="text-xl font-semibold text-gray-800">Setting | Notification Preferences</h2>
                    <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
                </div>

                <?php include __DIR__ . '/../user/settingNavbar.php'; ?>

                <div class="notification-settings">
                    <div class="notification-settings-card rounded-xl shadow-md overflow-hidden">
                        <div class="notification-settings-header">
                            <h3 class="text-lg font-semibold">Global Notification Settings</h3>
                            <p class="text-sm mt-1">These settings apply to ALL notifications</p>
                        </div>

                        <?php if (isset($successMessage)): ?>
                        <div class="mx-6 mt-4 p-4 bg-green-100 border border-green-400 text-green-700 rounded-lg">
                            <?= htmlspecialchars($successMessage) ?>
                        </div>
                        <?php endif; ?>

                        <!-- Discord Connection Status -->
                        <div class="mx-6 mt-4 p-4 <?= $discordConnected ? 'bg-green-50 border-green-200' : 'bg-yellow-50 border-yellow-200' ?> border rounded-lg">
                            <div class="notification-setting-row flex items-center justify-between">
                                <div class="notification-setting-label flex items-center">
                                    <div class="p-2 <?= $discordConnected ? 'bg-green-100' : 'bg-yellow-100' ?> rounded-lg">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 <?= $discordConnected ? 'text-green-600' : 'text-yellow-600' ?>" viewBox="0 0 24 24" fill="currentColor">
                                            <path d="M20.317 4.37a19.791 19.791 0 0 0-4.885-1.515c-.21.38-.452.9-.62 1.317a18.314 18.314 0 0 0-5.49 0 12.64 12.64 0 0 0-.63-1.317 19.687 19.687 0 0 0-4.885 1.515c-2.898 4.33-3.68 8.55-3.29 12.68 2.02 1.5 4.01 2.41 6.09 3.02.47-.64.89-1.33 1.26-2.06-.69-.26-1.35-.59-1.98-.98l.48-.38c3.14 1.46 6.55 1.46 9.67 0l.48.38c-.63.39-1.29.72-1.98.98.37.73.79 1.42 1.26 2.06 2.08-.61 4.07-1.52 6.09-3.02.45-4.73-.76-8.9-3.22-12.68zM8.68 14.64c-1.13 0-2.06-1.03-2.06-2.28s.92-2.28 2.06-2.28c1.15 0 2.07 1.03 2.07 2.28 0 1.25-.93 2.28-2.07 2.28zm6.64 0c-1.13 0-2.06-1.03-2.06-2.28s.92-2.28 2.06-2.28c1.15 0 2.07 1.03 2.07 2.28 0 1.25-.92 2.28-2.07 2.28z"/>
                                        </svg>
                                    </div>
                                    <div>
                                        <span class="font-medium text-gray-900">Discord Connection</span>
                                        <?php if ($discordConnected): ?>
                                            <div class="text-sm text-gray-600 mt-1">
                                                Connected as: <span class="font-medium"><?= htmlspecialchars($discordUsername) ?></span>
                                            </div>
                                        <?php else: ?>
                                            <div class="text-sm text-gray-600 mt-1">
                                                Not connected to Discord
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <span class="discord-badge <?= $discordConnected ? 'discord-connected' : 'discord-disconnected' ?>">
                                    <?= $discordConnected ? 'Connected' : 'Not Connected' ?>
                                </span>
                            </div>
                            <?php if (!$discordConnected): ?>
                            <div class="mt-3 text-sm text-yellow-700">
                                <a href="<?= hr3_url() ?>/user/setting.php" class="text-blue-600 hover:underline">Connect Discord account</a> to receive notifications via DM.
                            </div>
                            <?php endif; ?>
                        </div>

                        <form method="POST" class="p-6">
                            <div class="space-y-6">
                                <!-- Email Notifications -->
                                <div class="notification-setting-row flex items-center justify-between p-4 bg-gray-50 rounded-lg">
                                    <div class="notification-setting-label flex items-center">
                                        <div class="p-2 bg-blue-100 rounded-lg">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                            </svg>
                                        </div>
                                        <span class="font-medium text-gray-900">Email Notifications</span>
                                    </div>
                                    <div class="notification-setting-controls">
                                        <span class="status-badge <?= $globalEmailEnabled ? 'status-on' : 'status-off' ?>" id="emailStatus">
                                            <?= $globalEmailEnabled ? 'ON' : 'OFF' ?>
                                        </span>
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="global_email" aria-label="Email notifications" <?= $globalEmailEnabled ? 'checked' : '' ?> onchange="updateEmailStatus(this.checked)">
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <!-- In-App Notifications -->
                                <div class="notification-setting-row flex items-center justify-between p-4 bg-gray-50 rounded-lg">
                                    <div class="notification-setting-label flex items-center">
                                        <div class="p-2 bg-purple-100 rounded-lg">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 text-purple-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                                            </svg>
                                        </div>
                                        <span class="font-medium text-gray-900">In-App Notifications</span>
                                    </div>
                                    <div class="notification-setting-controls">
                                        <span class="status-badge <?= $globalInAppEnabled ? 'status-on' : 'status-off' ?>" id="inAppStatus">
                                            <?= $globalInAppEnabled ? 'ON' : 'OFF' ?>
                                        </span>
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="global_inapp" aria-label="In-app notifications" <?= $globalInAppEnabled ? 'checked' : '' ?> onchange="updateInAppStatus(this.checked)">
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <!-- Discord Notifications (Only if connected) -->
                                <div class="notification-setting-row flex items-center justify-between p-4 <?= $discordConnected ? 'bg-gray-50' : 'bg-gray-100' ?> rounded-lg">
                                    <div class="notification-setting-label flex items-center">
                                        <div class="p-2 <?= $discordConnected ? 'bg-indigo-100' : 'bg-gray-200' ?> rounded-lg">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 <?= $discordConnected ? 'text-indigo-600' : 'text-gray-500' ?>" viewBox="0 0 24 24" fill="currentColor">
                                                <path d="M20.317 4.37a19.791 19.791 0 0 0-4.885-1.515c-.21.38-.452.9-.62 1.317a18.314 18.314 0 0 0-5.49 0 12.64 12.64 0 0 0-.63-1.317 19.687 19.687 0 0 0-4.885 1.515c-2.898 4.33-3.68 8.55-3.29 12.68 2.02 1.5 4.01 2.41 6.09 3.02.47-.64.89-1.33 1.26-2.06-.69-.26-1.35-.59-1.98-.98l.48-.38c3.14 1.46 6.55 1.46 9.67 0l.48.38c-.63.39-1.29.72-1.98.98.37.73.79 1.42 1.26 2.06 2.08-.61 4.07-1.52 6.09-3.02.45-4.73-.76-8.9-3.22-12.68zM8.68 14.64c-1.13 0-2.06-1.03-2.06-2.28s.92-2.28 2.06-2.28c1.15 0 2.07 1.03 2.07 2.28 0 1.25-.93 2.28-2.07 2.28zm6.64 0c-1.13 0-2.06-1.03-2.06-2.28s.92-2.28 2.06-2.28c1.15 0 2.07 1.03 2.07 2.28 0 1.25-.92 2.28-2.07 2.28z"/>
                                            </svg>
                                        </div>
                                        <div>
                                            <span class="font-medium text-gray-900">Discord Notifications</span>
                                            <?php if (!$discordConnected): ?>
                                                <div class="text-xs text-gray-500 mt-1">Connect Discord to enable</div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="notification-setting-controls">
                                        <?php if ($discordConnected): ?>
                                            <span class="status-badge <?= $globalDiscordEnabled ? 'status-on' : 'status-off' ?>" id="discordStatus">
                                                <?= $globalDiscordEnabled ? 'ON' : 'OFF' ?>
                                            </span>
                                            <label class="toggle-switch">
                                                <input type="checkbox" name="global_discord" aria-label="Discord notifications" <?= $globalDiscordEnabled ? 'checked' : '' ?> <?= !$discordConnected ? 'disabled' : '' ?> onchange="updateDiscordStatus(this.checked)">
                                                <span class="toggle-slider"></span>
                                            </label>
                                        <?php else: ?>
                                            <span class="text-sm text-gray-500">N/A</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>

                            <div class="mt-6 flex justify-end">
                                <button type="submit" name="update_preferences" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2">
                                    Save Preferences
                                </button>
                            </div>
                        </form>

                        <div class="px-6 py-4 bg-gray-50 border-t">
                            <p class="text-sm text-gray-600">
                                <span class="font-medium">Note:</span> These settings apply to ALL notification types (Leave Requests, Schedule Assignments, Shift Requests, and Profile Updates).
                            </p>
                            <?php if ($discordConnected): ?>
                            <p class="text-sm text-gray-600 mt-2">
                                <span class="font-medium">Discord:</span> Notifications will be sent as DMs from the bot.
                            </p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script>
        function updateEmailStatus(isChecked) {
            document.getElementById('emailStatus').textContent = isChecked ? 'ON' : 'OFF';
            document.getElementById('emailStatus').className = 'status-badge ' + (isChecked ? 'status-on' : 'status-off');
        }
        
        function updateInAppStatus(isChecked) {
            document.getElementById('inAppStatus').textContent = isChecked ? 'ON' : 'OFF';
            document.getElementById('inAppStatus').className = 'status-badge ' + (isChecked ? 'status-on' : 'status-off');
        }
        
        function updateDiscordStatus(isChecked) {
            document.getElementById('discordStatus').textContent = isChecked ? 'ON' : 'OFF';
            document.getElementById('discordStatus').className = 'status-badge ' + (isChecked ? 'status-on' : 'status-off');
        }
    </script>
</body>
</html>
