<?php
/**
 * Safe main DB connection for JSON endpoints.
 * - Never `die()` (so callers can return JSON)
 * - Suppresses PHP output that would break JSON responses
 */

error_reporting(E_ALL);
ini_set('display_errors', 0);

function hr3_main_db_connect(): mysqli
{
    $serverName = $_SERVER['SERVER_NAME'] ?? '';

    $isLocal =
        str_contains($serverName, 'localhost') ||
        str_contains($serverName, '127.0.0.1') ||
        str_contains($serverName, '192.168.100.3');

    if ($isLocal) {
        $host = "localhost";
        $user = "root";
        $pass = "";
        $db   = "hr3_maindbhr3";
    } else {
        $host = "localhost";
        $user = "hratier2";
        $pass = "REMOVED_DB_PASSWORD";
        $db   = "hr3_maindbhr3";
    }

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $conn = new mysqli($host, $user, $pass, $db);
    $conn->set_charset("utf8mb4");
    return $conn;
}

