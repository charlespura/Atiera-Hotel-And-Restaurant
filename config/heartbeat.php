<?php
error_reporting(E_ALL);

// --------------------------
// 1. Environment-aware DB
// --------------------------
// The database connection comes from config/database/connection.php (one shared connection per request).

// --------------------------
// 2. Heartbeat Function
// --------------------------
function updateModuleHeartbeat($moduleName){
    // Once a minute per module is enough for System Health: no extra connection and write on every page view.
    static $done = [];
    $cacheFile = sys_get_temp_dir() . '/atiera_heartbeat_' . md5(__DIR__ . '|' . $moduleName);
    if (isset($done[$moduleName]) || (is_file($cacheFile) && filemtime($cacheFile) > time() - 60)) {
        return;
    }
    $done[$moduleName] = true;
    @touch($cacheFile);
    try {
        $hr3DbConfigOnly = true;
        require_once __DIR__ . '/database/connection.php';
        $conn = hr3_db();
    } catch (Throwable $error) {
        return; // fail silently
    }

    $stmt = $conn->prepare("
        INSERT INTO module_heartbeat (module_name, last_heartbeat)
        VALUES (?, NOW())
        ON DUPLICATE KEY UPDATE last_heartbeat = NOW()
    ");
    $stmt->bind_param("s", $moduleName);
    $stmt->execute();
    $stmt->close();
}

// --------------------------
// 3. Optional: Quick call
// --------------------------
// If you include this file and want to auto-update, you can uncomment:
// updateModuleHeartbeat('Module Name');
?>
