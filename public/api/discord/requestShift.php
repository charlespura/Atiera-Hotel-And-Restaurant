<?php
require_once __DIR__ . '/../../../app/Support/audit_request.php'; // audit trail
error_reporting(E_ALL);
header('Content-Type: application/json');

include __DIR__ . '/../../../config/database/main.php';
require_once __DIR__ . '/../../../app/Support/hr3_notifications.php'; // HR3 notifications (no database triggers)

// Start session if needed
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Load .env
function loadEnv($path) {
    if (!file_exists($path)) return;

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);

        if ($line === '' || strpos($line, '#') === 0) continue;

        if (strpos($line, '=') !== false) {
            [$name, $value] = explode('=', $line, 2);
            $name  = trim($name);
            $value = trim($value);

            // Remove wrapping quotes
            $value = preg_replace('/^["\'](.*)["\']$/', '$1', $value);

            // Do not overwrite existing env (important!)
            if (getenv($name) === false) {
                putenv("$name=$value");
                $_ENV[$name] = $value;
            }
        }
    }
}

// Detect local environment
$isLocal = isset($_SERVER['HTTP_HOST']) &&
    (
        strpos($_SERVER['HTTP_HOST'], 'localhost') !== false ||
        strpos($_SERVER['HTTP_HOST'], '127.0.0.1') !== false
    );

// 1️⃣ Always load production first
loadEnv(__DIR__ . '/../../../../.env');

// 2️⃣ Override with local if applicable
if ($isLocal) {
    loadEnv(__DIR__ . '/../../../.env');
}

// Usage
$bot_token = getenv('DISCORD_BOT_TOKEN');

// Get parameters (debug mode)
$discord_id = $_GET['discord_id'] ?? null;
$request_date = $_GET['date'] ?? date('Y-m-d');
$request_type = $_GET['type'] ?? 'day_off';
$shift_code = $_GET['shift'] ?? null;
$notes = $_GET['notes'] ?? 'Test shift';

if (!$discord_id) {
    echo json_encode(["status"=>"error","message"=>"Missing Discord ID"]);
    exit;
}

// Lookup employee by Discord ID
$stmt = $conn->prepare("SELECT employee_id FROM employee_discord WHERE discord_id=?");
$stmt->bind_param("s", $discord_id);
$stmt->execute();
$emp = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$emp) {
    echo json_encode(["status"=>"error","message"=>"❌ Discord not linked to employee"]);
    exit;
}
$employee_id = $emp['employee_id'];

// Lookup request type
$stmt = $conn->prepare("SELECT type_id FROM request_types WHERE type_name=?");
$stmt->bind_param("s", $request_type);
$stmt->execute();
$type = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$type) {
    echo json_encode(["status"=>"error","message"=>"❌ Invalid request type"]);
    exit;
}
$request_type_id = $type['type_id'];

// Get pending status
$status_id = $conn->query("SELECT status_id FROM request_statuses WHERE status_name='pending'")->fetch_assoc()['status_id'] ?? null;
if (!$status_id) {
    echo json_encode(["status"=>"error","message"=>"❌ Pending status not found"]);
    exit;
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

// Insert shift request
$request_id = bin2hex(random_bytes(16));
$stmt = $conn->prepare("
    INSERT INTO employee_shift_requests
    (request_id, employee_id, shift_id, request_date, request_type_id, status_id, notes, created_at, updated_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
");
$stmt->bind_param("sssssss", $request_id, $employee_id, $shift_id, $request_date, $request_type_id, $status_id, $notes);
if ($stmt->execute()) {
    hr3_notify_shift_request_submitted($request_id, hr3_employee_info($employee_id)[0] ?? null);
}
$stmt->close();

// Response
$response_msg = "✅ Shift request submitted for $request_date (Pending approval)";
echo json_encode(["status"=>"success","message"=>$response_msg]);

// Send Discord DM
function sendDiscordDM($bot_token, $discord_id, $message) {
    $ch = curl_init("https://discord.com/api/v10/users/@me/channels");
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bot $bot_token","Content-Type: application/json"]);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS,json_encode(["recipient_id"=>$discord_id]));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $res = curl_exec($ch);
    curl_close($ch);

    $data = json_decode($res,true);
    $channel_id = $data['id'] ?? null;
    if(!$channel_id) return false;

    $ch = curl_init("https://discord.com/api/v10/channels/$channel_id/messages");
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bot $bot_token","Content-Type: application/json"]);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS,json_encode(["content"=>$message]));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_exec($ch);
    curl_close($ch);
    return true;
}

sendDiscordDM($bot_token, $discord_id, "Your shift request for $request_date has been submitted and is pending approval.");
