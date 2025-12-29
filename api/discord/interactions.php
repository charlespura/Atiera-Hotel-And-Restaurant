<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
header('Content-Type: application/json');

if (session_status() === PHP_SESSION_NONE) session_start();
include __DIR__ . '/../../dbconnection/mainDb.php';

// Load .env
function loadEnv($path) {
    if (!file_exists($path)) return;
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) continue;
        [$name, $value] = explode('=', $line, 2);
        $_ENV[trim($name)] = trim($value, "\"'");
        putenv("$name=" . $_ENV[trim($name)]);
    }
}

$envPath = (strpos($_SERVER['HTTP_HOST'] ?? '', 'localhost') !== false)
    ? __DIR__ . '/../../.env'
    : __DIR__ . '/../../../.env';
loadEnv($envPath);

$publicKey = getenv('DISCORD_PUBLIC_KEY');
$botToken  = getenv('DISCORD_BOT_TOKEN');

// Get raw body & headers
$body = file_get_contents('php://input');
$headers = getallheaders();
$signature = $headers['X-Signature-Ed25519'] ?? '';
$timestamp = $headers['X-Signature-Timestamp'] ?? '';

// Debug bypass
$debug = $_GET['debug'] ?? 0;
if (!$debug) {
    if (!$signature || !$timestamp || !$publicKey) {
        http_response_code(401);
        echo json_encode(['error'=>'Missing signature']);
        exit;
    }
    if (!sodium_crypto_sign_verify_detached(
        hex2bin($signature),
        $timestamp.$body,
        hex2bin($publicKey)
    )) {
        http_response_code(401);
        echo json_encode(['error'=>'Invalid signature']);
        exit;
    }
}

// Decode payload
$payload = json_decode($body, true);
if (!$payload && $debug) {
    $payload = [
        'type' => 2,
        'member' => ['user'=>['id'=>$_GET['discord_id'] ?? '0']],
        'data' => ['options'=>[
            ['name'=>'date','value'=>$_GET['date']??date('Y-m-d')],
            ['name'=>'type','value'=>$_GET['type']??'day_off'],
            ['name'=>'shift','value'=>$_GET['shift']??null],
            ['name'=>'notes','value'=>$_GET['notes']??'Test shift']
        ]]
    ];
}

if (!$payload) {
    echo json_encode(['error'=>'Invalid JSON']); exit;
}

// Handle ping
if (($payload['type'] ?? 0) === 1) {
    echo json_encode(['type'=>1]); exit;
}

// Extract Discord ID
$discord_id = strval($payload['member']['user']['id'] ?? $payload['user']['id'] ?? ($_GET['discord_id']??null));
if (!$discord_id) {
    echo json_encode(["type"=>4,"data"=>["content"=>"❌ Discord ID missing"]]); exit;
}

// Forward to requestshift.php
$_GET['discord_id'] = $discord_id;
$_GET['date']       = $payload['data']['options'][0]['value'] ?? date('Y-m-d');
$_GET['type']       = $payload['data']['options'][1]['value'] ?? 'day_off';
$_GET['shift']      = $payload['data']['options'][2]['value'] ?? null;
$_GET['notes']      = $payload['data']['options'][3]['value'] ?? '';

include __DIR__.'/requestshift.php';
