<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

function getDBCredentials($dbType = 'main') {
    if (strpos($_SERVER['SERVER_NAME'], 'localhost') !== false || strpos($_SERVER['SERVER_NAME'], '127.0.0.1') !== false) {
        return ["host"=>"localhost","user"=>"root","pass"=>"","db"=>"hr3_maindbhr3"];
    } else {
        return ["host"=>"localhost","user"=>"hratier2","pass"=>"REMOVED_DB_PASSWORD","db"=>"hr3_maindbhr3"];
    }
}
function updateApiHeartbeat($apiName, $status = 'success') {
    $creds = getDBCredentials('main');
    $conn = new mysqli($creds['host'], $creds['user'], $creds['pass'], $creds['db']);

    if ($conn->connect_error) {
        die("DB Connection failed: " . $conn->connect_error);
    }

    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $method = $_SERVER['REQUEST_METHOD'] ?? 'CLI';

    $stmt = $conn->prepare("
        INSERT INTO api_heartbeat (`api_name`, `last_called`, `status`, `ip_address`, `method`)
        VALUES (?, NOW(), ?, ?, ?)
        ON DUPLICATE KEY UPDATE 
            `last_called` = NOW(),
            `status` = VALUES(`status`),
            `ip_address` = VALUES(`ip_address`),
            `method` = VALUES(`method`)
    ");

    if ($stmt === false) {
        die("Prepare failed: " . $conn->error);
    }

    $stmt->bind_param("ssss", $apiName, $status, $ipAddress, $method);
    $stmt->execute();
    $stmt->close();
    $conn->close();
}


?>
