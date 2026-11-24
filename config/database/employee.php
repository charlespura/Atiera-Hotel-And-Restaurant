<?php
/**
 * EMPLOYEE DATABASE — the ONLY place that decides the employee database connection.
 * Every other file (system health, legacy SSO helpers...) reads its settings from here.
 * The host, user, password and name live in .env, never in this file:
 *   APP_ENV=local  -> LOCAL_EMP_DB_HOST / _USER / _PASS / _NAME
 *   anything else  -> PROD_EMP_DB_HOST  / _USER / _PASS / _NAME
 *
 * Usage:
 *   include 'config/database/employee.php';   // connects and sets $conn (same as before)
 *
 *   // Settings only, no connection (call from inside a function):
 *   $hr3DbConfigOnly = true;
 *   $config = require 'config/database/employee.php';  // ['host' => ..., 'user' => ..., 'pass' => ..., 'db' => ...]
 */
require_once dirname(__DIR__, 2) . '/app/Support/env.php';

$hr3DbPrefix = hr3_is_local_env() ? 'LOCAL_EMP_DB_' : 'PROD_EMP_DB_';
$host = hr3_env($hr3DbPrefix . 'HOST', 'localhost');
$user = hr3_env($hr3DbPrefix . 'USER', '');
$pass = hr3_env($hr3DbPrefix . 'PASS', '');
$db   = hr3_env($hr3DbPrefix . 'NAME', 'hr3_employeedbhr3');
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
