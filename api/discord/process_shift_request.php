<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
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

    if (!$data || !$data["discord_id"]) return;

    $discord_id = $data["discord_id"];

    // Get bot token
    $bot_token = getenv("DISCORD_BOT_TOKEN");
    if (!$bot_token) return;

    // Create DM channel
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
    curl_close($ch);

    $dmData = json_decode($res, true);
    $channel_id = $dmData["id"] ?? null;

    if (!$channel_id) return;

    // Build simple message like ShiftWizard style
    $msg = "Your shift request for $request_date has been submitted and is pending approval.";

    // Send DM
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
    curl_exec($ch);
    curl_close($ch);
}


?>
