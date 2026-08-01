<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/../vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(dirname(__DIR__));
$dotenv->load();

$localHosts = ['localhost', '127.0.0.1', '192.168.100.3'];

$isLocal = in_array($_SERVER['HTTP_HOST'] ?? '', $localHosts);

$prefix = $isLocal ? 'LOCAL' : 'PROD';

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