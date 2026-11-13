<?php
// getNotifications.php - UPDATED for GLOBAL preferences (single row per user)
if(session_status() == PHP_SESSION_NONE) session_start();

// Include DB connection
include __DIR__ . '/../../config/database/main.php';
$Main = $conn;

// Ensure user is logged in
$userId = $_SESSION['user_id'] ?? null;
if(!$userId) {
    echo json_encode([]);
    exit;
}

// Get user role
$roleSql = "
    SELECT r.name
    FROM user_roles ur
    JOIN roles r ON r.role_id = ur.role_id
    WHERE ur.user_id = ?
    LIMIT 1
";
$stmt = $Main->prepare($roleSql);
$stmt->bind_param("s", $userId);
$stmt->execute();
$stmt->bind_result($roleName);
$stmt->fetch();
$stmt->close();

$roleName = strtolower($roleName ?? 'employee');

// Get employee info (department and employee_id)
$employeeId = null;
$departmentId = null;

if($roleName !== 'admin') {
    include __DIR__ . '/../../config/database/employee.php';
    $empConn = $conn;

    $empSql = "
        SELECT employee_id, department_id
        FROM employees
        WHERE user_id = ?
        LIMIT 1
    ";
    $stmt = $empConn->prepare($empSql);
    if ($stmt) {
        $stmt->bind_param("s", $userId);
        $stmt->execute();
        $stmt->bind_result($employeeId, $departmentId);
        $stmt->fetch();
        $stmt->close();
    }
}

// ---------------- Build notifications query with GLOBAL preference filtering ----------------
$notifications = [];

try {
    if($roleName === 'admin') {
        // For ADMIN: recipient_id stores employee_id
        $sql = "SELECT * FROM notifications 
                WHERE recipient_role='admin' 
                ORDER BY created_at DESC 
                LIMIT 20";
        $result = $Main->query($sql);
        
        if ($result) {
            while($row = $result->fetch_assoc()){
                $notifications[] = $row;
            }
        }

    } elseif($roleName === 'manager') {
        // For MANAGER: recipient_id might be user_id or employee_id?
        $sql = "SELECT * FROM notifications 
                WHERE recipient_role='manager' 
                AND department_id = ? 
                ORDER BY created_at DESC 
                LIMIT 20";
        $stmt = $Main->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("s", $departmentId);
            $stmt->execute();
            $result = $stmt->get_result();
            while($row = $result->fetch_assoc()){
                $notifications[] = $row;
            }
            $stmt->close();
        }

    } else { // EMPLOYEE
        // For EMPLOYEE: recipient_id stores user_id
        
        // Debug log
        error_log("Employee notification lookup - UserID: $userId, EmployeeID: " . ($employeeId ?? 'null'));
        
        // CHECK GLOBAL PREFERENCES - SINGLE ROW PER USER
        $globalInAppEnabled = 1; // Default ON
        
        if ($userId) {
            $prefSql = "SELECT is_in_app_enabled 
                        FROM notification_preferences 
                        WHERE user_id = ? 
                        LIMIT 1";
            
            $prefStmt = $Main->prepare($prefSql);
            if ($prefStmt) {
                $prefStmt->bind_param("s", $userId);
                $prefStmt->execute();
                $prefResult = $prefStmt->get_result();
                if ($prefRow = $prefResult->fetch_assoc()) {
                    $globalInAppEnabled = $prefRow['is_in_app_enabled'];
                }
                $prefStmt->close();
            }
        }
        
        // Debug: Log global preference
        error_log("Global in-app notifications for user $userId: " . ($globalInAppEnabled ? 'ENABLED' : 'DISABLED'));
        
        // Only fetch notifications if in-app is enabled globally
        if ($globalInAppEnabled) {
            // Get all notifications for this employee (no type filtering since it's global)
            $sql = "SELECT * FROM notifications 
                    WHERE recipient_role='employee' 
                    AND recipient_id = ? 
                    ORDER BY created_at DESC 
                    LIMIT 20";
            
            $stmt = $Main->prepare($sql);
            if ($stmt) {
                $stmt->bind_param("s", $userId);
                $stmt->execute();
                $result = $stmt->get_result();
                
                while($row = $result->fetch_assoc()){
                    $notifications[] = $row;
                }
                $stmt->close();
            }
        } else {
            // In-app notifications are disabled globally
            error_log("In-app notifications are DISABLED for user $userId - returning empty array");
            // $notifications remains empty array
        }
    }
    
    // Debug: Log how many notifications were found
    error_log("Found " . count($notifications) . " notifications for user $userId");
    
    // Return the notifications
    echo json_encode($notifications);
    
} catch (Exception $e) {
    error_log("Error in getNotifications.php: " . $e->getMessage());
    echo json_encode(['error' => $e->getMessage()]);
}
?>