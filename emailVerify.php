<?php
session_start();

/**
 * LOAD ENV
 */
function loadEnv($path) {
    if (!file_exists($path)) return;
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if (!$line || strpos($line, '#') === 0) continue;

        if (strpos($line, '=') !== false) {
            list($name, $value) = explode('=', $line, 2);
            $value = trim($value);
            $value = preg_replace('/^["\'](.*)["\']$/', '$1', $value);
            putenv(trim($name) . "=" . $value);
            $_ENV[trim($name)] = $value;
        }
    }
}

// Load .env
loadEnv(__DIR__ . '/.env');

/**
 * DB CONNECTION
 */
require_once __DIR__ . '/dbconnection/mainDb.php';
$mainConn = $conn;

/**
 * FIREBASE CONFIG
 */
$apiKey = getenv('FIREBASE_API_KEY');
if (!$apiKey) die('Firebase API key not set');

/**
 * AUTH CHECK
 */
if (!isset($_SESSION['user_id'])) {
    header("Location: /public_html/logout.php");
    exit;
}

$userId = $_SESSION['user_id'];

/**
 * FETCH USER DATA
 */
$stmt = $mainConn->prepare("
    SELECT email, firebase_uid, is_verified 
    FROM users 
    WHERE user_id = ?
    LIMIT 1
");
$stmt->bind_param("s", $userId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header("Location: /public_html/logout.php");
    exit;
}

$user = $result->fetch_assoc();

/**
 * IF ALREADY VERIFIED → ALLOW ACCESS
 */
if ((int)$user['is_verified'] === 1) {
    return;
}

/**
 * REQUIRE FIREBASE UID
 */
$firebaseUid = $user['firebase_uid'] ?? null;
if (!$firebaseUid) {
    // No Firebase UID → logout
    header("Location: /public_html/logout.php");
    exit;
}

/**
 * CHECK EMAIL VERIFICATION VIA FIREBASE REST API
 */
$emailVerified = checkFirebaseEmailVerified($firebaseUid, $apiKey);

if (!$emailVerified) {
    // Email not verified → send verification email
    sendFirebaseVerificationEmail($firebaseUid, $apiKey);

    // Redirect to a notice page instead of logging out
    header("Location: /public_html/verifyNotice.php");
    exit;
}

/**
 * FUNCTIONS
 */
function checkFirebaseEmailVerified($uid, $apiKey)
{
    // Firebase REST lookup requires idToken; if you store idToken in session use that
    $idToken = $_SESSION['firebase_id_token'] ?? null;
    if (!$idToken) return false;

    $url = "https://identitytoolkit.googleapis.com/v1/accounts:lookup?key={$apiKey}";
    $payload = json_encode(["idToken" => $idToken]);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ["Content-Type: application/json"],
        CURLOPT_POSTFIELDS => $payload
    ]);

    $response = curl_exec($ch);
    curl_close($ch);

    $data = json_decode($response, true);

    // Optional debug
    file_put_contents(__DIR__ . '/firebase_lookup.log', $response . PHP_EOL, FILE_APPEND);

    return $data['users'][0]['emailVerified'] ?? false;
}

function sendFirebaseVerificationEmail($uid, $apiKey)
{
    $idToken = $_SESSION['firebase_id_token'] ?? null;
    if (!$idToken) return;

    $url = "https://identitytoolkit.googleapis.com/v1/accounts:sendOobCode?key={$apiKey}";
    $payload = json_encode([
        "requestType" => "VERIFY_EMAIL",
        "idToken" => $idToken
    ]);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ["Content-Type: application/json"],
        CURLOPT_POSTFIELDS => $payload
    ]);

    $response = curl_exec($ch);
    curl_close($ch);

    // Log response for debugging
    file_put_contents(__DIR__ . '/firebase_verify.log', $response . PHP_EOL, FILE_APPEND);
}
