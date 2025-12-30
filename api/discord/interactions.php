<?php
/**
 * Discord Interactions Endpoint
 * Handles slash commands and verifies signatures
 */

error_reporting(E_ALL);
header('Content-Type: application/json');

if (session_status() === PHP_SESSION_NONE) session_start();

include __DIR__ . '/../../dbconnection/mainDb.php';

/* =========================
   1. LOAD .ENV
========================= */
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

/* =========================
   2. DEBUG FLAG
========================= */
$debug = $_GET['debug'] ?? 0;
$debugOutput = [];

/* =========================
   3. GET PUBLIC KEY
========================= */
$publicKey = getenv('DISCORD_PUBLIC_KEY');
if (!$publicKey) {
    if ($debug) $debugOutput[] = "❌ DISCORD_PUBLIC_KEY not found";
    http_response_code(500);
    echo json_encode(['error' => 'Public key not found', 'debug'=>$debugOutput]);
    exit;
}
if ($debug) $debugOutput[] = "✅ DISCORD_PUBLIC_KEY loaded";

/* =========================
   4. READ RAW BODY
========================= */
$body = file_get_contents('php://input');
$payload = json_decode($body, true);
if ($debug) $debugOutput[] = "✅ Raw body read";

/* =========================
   5. HANDLE PING BEFORE SIGNATURE
========================= */
if (isset($payload['type']) && $payload['type'] === 1) {
    if ($debug) $debugOutput[] = "⚡ PING received";
    echo json_encode(['type'=>1, 'debug'=>$debug ? $debugOutput : null]);
    exit;
}

/* =========================
   6. VERIFY SIGNATURE FOR COMMANDS ONLY
========================= */
$headers   = getallheaders();
$signature = $headers['X-Signature-Ed25519'] ?? '';
$timestamp = $headers['X-Signature-Timestamp'] ?? '';

if (!$signature || !$timestamp) {
    http_response_code(401);
    echo json_encode(['error' => 'Missing signature', 'debug'=>$debugOutput]);
    exit;
}

if (!sodium_crypto_sign_verify_detached(
    hex2bin($signature),
    $timestamp.$body,
    hex2bin($publicKey)
)) {
    http_response_code(401);
    echo json_encode(['error' => 'Invalid signature', 'debug'=>$debugOutput]);
    exit;
}

if ($debug) $debugOutput[] = "✅ Signature verified";

/* =========================
   7. HANDLE SLASH COMMANDS
========================= */
if (($payload['type'] ?? 0) === 2) {

    // Extract Discord user ID
    $discord_id = $payload['member']['user']['id']
        ?? $payload['user']['id']
        ?? null;

    if (!$discord_id) {
        echo json_encode([
            "type" => 4,
            "data" => ["content" => "❌ Discord ID missing", "flags"=>64]
        ]);
        exit;
    }

    // Extract options safely
    $options = [];
    foreach ($payload['data']['options'] ?? [] as $opt) {
        $options[$opt['name']] = $opt['value'];
    }

    // Forward to requestShift.php via $_GET
    $_GET['discord_id'] = $discord_id;
    $_GET['date']       = $options['date']  ?? date('Y-m-d');
    $_GET['type']       = $options['type']  ?? 'day_off';
    $_GET['shift']      = $options['shift'] ?? null;
    $_GET['notes']      = $options['notes'] ?? '';

    // Capture requestShift output
    ob_start();
    include __DIR__ . '/requestShift.php';
    $result = ob_get_clean();

    $res = json_decode($result, true);
    $msg = $res['message'] ?? 'Request submitted';

    echo json_encode([
        "type" => 4,
        "data" => [
            "content" => "✅ $msg",
            "flags" => 64, // EPHEMERAL
            "debug" => $debug ? $debugOutput : null
        ]
    ]);
    exit;
}

/* =========================
   8. FALLBACK
========================= */
echo json_encode([
    'error' => 'Unhandled interaction type',
    'debug' => $debug ? $debugOutput : null
]);
exit;
