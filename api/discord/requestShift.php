<?php
/*************************************************
 * Discord Shift Request API (PHP ONLY)
 *************************************************/

error_reporting(E_ALL);
ini_set('display_errors', 0);
header('Content-Type: application/json');

// =========================
// Load .env file
// =========================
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

// Detect environment
$host = $_SERVER['HTTP_HOST'] ?? php_uname('n');
if (in_array($host, ['localhost', '127.0.0.1'])) {
    loadEnv(__DIR__ . '/../../.env');
} else {
    loadEnv(__DIR__ . '/../.env');
}

// =========================
// DB Connection
// =========================
include __DIR__ . '/../dbconnection/mainDb.php';

// =========================
// Discord Signature Verification
// =========================
// $headers = getallheaders();
// $signature = $headers['X-Signature-Ed25519'] ?? '';
// $timestamp = $headers['X-Signature-Timestamp'] ?? '';
// $rawBody   = file_get_contents('php://input');
// $publicKey = getenv('DISCORD_PUBLIC_KEY');

// if (!$signature || !$timestamp || !$publicKey) {
//     http_response_code(401);
//     echo json_encode(["error" => "Missing Discord signature headers"]);
//     exit;
// }

// if (!sodium_crypto_sign_verify_detached(
//     hex2bin($signature),
//     $timestamp . $rawBody,
//     hex2bin($publicKey)
// )) {
//     http_response_code(401);
//     echo json_encode(["error" => "Invalid Discord signature"]);
//     exit;
// }

// =========================
// Parse payload
// =========================
$payload = json_decode($rawBody, true);
if (!$payload) {
    echo json_encode([
        "type" => 4,
        "data" => ["content" => "❌ Invalid JSON payload."]
    ]);
    exit;
}

// Respond to PING
if (($payload['type'] ?? 0) === 1) {
    echo json_encode(["type" => 1]);
    exit;
}

// =========================
// Extract data
// =========================
$data = $payload['data'] ?? [];
$discord_id = $payload['member']['user']['id'] ?? null;

if (!$discord_id) {
    echo json_encode([
        "type" => 4,
        "data" => ["content" => "❌ Unable to identify Discord user."]
    ]);
    exit;
}

// Extract options
$options = [];
foreach ($data['options'] ?? [] as $opt) {
    $options[$opt['name']] = $opt['value'];
}

$request_date = $options['date'] ?? '';
$request_type_input = $options['type'] ?? '';
$shift_code = $options['shift'] ?? null;
$notes = trim($options['notes'] ?? '');

// Normalize request_type (e.g., "Day Off" -> "day_off")
$request_type = strtolower(str_replace(' ', '_', $request_type_input));

// Basic validation
if (!$request_date || !$request_type) {
    echo json_encode([
        "type" => 4,
        "data" => ["content" => "❌ Date and request type are required."]
    ]);
    exit;
}

// =========================
// Lookup employee
// =========================
$stmt = $conn->prepare("SELECT employee_id FROM employee_discord WHERE discord_id=?");
$stmt->bind_param("s", $discord_id);
$stmt->execute();
$emp = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$emp) {
    echo json_encode([
        "type" => 4,
        "data" => ["content" => "❌ Your Discord is not linked to an employee account. Please link first."]
    ]);
    exit;
}

$employee_id = $emp['employee_id'];

// =========================
// Lookup request_type_id
// =========================
$stmt = $conn->prepare("SELECT type_id FROM request_types WHERE type_name=?");
$stmt->bind_param("s", $request_type);
$stmt->execute();
$type = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$type) {
    echo json_encode([
        "type" => 4,
        "data" => ["content" => "❌ Invalid request type: $request_type_input"]
    ]);
    exit;
}

$request_type_id = $type['type_id'];

// =========================
// Get pending status
// =========================
$statusRow = $conn->query("SELECT status_id FROM request_statuses WHERE status_name='pending'")->fetch_assoc();
$status_id = $statusRow['status_id'] ?? null;

if (!$status_id) {
    echo json_encode([
        "type" => 4,
        "data" => ["content" => "❌ Request status not configured."]
    ]);
    exit;
}

// =========================
// Get shift_id if provided
// =========================
$shift_id = null;
if ($shift_code) {
    $stmt = $conn->prepare("SELECT shift_id FROM shifts WHERE shift_code=?");
    $stmt->bind_param("s", $shift_code);
    $stmt->execute();
    $shift = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $shift_id = $shift['shift_id'] ?? null;
}

// =========================
// Insert shift request
// =========================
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
    $response_msg = "✅ **Shift request submitted!**\n📅 Date: **$request_date**\n📌 Type: **$request_type_input**\n⏳ Status: **Pending approval**";
} else {
    $response_msg = "❌ Failed to submit request: " . $stmt->error;
}
$stmt->close();

// =========================
// Respond to Discord
// =========================
echo json_encode([
    "type" => 4,
    "data" => ["content" => $response_msg]
]);
