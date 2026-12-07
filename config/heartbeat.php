<?php

error_reporting(E_ALL);

// --------------------------
// 1. Environment-aware DB
// --------------------------
// The settings of app/Support/system/db.php (.env through hr_db_config()). A heartbeat keeps its own
// short connection, closed right after, so it can fail silently without touching the page's hr_db().
require_once dirname(__DIR__) . '/app/Support/system/db.php';
function getDBCredentials($dbType = 'main')
{
    return hr_db_config();
}

// --------------------------
// 2. Heartbeat Function
// --------------------------
function updateModuleHeartbeat($moduleName)
{
    // Once a minute per module is enough for System Health: no extra connection and write on every page view.
    static $done = [];
    $cacheFile = sys_get_temp_dir() . '/atiera_heartbeat_' . md5(__DIR__ . '|' . $moduleName);
    if (isset($done[$moduleName]) || (is_file($cacheFile) && filemtime($cacheFile) > time() - 60)) {
        return;
    }
    $done[$moduleName] = true;
    @touch($cacheFile);
    $creds = getDBCredentials('main'); // main DB by default
    $conn = new mysqli($creds['host'], $creds['user'], $creds['pass'], $creds['db']);
    if ($conn->connect_error) {
        return;
    } // fail silently

    $stmt = $conn->prepare("
        INSERT INTO module_heartbeat (module_name, last_heartbeat)
        VALUES (?, NOW())
        ON DUPLICATE KEY UPDATE last_heartbeat = NOW()
    ");
    $stmt->bind_param("s", $moduleName);
    $stmt->execute();
    $stmt->close();
    $conn->close();
}

// --------------------------
// 3. Optional: Quick call
// --------------------------
// If you include this file and want to auto-update, you can uncomment:
// updateModuleHeartbeat('Module Name');
