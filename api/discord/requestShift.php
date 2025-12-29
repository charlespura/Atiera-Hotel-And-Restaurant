<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
header('Content-Type: application/json');

include __DIR__ . '/../../dbconnection/mainDb.php';
$botToken = getenv('DISCORD_BOT_TOKEN');
$discord_id = $_GET['discord_id'] ?? null;
$request_date = $_GET['date'] ?? date('Y-m-d');
$request_type = $_GET['type'] ?? 'day_off';
$shift_code = $_GET['shift'] ?? null;
$notes = $_GET['notes'] ?? '';

// Lookup employee by Discord ID
$stmt = $conn->prepare("SELECT employee_id FROM employee_discord WHERE discord_id=?");
$stmt->bind_param("s", $discord_id);
$stmt->execute();
$emp = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$emp) {
    echo json_encode(["type"=>4,"data"=>["content"=>"❌ Discord not linked to employee"]]); exit;
}
$employee_id = $emp['employee_id'];

// Lookup request type
$stmt = $conn->prepare("SELECT type_id FROM request_types WHERE type_name=?");
$stmt->bind_param("s", $request_type);
$stmt->execute();
$type = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$type) {
    echo json_encode(["type"=>4,"data"=>["content"=>"❌ Invalid request type"]]); exit;
}
$request_type_id = $type['type_id'];

// Get pending status
$status_id = $conn->query("SELECT status_id FROM request_statuses WHERE status_name='pending'")->fetch_assoc()['status_id'] ?? null;
if (!$status_id) {
    echo json_encode(["type"=>4,"data"=>["content"=>"❌ Pending status not found"]]); exit;
}

// Lookup optional shift
$shift_id = null;
if ($shift_code) {
    $stmt = $conn->prepare("SELECT shift_id FROM shifts WHERE shift_code=?");
    $stmt->bind_param("s", $shift_code);
    $stmt->execute();
    $shift = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $shift_id = $shift['shift_id'] ?? null;
}

// Insert request
$request_id = bin2hex(random_bytes(16));
$stmt = $conn->prepare("
    INSERT INTO employee_shift_requests
    (request_id, employee_id, shift_id, request_date, request_type_id, status_id, notes, created_at, updated_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
");
$stmt->bind_param("sssssss", $request_id, $employee_id, $shift_id, $request_date, $request_type_id, $status_id, $notes);
$response_msg = $stmt->execute() 
    ? "✅ Shift request submitted for $request_date (Pending approval)" 
    : "❌ Failed to submit request: ".$stmt->error;
$stmt->close();

// Respond to slash command
echo json_encode(["type"=>4,"data"=>["content"=>$response_msg]]);

// Send DM
function sendDiscordDM($botToken, $discordId, $message){
    $ch = curl_init("https://discord.com/api/v10/users/@me/channels");
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bot $botToken","Content-Type: application/json"]);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS,json_encode(["recipient_id"=>$discordId]));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $res = curl_exec($ch); curl_close($ch);
    $data = json_decode($res,true);
    $channelId = $data['id'] ?? null;
    if(!$channelId) return false;

    $ch = curl_init("https://discord.com/api/v10/channels/$channelId/messages");
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bot $botToken","Content-Type: application/json"]);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS,json_encode(["content"=>$message]));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_exec($ch); curl_close($ch);
    return true;
}

sendDiscordDM($botToken, $discord_id, "Your shift request for $request_date has been submitted and is pending approval.");
