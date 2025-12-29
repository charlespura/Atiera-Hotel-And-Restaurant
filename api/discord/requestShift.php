<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
header('Content-Type: application/json');

if (session_status() === PHP_SESSION_NONE) session_start();


include __DIR__ . '/../../dbconnection/mainDb.php';
/* ---------------------------------------
   LOAD .env FILE FUNCTION
---------------------------------------- */
if (!function_exists('loadEnv')) {
    function loadEnv($path) {
        if (!file_exists($path)) return;

        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) continue;

            // Split only at the first '='
            [$name, $value] = explode('=', $line, 2);
            $value = trim($value, "\"'"); // Remove quotes if present

            // Set environment variable
            putenv("$name=$value");
            $_ENV[$name] = $value;
        }
    }
}

// Automatically detect environment and load .env
$envPath = (strpos($_SERVER['HTTP_HOST'] ?? '', 'localhost') !== false)
    ? __DIR__ . '/../../.env'       // local
    : __DIR__ . '/../../../.env';   // online

loadEnv($envPath);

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
   DECODE PAYLOAD
========================= */
$payload = json_decode($body, true);

// Debug mode: populate payload manually
if (!$payload && $debug) {
    $payload = [
        'type' => 2,
        'member' => ['user' => ['id' => $_GET['discord_id'] ?? '0']],
        'data' => [
            'options' => [
                ['name'=>'date','value'=>$_GET['date']??date('Y-m-d')],
                ['name'=>'type','value'=>$_GET['type']??'day_off'],
                ['name'=>'shift','value'=>$_GET['shift']??null],
                ['name'=>'notes','value'=>$_GET['notes']??'Test shift']
            ]
        ]
    ];
}

if (!$payload) {
    echo json_encode(['error'=>'Invalid JSON']);
    exit;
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
$discord_id = strval($payload['member']['user']['id'] ?? null);
if (!$discord_id) {
    echo json_encode(["type"=>4,"data"=>["content"=>"❌ Discord ID is missing."]]);
    exit;
}

$options = $payload['data']['options'] ?? [];
$request_date = $options[0]['value'] ?? date('Y-m-d');
$request_type = $options[1]['value'] ?? 'day_off';
$shift_code   = $options[2]['value'] ?? null;
$notes        = $options[3]['value'] ?? '';
/* =========================
   LOOKUP EMPLOYEE
========================= */
// Ensure $discord_id is a string
$discord_id = strval($discord_id);

// Prepare query using string binding
$stmt = $conn->prepare("SELECT employee_id FROM employee_discord WHERE discord_id = ?");
$stmt->bind_param("s", $discord_id); // 's' for string
$stmt->execute();

// Get result
$result = $stmt->get_result();
$emp = $result->fetch_assoc();
$stmt->close();

// Check if employee is linked
if (!$emp) {
    echo json_encode([
        "type" => 4,
        "data" => ["content" => "❌ Discord not linked to any employee. Please link your Discord first."]
    ]);
    exit;
}

// Store employee_id for further use
$employee_id = $emp['employee_id'];


/* =========================
   LOOKUP REQUEST TYPE
========================= */
$stmt = $conn->prepare("SELECT type_id FROM request_types WHERE type_name=?");
$stmt->bind_param("s", $request_type);
$stmt->execute();
$type = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$type) {
    echo json_encode(["type"=>4,"data"=>["content"=>"❌ Invalid request type."]]);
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
    echo json_encode(["type"=>4,"data"=>["content"=>"❌ Pending status not found."]]);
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
$response_msg = $stmt->execute()
    ? "✅ Shift request submitted for **$request_date** (Pending approval)"
    : "❌ Failed to submit request: " . $stmt->error;
$stmt->close();

/* =========================
   RESPOND TO DISCORD
========================= */
echo json_encode(["type"=>4,"data"=>["content"=>$response_msg]]);

/* =========================
   SEND DISCORD DM
========================= */
function sendDiscordDM($botToken, $discordId, $message) {
    $ch = curl_init("https://discord.com/api/v10/users/@me/channels");
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bot $botToken","Content-Type: application/json"]);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(["recipient_id"=>$discordId]));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $res = curl_exec($ch);
    curl_close($ch);

    $data = json_decode($res,true);
    $channelId = $data['id'] ?? null;
    if (!$channelId) return false;

    $ch = curl_init("https://discord.com/api/v10/channels/$channelId/messages");
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bot $botToken","Content-Type: application/json"]);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(["content"=>$message]));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_exec($ch);
    curl_close($ch);
    return true;
}

sendDiscordDM($botToken, $discord_id, "Your shift request for $request_date has been submitted and is pending approval.");
