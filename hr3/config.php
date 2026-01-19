<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

$conn = new mysqli(
    "localhost",
    "hratier2",
    "REMOVED_DB_PASSWORD",
    "hr3_db"
);

if ($conn->connect_error) {
    die("HR3 DB connection failed: " . $conn->connect_error);
}
