<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

// Autoload path detection
$localAutoload = __DIR__ . '/../vendor/autoload.php';
$prodAutoload  = __DIR__ . '/../../vendor/autoload.php';

if (file_exists($localAutoload)) {
    require_once $localAutoload;
} elseif (file_exists($prodAutoload)) {
    require_once $prodAutoload;
} else {
    die('vendor/autoload.php not found.');
}

// .env path detection
$envPath = file_exists(dirname(__DIR__) . '/.env')
    ? dirname(__DIR__)
    : dirname(__DIR__, 2);

$dotenv = Dotenv\Dotenv::createImmutable($envPath);
$dotenv->safeLoad();

// Environment detection
$localHosts = ['localhost', '127.0.0.1', '192.168.100.3'];

$isLocal = in_array($_SERVER['HTTP_HOST'] ?? '', $localHosts);

$prefix = $isLocal ? 'LOCAL' : 'PROD';

// Database connection
$conn = new mysqli(
    $_ENV["{$prefix}_MAIN_DB_HOST"],
    $_ENV["{$prefix}_MAIN_DB_USER"],
    $_ENV["{$prefix}_MAIN_DB_PASS"],
    $_ENV["{$prefix}_MAIN_DB_NAME"]
);

if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

$conn->set_charset('utf8mb4');