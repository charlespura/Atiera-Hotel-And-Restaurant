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
/**
 * Update mobile API heartbeat
 * @param string $apiName - Name of the mobile API endpoint
 * @param string $status - Status of the API call (success, error, etc.)
 * @param string $customMethod - Optional custom HTTP method (defaults to detected method)
 * @param string $phpFile - Optional PHP file name (e.g., mobile_attendanceApi.php)
 * @return bool - Returns true on success, false on failure
 */
function updateMobileApiHeartbeat($apiName, $status = 'success', $customMethod = null, $phpFile = null) {
    $creds = getDBCredentials('main');
    $conn = new mysqli($creds['host'], $creds['user'], $creds['pass'], $creds['db']);

    if ($conn->connect_error) {
        error_log("Mobile API Heartbeat DB Connection failed: " . $conn->connect_error);
        return false;
    }

    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $method = $customMethod ?: ($_SERVER['REQUEST_METHOD'] ?? 'CLI');
    
    // If php_file parameter is provided, use it; otherwise, extract from api_name or leave null
    if ($phpFile === null) {
        // Try to extract PHP filename from api_name if it contains parentheses
        if (preg_match('/\((.*?\.php)\)/', $apiName, $matches)) {
            $phpFile = $matches[1];
        } else if (strpos($apiName, '.php') !== false) {
            // If api_name already contains .php, use it
            $phpFile = $apiName;
        }
    }
    
    // If coming from mobile app, check for additional headers
    if (isset($_SERVER['HTTP_X_MOBILE_APP']) && $_SERVER['HTTP_X_MOBILE_APP'] === 'true') {
        $apiName = 'Mobile App: ' . $apiName;
    }
    
    // Add mobile identifier if available
    if (isset($_SERVER['HTTP_X_DEVICE_ID'])) {
        $apiName .= ' (Device: ' . substr($_SERVER['HTTP_X_DEVICE_ID'], 0, 8) . ')';
    }

    // Check if php_file column exists
    $checkColumn = $conn->query("SHOW COLUMNS FROM mobile_api_heartbeat LIKE 'php_file'");
    $hasPhpFileColumn = $checkColumn && $checkColumn->num_rows > 0;

    if ($hasPhpFileColumn) {
        $stmt = $conn->prepare("
            INSERT INTO mobile_api_heartbeat (`api_name`, `last_called`, `status`, `ip_address`, `method`, `php_file`)
            VALUES (?, NOW(), ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE 
                `last_called` = NOW(),
                `status` = VALUES(`status`),
                `ip_address` = VALUES(`ip_address`),
                `method` = VALUES(`method`),
                `php_file` = VALUES(`php_file`)
        ");
        $stmt->bind_param("sssss", $apiName, $status, $ipAddress, $method, $phpFile);
    } else {
        // Fallback for older schema
        $stmt = $conn->prepare("
            INSERT INTO mobile_api_heartbeat (`api_name`, `last_called`, `status`, `ip_address`, `method`)
            VALUES (?, NOW(), ?, ?, ?)
            ON DUPLICATE KEY UPDATE 
                `last_called` = NOW(),
                `status` = VALUES(`status`),
                `ip_address` = VALUES(`ip_address`),
                `method` = VALUES(`method`)
        ");
        $stmt->bind_param("ssss", $apiName, $status, $ipAddress, $method);
    }

    if ($stmt === false) {
        error_log("Prepare failed for mobile API heartbeat: " . $conn->error);
        $conn->close();
        return false;
    }

    $result = $stmt->execute();
    
    if (!$result) {
        error_log("Execute failed for mobile API heartbeat: " . $stmt->error);
    }
    
    $stmt->close();
    $conn->close();
    
    return $result;
}
/**
 * Get recent mobile API heartbeats
 * @param int $limit - Number of recent heartbeats to retrieve
 * @return array - Array of heartbeat records
 */
function getMobileApiHeartbeats($limit = 50) {
    $creds = getDBCredentials('main');
    $conn = new mysqli($creds['host'], $creds['user'], $creds['pass'], $creds['db']);

    if ($conn->connect_error) {
        error_log("DB Connection failed: " . $conn->connect_error);
        return [];
    }

    $limit = (int)$limit;
    
    // Check if php_file column exists
    $checkColumn = $conn->query("SHOW COLUMNS FROM mobile_api_heartbeat LIKE 'php_file'");
    $hasPhpFileColumn = $checkColumn && $checkColumn->num_rows > 0;
    
    // Build query based on whether column exists
    if ($hasPhpFileColumn) {
        $query = "SELECT api_name, last_called, status, ip_address, method, php_file 
                  FROM mobile_api_heartbeat 
                  ORDER BY last_called DESC 
                  LIMIT ?";
    } else {
        $query = "SELECT api_name, last_called, status, ip_address, method 
                  FROM mobile_api_heartbeat 
                  ORDER BY last_called DESC 
                  LIMIT ?";
    }
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $limit);
    $stmt->execute();
    
    $result = $stmt->get_result();
    $heartbeats = [];
    
    while ($row = $result->fetch_assoc()) {
        $heartbeats[] = $row;
    }
    
    $stmt->close();
    $conn->close();
    
    return $heartbeats;
}
/**
 * Clean old mobile API heartbeats (keep only last 1000 records)
 * @return int - Number of rows deleted
 */
function cleanOldMobileHeartbeats() {
    $creds = getDBCredentials('main');
    $conn = new mysqli($creds['host'], $creds['user'], $creds['pass'], $creds['db']);

    if ($conn->connect_error) {
        error_log("DB Connection failed: " . $conn->connect_error);
        return 0;
    }

    $query = "DELETE FROM mobile_api_heartbeat 
              WHERE id NOT IN (
                  SELECT id FROM (
                      SELECT id FROM mobile_api_heartbeat 
                      ORDER BY last_called DESC 
                      LIMIT 1000
                  ) AS keep
              )";
    
    $result = $conn->query($query);
    $affectedRows = $conn->affected_rows;
    
    $conn->close();
    
    return $affectedRows;
}

// Auto-clean old records every 100th call (optional)
if (rand(1, 100) === 1) {
    register_shutdown_function('cleanOldMobileHeartbeats');
}

?>