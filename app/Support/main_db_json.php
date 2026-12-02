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
    // Credentials live in config/database/connection.php — change them there, not here.
    $hr3DbConfigOnly = true;
    $config = require dirname(__DIR__, 2) . '/config/database/connection.php';

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $conn = new mysqli($config['host'], $config['user'], $config['pass'], $config['db']);
    $conn->set_charset("utf8mb4");
    return $conn;
}

