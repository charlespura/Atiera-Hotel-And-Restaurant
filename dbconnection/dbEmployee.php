
<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
?>
<?php
// dbShift.php

$host = "localhost";      // Database host
$user = "hratier2";           // Your MySQL username hratier2
$pass = "REMOVED_DB_PASSWORD";               // Your MySQL password ily
$db   = "hr3_employeedbhr3"; // Database name

// Create connection
$conn = new mysqli($host, $user, $pass, $db);

// Check connection
if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

// Optional: set charset to avoid encoding issues
$conn->set_charset("utf8mb4");
?>
