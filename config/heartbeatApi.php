<?php
error_reporting(E_ALL);

// The database connection comes from config/database/connection.php (one shared connection per request).
function updateApiHeartbeat($apiName, $status = 'success') {
    try {
        $hr3DbConfigOnly = true;
        require_once __DIR__ . '/database/connection.php';
        $conn = hr3_db();
    } catch (Throwable $error) {
        die("DB Connection failed: " . $error->getMessage());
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
}


?>
