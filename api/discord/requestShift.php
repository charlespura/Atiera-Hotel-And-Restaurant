<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
header('Content-Type: application/json');

include __DIR__ . '/../../dbconnection/mainDb.php';

/* =========================
   LOAD ENV
========================= */
function loadEnv($path) {
    if (!file_exists($path)) return;
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) continue;
        [$name, $value] = explode('=', $line, 2);
        $value = trim($value, "\"'");
        putenv("$name=$value");
        $_ENV[$name] = $value;
    }
}
loadEnv(__DIR__ . '/../../.env');

/* =========================
   DISCORD CONFIG
========================= */
$publicKey = getenv('DISCORD_PUBLIC_KEY');
$botToken  = getenv('DISCORD_BOT_TOKEN');

/* =========================
   READ RAW BODY
========================= */
$body = file_get_contents('php://input');
$headers = getallheaders();
$signature = $headers['X-Signature-Ed25519'] ?? '';
$timestamp = $headers['X-Signature-Timestamp'] ?? '';

/* =========================
   DEBUG / BYPASS SIGNATURE
========================= */
$debug = $_GET['debug'] ?? 0;
if (!$debug) {
    if (!$signature || !$timestamp || !$publicKey) {
        http_response_code(401);
        echo json_encode(['error' => 'Missing Discord signature headers']);
        exit;
    }

    if (!sodium_crypto_sign_verify_detached(
        hex2bin($signature),
        $timestamp . $body,
        hex2bin($publicKey)
    )) {
        http_response_code(401);
        echo json_encode(['error' => 'Invalid Discord signature']);
        exit;
    }
}

/* =========================
   DECODE JSON
========================= */
$payload = json_decode($body, true);
if (!$payload) {
    if ($debug) {
        // allow manual testing in browser
        $payload = [
            'type' => 2,
            'member' => ['user' => ['id' => $_GET['discord_id'] ?? 'test_user']],
            'data' => [
                'options' => [
                    ['name' => 'date', 'value' => $_GET['date'] ?? date('Y-m-d')],
                    ['name' => 'type', 'value' => $_GET['type'] ?? 'day_off'],
                    ['name' => 'shift', 'value' => $_GET['shift'] ?? 'A'],
                    ['name' => 'notes', 'value' => $_GET['notes'] ?? 'Test shift']
                ]
            ]
        ];
    } else {
        echo json_encode(['error' => 'Invalid JSON']);
        exit;
    }
}

/* =========================
   HANDLE PING
========================= */
if (($payload['type'] ?? 0) === 1) {
    echo json_encode(['type' => 1]);
    exit;
}

/* =========================
   EXTRACT DATA
========================= */
$data = $payload['data'] ?? [];
$discord_id = $payload['member']['user']['id'] ?? null;

$options = [];
foreach ($data['options'] ?? [] as $opt) {
    $options[$opt['name']] = $opt['value'];
}

$request_date = $options['date'] ?? '';
$request_type = $options['type'] ?? '';
$shift_code   = $options['shift'] ?? null;
$notes        = trim($options['notes'] ?? '');

if (!$request_date || !$request_type) {
    echo json_encode([
        "type" => 4,
        "data" => ["content" => "❌ Date and request type are required."]
    ]);
    exit;
}

/* =========================
   LOOKUP EMPLOYEE
========================= */
/* =========================
   CHECK IF EMPLOYEE IS LINKED
========================= */
// Make sure $employee_id is already set from your payload or debug GET
$employee_id = $employee_id ?? $_GET['employee_id'] ?? null;

if (!$employee_id) {
    echo json_encode([
        "type" => 4,
        "data" => ["content" => "❌ Employee ID is missing."]
    ]);
    exit;
}

// Check the database
$stmt = $conn->prepare("SELECT discord_id FROM employee_discord WHERE employee_id=?");
$stmt->bind_param("s", $employee_id);
$stmt->execute();
$result = $stmt->get_result();
$discord_data = $result->fetch_assoc();
$stmt->close();

// Is the employee linked?
$connected = !empty($discord_data['discord_id']); // true if linked

if (!$connected) {
    echo json_encode([
        "type" => 4,
        "data" => ["content" => "❌ Discord not linked to employee."]
    ]);
    exit;
}

// Optional: store discord_id for later use
$discord_id = $discord_data['discord_id'];

/* =========================
   LOOKUP REQUEST TYPE
========================= */
$stmt = $conn->prepare("SELECT type_id FROM request_types WHERE type_name=?");
$stmt->bind_param("s", $request_type);
$stmt->execute();
$type = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$type) {
    echo json_encode([
        "type" => 4,
        "data" => ["content" => "❌ Invalid request type."]
    ]);
    exit;
}

$request_type_id = $type['type_id'];

/* =========================
   PENDING STATUS
========================= */
$status_id = $conn
    ->query("SELECT status_id FROM request_statuses WHERE status_name='pending'")
    ->fetch_assoc()['status_id'] ?? null;

if (!$status_id) {
    echo json_encode([
        "type" => 4,
        "data" => ["content" => "❌ Request status not found."]
    ]);
    exit;
}

/* =========================
   LOOKUP SHIFT (OPTIONAL)
========================= */
$shift_id = null;
if ($shift_code) {
    $stmt = $conn->prepare("SELECT shift_id FROM shifts WHERE shift_code=?");
    $stmt->bind_param("s", $shift_code);
    $stmt->execute();
    $shift = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $shift_id = $shift['shift_id'] ?? null;
}

/* =========================
   INSERT SHIFT REQUEST
========================= */
$request_id = bin2hex(random_bytes(16));
$stmt = $conn->prepare("
    INSERT INTO employee_shift_requests
    (request_id, employee_id, shift_id, request_date, request_type_id, status_id, notes, created_at, updated_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
");
$stmt->bind_param(
    "sssssss",
    $request_id,
    $employee_id,
    $shift_id,
    $request_date,
    $request_type_id,
    $status_id,
    $notes
);

if ($stmt->execute()) {
    $response_msg = "✅ Shift request submitted for **$request_date** (Pending approval)";
} else {
    $response_msg = "❌ Failed to submit request: " . $stmt->error;
}
$stmt->close();

/* =========================
   RESPOND TO DISCORD
========================= */
echo json_encode([
    "type" => 4,
    "data" => ["content" => $response_msg]
]);

function sendDiscordDM($botToken, $discordId, $message) {
    // 1️⃣ Create DM channel
    $ch = curl_init("https://discord.com/api/v10/users/@me/channels");
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bot $botToken",
        "Content-Type: application/json"
    ]);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(["recipient_id" => $discordId]));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $res = curl_exec($ch);
    $data = json_decode($res, true);
    curl_close($ch);

    $channelId = $data['id'] ?? null;
    if (!$channelId) return false;

    // 2️⃣ Send message
    $ch = curl_init("https://discord.com/api/v10/channels/$channelId/messages");
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bot $botToken",
        "Content-Type: application/json"
    ]);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(["content" => $message]));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_exec($ch);
    curl_close($ch);
    return true;
}
sendDiscordDM(
    $botToken,
    $discord_id,
    "Your shift request for $request_date has been submitted and is pending approval."
);