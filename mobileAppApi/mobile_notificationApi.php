<?php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);

include __DIR__ . '/../dbconnection/mainDb.php';

if (!$conn) {
    echo json_encode(['error' => 'Database connection failed']);
    exit();
}

// --------------------
// Get user_id
// --------------------
$userId = $_GET['user_id'] ?? $_POST['user_id'] ?? null;

if (!$userId) {
    echo json_encode(['error' => 'User ID is required']);
    exit();
}

// --------------------
// Fetch employee info securely
// --------------------
$stmt = $conn->prepare("
    SELECT 
        employee_id,
        CONCAT(first_name,' ',last_name) AS fullname,
        role,
        department_id
    FROM employees
    WHERE user_id = ?
");
$stmt->bind_param("s", $userId);
$stmt->execute();
$result = $stmt->get_result();
$employee = $result->fetch_assoc();

if (!$employee) {
    echo json_encode(['error' => 'Employee not found']);
    exit();
}

$employeeId  = $employee['employee_id'];
$userRole    = $employee['role'] ?? 'employee';
$departmentId = $employee['department_id'] ?? null;

// --------------------
// Filters
// --------------------
$limit = min(max((int)($_GET['limit'] ?? $_POST['limit'] ?? 50), 1), 100);
$offset = max((int)($_GET['offset'] ?? $_POST['offset'] ?? 0), 0);
$unreadOnly = filter_var($_GET['unread_only'] ?? $_POST['unread_only'] ?? false, FILTER_VALIDATE_BOOLEAN);
$markAsRead = filter_var($_GET['mark_as_read'] ?? $_POST['mark_as_read'] ?? false, FILTER_VALIDATE_BOOLEAN);

// --------------------
// Build WHERE clause securely
// --------------------
$where = [];
$params = [];
$types = "";

if ($userRole === 'admin') {
    $where[] = "(recipient_role = 'admin' AND recipient_id IS NULL)";
} elseif ($userRole === 'manager') {
    if ($departmentId) {
        $where[] = "(recipient_role = 'manager' AND department_id = ?)";
        $params[] = $departmentId;
        $types .= "i";
    } else {
        $where[] = "(recipient_role = 'manager')";
    }
} else {
    $where[] = "(recipient_role = 'employee' AND recipient_id = ?)";
    $params[] = $userId;
    $types .= "s";
}

$where[] = "is_enabled = 1";

if ($unreadOnly) {
    $where[] = "is_read = 0";
}

$whereSql = "WHERE " . implode(" AND ", $where);

// --------------------
// Fetch notifications
// --------------------
$sql = "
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
    $whereSql
    ORDER BY created_at DESC
    LIMIT ? OFFSET ?
";

$params[] = $limit;
$params[] = $offset;
$types .= "ii";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

$notifications = [];
while ($row = $result->fetch_assoc()) {
    $notifications[] = [
        'notification_id' => (int)$row['notification_id'],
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

// --------------------
// Mark as read
// --------------------
if ($markAsRead && count($notifications) > 0) {
    $ids = array_column($notifications, 'notification_id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $types = str_repeat('i', count($ids));

    $stmt = $conn->prepare("
        UPDATE notifications 
        SET is_read = 1 
        WHERE notification_id IN ($placeholders)
    ");
    $stmt->bind_param($types, ...$ids);
    $stmt->execute();

    foreach ($notifications as &$n) {
        $n['is_read'] = true;
    }
}

// --------------------
// Count unread
// --------------------
$countWhere = $where;
$countWhere[] = "is_read = 0";
$countSql = "SELECT COUNT(*) AS unread_count FROM notifications WHERE " . implode(" AND ", $countWhere);

$stmt = $conn->prepare($countSql);

if ($userRole === 'manager' && $departmentId) {
    $stmt->bind_param("i", $departmentId);
} elseif ($userRole === 'employee') {
    $stmt->bind_param("s", $userId);
}

$stmt->execute();
$countResult = $stmt->get_result();
$unreadCount = (int)$countResult->fetch_assoc()['unread_count'];

// --------------------
// Response
// --------------------
echo json_encode([
    'success' => true,
    'employee' => $employee,
    'notifications' => $notifications,
    'unread_count' => $unreadCount,
    'pagination' => [
        'limit' => $limit,
        'offset' => $offset,
        'total_returned' => count($notifications)
    ]
]);

$conn->close();
