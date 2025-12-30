<?php
/**
 * Discord Interactions Endpoint with .env support
 */

declare(strict_types=1);
error_reporting(0); // Suppress warnings/notices
header('Content-Type: application/json');

session_start();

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

// Adjust path for localhost vs production
$envPath = (strpos($_SERVER['HTTP_HOST'] ?? '', 'localhost') !== false)
    ? __DIR__ . '/../../.env'
    : __DIR__ . '/../../../.env';

loadEnv($envPath);

/* =========================
   2. CONNECT DATABASE
========================= */
include __DIR__ . '/../../dbconnection/mainDb.php';

/* =========================
   3. LOAD PUBLIC KEY
========================= */
$publicKey = getenv('DISCORD_PUBLIC_KEY');
if (!$publicKey) {
    http_response_code(500);
    echo json_encode(['error'=>'Public key not found']);
    exit;
}

/* =========================
   4. READ RAW BODY
========================= */
$body = file_get_contents('php://input');
$payload = json_decode($body, true);

/* =========================
   5. HANDLE PING (type=1)
========================= */
if (isset($payload['type']) && $payload['type'] === 1) {
    echo json_encode(['type'=>1]);
    exit;
}

/* =========================
   6. VERIFY SIGNATURE
========================= */
$headers   = getallheaders();
$signature = $headers['X-Signature-Ed25519'] ?? '';
$timestamp = $headers['X-Signature-Timestamp'] ?? '';

if (!$signature || !$timestamp) {
    http_response_code(401);
    echo json_encode(['error'=>'Missing signature']);
    exit;
}

$verified = sodium_crypto_sign_verify_detached(
    hex2bin($signature),
    $timestamp . $body,
    hex2bin($publicKey)
);

if (!$verified) {
    http_response_code(401);
    echo json_encode(['error'=>'Invalid signature']);
    exit;
}

/* =========================
   7. HANDLE SLASH COMMANDS (type=2)
========================= */
if (($payload['type'] ?? 0) === 2) {

    $discord_id = $payload['member']['user']['id'] ?? $payload['user']['id'] ?? null;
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

    // Forward to your shift request handler
    $_GET['discord_id'] = $discord_id;
    $_GET['date']       = $options['date']  ?? date('Y-m-d');
    $_GET['type']       = $options['type']  ?? 'day_off';
    $_GET['shift']      = $options['shift'] ?? null;
    $_GET['notes']      = $options['notes'] ?? '';

    ob_start();
    include __DIR__ . '/requestShift.php';
    $result = ob_get_clean();

    $res = json_decode($result, true);
    $msg = $res['message'] ?? 'Request submitted';

    echo json_encode([
        "type" => 4,
        "data" => [
            "content" => "✅ $msg",
            "flags" => 64 // EPHEMERAL message
        ]
    ]);
    exit;
}

/* =========================
   8. FALLBACK
========================= */
http_response_code(400);
echo json_encode(['error'=>'Unhandled interaction type']);
exit;
