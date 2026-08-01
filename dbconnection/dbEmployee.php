<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

// Local XAMPP
$localAutoload = __DIR__ . '/../vendor/autoload.php';

// Production Hosting
$prodAutoload = __DIR__ . '/../../vendor/autoload.php';

if (file_exists($localAutoload)) {
    require_once $localAutoload;
} elseif (file_exists($prodAutoload)) {
    require_once $prodAutoload;
} else {
    die('vendor/autoload.php not found.');
}

// Load .env from correct path (public_html/ directory)
$dotenv = Dotenv\Dotenv::createImmutable(dirname(__DIR__, 2));
$dotenv->safeLoad();

// Detect environment
$localHosts = ['localhost', '127.0.0.1', '192.168.100.3'];
$isLocal = in_array($_SERVER['HTTP_HOST'] ?? '', $localHosts);
$prefix = $isLocal ? 'LOCAL' : 'PROD';

// Connect to Employee Database
$conn = new mysqli(
    $_ENV["{$prefix}_EMP_DB_HOST"] ?? '',
    $_ENV["{$prefix}_EMP_DB_USER"] ?? '',
    $_ENV["{$prefix}_EMP_DB_PASS"] ?? '',
    $_ENV["{$prefix}_EMP_DB_NAME"] ?? ''
);

if ($conn->connect_error) {
    die("Employee Database connection failed: " . $conn->connect_error);
}

$conn->set_charset('utf8mb4');

// Optional: Uncomment to verify connection
// echo "Employee DB connected successfully!";
?>