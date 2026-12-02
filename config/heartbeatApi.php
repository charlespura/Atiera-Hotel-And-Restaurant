<?php
error_reporting(E_ALL);

// The settings of app/Support/db.php (.env through config/database/connection.php). A heartbeat keeps its own
// short connection, closed right after, so it can fail silently without touching the page's hr_db().
require_once dirname(__DIR__) . '/app/Support/db.php';
function getDBCredentials($dbType = 'main') {
    return hr_db_config();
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
