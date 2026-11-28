<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
require_once __DIR__ . '/../../app/Support/page_access.php'; // RBAC page gate (endpoint without the bootstrap)
hr_enforce_page_access();
error_reporting(E_ALL);
?>
<?php
include __DIR__ . '/../../config/database/main.php';
require_once __DIR__ . '/../../app/Support/hr3_notifications.php'; // HR3 notifications (no database triggers)
header('Content-Type: application/json');



// Start session if needed
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(["status"=>"error","message"=>"Please sign in to assign shifts."]);
    exit;
}


function loadEnv($path) {
    if (!file_exists($path)) return;
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if (!$line || strpos($line, '#') === 0) continue;

        if (strpos($line, '=') !== false) {
            list($name, $value) = explode('=', $line, 2);
            $value = trim($value);
            // Remove surrounding quotes if present
            $value = preg_replace('/^["\'](.*)["\']$/', '$1', $value);
            putenv(trim($name) . "=" . $value);
            $_ENV[trim($name)] = $value; // Optional: for $_ENV access
        }
    }
}
loadEnv(__DIR__ . '/../../../.env');
// loadEnv(__DIR__ . '/../../.env');
//not work in local

// Get POST data
$employee_id = $_POST['employee_id'] ?? '';
$work_date   = $_POST['work_date'] ?? '';
$shift_id    = $_POST['shift_id'] ?? null;

if (!$employee_id || !$work_date) {
    echo json_encode(["status"=>"error","message"=>"Missing data"]);
    exit;
}

// A department-scoped manager may only change schedules for employees in their department.
if (($_SESSION['permissions']['schedule.manage'] ?? null) === 'department') {
    $mainConn = $conn;
    include __DIR__ . '/../../config/database/employee.php';
    $employeeConn = $conn;
    $employeeDepartment = null;
    $employeeStmt = $employeeConn->prepare('SELECT department_id FROM employees WHERE employee_id = ? LIMIT 1');
    if ($employeeStmt) {
        $employeeStmt->bind_param('s', $employee_id);
        $employeeStmt->execute();
        $employeeDepartment = $employeeStmt->get_result()->fetch_assoc()['department_id'] ?? null;
        $employeeStmt->close();
    }
    $conn = $mainConn;
    if ($employeeDepartment === null || (string) $employeeDepartment !== (string) ($_SESSION['department_id'] ?? '')) {
        http_response_code(403);
        echo json_encode(["status"=>"error","message"=>"You can only assign shifts to employees in your department."]);
        exit;
    }
}

// Normalize shift_id
if ($shift_id === "" || strtolower((string)$shift_id) === "null") {
    $shift_id = null;
}

// Function to send Discord DM
function sendDiscordDM($bot_token, $discord_id, $message) {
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
    $res = curl_exec($ch);
    curl_close($ch);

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
        curl_exec($ch);
        curl_close($ch);
    }
}

$bot_token = getenv('DISCORD_BOT_TOKEN');


// --- Delete schedule if shift_id is null ---
if ($shift_id === null) {
    $sql = "DELETE FROM employee_schedules WHERE employee_id=? AND work_date=?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ss", $employee_id, $work_date);
    if ($stmt->execute()) {
        echo json_encode(["status"=>"success","message"=>"Schedule removed"]);
        hr3_schedule_changed($employee_id, $work_date); // one message per employee and week, sent at the end
    } else {
        echo json_encode(["status"=>"error","message"=>$stmt->error]);
    }
    $stmt->close();

    // Send Discord notification
    $discord_stmt = $conn->prepare("SELECT discord_id FROM employee_discord WHERE employee_id=?");
    $discord_stmt->bind_param("s", $employee_id);
    $discord_stmt->execute();
    $discord_data = $discord_stmt->get_result()->fetch_assoc();
    $discord_stmt->close();

    $discord_id = $discord_data['discord_id'] ?? null;
    if ($discord_id && $bot_token) {
        $message = "⚠️ Your shift on $work_date has been **removed**.";
        sendDiscordDM($bot_token, $discord_id, $message);
    }

} else {
    // Insert or update schedule
    $status = 'scheduled';
    $sql = "
        INSERT INTO employee_schedules 
            (employee_id, work_date, shift_id, status, created_at, updated_at)
        VALUES (?, ?, ?, ?, NOW(), NOW())
        ON DUPLICATE KEY UPDATE 
            shift_id   = VALUES(shift_id),
            status     = VALUES(status),
            updated_at = NOW()
    ";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ssss", $employee_id, $work_date, $shift_id, $status);

    if ($stmt->execute()) {
        echo json_encode(["status"=>"success","message"=>"Schedule saved"]);
        hr3_schedule_changed($employee_id, $work_date); // one message per employee and week, sent at the end

        // Fetch shift details
        $shift_stmt = $conn->prepare("
            SELECT shift_code, name AS shift_name, start_time, end_time
            FROM shifts
            WHERE shift_id = ?
        ");
        $shift_stmt->bind_param("s", $shift_id);
        $shift_stmt->execute();
        $shift_data = $shift_stmt->get_result()->fetch_assoc();
        $shift_stmt->close();

        // Build message
        if ($shift_data) {
            $message = "✅ Your shift for $work_date has been **added/updated**:\n";
            $message .= "⏰ Shift: {$shift_data['shift_code']} - {$shift_data['shift_name']}\n";
            $message .= "🕒 Time: {$shift_data['start_time']} - {$shift_data['end_time']}";
        } else {
            $message = "⚠️ Your shift on $work_date has changed, but shift info is unavailable.";
        }

        // Send Discord DM
        $discord_stmt = $conn->prepare("SELECT discord_id FROM employee_discord WHERE employee_id=?");
        $discord_stmt->bind_param("s", $employee_id);
        $discord_stmt->execute();
        $discord_data = $discord_stmt->get_result()->fetch_assoc();
        $discord_stmt->close();

        $discord_id = $discord_data['discord_id'] ?? null;
        if ($discord_id && $bot_token) {
            sendDiscordDM($bot_token, $discord_id, $message);
        }

    } else {
        echo json_encode(["status"=>"error","message"=>$stmt->error]);
    }

    $stmt->close();
}
?>
