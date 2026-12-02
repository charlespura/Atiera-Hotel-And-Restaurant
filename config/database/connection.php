<?php
/**
 * THE DATABASE (atiera_db): every department's tables live in this one database.
 * This file is the ONLY database file: every page and helper gets its connection from here.
 * The host, user, password and name live in .env, never here:
 *   APP_ENV=local  -> LOCAL_DB_HOST / _USER / _PASS / _NAME
 *   anything else  -> PROD_DB_HOST  / _USER / _PASS / _NAME
 *
 * ONE connection per request: hr3_db() connects the first time it is called and hands the same
 * connection to every later caller (pages, header, helpers). Including this file again is cheap.
 *
 * Usage:
 *   include 'config/database/connection.php';   // pages: sets $conn (the shared connection)
 *
 *   // Helpers and functions (no $conn in scope):
 *   $hr3DbConfigOnly = true;
 *   require_once HR3_ROOT . '/config/database/connection.php';
 *   $db = hr3_db();                               // the shared connection
 *
 *   // Settings only: host, user, pass, db
 *   $hr3DbConfigOnly = true;
 *   $config = require 'config/database/connection.php';
 *
 * hr3_db_open() opens a SEPARATE connection with the same settings. Use it only where sharing would
 * be wrong: the audit log (must survive a page's rollback), backups (long unbuffered reads, other
 * database names) and the System Health connection test.
 */
require_once dirname(__DIR__, 2) . '/app/Support/env.php';

if (!function_exists('hr3_db')) {
    /** The shared connection. close() does nothing, so one page or helper cannot close it for everyone else. */
    final class Hr3SharedMysqli extends mysqli
    {
        #[\ReturnTypeWillChange]
        public function close()
        {
            return true;
        }
    }

    /** ['host' => ..., 'user' => ..., 'pass' => ..., 'db' => ...] from .env. */
    function hr3_db_settings(): array
    {
        $prefix = hr3_is_local_env() ? 'LOCAL_DB_' : 'PROD_DB_';
        return [
            'host' => hr3_env($prefix . 'HOST', 'localhost'),
            'user' => hr3_env($prefix . 'USER', ''),
            'pass' => hr3_env($prefix . 'PASS', ''),
            'db'   => hr3_env($prefix . 'NAME', 'atiera_db'),
        ];
    }

    /**
     * A new connection (utf8mb4, Philippine time). $database overrides the database name ('' = none).
     * Throws mysqli_sql_exception when the server cannot be reached.
     */
    function hr3_db_open(?string $database = null, bool $shared = false): mysqli
    {
        $settings = hr3_db_settings();
        $class = $shared ? Hr3SharedMysqli::class : mysqli::class;
        $connection = @new $class($settings['host'], $settings['user'], $settings['pass'], $database ?? $settings['db']);
        if ($connection->connect_errno) {
            throw new mysqli_sql_exception($connection->connect_error, $connection->connect_errno);
        }
        $connection->set_charset('utf8mb4');
        // Philippine time for NOW(), CURDATE() and the timestamps the database fills in, whatever the server's own
        // time zone is (a live host abroad would otherwise shift clock-ins, late minutes and overtime by hours).
        $connection->query("SET time_zone = '+08:00'");
        return $connection;
    }

    /** The one shared connection for this request. Throws mysqli_sql_exception when the server cannot be reached. */
    function hr3_db(): mysqli
    {
        static $connection = null;
        if ($connection !== null) {
            try {
                $connection->thread_id; // throws once mysqli_close() has really closed it
            } catch (Error $closed) {
                $connection = null;
            }
        }
        if ($connection === null) {
            $connection = hr3_db_open(null, true);
        }
        return $connection;
    }
}

$hr3DbSettings = hr3_db_settings();
if (!empty($hr3DbConfigOnly)) {
    return $hr3DbSettings;
}
// Older pages read these after including this file.
['host' => $host, 'user' => $user, 'pass' => $pass, 'db' => $db] = $hr3DbSettings;
unset($hr3DbSettings);

error_reporting(E_ALL);

try {
    $conn = hr3_db();
} catch (Throwable $hr3DbError) {
    error_log('Database connection failed (' . basename(__FILE__) . '): ' . $hr3DbError->getMessage());
    http_response_code(503);
    die(hr3_is_debug() ? 'Database connection failed: ' . $hr3DbError->getMessage() : 'The system is temporarily unavailable. Please try again later.');
}
