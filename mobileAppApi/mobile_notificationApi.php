<?php
// Turn off all error reporting temporarily to prevent HTML output
error_reporting(0);
ini_set('display_errors', 0);

// Set headers FIRST to ensure no output before them
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');
header('Expires: Mon, 26 Jul 1997 05:00:00 GMT');

// Start output buffering to catch any stray output
ob_start();

try {
    // --------------------
    // Include BOTH database connections
    // --------------------
    
    // 1. Main DB connection for notifications table
    $mainDbPath = __DIR__ . '/../dbconnection/mainDb.php';
    if (!file_exists($mainDbPath)) {
        throw new Exception('Main database connection file not found');
    }
    include $mainDbPath;
    if (!isset($conn) || !$conn) {
        throw new Exception('Main database connection failed');
    }
    $mainConn = $conn; // Main DB connection
    
    // 2. Employee DB connection for employees table
    $empDbPath = __DIR__ . '/../dbconnection/dbEmployee.php';
    if (!file_exists($empDbPath)) {
        throw new Exception('Employee database connection file not found');
    }
    include $empDbPath;
    if (!isset($conn) || !$conn) {
        throw new Exception('Employee database connection failed');
    }
    $empConn = $conn; // Employee DB connection

    // --------------------
    // Get user_id from request
    // --------------------
    $userId = isset($_GET['user_id']) ? trim($_GET['user_id']) : 
              (isset($_POST['user_id']) ? trim($_POST['user_id']) : null);

    if (!$userId || empty($userId)) {
        throw new Exception('User ID is required');
    }

    // Sanitize user input to prevent SQL injection
    $safeUserId = $empConn->real_escape_string($userId);

    // --------------------
    // Fetch employee info from EMPLOYEE DB
    // --------------------
    $employeeQuery = $empConn->query("
        SELECT 
            e.employee_id,
            CONCAT(e.first_name,' ',e.last_name) AS fullname,
            e.department_id
        FROM employees e
        WHERE e.user_id = '$safeUserId'
        LIMIT 1
    ");

    if (!$employeeQuery) {
        throw new Exception('Employee database query error: ' . $empConn->error);
    }

    $employee = $employeeQuery->fetch_assoc();

    if (!$employee) {
        throw new Exception('Employee not found');
    }

    $employeeId = $employee['employee_id'];
    $fullname = $employee['fullname'];
    $departmentId = isset($employee['department_id']) ? $employee['department_id'] : null;

    // --------------------
    // Fetch user role from MAIN DB (user_roles table)
    // --------------------
    $safeUserIdMain = $mainConn->real_escape_string($userId);
    $roleQuery = $mainConn->query("
        SELECT 
            ur.role_id,
            r.name as role_name
        FROM user_roles ur
        JOIN roles r ON ur.role_id = r.role_id
        WHERE ur.user_id = '$safeUserIdMain'
        LIMIT 1
    ");

    if (!$roleQuery) {
        throw new Exception('Role query error: ' . $mainConn->error);
    }

    $roleData = $roleQuery->fetch_assoc();
    
    if (!$roleData) {
        // Default to 'employee' if no role found
        $userRole = 'employee';
        $roleName = 'Employee';
    } else {
        $roleId = $roleData['role_id'];
        $roleName = $roleData['role_name'];
        
        // Map role name to simple role for notification filtering
        switch (strtolower($roleName)) {
            case 'admin':
                $userRole = 'admin';
                break;
            case 'manager':
                $userRole = 'manager';
                break;
            default:
                $userRole = 'employee';
                break;
        }
    }

    // --------------------
    // Optional: get filters from request
    // --------------------
    $limit = isset($_GET['limit']) ? intval($_GET['limit']) : 
             (isset($_POST['limit']) ? intval($_POST['limit']) : 50);
    $offset = isset($_GET['offset']) ? intval($_GET['offset']) : 
              (isset($_POST['offset']) ? intval($_POST['offset']) : 0);
    $unreadOnly = isset($_GET['unread_only']) ? filter_var($_GET['unread_only'], FILTER_VALIDATE_BOOLEAN) : 
                  (isset($_POST['unread_only']) ? filter_var($_POST['unread_only'], FILTER_VALIDATE_BOOLEAN) : false);
    $markAsRead = isset($_GET['mark_as_read']) ? filter_var($_GET['mark_as_read'], FILTER_VALIDATE_BOOLEAN) : 
                  (isset($_POST['mark_as_read']) ? filter_var($_POST['mark_as_read'], FILTER_VALIDATE_BOOLEAN) : false);

    // Validate and sanitize limit
    $limit = min(max($limit, 1), 100); // Limit between 1 and 100
    $offset = max($offset, 0); // Ensure offset is non-negative

    // --------------------
    // Build notification query based on user role
    // --------------------
    $conditions = [];

    // Role-based conditions
    if ($userRole === 'admin') {
        // Admins see all notifications for admin role
        $conditions[] = "n.recipient_role = 'admin'";
    } elseif ($userRole === 'manager') {
        // Managers see manager notifications for their department
        if ($departmentId) {
            $safeDeptId = $mainConn->real_escape_string($departmentId);
            $conditions[] = "(n.recipient_role = 'manager' AND n.department_id = '$safeDeptId')";
        } else {
            $conditions[] = "n.recipient_role = 'manager'";
        }
    } else {
        // Employees see their personal notifications
        $conditions[] = "(n.recipient_role = 'employee' AND n.recipient_id = '$safeUserIdMain')";
    }

    // Add unread filter if requested
    if ($unreadOnly) {
        $conditions[] = "n.is_read = 0";
    }

    // Only fetch notifications where the role is enabled in notification_role_status
    $conditions[] = "nrs.is_enabled = 1";

    // Combine conditions
    $whereClause = !empty($conditions) ? "WHERE " . implode(" AND ", $conditions) : "";

    // --------------------
    // Fetch notifications from MAIN DB with JOIN to notification_role_status
    // --------------------
    $notifications = [];

    $query = "
        SELECT 
            n.notification_id,
            n.recipient_role,
            n.recipient_id,
            n.department_id,
            n.source_table,
            n.source_id,
            n.title,
            n.message,
            n.is_read,
            n.created_at,
            nrs.is_enabled
        FROM notifications n
        LEFT JOIN notification_role_status nrs ON n.recipient_role = nrs.recipient_role
        $whereClause
        ORDER BY n.created_at DESC
        LIMIT $limit OFFSET $offset
    ";

    $result = $mainConn->query($query);

    if (!$result) {
        throw new Exception('Main database query failed: ' . $mainConn->error);
    }

    while ($row = $result->fetch_assoc()) {
        $notifications[] = [
            'notification_id' => (int)$row['notification_id'],
            'recipient_role' => $row['recipient_role'],
            'recipient_id' => $row['recipient_id'],
            'department_id' => $row['department_id'] ? (int)$row['department_id'] : null,
            'source_table' => $row['source_table'],
            'source_id' => $row['source_id'] ? (int)$row['source_id'] : null,
            'title' => $row['title'],
            'message' => $row['message'],
            'is_read' => (bool)$row['is_read'],
            'is_enabled' => (bool)$row['is_enabled'],
            'created_at' => $row['created_at']
        ];
    }

    // --------------------
    // Mark notifications as read if requested
    // --------------------
    if ($markAsRead && !empty($notifications)) {
        $notificationIds = array_column($notifications, 'notification_id');
        $idsList = implode(',', array_map('intval', $notificationIds));
        
        $updateQuery = "
            UPDATE notifications 
            SET is_read = 1 
            WHERE notification_id IN ($idsList) 
            AND is_read = 0
        ";
        
        if (!$mainConn->query($updateQuery)) {
            // Don't throw error, just log it
            error_log("Failed to mark notifications as read: " . $mainConn->error);
        }
    }

    // --------------------
    // Count unread notifications for badge
    // --------------------
    $unreadCount = 0;
    $countConditions = [];

    // Use the same role-based conditions for counting
    if ($userRole === 'admin') {
        $countConditions[] = "n.recipient_role = 'admin'";
    } elseif ($userRole === 'manager') {
        if ($departmentId) {
            $safeDeptId = $mainConn->real_escape_string($departmentId);
            $countConditions[] = "(n.recipient_role = 'manager' AND n.department_id = '$safeDeptId')";
        } else {
            $countConditions[] = "n.recipient_role = 'manager'";
        }
    } else {
        $countConditions[] = "(n.recipient_role = 'employee' AND n.recipient_id = '$safeUserIdMain')";
    }

    $countConditions[] = "n.is_read = 0";
    $countConditions[] = "nrs.is_enabled = 1";

    $countWhere = "WHERE " . implode(" AND ", $countConditions);
    $countQuery = "
        SELECT COUNT(*) as unread_count 
        FROM notifications n
        LEFT JOIN notification_role_status nrs ON n.recipient_role = nrs.recipient_role
        $countWhere
    ";
    
    $countResult = $mainConn->query($countQuery);

    if ($countResult) {
        $countRow = $countResult->fetch_assoc();
        $unreadCount = (int)$countRow['unread_count'];
    }

    // Clear any output buffer
    ob_end_clean();

    // --------------------
    // Return JSON response
    // --------------------
    echo json_encode([
        'success' => true,
        'employee' => [
            'employee_id' => $employeeId,
            'fullname' => $fullname,
            'role' => $userRole,
            'role_name' => $roleName,
            'department_id' => $departmentId
        ],
        'notifications' => $notifications,
        'unread_count' => $unreadCount,
        'pagination' => [
            'limit' => $limit,
            'offset' => $offset,
            'total_returned' => count($notifications)
        ]
    ]);

} catch (Exception $e) {
    // Clear any output buffer
    ob_end_clean();
    
    // Return error response
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}

// --------------------
// Close database connections
// --------------------
if (isset($mainConn) && $mainConn) {
    $mainConn->close();
}
if (isset($empConn) && $empConn) {
    $empConn->close();
}
exit();
?>