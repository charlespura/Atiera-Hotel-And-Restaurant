<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

$host = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'];
$host = preg_replace('/:\d+$/', '', strtolower($host)); // e.g. localhost:8080 under Docker

if ($host === 'localhost' || $host === '127.0.0.1') {
    // Localhost credentials
    $conn = new mysqli("localhost", "root", "", "super_admin_db");
} else {
    // Live/Server credentials
    $conn = new mysqli(
        "localhost",
        "hratier2",
        "REMOVED_DB_PASSWORD",
        "hr3_super_admin_db"
    );
}

if ($conn->connect_error) {
    die("DB Error: " . $conn->connect_error);
}
