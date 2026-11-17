<?php
/**
 * MAIN DATABASE — the ONLY place to set the main database host, user, password and name.
 * Every other file (heartbeats, system health, JSON endpoints...) reads its settings from here.
 *
 * Usage:
 *   include 'config/database/main.php';   // connects and sets $conn (same as before)
 *
 *   // Settings only, no connection (call from inside a function):
 *   $hr3DbConfigOnly = true;
 *   $config = require 'config/database/main.php';  // ['host' => ..., 'user' => ..., 'pass' => ..., 'db' => ...]
 */

// Detect local environment (localhost + LAN IP)
if (
    strpos($_SERVER['SERVER_NAME'] ?? '', 'localhost') !== false ||
    strpos($_SERVER['SERVER_NAME'] ?? '', '127.0.0.1') !== false ||
    strpos($_SERVER['SERVER_NAME'] ?? '', '192.168.100.3') !== false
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

if (!empty($hr3DbConfigOnly)) {
    return ['host' => $host, 'user' => $user, 'pass' => $pass, 'db' => $db];
}

error_reporting(E_ALL);
ini_set('display_errors', 1);

// Create connection
$conn = new mysqli($host, $user, $pass, $db);

// Check connection
if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

// Charset
$conn->set_charset("utf8mb4");
