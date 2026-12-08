<?php

/**
 * The database for every department (atiera_db). This file is the only place that reads the database settings from .env:
 *   APP_ENV=local  -> LOCAL_DB_HOST / _USER / _PASS / _NAME
 *   anything else  -> PROD_DB_HOST  / _USER / _PASS / _NAME
 *
 *   hr_db()                     the one shared mysqli connection of this request (opened on first use)
 *   hr_db_try()                 the same connection, or null if the database is down (for checks that carry on)
 *   hr_db_config()              the settings only (host, user, pass, db), for a separate connection on purpose
 *   hr_all($sql, [$a, $b])      every row, as associative arrays
 *   hr_one($sql, [...])         the first row, or null
 *   hr_val($sql, [...])         the first column of the first row, or null
 *   hr_exec($sql, [...])        INSERT / UPDATE / DELETE: the number of affected rows (hr_db()->insert_id for the new id)
 *   hr_q($sql, [...])           the executed prepared statement, for anything else
 *   hr_tx(function ($db) {...}) one transaction: committed, or rolled back and rethrown on any error
 *
 * Errors throw mysqli_sql_exception (MYSQLI_REPORT_STRICT): a failed query never returns false.
 * Every value goes through a prepared statement: ints bind as i, floats as d, bools as 0/1, the rest as s.
 * The connection is shared, so never close it: PHP closes it at the end of the request.
 *
 * Light on purpose (paths and .env only), so sign-in pages, JSON endpoints, cron jobs and CLI tools can load it
 * without the page shell in app/System/hr.php.
 */
require_once dirname(__DIR__, 2) . '/bootstrap/paths.php';
require_once __DIR__ . '/env.php';

/** The database settings from .env: ['host', 'user', 'pass', 'db']. */
function hr_db_config(): array
{
    $prefix = app_is_local_env() ? 'LOCAL_DB_' : 'PROD_DB_';
    return [
        'host' => app_env($prefix . 'HOST', 'localhost'),
        'user' => app_env($prefix . 'USER', ''),
        'pass' => app_env($prefix . 'PASS', ''),
        'db'   => app_env($prefix . 'NAME', 'atiera_db'),
    ];
}

/**
 * The shared connection. Throws mysqli_sql_exception when the database cannot be reached, so code that can carry on
 * without it catches that; if nothing catches it, the handler below answers 503 with a plain message.
 */
function hr_db(): mysqli
{
    static $db = null;
    if ($db instanceof mysqli) {
        return $db;
    }
    $config = hr_db_config();
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    try {
        $connection = new mysqli($config['host'], $config['user'], $config['pass'], $config['db']);
    } catch (mysqli_sql_exception $error) {
        $GLOBALS['hr3DbDown'] = $error;
        error_log('Database connection failed: ' . $error->getMessage());
        throw $error;
    }
    $connection->set_charset('utf8mb4');
    $connection->query("SET time_zone = '+08:00'"); // Philippine time, like PHP (Asia/Manila), on any server
    return $db = $connection;
}

/**
 * The shared connection, or null when the database cannot be reached. For checks that carry on without the
 * database, such as the session timeout setting and the page gate's permission load.
 */
function hr_db_try(): ?mysqli
{
    try {
        return hr_db();
    } catch (mysqli_sql_exception $error) {
        return null;
    }
}

/**
 * Nothing caught a failed connection: a browser gets 503 and a plain message (JSON for fetch/AJAX calls), never the
 * server's error text unless APP_DEBUG=true. Every other uncaught error keeps PHP's own handling.
 */
function hr_db_unavailable(mysqli_sql_exception $error): void
{
    $message = app_is_debug() ? 'Database connection failed: ' . $error->getMessage()
        : 'The system is temporarily unavailable. Please try again later.';
    if (!headers_sent()) {
        http_response_code(503);
    }
    $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
    $wantsJson = strcasecmp((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''), 'XMLHttpRequest') === 0
        || !in_array(strtolower((string) ($_SERVER['HTTP_SEC_FETCH_MODE'] ?? 'navigate')), ['navigate', ''], true)
        || (strpos($accept, 'json') !== false && strpos($accept, 'text/html') === false);
    if ($wantsJson) {
        if (!headers_sent()) {
            header('Content-Type: application/json');
        }
        echo json_encode(['success' => false, 'message' => $message]);
        return;
    }
    echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
}

if (PHP_SAPI !== 'cli' && !defined('APP_DB_HANDLER')) {
    define('APP_DB_HANDLER', true);
    set_exception_handler(static function (Throwable $error): void {
        if ($error instanceof mysqli_sql_exception && ($GLOBALS['hr3DbDown'] ?? null) === $error) {
            hr_db_unavailable($error);
            return;
        }
        restore_exception_handler();
        throw $error; // PHP's own "Uncaught ..." handling, as without this handler
    });
}

function hr_q(string $sql, array $params = []): mysqli_stmt
{
    $stmt = hr_db()->prepare($sql);
    if ($params) {
        $types = '';
        $values = [];
        foreach ($params as $value) {
            if (is_bool($value)) {
                $value = (int) $value;
            }
            $types .= is_int($value) ? 'i' : (is_float($value) ? 'd' : 's');
            $values[] = $value;
        }
        $stmt->bind_param($types, ...$values);
    }
    $stmt->execute();
    return $stmt;
}

function hr_all(string $sql, array $params = []): array
{
    $stmt = hr_q($sql, $params);
    $result = $stmt->get_result();
    $rows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    $stmt->close();
    return $rows;
}

function hr_one(string $sql, array $params = []): ?array
{
    $rows = hr_all($sql, $params);
    return $rows[0] ?? null;
}

function hr_val(string $sql, array $params = [])
{
    $row = hr_one($sql, $params);
    return $row ? reset($row) : null;
}

function hr_exec(string $sql, array $params = []): int
{
    $stmt = hr_q($sql, $params);
    $affected = $stmt->affected_rows;
    $stmt->close();
    return $affected;
}

/**
 * Run $fn inside one transaction; roll back and rethrow on any error. A call inside another hr_tx() or erp_tx()
 * joins the outer transaction (MySQL would otherwise commit the outer one when the inner one begins), and only
 * the outermost call commits or rolls back.
 */
function hr_tx(callable $fn)
{
    static $depth = 0;
    $db = hr_db();
    if ($depth > 0) {
        return $fn($db);
    }
    $depth++;
    $db->begin_transaction();
    try {
        $result = $fn($db);
        $db->commit();
        return $result;
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    } finally {
        $depth--;
    }
}
