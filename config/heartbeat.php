<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// --------------------------
// 1. Environment-aware DB
// --------------------------
// Credentials live in config/database/main.php — change them there, not here.
function getDBCredentials($dbType = 'main') {
    $hr3DbConfigOnly = true;
    return require __DIR__ . '/database/main.php';
}

// --------------------------
// 2. Heartbeat Function
// --------------------------
function updateModuleHeartbeat($moduleName){
    $creds = getDBCredentials('main'); // main DB by default
    $conn = new mysqli($creds['host'], $creds['user'], $creds['pass'], $creds['db']);
    if($conn->connect_error) return; // fail silently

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
?>
