<?php
/**
 * THE DATABASE (atiera_db): every department's tables live in this one database.
 * This file is the ONLY place that decides the database connection. Pages load it through
 * config/database/main.php or config/database/employee.php (older pages; both now mean the same
 * database). Always loaded with plain require, so it runs every time it is included.
 * The host, user, password and name live in .env, never here:
 *   APP_ENV=local  -> LOCAL_DB_HOST / _USER / _PASS / _NAME
 *   anything else  -> PROD_DB_HOST  / _USER / _PASS / _NAME
 *
 * Usage (through main.php or employee.php):
 *   include 'config/database/main.php';   // connects and sets $conn
 *
 *   // Settings only, no connection (call from inside a function):
 *   $hr3DbConfigOnly = true;
 *   $config = require 'config/database/main.php';  // ['host' => ..., 'user' => ..., 'pass' => ..., 'db' => ...]
 */
require_once dirname(__DIR__, 2) . '/app/Support/env.php';

$hr3DbPrefix = hr3_is_local_env() ? 'LOCAL_DB_' : 'PROD_DB_';
$host = hr3_env($hr3DbPrefix . 'HOST', 'localhost');
$user = hr3_env($hr3DbPrefix . 'USER', '');
$pass = hr3_env($hr3DbPrefix . 'PASS', '');
$db   = hr3_env($hr3DbPrefix . 'NAME', 'atiera_db');
unset($hr3DbPrefix);

if (!empty($hr3DbConfigOnly)) {
    return ['host' => $host, 'user' => $user, 'pass' => $pass, 'db' => $db];
}

error_reporting(E_ALL);

// Create connection
$conn = new mysqli($host, $user, $pass, $db);

// Check connection
if ($conn->connect_error) {
    error_log('Database connection failed (' . basename(__FILE__) . '): ' . $conn->connect_error);
    http_response_code(503);
    die(hr3_is_debug() ? 'Database connection failed: ' . $conn->connect_error : 'The system is temporarily unavailable. Please try again later.');
}

// Charset
$conn->set_charset("utf8mb4");
// Philippine time for NOW(), CURDATE() and the timestamps the database fills in, whatever the server's own
// time zone is (a live host abroad would otherwise shift clock-ins, late minutes and overtime by hours).
$conn->query("SET time_zone = '+08:00'");
