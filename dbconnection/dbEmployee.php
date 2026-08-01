<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

// Local
$localAutoload = __DIR__ . '/../vendor/autoload.php';

// Production
$prodAutoload = __DIR__ . '/../../vendor/autoload.php';

if (file_exists($localAutoload)) {
    require_once $localAutoload;
} elseif (file_exists($prodAutoload)) {
    require_once $prodAutoload;
} else {
    die('vendor/autoload.php not found.');
}

$envPath = dirname(__DIR__);

echo "<pre>";
echo "HTTP_HOST: " . ($_SERVER['HTTP_HOST'] ?? 'NOT SET') . "\n";
echo "ENV PATH: " . $envPath . "\n\n";

$dotenv = Dotenv\Dotenv::createImmutable($envPath);
$dotenv->safeLoad();

$localHosts = ['localhost', '127.0.0.1', '192.168.100.3'];

$isLocal = in_array($_SERVER['HTTP_HOST'] ?? '', $localHosts);

echo "IS LOCAL: " . ($isLocal ? 'YES' : 'NO') . "\n";

$prefix = $isLocal ? 'LOCAL' : 'PROD';

echo "PREFIX: {$prefix}\n\n";

echo "{$prefix}_EMP_DB_HOST = ";
var_dump($_ENV["{$prefix}_EMP_DB_HOST"] ?? null);

echo "{$prefix}_EMP_DB_USER = ";
var_dump($_ENV["{$prefix}_EMP_DB_USER"] ?? null);

echo "{$prefix}_EMP_DB_NAME = ";
var_dump($_ENV["{$prefix}_EMP_DB_NAME"] ?? null);

echo "</pre>";

exit;