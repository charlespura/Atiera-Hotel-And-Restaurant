<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Detect environment using strpos for flexibility
if (strpos($_SERVER['SERVER_NAME'], 'localhost') !== false || 
    strpos($_SERVER['SERVER_NAME'], '127.0.0.1') !== false) {
    
    // Localhost settings
    $host = "localhost";
    $user = "root";
    $pass = "";
    $db   = "hr3_maindbhr3";
    
} else {
    // Live server settings
    $host = "localhost"; // usually remains localhost even on server
    $user = "hratier2";
    $pass = "REMOVED_DB_PASSWORD"; // REMOVED_DB_PASSWORD
    $db   = "hr3_maindbhr3";
}

// Create connection
$conn = new mysqli($host, $user, $pass, $db);

// Check connection
if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

// Optional: set charset to avoid encoding issues
$conn->set_charset("utf8mb4");
?>
