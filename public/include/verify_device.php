<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
session_start();
require_once __DIR__ . '/../../config/database/main.php';

function checkDeviceTrusted($mainConn) {
    if (!isset($_SESSION['user_id'])) {
        return false;
    }
    
    $userId = $_SESSION['user_id'];
    
    // Check if device token exists in session
    if (!isset($_SESSION['device_token'])) {
        return false;
    }
    
    $deviceToken = $_SESSION['device_token'];
    
    // Check database
    $stmt = $mainConn->prepare("
        SELECT device_token, device_expires_at 
        FROM users 
        WHERE user_id = ? AND device_token = ? AND device_expires_at > NOW()
    ");
    $stmt->bind_param("ss", $userId, $deviceToken);
    $stmt->execute();
    $result = $stmt->get_result();
    
    return $result->num_rows > 0;
}

// Usage in protected pages:
// require_once __DIR__ . '/includes/verify_device.php';
// if (!checkDeviceTrusted($conn)) {
//     // Force re-verification or logout
//     $_SESSION['verification_required'] = true;
//     header("Location: ../index.php?device_verification=required");
//     exit;
// }
?>