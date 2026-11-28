<?php
require_once __DIR__ . '/../../../app/Support/audit_request.php'; // audit trail
error_reporting(E_ALL);
?>

<?php
session_start();
$employeeId = $_SESSION['employee_id'] ?? null;

if (!$employeeId) {
    echo "Error: employee not logged in";
    exit;
}


error_reporting(E_ALL);

include __DIR__ . '/../../../config/database/main.php';
require_once __DIR__ . '/../../../app/Support/hr3_notifications.php'; // HR3 notifications (no database triggers)
$shiftConn = $conn; // For clarity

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
            $_ENV[trim($name)] = $value;
        }
    }
}

// Detect environment
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';

if (in_array($host, ['localhost', '127.0.0.1'])) {
    // Running on local
    loadEnv(__DIR__ . '/../../../.env');
} else {
    // Running on live domain
    loadEnv(__DIR__ . '/../../../../.env');
}
?>

<?php

function process_shift_request($shiftConn, $employeeId, $request_date, $request_type, $shift_id, $notes)
{
    $response = [
        "success" => false,
        "message" => "Unknown error."
    ];

    // Normalize shift_id
    if ($request_type === "day_off" || !$shift_id || $shift_id === "" || strtolower($shift_id) === "null") {
        $shift_id = null;
    }

    // Generate request ID
    $request_id = bin2hex(random_bytes(16));

    /* --------------------------------------------------------------
        1. Validate request type
    -------------------------------------------------------------- */
    $typeStmt = $shiftConn->prepare("
        SELECT type_id 
        FROM request_types 
        WHERE type_name = ?
    ");
    $typeStmt->bind_param("s", $request_type);
    $typeStmt->execute();
    $typeRow = $typeStmt->get_result()->fetch_assoc();
    $typeStmt->close();

    if (!$typeRow) {
        $response["message"] = "❌ Invalid request type.";
        return $response;
    }

    $request_type_id = $typeRow["type_id"];

    /* --------------------------------------------------------------
        2. Get 'pending' status ID
    -------------------------------------------------------------- */
    $statusStmt = $shiftConn->prepare("
        SELECT status_id 
        FROM request_statuses 
        WHERE status_name = 'pending'
    ");
    $statusStmt->execute();
    $statusRow = $statusStmt->get_result()->fetch_assoc();
    $statusStmt->close();

    if (!$statusRow) {
        $response["message"] = "❌ Could not find pending status.";
        return $response;
    }

    $status_id = $statusRow["status_id"];

    /* --------------------------------------------------------------
        3. Insert shift request
    -------------------------------------------------------------- */
    $stmt = $shiftConn->prepare("
        INSERT INTO employee_shift_requests 
            (request_id, employee_id, shift_id, request_date, request_type_id, status_id, notes, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
    ");

    $stmt->bind_param("sssssss", 
        $request_id, 
        $employeeId, 
        $shift_id, 
        $request_date, 
        $request_type_id, 
        $status_id, 
        $notes
    );

    if ($stmt->execute()) {
        hr3_notify_shift_request_submitted($request_id, hr3_employee_info($employeeId)[0] ?? null);

        $response["success"] = true;
        $response["message"] = "✅ Shift request submitted and marked *Pending*.";

        // Send discord DM notification
        send_shift_request_discord_dm(
            $shiftConn,
            $employeeId,
            $request_type,
            $request_date,
            $shift_id,
            $notes
        );

    } else {
        $response["message"] = "❌ Database error: " . $stmt->error;
    }

    $stmt->close();
    return $response;
}


/* ======================================================================
    DISCORD DM SENDER (Same Style as savesch.php)
   ====================================================================== */


   function send_shift_request_discord_dm($shiftConn, $employeeId, $request_type, $request_date, $shift_id, $notes)
{
   
   
    // Fetch the employee's Discord ID
    $stmt = $shiftConn->prepare("
        SELECT discord_id 
        FROM employee_discord 
        WHERE employee_id = ?
    ");
    $stmt->bind_param("s", $employeeId);
    $stmt->execute();
    $data = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$data || empty($data["discord_id"])) {
        error_log("Discord DM Error: No Discord ID found for employee_id=$employeeId");
        return;
    }

    $discord_id = trim($data["discord_id"]);
    error_log("Discord DM Debug: Sending to discord_id=$discord_id");

    // Get bot token
    $bot_token = getenv("DISCORD_BOT_TOKEN");
    if (!$bot_token) {
        error_log("Discord DM Error: DISCORD_BOT_TOKEN not set or empty");
        return;
    }

    // Step 1: Create DM channel
    $url = "https://discord.com/api/v10/users/@me/channels";
    $payload = ["recipient_id" => $discord_id];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER => [
            "Authorization: Bot $bot_token",
            "Content-Type: application/json"
        ],
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_RETURNTRANSFER => true
    ]);

    $res = curl_exec($ch);
    if ($res === false) {
        error_log("Discord DM Error: cURL error: " . curl_error($ch));
        curl_close($ch);
        return;
    }
    curl_close($ch);

    $dmData = json_decode($res, true);
    if (isset($dmData["id"])) {
        $channel_id = $dmData["id"];
        error_log("Discord DM Debug: DM channel created successfully, channel_id=$channel_id");
    } else {
        error_log("Discord DM Error: Failed to create DM channel. Response: " . $res);
        return;
    }


// Assume $shift_id, $request_date, $request_type, $notes are already defined

// Fetch shift details if $shift_id exists
$shift_text = "N/A";
if (!empty($shift_id)) {
    $stmt = $shiftConn->prepare("
        SELECT shift_code, name, start_time, end_time, break_minutes, is_overnight 
        FROM shifts 
        WHERE shift_id = ?
    ");
    $stmt->bind_param("s", $shift_id);
    $stmt->execute();
    $shiftData = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($shiftData) {
        $overnight = $shiftData['is_overnight'] ? "Yes" : "No";
        $shift_text = "{$shiftData['shift_code']} - {$shiftData['name']} ({$shiftData['start_time']} - {$shiftData['end_time']}, {$shiftData['break_minutes']} min break, Overnight: $overnight)";
    }
}

// Build Discord message
$msg = "📢 **Shift Request Submitted** 📢\n\n"
     . "**Date:** $request_date\n"
     . "**Request Type:** $request_type\n"
     . "**Shift:** $shift_text\n"
     . "**Notes:** " . (!empty($notes) ? $notes : "None") . "\n\n"
     . "_This is an automated message._";

// Now you can send $msg to Discord via your existing send_shift_request_discord_dm function

    // Step 2: Send message
    
    $url = "https://discord.com/api/v10/channels/$channel_id/messages";
    $payload = ["content" => $msg];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER => [
            "Authorization: Bot $bot_token",
            "Content-Type: application/json"
        ],
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_RETURNTRANSFER => true
    ]);

    $res = curl_exec($ch);
    if ($res === false) {
        error_log("Discord DM Error: Failed to send message: " . curl_error($ch));
        curl_close($ch);
        return;
    }
    curl_close($ch);

    $msgResponse = json_decode($res, true);
    if (isset($msgResponse["id"])) {
        error_log("Discord DM Debug: Message sent successfully. message_id=" . $msgResponse["id"]);
    } else {
        error_log("Discord DM Error: Failed to send message. Response: " . $res);
    }
}


$stmt = $shiftConn->prepare("SELECT discord_id FROM employee_discord WHERE employee_id = ?");
$stmt->bind_param("s", $employeeId);
$stmt->execute();
$result = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($result && !empty($result['discord_id'])) {
    echo "Discord ID exists: " . $result['discord_id'];
} else {
    echo "No Discord ID found for employee_id: $employeeId";
}

?>
