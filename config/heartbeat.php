<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// --------------------------
// 1. Environment-aware DB
// --------------------------
function getDBCredentials($dbType = 'main') {
    if (strpos($_SERVER['SERVER_NAME'], 'localhost') !== false || strpos($_SERVER['SERVER_NAME'], '127.0.0.1') !== false) {
        // Localhost
        return ["host"=>"localhost","user"=>"root","pass"=>"","db"=>"hr3_maindbhr3"];
    } else {
        // Live server
        return ["host"=>"localhost","user"=>"hratier2","pass"=>"REMOVED_DB_PASSWORD","db"=>"hr3_maindbhr3"];
    }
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
