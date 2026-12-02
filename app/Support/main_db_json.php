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
    // The one shared connection (config/database/connection.php). Throws instead of die(), so callers can return JSON.
    $hr3DbConfigOnly = true;
    require_once dirname(__DIR__, 2) . '/config/database/connection.php';
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    return hr3_db();
}

