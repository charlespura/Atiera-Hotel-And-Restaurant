<?php
/**
 * Discord Interactions Endpoint
 * MUST respond to PING before doing anything else
 */

/* =========================
   1. BASIC HEADERS (NO ERRORS)
========================= */
error_reporting(0);
ini_set('display_errors', 0);
header('Content-Type: application/json');

/* =========================
   2. READ RAW BODY ASAP
========================= */
$body = file_get_contents('php://input');
$payload = json_decode($body, true);

/* =========================
   3. DISCORD PING HANDSHAKE
========================= */
if (isset($payload['type']) && $payload['type'] === 1) {
    echo json_encode(['type' => 1]);
    exit;
}

/* =========================
   4. NOW SAFE TO CONTINUE
========================= */
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include __DIR__ . '/../../dbconnection/mainDb.php';

/* =========================
   5. LOAD .ENV
========================= */


// Load env (use your existing function)
function loadEnv($path) {
    if (!file_exists($path)) return;

    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) continue;

        [$name, $value] = explode('=', $line, 2);
        $value = trim($value, "\"'");

        if (getenv($name) === false) {
            putenv("$name=$value");
            $_ENV[$name] = $value;
        }
    }
}

$envPath = (strpos($_SERVER['HTTP_HOST'] ?? '', 'localhost') !== false)
    ? __DIR__ . '/../../.env'
    : __DIR__ . '/../../../.env';

loadEnv($envPath);

// =========================
// DISCORD KEY TEST
// =========================
$key = getenv('DISCORD_PUBLIC_KEY');

echo "<pre>";

if (!$key) {
    echo "❌ DISCORD_PUBLIC_KEY not found in environment\n";
    exit;
}

echo "✅ DISCORD_PUBLIC_KEY loaded\n";

// Check length
if (strlen($key) !== 64) {
    echo "❌ Invalid length: " . strlen($key) . " (expected 64)\n";
    exit;
}

// Check hex format
if (!ctype_xdigit($key)) {
    echo "❌ Key is not valid hex\n";
    exit;
}

echo "✅ Key format looks valid\n";
echo "✅ Environment setup is correct\n";

echo "</pre>";
$publicKey = getenv('DISCORD_PUBLIC_KEY');
/* =========================
   6. VERIFY SIGNATURE
========================= */
$headers   = getallheaders();
$signature = $headers['X-Signature-Ed25519'] ?? '';
$timestamp = $headers['X-Signature-Timestamp'] ?? '';

if (!$signature || !$timestamp || !$publicKey) {
    http_response_code(401);
    echo json_encode(['error' => 'Missing signature']);
    exit;
}

if (!sodium_crypto_sign_verify_detached(
    hex2bin($signature),
    $timestamp . $body,
    hex2bin($publicKey)
)) {
    http_response_code(401);
    echo json_encode(['error' => 'Invalid signature']);
    exit;
}

/* =========================
   7. VALIDATE PAYLOAD
========================= */
if (!$payload || !isset($payload['type'])) {
    echo json_encode(['error' => 'Invalid payload']);
    exit;
}

/* =========================
   8. HANDLE SLASH COMMAND
========================= */
if ($payload['type'] === 2) {

    // Extract Discord user ID
    $discord_id = $payload['member']['user']['id']
        ?? $payload['user']['id']
        ?? null;

    if (!$discord_id) {
        echo json_encode([
            "type" => 4,
            "data" => ["content" => "❌ Discord ID missing"]
        ]);
        exit;
    }

    // Extract options safely by name
    $options = [];
    foreach ($payload['data']['options'] ?? [] as $opt) {
        $options[$opt['name']] = $opt['value'];
    }

    $_GET['discord_id'] = $discord_id;
    $_GET['date']  = $options['date']  ?? date('Y-m-d');
    $_GET['type']  = $options['type']  ?? 'day_off';
    $_GET['shift'] = $options['shift'] ?? null;
    $_GET['notes'] = $options['notes'] ?? '';

    // Capture requestShift.php output
    ob_start();
    include __DIR__ . '/requestShift.php';
    $result = ob_get_clean();

    $res = json_decode($result, true);
    $msg = $res['message'] ?? 'Request submitted';

    // REQUIRED Discord response
    echo json_encode([
        "type" => 4,
        "data" => [
            "content" => "✅ $msg",
            "flags" => 64 // EPHEMERAL
        ]
    ]);
    exit;
}

/* =========================
   9. FALLBACK
========================= */
echo json_encode(['error' => 'Unhandled interaction type']);
exit;
