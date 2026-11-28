<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
header('Content-Type: application/json');
error_reporting(E_ALL);

// Include mobile heartbeat file
require_once __DIR__ . '/../../config/mobile_heartbeat.php';
updateMobileApiHeartbeat('Mobile Shift API', 'success', null, 'mobile_shiftApi.php');

// --------------------
// Include databases
// --------------------
include __DIR__ . '/../../config/database/employee.php'; // Employee DB
$empConn = $conn;

include __DIR__ . '/../../config/database/main.php';     // Shifts DB
require_once __DIR__ . '/../../app/Support/hr3_notifications.php'; // HR3 notifications (no database triggers)
$shiftConn = $conn;

// --------------------
// Get user_id from request
// --------------------
$userId = $_GET['user_id'] ?? $_POST['user_id'] ?? null;
$action = $_GET['action'] ?? $_POST['action'] ?? 'view';

if (!$userId) {
    echo json_encode(['error' => 'User ID is required']);
    exit();
}

// --------------------
// Fetch employee info with role
// --------------------
$empQuery = $empConn->query("
    SELECT 
        e.*, 
        d.name AS department_name,
        d.department_id
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.department_id
    WHERE e.user_id = '$userId'
");

$employee = $empQuery->fetch_assoc();

if (!$employee) {
    echo json_encode(['error' => 'Employee not found']);
    exit();
}

$employeeId = $employee['employee_id'];
$departmentId = $employee['department_id'] ?? null;

// --------------------
// Get user role from main DB
// --------------------
$roleQuery = $shiftConn->query("
    SELECT r.name AS role_name
    FROM user_roles ur
    LEFT JOIN roles r ON ur.role_id = r.role_id
    WHERE ur.user_id = '$userId'
    LIMIT 1
");

if (!$roleQuery) {
    echo json_encode(['error' => 'Role query failed: ' . $shiftConn->error]);
    exit();
}

$roleData = $roleQuery->fetch_assoc();
// Role from RBAC permissions for the shift module (hr3_role_for_user() in rbac.php),
// not the first role name found: Super Admin, HR3 Admin and other roles work too.
require_once __DIR__ . '/../../bootstrap/paths.php';
require_once __DIR__ . '/../../app/Support/rbac.php';
$role = hr3_role_for_user($shiftConn, (string) $userId, 'shift');

// Add role to employee data
$employee['role_name'] = $role;

// --------------------
// Helper function for safe queries
// --------------------
function safeQuery($conn, $sql) {
    $result = $conn->query($sql);
    if (!$result) {
        error_log("Query failed: " . $conn->error . " SQL: " . $sql);
        return false;
    }
    return $result;
}

// --------------------
// ROUTE BASED ON ACTION
// --------------------
switch ($action) {
    case 'submit_request':
        handleShiftRequest();
        break;
        
    case 'get_requests':
        getShiftRequests();
        break;
        
    case 'approve_request':
        handleApproveRequest();
        break;
        
    case 'reject_request':
        handleRejectRequest();
        break;
        
    case 'delete_request':
        handleDeleteRequest();
        break;

    case 'get_shifts':
        getShiftsData();
        break;
        
    case 'get_dropdowns':
        getDropdownsForMobile();
        break;
        // Add this case to the existing switch statement
case 'get_stats':
    getStatisticsData();
    break;
    case 'view':
    default:
        getShiftData();
        break;
}
// --------------------
// FUNCTION: Get Statistics Data
// --------------------
function getStatisticsData() {
    global $shiftConn, $empConn, $employeeId, $role, $departmentId;
    
    $today = date('Y-m-d');
    
    // Build department filter for managers
    $deptFilter = '';
    if ($role === 'Manager' && $departmentId) {
        $deptFilter = " AND e.department_id = '" . $empConn->real_escape_string($departmentId) . "'";
    }
    
    // 1. Total employees
    $empCountQuery = "SELECT COUNT(*) AS total FROM employees e";
    if ($role === 'Manager' && $departmentId) {
        $empCountQuery .= " WHERE e.department_id = '" . $empConn->real_escape_string($departmentId) . "'";
    }
    $empCountResult = $empConn->query($empCountQuery);
    $empCount = $empCountResult->fetch_assoc()['total'] ?? 0;
    
    // 2. Employees scheduled today
    $schedTodayQuery = "
        SELECT COUNT(DISTINCT es.employee_id) AS total_sched
        FROM employee_schedules es
        JOIN hr3_employeedbhr3.employees e ON e.employee_id = es.employee_id
        WHERE es.work_date = '$today' $deptFilter
    ";
    $schedTodayResult = $shiftConn->query($schedTodayQuery);
    $totalSchedToday = $schedTodayResult->fetch_assoc()['total_sched'] ?? 0;
    
    // 3. Employees with no shift today
    $noShiftToday = max(0, $empCount - $totalSchedToday);
    
    // 4. Weekly stats (optional)
    $weekStart = date('Y-m-d', strtotime('monday this week'));
    $weekEnd = date('Y-m-d', strtotime('sunday this week'));
    
    $weekQuery = "
        SELECT COUNT(DISTINCT es.employee_id) AS total_sched_week
        FROM employee_schedules es
        JOIN hr3_employeedbhr3.employees e ON e.employee_id = es.employee_id
        WHERE es.work_date BETWEEN '$weekStart' AND '$weekEnd' $deptFilter
    ";
    $weekResult = $shiftConn->query($weekQuery);
    $totalSchedWeek = $weekResult->fetch_assoc()['total_sched_week'] ?? 0;
    
    $withShiftThisWeek = $totalSchedWeek;
    $noShiftThisWeek = max(0, $empCount - $withShiftThisWeek);
    
    echo json_encode([
        'success' => true,
        'role' => $role,
        'empCount' => (int)$empCount,
        'totalSchedToday' => (int)$totalSchedToday,
        'noShiftToday' => (int)$noShiftToday,
        'withShiftThisWeek' => (int)$withShiftThisWeek,
        'noShiftThisWeek' => (int)$noShiftThisWeek,
        'today' => $today,
        'week_start' => $weekStart,
        'week_end' => $weekEnd
    ]);
}
// --------------------
// FUNCTION: Get Dropdowns for Mobile
// --------------------
function getDropdownsForMobile() {
    global $shiftConn, $empConn, $employeeId, $role, $departmentId;
    
    $data = [];
    
    // Get shifts
    $shiftsResult = $shiftConn->query("SELECT shift_id, shift_code, name, start_time, end_time FROM shifts ORDER BY start_time");
    $shifts = [];
    while ($row = $shiftsResult->fetch_assoc()) {
        $shifts[] = [
            'shift_id' => $row['shift_id'],
            'shift_code' => $row['shift_code'],
            'name' => $row['name'],
            'start_time' => $row['start_time'],
            'end_time' => $row['end_time']
        ];
    }
    $data['shifts'] = $shifts;
    
    // Get employees if admin/manager
    if (in_array($role, ['Admin', 'Manager'])) {
        $empQuery = "SELECT employee_id, CONCAT(first_name, ' ', last_name) AS fullname FROM employees";
        
        if ($role === 'Manager' && $departmentId) {
            $empQuery .= " WHERE department_id = '" . $empConn->real_escape_string($departmentId) . "'";
        }
        
        $empQuery .= " ORDER BY first_name, last_name";
        $empResult = $empConn->query($empQuery);
        
        $employees = [];
        while ($row = $empResult->fetch_assoc()) {
            $employees[] = [
                'employee_id' => $row['employee_id'],
                'fullname' => $row['fullname']
            ];
        }
        $data['employees'] = $employees;
    }
    
    // Get request types
    $typesResult = $shiftConn->query("SELECT type_id, type_name FROM request_types WHERE is_active = 1 ORDER BY type_name");
    $request_types = [];
    while ($row = $typesResult->fetch_assoc()) {
        $request_types[] = [
            'type_id' => $row['type_id'],
            'type_name' => $row['type_name']
        ];
    }
    $data['request_types'] = $request_types;
    
    echo json_encode([
        'success' => true,
        'dropdowns' => $data
    ]);
}

// --------------------
// FUNCTION: Get Shifts Data
// --------------------
function getShiftsData() {
    global $shiftConn;
    
    $result = safeQuery($shiftConn, "SELECT * FROM shifts ORDER BY start_time");
    
    if (!$result) {
        echo json_encode(['success' => false, 'error' => 'Failed to fetch shifts']);
        exit();
    }
    
    $shifts = [];
    while ($row = $result->fetch_assoc()) {
        $shifts[] = [
            'shift_id' => $row['shift_id'],
            'shift_code' => $row['shift_code'],
            'name' => $row['name'],
            'start_time' => $row['start_time'],
            'end_time' => $row['end_time'],
            'break_minutes' => $row['break_minutes'],
            'is_overnight' => $row['is_overnight'],
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at']
        ];
    }
    
    echo json_encode([
        'success' => true,
        'shifts' => $shifts,
        'total' => count($shifts)
    ]);
}

function handleShiftRequest() {
    global $shiftConn, $empConn, $employeeId, $role, $userId;
    
    // Log all incoming parameters for debugging
    error_log("=== SHIFT REQUEST DEBUG ===");
    error_log("POST data: " . print_r($_POST, true));
    error_log("GET data: " . print_r($_GET, true));
    error_log("user_id: " . ($_POST['user_id'] ?? $_GET['user_id'] ?? 'NOT SET'));
    error_log("employee_id: " . ($_POST['employee_id'] ?? $_GET['employee_id'] ?? 'NOT SET'));
    error_log("request_date: " . ($_POST['request_date'] ?? $_GET['request_date'] ?? 'NOT SET'));
    error_log("request_type: " . ($_POST['request_type'] ?? $_GET['request_type'] ?? 'NOT SET'));
    error_log("shift_id: " . ($_POST['shift_id'] ?? $_GET['shift_id'] ?? 'NOT SET'));
    error_log("notes: " . ($_POST['notes'] ?? $_GET['notes'] ?? 'NOT SET'));
    
    $request_date = $_POST['request_date'] ?? $_GET['request_date'] ?? '';
    $request_type = $_POST['request_type'] ?? $_GET['request_type'] ?? '';
    $shift_id = $_POST['shift_id'] ?? $_GET['shift_id'] ?? null;
    $notes = trim($_POST['notes'] ?? $_GET['notes'] ?? '');
    
    // For Admin/Manager: they can request for other employees
    $target_employee_id = $_POST['employee_id'] ?? $_GET['employee_id'] ?? null;
    
    if (empty($request_date) || empty($request_type)) {
        error_log("ERROR: Required fields missing - request_date: '$request_date', request_type: '$request_type'");
        echo json_encode(['success' => false, 'error' => 'Required fields missing: request_date and request_type']);
        exit();
    }
    
    // Convert request_type name to type_id
    $typeQuery = $shiftConn->query("SELECT type_id FROM request_types WHERE type_name = '" . $shiftConn->real_escape_string($request_type) . "' LIMIT 1");
    if (!$typeQuery || $typeQuery->num_rows === 0) {
        echo json_encode(['success' => false, 'error' => 'Invalid request type']);
        exit();
    }
    $typeRow = $typeQuery->fetch_assoc();
    $request_type_id = $typeRow['type_id'];
    
    // If employee_id not provided (for regular employees), get it from user_id
    if (empty($target_employee_id)) {
        // For regular employees, we need to get employee_id from user_id
        $empQuery = $empConn->query("SELECT employee_id FROM employees WHERE user_id = '$userId' LIMIT 1");
        if ($empQuery && $empQuery->num_rows > 0) {
            $empRow = $empQuery->fetch_assoc();
            $target_employee_id = $empRow['employee_id'];
        } else {
            echo json_encode(['success' => false, 'error' => 'Employee not found for this user']);
            exit();
        }
    }
    
    // Determine status based on role
    if (in_array($role, ['Admin', 'Manager'])) {
        // Auto-approved for Admins/Managers
        $statusQuery = $shiftConn->query("SELECT status_id FROM request_statuses WHERE status_name = 'approved'");
        $statusRow = $statusQuery->fetch_assoc();
        $status_id = $statusRow['status_id'];
        $approved_by = $employeeId;
        $approved_at = date('Y-m-d H:i:s');
    } else {
        // Pending for regular employees
        $statusQuery = $shiftConn->query("SELECT status_id FROM request_statuses WHERE status_name = 'pending'");
        $statusRow = $statusQuery->fetch_assoc();
        $status_id = $statusRow['status_id'];
        $approved_by = null;
        $approved_at = null;
    }
    
    // Set shift_id to null for day_off requests
    if ($request_type === 'day_off' || empty($shift_id)) {
        $shift_id = null;
    }
    
    // Generate a unique request_id
    $request_id = generateUniqueId();
    
    // Insert the request
    $stmt = $shiftConn->prepare("
        INSERT INTO employee_shift_requests 
        (request_id, employee_id, shift_id, request_date, request_type_id, status_id, 
         approver_id, approved_at, notes, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
    ");
    
    if (!$stmt) {
        echo json_encode(['success' => false, 'error' => 'Prepare failed: ' . $shiftConn->error]);
        exit();
    }
    
    $stmt->bind_param(
        "sssssssss",
        $request_id,
        $target_employee_id,
        $shift_id,
        $request_date,
        $request_type_id,
        $status_id,
        $approved_by,
        $approved_at,
        $notes
    );
    
    if ($stmt->execute()) {
        // Only requests from Admins and Managers are approved at once. (This compared the status with itself, so
        // pending requests from employees were written into the schedule before anyone approved them.)
        if (in_array($role, ['Admin', 'Manager'])) {
            applyRequestToSchedule($request_id, $target_employee_id, $request_date, $request_type, $shift_id);
            hr3_notify_shift_request_decided($request_id, true, $userId);
        } else {
            hr3_notify_shift_request_submitted($request_id, $userId);
        }
        
        echo json_encode([
            'success' => true,
            'message' => in_array($role, ['Admin', 'Manager']) 
                ? 'Shift request submitted and auto-approved!' 
                : 'Shift request submitted successfully!',
            'request_id' => $request_id
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => 'Database error: ' . $stmt->error
        ]);
    }
    $stmt->close();
}

// Helper function to generate unique ID
function generateUniqueId() {
    return bin2hex(random_bytes(16));
}

// --------------------
// FUNCTION: Apply approved request to schedule
// --------------------
function applyRequestToSchedule($request_id, $employee_id, $request_date, $request_type, $shift_id) {
    global $shiftConn;
    
    switch ($request_type) {
        case 'extra_shift':
            $status = 'scheduled';
            $sql = "
                INSERT INTO employee_schedules
                    (employee_id, work_date, shift_id, status, created_at, updated_at)
                VALUES (?, ?, ?, ?, NOW(), NOW())
                ON DUPLICATE KEY UPDATE
                    shift_id   = VALUES(shift_id),
                    status     = VALUES(status),
                    updated_at = NOW()
            ";
            $stmt = $shiftConn->prepare($sql);
            $stmt->bind_param("ssss", $employee_id, $request_date, $shift_id, $status);
            $stmt->execute();
            $stmt->close();
            break;
            
        case 'day_off':
            $stmt = $shiftConn->prepare("
                DELETE FROM employee_schedules 
                WHERE employee_id = ? AND work_date = ?
            ");
            $stmt->bind_param("ss", $employee_id, $request_date);
            $stmt->execute();
            $stmt->close();
            break;
            
        case 'half_day':
            $status = 'half_day';
            $sql = "
                INSERT INTO employee_schedules
                    (employee_id, work_date, shift_id, status, created_at, updated_at)
                VALUES (?, ?, ?, ?, NOW(), NOW())
                ON DUPLICATE KEY UPDATE
                    shift_id   = VALUES(shift_id),
                    status     = VALUES(status),
                    updated_at = NOW()
            ";
            $stmt = $shiftConn->prepare($sql);
            $stmt->bind_param("ssss", $employee_id, $request_date, $shift_id, $status);
            $stmt->execute();
            $stmt->close();
            break;
    }
}

// --------------------
// FUNCTION: Get Shift Requests
// --------------------
function getShiftRequests() {
    global $shiftConn, $empConn, $employeeId, $role, $departmentId;
    
    $filter_status = $_GET['status'] ?? null;
    $filter_employee = $_GET['employee_id'] ?? null;
    
    // Build WHERE clause based on role
    $whereClause = "WHERE 1=1";
    
    if ($role === 'Manager' && $departmentId) {
        $whereClause .= " AND e.department_id = '" . $empConn->real_escape_string($departmentId) . "'";
    } elseif ($role === 'Employee') {
        $whereClause .= " AND r.employee_id = '" . $shiftConn->real_escape_string($employeeId) . "'";
    }
    
    if ($filter_status) {
        $whereClause .= " AND rs.status_name = '" . $shiftConn->real_escape_string($filter_status) . "'";
    }
    
    if ($filter_employee) {
        $whereClause .= " AND r.employee_id = '" . $shiftConn->real_escape_string($filter_employee) . "'";
    }
    
    // Get employee lookup for names
    $employeeLookup = [];
    $empResult = $empConn->query("SELECT employee_id, CONCAT(first_name, ' ', last_name) AS fullname FROM employees");
    while ($emp = $empResult->fetch_assoc()) {
        $employeeLookup[$emp['employee_id']] = $emp['fullname'];
    }
    
    // Fetch requests
    $query = "
        SELECT 
            r.request_id,
            r.employee_id,
            r.shift_id,
            r.request_date,
            r.notes,
            r.created_at,
            r.approved_at,
            rt.type_name AS request_type,
            rs.status_name AS status,
            s.shift_code,
            s.name AS shift_name,
            s.start_time,
            s.end_time
        FROM employee_shift_requests r
        LEFT JOIN shifts s ON r.shift_id = s.shift_id
        LEFT JOIN request_types rt ON r.request_type_id = rt.type_id
        LEFT JOIN request_statuses rs ON r.status_id = rs.status_id
        LEFT JOIN hr3_employeedbhr3.employees e ON e.employee_id = r.employee_id
        $whereClause
        ORDER BY r.created_at DESC
    ";
    
    $result = safeQuery($shiftConn, $query);
    $requests = [];
    
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $requests[] = [
                'request_id' => $row['request_id'],
                'employee_id' => $row['employee_id'],
                'employee_name' => $employeeLookup[$row['employee_id']] ?? 'Unknown',
                'request_date' => $row['request_date'],
                'request_type' => $row['request_type'],
                'status' => $row['status'],
                'shift_code' => $row['shift_code'] ?? null,
                'shift_name' => $row['shift_name'] ?? null,
                'start_time' => $row['start_time'] ?? null,
                'end_time' => $row['end_time'] ?? null,
                'notes' => $row['notes'],
                'created_at' => $row['created_at'],
                'approved_at' => $row['approved_at']
            ];
        }
    }
    
    // Get counts for dashboard
    $counts = [
        'pending' => 0,
        'approved' => 0,
        'rejected' => 0
    ];
    
    if ($role === 'Admin' || $role === 'Manager') {
        // Count all requests for admin/manager view
        $countQuery = "SELECT rs.status_name, COUNT(*) as count 
                       FROM employee_shift_requests r
                       LEFT JOIN request_statuses rs ON r.status_id = rs.status_id
                       LEFT JOIN hr3_employeedbhr3.employees e ON e.employee_id = r.employee_id";
        
        if ($role === 'Manager' && $departmentId) {
            $countQuery .= " WHERE e.department_id = '" . $empConn->real_escape_string($departmentId) . "'";
        }
        
        $countQuery .= " GROUP BY rs.status_name";
        
        $countResult = safeQuery($shiftConn, $countQuery);
        if ($countResult) {
            while ($row = $countResult->fetch_assoc()) {
                $counts[$row['status_name']] = $row['count'];
            }
        }
    } else {
        // For employees, only count their own requests
        $countResult = safeQuery($shiftConn, "
            SELECT rs.status_name, COUNT(*) as count 
            FROM employee_shift_requests r
            LEFT JOIN request_statuses rs ON r.status_id = rs.status_id
            WHERE r.employee_id = '$employeeId'
            GROUP BY rs.status_name
        ");
        
        if ($countResult) {
            while ($row = $countResult->fetch_assoc()) {
                $counts[$row['status_name']] = $row['count'];
            }
        }
    }
    
    echo json_encode([
        'success' => true,
        'requests' => $requests,
        'counts' => $counts,
        'total' => count($requests)
    ]);
}
// --------------------
// FUNCTION: Handle Approve Request - UPDATED
// --------------------
function handleApproveRequest() {
    global $shiftConn, $employeeId, $role;
    
    // Accept both GET and POST parameters
    $request_id = $_POST['request_id'] ?? $_GET['request_id'] ?? null;
    
    if (!$request_id) {
        echo json_encode(['success' => false, 'error' => 'Request ID required']);
        exit();
    }
    
    // Debug logging
    error_log("=== APPROVE REQUEST DEBUG ===");
    error_log("Request ID: " . $request_id);
    error_log("Employee ID: " . $employeeId);
    error_log("Role: " . $role);
    
    // Check if user has permission to approve
    if (!in_array($role, ['Admin', 'Manager'])) {
        echo json_encode(['success' => false, 'error' => 'Permission denied']);
        exit();
    }
    
    // Get approved status ID
    $approvedStatusQuery = $shiftConn->query("SELECT status_id FROM request_statuses WHERE status_name = 'approved'");
    if (!$approvedStatusQuery || $approvedStatusQuery->num_rows === 0) {
        echo json_encode(['success' => false, 'error' => 'Approved status not found in database']);
        exit();
    }
    $approvedStatusRow = $approvedStatusQuery->fetch_assoc();
    $approved_status_id = $approvedStatusRow['status_id'];
    
    // Get request details
    $stmt = $shiftConn->prepare("
        SELECT r.employee_id, r.shift_id, r.request_date, rt.type_name AS request_type
        FROM employee_shift_requests r
        LEFT JOIN request_types rt ON r.request_type_id = rt.type_id
        WHERE r.request_id = ?
        LIMIT 1
    ");
    if (!$stmt) {
        echo json_encode(['success' => false, 'error' => 'Prepare failed: ' . $shiftConn->error]);
        exit();
    }
    
    $stmt->bind_param("s", $request_id);
    if (!$stmt->execute()) {
        echo json_encode(['success' => false, 'error' => 'Execute failed: ' . $stmt->error]);
        exit();
    }
    
    $result = $stmt->get_result();
    $requestDetails = $result->fetch_assoc();
    $stmt->close();
    
    if (!$requestDetails) {
        echo json_encode(['success' => false, 'error' => 'Request not found']);
        exit();
    }
    
    // Log details
    error_log("Request details: " . print_r($requestDetails, true));
    
    // Update request status
    $updateStmt = $shiftConn->prepare("
        UPDATE employee_shift_requests
        SET status_id = ?,
            approver_id = ?, 
            approved_at = NOW(),
            updated_at = NOW()
        WHERE request_id = ?
    ");
    
    if (!$updateStmt) {
        echo json_encode(['success' => false, 'error' => 'Update prepare failed: ' . $shiftConn->error]);
        exit();
    }
    
    $updateStmt->bind_param("sss", $approved_status_id, $employeeId, $request_id);
    
    if ($updateStmt->execute()) {
        // Apply to schedule
        applyRequestToSchedule(
            $request_id,
            $requestDetails['employee_id'],
            $requestDetails['request_date'],
            $requestDetails['request_type'],
            $requestDetails['shift_id']
        );
        hr3_notify_shift_request_decided($request_id, true, hr3_employee_info($employeeId)[0] ?? null);
        
        echo json_encode([
            'success' => true,
            'message' => 'Request approved and applied to schedule'
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => 'Database update error: ' . $updateStmt->error
        ]);
    }
    $updateStmt->close();
}

// --------------------
// FUNCTION: Handle Reject Request - UPDATED
// --------------------
function handleRejectRequest() {
    global $shiftConn, $employeeId, $role;
    
    // Accept both GET and POST parameters
    $request_id = $_POST['request_id'] ?? $_GET['request_id'] ?? null;
    
    if (!$request_id) {
        echo json_encode(['success' => false, 'error' => 'Request ID required']);
        exit();
    }
    
    // Check if user has permission to reject
    if (!in_array($role, ['Admin', 'Manager'])) {
        echo json_encode(['success' => false, 'error' => 'Permission denied']);
        exit();
    }
    
    // Get rejected status ID
    $rejectedStatusQuery = $shiftConn->query("SELECT status_id FROM request_statuses WHERE status_name = 'rejected'");
    if (!$rejectedStatusQuery || $rejectedStatusQuery->num_rows === 0) {
        echo json_encode(['success' => false, 'error' => 'Rejected status not found in database']);
        exit();
    }
    $rejectedStatusRow = $rejectedStatusQuery->fetch_assoc();
    $rejected_status_id = $rejectedStatusRow['status_id'];
    
    $stmt = $shiftConn->prepare("
        UPDATE employee_shift_requests
        SET status_id = ?,
            approver_id = ?,
            approved_at = NOW(),
            updated_at = NOW()
        WHERE request_id = ?
    ");
    
    if (!$stmt) {
        echo json_encode(['success' => false, 'error' => 'Prepare failed: ' . $shiftConn->error]);
        exit();
    }
    
    $stmt->bind_param("sss", $rejected_status_id, $employeeId, $request_id);
    
    if ($stmt->execute()) {
        hr3_notify_shift_request_decided($request_id, false, hr3_employee_info($employeeId)[0] ?? null);
        echo json_encode([
            'success' => true,
            'message' => 'Request rejected'
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => 'Database error: ' . $stmt->error
        ]);
    }
    $stmt->close();
}

// --------------------
// FUNCTION: Handle Delete Request - UPDATED
// --------------------
function handleDeleteRequest() {
    global $shiftConn, $employeeId, $role;
    
    // Accept both GET and POST parameters
    $request_ids = $_POST['request_id'] ?? $_GET['request_id'] ?? [];
    
    if (empty($request_ids)) {
        echo json_encode(['success' => false, 'error' => 'No requests selected']);
        exit();
    }
    
    // Convert to array if it's a single ID
    if (!is_array($request_ids)) {
        $request_ids = [$request_ids];
    }
    
    // Debug logging
    error_log("=== DELETE REQUEST DEBUG ===");
    error_log("Request IDs: " . print_r($request_ids, true));
    error_log("Employee ID: " . $employeeId);
    error_log("Role: " . $role);
    
    // Check permissions
    $placeholders = implode(',', array_fill(0, count($request_ids), '?'));
    $types = str_repeat('s', count($request_ids));
    
    // For employees, they can only delete their own pending requests
    if ($role === 'Employee') {
        // Get pending status ID
        $pendingStatusQuery = $shiftConn->query("SELECT status_id FROM request_statuses WHERE status_name = 'pending'");
        if (!$pendingStatusQuery || $pendingStatusQuery->num_rows === 0) {
            echo json_encode(['success' => false, 'error' => 'Pending status not found in database']);
            exit();
        }
        $pendingStatusRow = $pendingStatusQuery->fetch_assoc();
        $pending_status_id = $pendingStatusRow['status_id'];
        
        $stmt = $shiftConn->prepare("
            DELETE FROM employee_shift_requests 
            WHERE request_id IN ($placeholders) 
            AND employee_id = ?
            AND status_id = ?
        ");
        
        if (!$stmt) {
            echo json_encode(['success' => false, 'error' => 'Prepare failed: ' . $shiftConn->error]);
            exit();
        }
        
        $params = array_merge($request_ids, [$employeeId, $pending_status_id]);
        $stmt->bind_param($types . 'ss', ...$params);
    } else {
        // Admin/Manager can delete any request
        $stmt = $shiftConn->prepare("
            DELETE FROM employee_shift_requests 
            WHERE request_id IN ($placeholders)
        ");
        
        if (!$stmt) {
            echo json_encode(['success' => false, 'error' => 'Prepare failed: ' . $shiftConn->error]);
            exit();
        }
        
        $stmt->bind_param($types, ...$request_ids);
    }
    
    if ($stmt->execute()) {
        $affected_rows = $stmt->affected_rows;
        echo json_encode([
            'success' => true,
            'message' => $affected_rows . ' request(s) deleted',
            'deleted_count' => $affected_rows
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => 'Database error: ' . $stmt->error
        ]);
    }
    $stmt->close();
}

// --------------------
// FUNCTION: Get Shift Data (UPDATED FOR BETTER ROLE HANDLING)
// --------------------
// --------------------
// FUNCTION: Get Shift Data (UPDATED FOR BETTER ROLE HANDLING)
// --------------------
function getShiftData() {
    global $shiftConn, $empConn, $employee, $role, $departmentId, $employeeId;
    
    $year  = $_GET['year']  ?? date('Y');
    $month = $_GET['month'] ?? date('m');
    $week_start = $_GET['week_start'] ?? null;

    // If week_start provided, calculate week range
    if ($week_start) {
        $week_start = date('Y-m-d', strtotime($week_start));
        $week_end = date('Y-m-d', strtotime("$week_start +6 days"));
        $dateFilter = "AND work_date BETWEEN '$week_start' AND '$week_end'";
        $dateType = 'week';
    } else {
        // Default to current month
        $month_start = date('Y-m-01', strtotime("$year-$month-01"));
        $month_end   = date('Y-m-t', strtotime($month_start));
        $dateFilter = "AND work_date BETWEEN '$month_start' AND '$month_end'";
        $dateType = 'month';
    }

    // Fetch shifts master list
    $shiftsArray = [];
    $shiftsResult = safeQuery($shiftConn, "SELECT shift_id, shift_code, start_time, end_time FROM shifts ORDER BY start_time");
    if ($shiftsResult) {
        while ($row = $shiftsResult->fetch_assoc()) {
            $shiftsArray[$row['shift_id']] = $row;
        }
    }

    // Initialize response array
    $response = [
        'employee' => [
            'employee_id' => $employeeId,
            'fullname' => $employee['first_name'] . ' ' . $employee['last_name'],
            'employee_code' => $employee['employee_code'],
            'department_name' => $employee['department_name']
        ],
        'role' => $role,
        'date_range' => [
            'type' => $dateType,
            'start' => $week_start ?? $month_start ?? null,
            'end' => $week_end ?? $month_end ?? null
        ]
    ];

    // Fetch dropdown data for forms
    $response['dropdowns'] = getDropdownData();

    // ROLE-BASED SHIFT DATA
    if ($role === 'Admin') {
        // ADMIN - View all schedules across the organization
        
        // Get filter parameters for admin
        $filter_dept = $_GET['department'] ?? null;
        $filter_position = $_GET['position'] ?? null;
        
        // Build employee filter
        $empFilter = '';
        $empJoin = '';
        
        if ($filter_dept) {
            $empFilter .= " AND e.department_id = '" . $empConn->real_escape_string($filter_dept) . "'";
            $empJoin = "JOIN hr3_employeedbhr3.employees e ON es.employee_id = e.employee_id";
        }
        
        if ($filter_position) {
            $empFilter .= " AND e.position_id = '" . $empConn->real_escape_string($filter_position) . "'";
            $empJoin = $empJoin ?: "JOIN hr3_employeedbhr3.employees e ON es.employee_id = e.employee_id";
        }
        
        // Get all scheduled employees for the date range
        $scheduledEmployees = [];
        $schedulesQuery = safeQuery($shiftConn, "
            SELECT DISTINCT es.employee_id
            FROM employee_schedules es
            $empJoin
            WHERE 1=1 $dateFilter $empFilter
            ORDER BY es.work_date
        ");
        
        if ($schedulesQuery) {
            while ($row = $schedulesQuery->fetch_assoc()) {
                $scheduledEmployees[] = $row['employee_id'];
            }
        }
        
        // Get employee details for scheduled employees
        $employeeDetails = [];
        if (!empty($scheduledEmployees)) {
            $empIds = "'" . implode("','", array_map([$empConn, 'real_escape_string'], $scheduledEmployees)) . "'";
            $empDetailsQuery = safeQuery($empConn, "
                SELECT 
                    e.employee_id,
                    e.employee_code,
                    CONCAT(e.first_name, ' ', e.last_name) AS fullname,
                    d.name AS department_name,
                    p.title AS position_name
                FROM employees e
                LEFT JOIN departments d ON e.department_id = d.department_id
                LEFT JOIN positions p ON e.position_id = p.position_id
                WHERE e.employee_id IN ($empIds)
                ORDER BY e.first_name, e.last_name
            ");
            
            if ($empDetailsQuery) {
                while ($row = $empDetailsQuery->fetch_assoc()) {
                    $employeeDetails[$row['employee_id']] = $row;
                }
            }
        }
        
        // Get all schedules for the filtered employees
        $allSchedules = [];
        if (!empty($scheduledEmployees)) {
            $empIdsString = "'" . implode("','", array_map([$shiftConn, 'real_escape_string'], $scheduledEmployees)) . "'";
            $schedulesResult = safeQuery($shiftConn, "
                SELECT es.employee_id, es.work_date, es.shift_id, es.notes
                FROM employee_schedules es
                WHERE es.employee_id IN ($empIdsString) $dateFilter
                ORDER BY es.employee_id, es.work_date
            ");
            
            if ($schedulesResult) {
                while ($row = $schedulesResult->fetch_assoc()) {
                    $allSchedules[$row['employee_id']][$row['work_date']] = [
                        'shift_id' => $row['shift_id'],
                        'notes' => $row['notes'] ?? ''
                    ];
                }
            }
        }
        
        // Format the response for Admin - Group schedules by employee
        $schedules = [];
        foreach ($employeeDetails as $empId => $empInfo) {
            $employeeSchedules = [];
            
            // Generate dates for the range
            if ($dateType === 'week') {
                $current = strtotime($week_start);
                $end = strtotime($week_end);
                while ($current <= $end) {
                    $date = date('Y-m-d', $current);
                    $schedule = $allSchedules[$empId][$date] ?? null;
                    
                    if ($schedule) {
                        $shiftId = $schedule['shift_id'];
                        $shiftCode = ($shiftId && isset($shiftsArray[$shiftId])) ? 
                            strtoupper($shiftsArray[$shiftId]['shift_code']) : 'Off';
                        $shiftTime = ($shiftId && isset($shiftsArray[$shiftId])) ? 
                            $shiftsArray[$shiftId]['start_time'] . ' - ' . $shiftsArray[$shiftId]['end_time'] : '';
                    } else {
                        $shiftCode = 'Off';
                        $shiftTime = '';
                    }
                    
                    $employeeSchedules[] = [
                        'work_date' => $date,
                        'shift_code' => $shiftCode,
                        'shift_time' => $shiftTime,
                        'note' => $schedule['notes'] ?? ''
                    ];
                    
                    $current = strtotime('+1 day', $current);
                }
            } else {
                // For month view, return all schedules
                if (isset($allSchedules[$empId])) {
                    foreach ($allSchedules[$empId] as $date => $schedule) {
                        $shiftId = $schedule['shift_id'];
                        $shiftCode = ($shiftId && isset($shiftsArray[$shiftId])) ? 
                            strtoupper($shiftsArray[$shiftId]['shift_code']) : 'Off';
                        $shiftTime = ($shiftId && isset($shiftsArray[$shiftId])) ? 
                            $shiftsArray[$shiftId]['start_time'] . ' - ' . $shiftsArray[$shiftId]['end_time'] : '';
                        
                        $employeeSchedules[] = [
                            'work_date' => $date,
                            'shift_code' => $shiftCode,
                            'shift_time' => $shiftTime,
                            'note' => $schedule['notes'] ?? ''
                        ];
                    }
                }
            }
            
            // Group by employee
            $schedules[] = [
                'employee' => [
                    'employee_id' => $empInfo['employee_id'],
                    'employee_code' => $empInfo['employee_code'],
                    'fullname' => $empInfo['fullname'],
                    'department_name' => $empInfo['department_name'],
                    'position_name' => $empInfo['position_name']
                ],
                'schedules' => $employeeSchedules
            ];
        }
        
        $response['schedules'] = $schedules;
        $response['filter'] = [
            'department' => $filter_dept,
            'position' => $filter_position
        ];
        
    } elseif ($role === 'Manager') {
        // MANAGER - View schedules for their department only
        
        if (!$departmentId) {
            $response['error'] = 'Manager is not assigned to a department';
            echo json_encode($response);
            exit();
        }
        
        // Get filter parameters for manager
        $filter_position = $_GET['position'] ?? null;
        
        // Get employees in manager's department
        $departmentEmployees = [];
        $empQueryStr = "
            SELECT 
                e.employee_id,
                e.employee_code,
                CONCAT(e.first_name, ' ', e.last_name) AS fullname,
                d.name AS department_name,
                p.title AS position_name
            FROM employees e
            LEFT JOIN departments d ON e.department_id = d.department_id
            LEFT JOIN positions p ON e.position_id = p.position_id
            WHERE e.department_id = '" . $empConn->real_escape_string($departmentId) . "'
        ";
        
        if ($filter_position) {
            $empQueryStr .= " AND e.position_id = '" . $empConn->real_escape_string($filter_position) . "'";
        }
        
        $empQueryStr .= " ORDER BY e.first_name, e.last_name";
        
        $empDetailsQuery = safeQuery($empConn, $empQueryStr);
        if ($empDetailsQuery) {
            while ($row = $empDetailsQuery->fetch_assoc()) {
                $departmentEmployees[$row['employee_id']] = $row;
            }
        }
        
        // Get all schedules for department employees
        $departmentSchedules = [];
        if (!empty($departmentEmployees)) {
            $empIds = array_keys($departmentEmployees);
            $empIdsString = "'" . implode("','", array_map([$shiftConn, 'real_escape_string'], $empIds)) . "'";
            
            $schedulesResult = safeQuery($shiftConn, "
                SELECT es.employee_id, es.work_date, es.shift_id, es.notes
                FROM employee_schedules es
                WHERE es.employee_id IN ($empIdsString) $dateFilter
                ORDER BY es.employee_id, es.work_date
            ");
            
            if ($schedulesResult) {
                while ($row = $schedulesResult->fetch_assoc()) {
                    $departmentSchedules[$row['employee_id']][$row['work_date']] = [
                        'shift_id' => $row['shift_id'],
                        'notes' => $row['notes'] ?? ''
                    ];
                }
            }
        }
        
        // Format the response for Manager - Group schedules by employee
        $schedules = [];
        foreach ($departmentEmployees as $empId => $empInfo) {
            $employeeSchedules = [];
            
            // Generate dates for the range
            if ($dateType === 'week') {
                $current = strtotime($week_start);
                $end = strtotime($week_end);
                while ($current <= $end) {
                    $date = date('Y-m-d', $current);
                    $schedule = $departmentSchedules[$empId][$date] ?? null;
                    
                    if ($schedule) {
                        $shiftId = $schedule['shift_id'];
                        $shiftCode = ($shiftId && isset($shiftsArray[$shiftId])) ? 
                            strtoupper($shiftsArray[$shiftId]['shift_code']) : 'Off';
                        $shiftTime = ($shiftId && isset($shiftsArray[$shiftId])) ? 
                            $shiftsArray[$shiftId]['start_time'] . ' - ' . $shiftsArray[$shiftId]['end_time'] : '';
                    } else {
                        $shiftCode = 'Off';
                        $shiftTime = '';
                    }
                    
                    $employeeSchedules[] = [
                        'work_date' => $date,
                        'shift_code' => $shiftCode,
                        'shift_time' => $shiftTime,
                        'note' => $schedule['notes'] ?? ''
                    ];
                    
                    $current = strtotime('+1 day', $current);
                }
            } else {
                // For month view, return all schedules
                if (isset($departmentSchedules[$empId])) {
                    foreach ($departmentSchedules[$empId] as $date => $schedule) {
                        $shiftId = $schedule['shift_id'];
                        $shiftCode = ($shiftId && isset($shiftsArray[$shiftId])) ? 
                            strtoupper($shiftsArray[$shiftId]['shift_code']) : 'Off';
                        $shiftTime = ($shiftId && isset($shiftsArray[$shiftId])) ? 
                            $shiftsArray[$shiftId]['start_time'] . ' - ' . $shiftsArray[$shiftId]['end_time'] : '';
                        
                        $employeeSchedules[] = [
                            'work_date' => $date,
                            'shift_code' => $shiftCode,
                            'shift_time' => $shiftTime,
                            'note' => $schedule['notes'] ?? ''
                        ];
                    }
                }
            }
            
            // Group by employee
            $schedules[] = [
                'employee' => [
                    'employee_id' => $empInfo['employee_id'],
                    'employee_code' => $empInfo['employee_code'],
                    'fullname' => $empInfo['fullname'],
                    'department_name' => $empInfo['department_name'],
                    'position_name' => $empInfo['position_name']
                ],
                'schedules' => $employeeSchedules
            ];
        }
        
        $response['schedules'] = $schedules;
        $response['department'] = [
            'id' => $departmentId,
            'name' => $employee['department_name']
        ];
        $response['filter'] = [
            'position' => $filter_position
        ];
        
    } else {
        // EMPLOYEE - View only their own schedule
        
        $schedules = [];
        
        // Get employee's schedules
        $res = safeQuery($shiftConn, "
            SELECT employee_id, shift_id, work_date, notes 
            FROM employee_schedules 
            WHERE employee_id = '$employeeId' $dateFilter
            ORDER BY work_date ASC
        ");
        
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $shiftId = $row['shift_id'];
                $shiftCode = ($shiftId && isset($shiftsArray[$shiftId])) ? 
                    strtoupper($shiftsArray[$shiftId]['shift_code']) : 'Off';
                $shiftTime = ($shiftId && isset($shiftsArray[$shiftId])) ? 
                    $shiftsArray[$shiftId]['start_time'] . ' - ' . $shiftsArray[$shiftId]['end_time'] : '';
                
                $schedules[] = [
                    'work_date'  => $row['work_date'],
                    'shift_code' => $shiftCode,
                    'shift_time' => $shiftTime,
                    'note'       => $row['notes'] ?? ''
                ];
            }
        }
        
        // If no schedules, return a default "Off" schedule for today
        if (empty($schedules) && $dateType === 'month') {
            $today = date('Y-m-d');
            if (strtotime($today) >= strtotime($month_start) && strtotime($today) <= strtotime($month_end)) {
                $schedules[] = [
                    'work_date'  => $today,
                    'shift_code' => 'Off',
                    'shift_time' => '',
                    'note'       => 'No schedule assigned'
                ];
            }
        }
        
        $response['schedules'] = $schedules;
    }

    // Add shift master data for reference
    $response['shift_master'] = [];
    foreach ($shiftsArray as $shiftId => $shift) {
        $response['shift_master'][] = [
            'shift_id' => $shiftId,
            'shift_code' => strtoupper($shift['shift_code']),
            'start_time' => $shift['start_time'],
            'end_time' => $shift['end_time']
        ];
    }

    // Add summary stats for Admin/Manager
    if ($role === 'Admin' || $role === 'Manager') {
        $today = date('Y-m-d');
        $totalEmployees = count($response['schedules']);
        $totalSchedules = 0;
        $scheduledToday = 0;
        
        // Calculate totals
        foreach ($response['schedules'] as $employeeSchedule) {
            $totalSchedules += count($employeeSchedule['schedules']);
            
            // Count scheduled today
            foreach ($employeeSchedule['schedules'] as $schedule) {
                if ($schedule['work_date'] === $today && $schedule['shift_code'] !== 'Off') {
                    $scheduledToday++;
                }
            }
        }
        
        $response['summary'] = [
            'total_employees' => $totalEmployees,
            'total_schedules' => $totalSchedules,
            'scheduled_today' => $scheduledToday
        ];
    }

    echo json_encode($response);
}

// --------------------
// FUNCTION: Get Dropdown Data
// --------------------
function getDropdownData() {
    global $shiftConn, $empConn, $employeeId, $role, $departmentId;
    
    $data = [];
    
    // Get employees for dropdown (Admin sees all, Manager sees department, Employee sees only self)
    if (in_array($role, ['Admin', 'Manager'])) {
        $empQuery = "SELECT employee_id, CONCAT(first_name, ' ', last_name) AS fullname FROM employees";
        
        if ($role === 'Manager' && $departmentId) {
            $empQuery .= " WHERE department_id = '" . $empConn->real_escape_string($departmentId) . "'";
        }
        
        $empQuery .= " ORDER BY first_name, last_name";
        $empResult = $empConn->query($empQuery);
        
        $employees = [];
        while ($row = $empResult->fetch_assoc()) {
            $employees[] = $row;
        }
        $data['employees'] = $employees;
    }
    
    // Get shifts
    $shiftsResult = $shiftConn->query("SELECT shift_id, shift_code, name, start_time, end_time FROM shifts ORDER BY start_time");
    $shifts = [];
    while ($row = $shiftsResult->fetch_assoc()) {
        $shifts[] = $row;
    }
    $data['shifts'] = $shifts;
    
    // Get request types
    $typesResult = $shiftConn->query("SELECT type_id, type_name FROM request_types WHERE is_active = 1 ORDER BY type_name");
    $request_types = [];
    while ($row = $typesResult->fetch_assoc()) {
        $request_types[] = $row;
    }
    $data['request_types'] = $request_types;
    
    return $data;
}
?>