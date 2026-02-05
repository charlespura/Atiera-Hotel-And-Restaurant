<?php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);

// --------------------
// Include database connection
// --------------------
include __DIR__ . '/../dbconnection/mainDb.php'; // Use main DB for notifications
$conn = $conn;

// --------------------
// Get user_id from request
// --------------------
$userId = $_GET['user_id'] ?? $_POST['user_id'] ?? null;

if (!$userId) {
    echo json_encode(['error' => 'User ID is required']);
    exit();
}

// --------------------
// Fetch employee info to get role and department
// --------------------
$employeeQuery = $conn->query("
    SELECT 
        e.employee_id,
        CONCAT(e.first_name,' ',e.last_name) AS fullname,
        e.role,
        e.department_id
    FROM employees e
    WHERE e.user_id = '$userId'
");

$employee = $employeeQuery->fetch_assoc();

if (!$employee) {
    echo json_encode(['error' => 'Employee not found']);
    exit();
}

$employeeId = $employee['employee_id'];
$userRole = $employee['role'] ?? 'employee';
$departmentId = $employee['department_id'] ?? null;

// --------------------
// Optional: get filters from request
// --------------------
$limit = $_GET['limit'] ?? $_POST['limit'] ?? 50; // Default to 50 notifications
$offset = $_GET['offset'] ?? $_POST['offset'] ?? 0;
$unreadOnly = $_GET['unread_only'] ?? $_POST['unread_only'] ?? false;
$markAsRead = $_GET['mark_as_read'] ?? $_POST['mark_as_read'] ?? false;

// Validate and sanitize limit
$limit = min(max(intval($limit), 1), 100); // Limit between 1 and 100
$offset = max(intval($offset), 0); // Ensure offset is non-negative

// --------------------
// Build notification query based on user role
// --------------------
$conditions = [];

// Role-based conditions
if ($userRole === 'admin') {
    // Admins see all notifications for admin role
    $conditions[] = "recipient_role = 'admin'";
    $conditions[] = "recipient_id IS NULL";
} elseif ($userRole === 'manager') {
    // Managers see manager notifications for their department
    if ($departmentId) {
        $conditions[] = "(recipient_role = 'manager' AND department_id = '$departmentId')";
    } else {
        $conditions[] = "recipient_role = 'manager'";
    }
} else {
    // Employees see their personal notifications
    $conditions[] = "(recipient_role = 'employee' AND recipient_id = '$userId')";
}

// Add unread filter if requested
if ($unreadOnly) {
    $conditions[] = "is_read = 0";
}

// Only fetch enabled notifications
$conditions[] = "is_enabled = 1";

// Combine conditions
$whereClause = !empty($conditions) ? "WHERE " . implode(" OR ", $conditions) : "";

// --------------------
// Fetch notifications
// --------------------
$notifications = [];

$query = "
    SELECT 
        notification_id,
        recipient_role,
        recipient_id,
        department_id,
        source_table,
        source_id,
        title,
        message,
        is_read,
        is_enabled,
        created_at
    FROM notifications
    $whereClause
    ORDER BY created_at DESC
    LIMIT $limit OFFSET $offset
";

$result = $conn->query($query);

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $notifications[] = [
            'notification_id' => $row['notification_id'],
            'recipient_role' => $row['recipient_role'],
            'recipient_id' => $row['recipient_id'],
            'department_id' => $row['department_id'],
            'source_table' => $row['source_table'],
            'source_id' => $row['source_id'],
            'title' => $row['title'],
            'message' => $row['message'],
            'is_read' => (bool)$row['is_read'],
            'is_enabled' => (bool)$row['is_enabled'],
            'created_at' => $row['created_at']
        ];
    }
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
    
    $conn->query($updateQuery);
    
    // Update the response to reflect read status
    foreach ($notifications as &$notification) {
        $notification['is_read'] = true;
    }
}

// --------------------
// Count unread notifications for badge
// --------------------
$unreadCount = 0;
$countConditions = [];

// Use the same role-based conditions for counting
if ($userRole === 'admin') {
    $countConditions[] = "recipient_role = 'admin'";
    $countConditions[] = "recipient_id IS NULL";
} elseif ($userRole === 'manager') {
    if ($departmentId) {
        $countConditions[] = "(recipient_role = 'manager' AND department_id = '$departmentId')";
    } else {
        $countConditions[] = "recipient_role = 'manager'";
    }
} else {
    $countConditions[] = "(recipient_role = 'employee' AND recipient_id = '$userId')";
}

$countConditions[] = "is_read = 0";
$countConditions[] = "is_enabled = 1";

$countWhere = "WHERE " . implode(" OR ", $countConditions);
$countQuery = "SELECT COUNT(*) as unread_count FROM notifications $countWhere";
$countResult = $conn->query($countQuery);

if ($countResult) {
    $countRow = $countResult->fetch_assoc();
    $unreadCount = (int)$countRow['unread_count'];
}

// --------------------
// Return JSON response
// --------------------
echo json_encode([
    'success' => true,
    'employee' => [
        'employee_id' => $employee['employee_id'],
        'fullname' => $employee['fullname'],
        'role' => $userRole,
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

// --------------------
// Close database connection
// --------------------
$conn->close();
?>