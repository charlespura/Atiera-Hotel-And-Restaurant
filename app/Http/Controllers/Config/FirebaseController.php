<?php
require_once dirname(__DIR__, 4) . '/bootstrap/paths.php';

// Load .env
// Load .env variables
function loadEnv($path) {
    if (!file_exists($path)) return;
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if (!$line || strpos($line, '#') === 0) continue;

        if (strpos($line, '=') !== false) {
            list($name, $value) = explode('=', $line, 2);
            $value = trim($value);
            // Remove surrounding quotes if present
            $value = preg_replace('/^["\'](.*)["\']$/', '$1', $value);
            putenv(trim($name) . "=" . $value);
            $_ENV[trim($name)] = $value; // Optional: for $_ENV access
        }
    }
}
loadEnv(APP_ROOT . '/../.env');

// Send safe config to frontend
header("Content-Type: application/json");
echo json_encode([
    "apiKey" => getenv("FIREBASE_API_KEY"),
    "authDomain" => getenv("FIREBASE_AUTH_DOMAIN"),
    "projectId" => getenv("FIREBASE_PROJECT_ID"),
    "storageBucket" => getenv("FIREBASE_STORAGE_BUCKET"),
    "messagingSenderId" => getenv("FIREBASE_MESSAGING_SENDER_ID"),
    "appId" => getenv("FIREBASE_APP_ID"),
    "measurementId" => getenv("FIREBASE_MEASUREMENT_ID")
]);
