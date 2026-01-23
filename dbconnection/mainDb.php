<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Detect local environment (localhost + LAN IP)
if (
    strpos($_SERVER['SERVER_NAME'], 'localhost') !== false ||
    strpos($_SERVER['SERVER_NAME'], '127.0.0.1') !== false ||
    strpos($_SERVER['SERVER_NAME'], '192.168.100.3') !== false
) {
    // Local / LAN settings
    $host = "localhost";
    $user = "root";
    $pass = "";
    $db   = "hr3_maindbhr3";
} else {
    // Live server settings
    $host = "localhost";
    $user = "hratier2";
    $pass = "REMOVED_DB_PASSWORD";
    $db   = "hr3_maindbhr3";
}

// Create connection
$conn = new mysqli($host, $user, $pass, $db);

// Check connection
if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

// Charset
$conn->set_charset("utf8mb4");
?>
