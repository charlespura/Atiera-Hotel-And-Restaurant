<?php
// ❌ Do NOT call session_start() if already started in loader.php
if(session_status() == PHP_SESSION_NONE) session_start();

// Include DB connection
include __DIR__ . '/../dbconnection/mainDb.php';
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

// Get employee info (department)
$employeeId = null;
$departmentId = null;

if($roleName !== 'admin') {
    include __DIR__ . '/../dbconnection/dbEmployee.php';
    $empConn = $conn;

    $empSql = "
        SELECT employee_id, department_id
        FROM hr3_employeedbhr3.employees
        WHERE user_id = ?
        LIMIT 1
    ";
    $stmt = $empConn->prepare($empSql);
    $stmt->bind_param("s", $userId);
    $stmt->execute();
    $stmt->bind_result($employeeId, $departmentId);
    $stmt->fetch();
    $stmt->close();
}

// ---------------- Build notifications query ----------------
$notifications = [];

if($roleName === 'admin') {
    $sql = "SELECT * FROM notifications WHERE recipient_role='admin' ORDER BY created_at DESC LIMIT 20";
    $result = $Main->query($sql);

} elseif($roleName === 'manager') {
    $sql = "SELECT * FROM notifications WHERE recipient_role='manager' AND department_id=? ORDER BY created_at DESC LIMIT 20";
    $stmt = $Main->prepare($sql);
    $stmt->bind_param("s", $departmentId);
    $stmt->execute();
    $result = $stmt->get_result();

} else { // employee
    $sql = "SELECT * FROM notifications WHERE recipient_role='employee' AND recipient_id=? ORDER BY created_at DESC LIMIT 20";
    $stmt = $Main->prepare($sql);
    $stmt->bind_param("s", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
}

// Fetch notifications
if($result){
    while($row = $result->fetch_assoc()){
        $notifications[] = $row;
    }
}

echo json_encode($notifications);
