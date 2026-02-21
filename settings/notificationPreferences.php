<?php
// notificationPreferences.php - GLOBAL VERSION (No notification types)
if(session_status() == PHP_SESSION_NONE) session_start();

include __DIR__ . '/../dbconnection/mainDb.php';
$Main = $conn;

include __DIR__ . '/../dbconnection/dbEmployee.php';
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
    
    // Check if preference exists for this user
    $checkSql = "SELECT preference_id FROM notification_preferences WHERE user_id = ?";
    $checkStmt = $Main->prepare($checkSql);
    $checkStmt->bind_param("s", $userId);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    
    if ($checkResult->num_rows > 0) {
        // Update existing preference
        $updateSql = "UPDATE notification_preferences 
                     SET is_email_enabled = ?, is_in_app_enabled = ?, 
                         employee_id = ?, updated_at = NOW()
                     WHERE user_id = ?";
        $updateStmt = $Main->prepare($updateSql);
        $updateStmt->bind_param("iiss", $globalEmailEnabled, $globalInAppEnabled, $employeeId, $userId);
        $updateStmt->execute();
        $updateStmt->close();
    } else {
        // Insert new preference
        $insertSql = "INSERT INTO notification_preferences 
                     (user_id, employee_id, is_email_enabled, is_in_app_enabled) 
                     VALUES (?, ?, ?, ?)";
        $insertStmt = $Main->prepare($insertSql);
        $insertStmt->bind_param("ssii", $userId, $employeeId, $globalEmailEnabled, $globalInAppEnabled);
        $insertStmt->execute();
        $insertStmt->close();
    }
    $checkStmt->close();
    
    $successMessage = "Global notification preferences updated successfully!";
}

// Get current preferences (SINGLE ROW)
$globalEmailEnabled = 1; // Default ON
$globalInAppEnabled = 1; // Default ON

$sql = "SELECT is_email_enabled, is_in_app_enabled 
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
    }
    $stmt->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Settings | Notification Preferences</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="/public_html/src/output.css">
    <link rel="icon" type="image/png" href="../picture/logo2.png" />
    <style>
        .toggle-switch {
            position: relative;
            display: inline-block;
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
            background-color: #ccc;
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
            background-color: white;
            transition: .3s;
            border-radius: 50%;
        }
        input:checked + .toggle-slider {
            background-color: #3b82f6;
        }
        input:checked + .toggle-slider:before {
            transform: translateX(30px);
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
            background-color: #dbeafe;
            color: #1e40af;
        }
        .status-off {
            background-color: #f3f4f6;
            color: #6b7280;
        }
    </style>
</head>
<body class="h-screen overflow-hidden bg-gray-50">
    <div class="flex h-full">
        <?php include '../sidebar.php'; ?>
        <div class="flex-1 flex flex-col overflow-y-auto">
            <main class="p-6 space-y-6">
                <div class="flex items-center justify-between border-b pb-4">
                    <h2 class="text-xl font-semibold text-gray-800">Setting | Notification Preferences</h2>
                    <?php include '../profile.php'; ?>
                </div>

                <?php include '../user/settingNavbar.php'; ?>

                <div class="max-w-2xl mx-auto">
                    <div class="bg-white rounded-xl shadow-md overflow-hidden">
                        <div class="px-6 py-5 bg-gradient-to-r from-blue-50 to-indigo-50 border-b">
                            <h3 class="text-lg font-semibold text-gray-900">Global Notification Settings</h3>
                            <p class="text-sm text-gray-600 mt-1">These settings apply to ALL notifications</p>
                        </div>

                        <?php if (isset($successMessage)): ?>
                        <div class="mx-6 mt-4 p-4 bg-green-100 border border-green-400 text-green-700 rounded-lg">
                            <?= htmlspecialchars($successMessage) ?>
                        </div>
                        <?php endif; ?>

                        <form method="POST" class="p-6">
                            <div class="space-y-6">
                                <!-- Email Notifications -->
                                <div class="flex items-center justify-between p-4 bg-gray-50 rounded-lg">
                                    <div class="flex items-center space-x-3">
                                        <div class="p-2 bg-blue-100 rounded-lg">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 text-blue-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                            </svg>
                                        </div>
                                        <span class="font-medium text-gray-900">Email Notifications</span>
                                    </div>
                                    <div class="flex items-center space-x-4">
                                        <span class="status-badge <?= $globalEmailEnabled ? 'status-on' : 'status-off' ?>" id="emailStatus">
                                            <?= $globalEmailEnabled ? 'ON' : 'OFF' ?>
                                        </span>
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="global_email" <?= $globalEmailEnabled ? 'checked' : '' ?> onchange="updateEmailStatus(this.checked)">
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>

                                <!-- In-App Notifications -->
                                <div class="flex items-center justify-between p-4 bg-gray-50 rounded-lg">
                                    <div class="flex items-center space-x-3">
                                        <div class="p-2 bg-purple-100 rounded-lg">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6 text-purple-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                                            </svg>
                                        </div>
                                        <span class="font-medium text-gray-900">In-App Notifications</span>
                                    </div>
                                    <div class="flex items-center space-x-4">
                                        <span class="status-badge <?= $globalInAppEnabled ? 'status-on' : 'status-off' ?>" id="inAppStatus">
                                            <?= $globalInAppEnabled ? 'ON' : 'OFF' ?>
                                        </span>
                                        <label class="toggle-switch">
                                            <input type="checkbox" name="global_inapp" <?= $globalInAppEnabled ? 'checked' : '' ?> onchange="updateInAppStatus(this.checked)">
                                            <span class="toggle-slider"></span>
                                        </label>
                                    </div>
                                </div>
                            </div>

                            <div class="mt-6 flex justify-end">
                                <button type="submit" name="update_preferences" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                                    Save Preferences
                                </button>
                            </div>
                        </form>

                        <div class="px-6 py-4 bg-gray-50 border-t">
                            <p class="text-sm text-gray-600">
                                <span class="font-medium">Note:</span> These settings apply to ALL notification types (Leave Requests, Schedule Assignments, Shift Requests, and Profile Updates).
                            </p>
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
    </script>
</body>
</html>