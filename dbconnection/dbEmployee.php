<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Detect environment (localhost + LAN IP)
$localHosts = ['localhost', '127.0.0.1', '192.168.100.3'];

if (in_array($_SERVER['HTTP_HOST'], $localHosts)) {
    // Local / XAMPP / LAN settings
    $host = "localhost";
    $user = "root";
    $pass = "";
    $db   = "hr3_employeedbhr3";
} else {
    // Live server settings
    $host = "localhost"; // usually still localhost on hosting
    $user = "hratier2";
    $pass = "REMOVED_DB_PASSWORD";
    $db   = "hr3_employeedbhr3";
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
