<?php
/*************************************************
 * Discord Shift Request API (PHP ONLY)
 * File: api/discord/requestShift.php
 *************************************************/

error_reporting(E_ALL);
ini_set('display_errors', 0);
header('Content-Type: application/json');

/* =========================
   LOAD ENV FUNCTION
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

/* =========================
   AUTO DETECT ENVIRONMENT
========================= */
$host = $_SERVER['HTTP_HOST'] ?? php_uname('n'); // fallback to machine name
if (in_array($host, ['localhost', '127.0.0.1'])) {
    // Local environment
    loadEnv(__DIR__ . '/../../.env');
} else {
    // Online / Production environment
    loadEnv(__DIR__ . '/../.env');
}

include __DIR__ . '/../dbconnection/mainDb.php';

/* =========================
   DISCORD SIGNATURE VERIFY
========================= */
$signature = $_SERVER['HTTP_X_SIGNATURE_ED25519'] ?? '';
$timestamp = $_SERVER['HTTP_X_SIGNATURE_TIMESTAMP'] ?? '';
$rawBody   = file_get_contents('php://input');
$publicKey = getenv('DISCORD_PUBLIC_KEY');

if (!$signature || !$timestamp || !$publicKey) {
    http_response_code(401);
    echo json_encode(["error" => "Missing Discord signature headers"]);
    exit;
}

if (!sodium_crypto_sign_verify_detached(
    hex2bin($signature),
    $timestamp . $rawBody,
    hex2bin($publicKey)
)) {
    http_response_code(401);
    echo json_encode(["error" => "Invalid Discord signature"]);
    exit;
}

/* =========================
   PARSE REQUEST
========================= */
$payload = json_decode($rawBody, true);

/* =========================
   DISCORD PING
========================= */
if ($payload['type'] === 1) {
    echo json_encode(["type" => 1]);
    exit;
}

/* =========================
   SLASH COMMAND DATA
========================= */
$data = $payload['data'];
$discord_id = $payload['member']['user']['id'] ?? null;

if (!$discord_id) {
    echo json_encode([
        "type" => 4,
        "data" => ["content" => "❌ Unable to identify Discord user."]
    ]);
    exit;
}

/* =========================
   EXTRACT OPTIONS
========================= */
$options = [];
foreach ($data['options'] ?? [] as $opt) {
    $options[$opt['name']] = $opt['value'];
}

$request_date = $options['date']  ?? '';
$request_type = $options['type']  ?? '';
$shift_code   = $options['shift'] ?? null;
$notes        = trim($options['notes'] ?? '');

/* =========================
   BASIC VALIDATION
========================= */
if (!$request_date || !$request_type) {
    echo json_encode([
        "type" => 4,
        "data" => ["content" => "❌ Date and request type are required."]
    ]);
    exit;
}

/* =========================
   FIND EMPLOYEE
========================= */
$stmt = $conn->prepare("
    SELECT employee_id 
    FROM employee_discord 
    WHERE discord_id = ?
");
$stmt->bind_param("s", $discord_id);
$stmt->execute();
$emp = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$emp) {
    echo json_encode([
        "type" => 4,
        "data" => ["content" => "❌ Your Discord is not linked to an employee account."]
    ]);
    exit;
}

$employee_id = $emp['employee_id'];

/* =========================
   REQUEST TYPE ID
========================= */
$stmt = $conn->prepare("
    SELECT type_id 
    FROM request_types 
    WHERE type_name = ?
");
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
$statusRow = $conn->query("
    SELECT status_id 
    FROM request_statuses 
    WHERE status_name = 'pending'
")->fetch_assoc();

$status_id = $statusRow['status_id'] ?? null;

if (!$status_id) {
    echo json_encode([
        "type" => 4,
        "data" => ["content" => "❌ Request status not configured."]
    ]);
    exit;
}

/* =========================
   SHIFT ID (OPTIONAL)
========================= */
$shift_id = null;
if ($shift_code) {
    $stmt = $conn->prepare("
        SELECT shift_id 
        FROM shifts 
        WHERE shift_code = ?
    ");
    $stmt->bind_param("s", $shift_code);
    $stmt->execute();
    $shift = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $shift_id = $shift['shift_id'] ?? null;
}

/* =========================
   INSERT REQUEST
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

$stmt->execute();
$stmt->close();

/* =========================
   DISCORD RESPONSE
========================= */
echo json_encode([
    "type" => 4,
    "data" => [
        "content" =>
            "✅ **Shift request submitted!**\n" .
            "📅 Date: **$request_date**\n" .
            "📌 Type: **$request_type**\n" .
            "⏳ Status: **Pending approval**"
    ]
]);
?>