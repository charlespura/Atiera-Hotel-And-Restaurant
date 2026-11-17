<?php
/**
 * EMPLOYEE DATABASE — the ONLY place to set the employee database host, user, password and name.
 * Every other file (system health, legacy SSO helpers...) reads its settings from here.
 *
 * Usage:
 *   include 'config/database/employee.php';   // connects and sets $conn (same as before)
 *
 *   // Settings only, no connection (call from inside a function):
 *   $hr3DbConfigOnly = true;
 *   $config = require 'config/database/employee.php';  // ['host' => ..., 'user' => ..., 'pass' => ..., 'db' => ...]
 */

// Detect environment (localhost + LAN IP). Any port (e.g. localhost:8080 under Docker) is ignored.
if (in_array(
    preg_replace('/:\d+$/', '', strtolower($_SERVER['HTTP_HOST'] ?? '')),
    ['localhost', '127.0.0.1', '192.168.100.3'],
    true
)) {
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
