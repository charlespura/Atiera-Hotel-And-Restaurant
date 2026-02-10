<?php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Include mobile heartbeat file
require_once '../config/mobile_heartbeat.php';
updateMobileApiHeartbeat('Mobile Timesheet API', 'success', null, 'mobile_timesheetApi.php');

include __DIR__ . '/../dbconnection/dbEmployee.php'; // Employee DB
$empConn = $conn;

include __DIR__ . '/../dbconnection/mainDb.php'; // Timesheet DB
$mainConn = $conn;

// --------------------
// Get user_id from GET or POST
// --------------------
$userId = $_GET['user_id'] ?? $_POST['user_id'] ?? null;
$year   = $_GET['year'] ?? $_POST['year'] ?? null;
$month  = $_GET['month'] ?? $_POST['month'] ?? null;
$action = $_GET['action'] ?? $_POST['action'] ?? 'get_timesheets';

if (!$userId) {
    echo json_encode(['status'=>'error', 'message'=>'User ID required']);
    exit();
}

// --------------------
// Get user role from session/database
// --------------------
// First, get employee info to get employee_id and department_id
$empQuery = $empConn->query("
    SELECT employee_id, CONCAT(first_name,' ',last_name) AS fullname,
           department_id, position_id
    FROM employees
    WHERE user_id = '$userId'
");
$employee = $empQuery->fetch_assoc();

if (!$employee) {
    echo json_encode(['status'=>'error', 'message'=>'Employee not found']);
    exit();
}

$employeeId = $employee['employee_id'];
$userDepartmentId = $employee['department_id'];

// Get user role (simplified - you might need to adjust based on your role system)
$roleQuery = $mainConn->query("
    SELECT r.name AS role_name
    FROM user_roles ur
    LEFT JOIN roles r ON ur.role_id = r.role_id
    WHERE ur.user_id = '$userId'
    LIMIT 1
");

$roleData = $roleQuery->fetch_assoc();
$role = $roleData['role_name'] ?? 'Employee';

// Check if user has multiple roles (like in your web code)
if (strpos($role, ',') !== false) {
    $roleArray = explode(',', $role);
    $role = trim($roleArray[0]); // Take the first role
}

$canEdit = in_array($role, ['Admin','Manager']);

// --------------------
// Route based on action
// --------------------
switch ($action) {
    case 'get_timesheets':
        getTimesheets($employee);
        break;
        
    case 'approve_timesheet':
        approveTimesheet();
        break;
        
    case 'reject_timesheet':
        rejectTimesheet();
        break;
        
    case 'bulk_action':
        bulkTimesheetAction();
        break;
        
    case 'get_filters':
        getFilterData();
        break;
        
    case 'get_departments':
        getDepartments();
        break;
        
    case 'get_positions':
        getPositions();
        break;
        
    default:
        getTimesheets($employee);
        break;
}

// --------------------
// FUNCTION: Get Timesheets with RBAC
// --------------------
function getTimesheets($employee) {
    global $mainConn, $empConn, $userId, $year, $month;
    global $role, $employeeId, $userDepartmentId, $canEdit;
    
    // Build filters based on role (mirroring your web code)
    $filters = [];
    
    // Employees: only their own
    if ($role === 'Employee') {
        $filters[] = "t.user_id = '" . $mainConn->real_escape_string($userId) . "'";
    }
    // Managers: only employees in their department
    elseif ($role === 'Manager' && $userDepartmentId) {
        $filters[] = "e.department_id = '" . $mainConn->real_escape_string($userDepartmentId) . "'";
    }
    // Admin: no restriction
    
    // Additional filters from GET/POST
    if (!empty($_GET['employee_name'])) {
        $filters[] = "CONCAT(e.first_name,' ',e.last_name) LIKE '%".$mainConn->real_escape_string($_GET['employee_name'])."%'";
    }
    if (!empty($_GET['department'])) {
        $filters[] = "e.department_id = '".$mainConn->real_escape_string($_GET['department'])."'";
    }
    if (!empty($_GET['position'])) {
        $filters[] = "e.position_id = '".$mainConn->real_escape_string($_GET['position'])."'";
    }
    if (!empty($_GET['status'])) {
        $filters[] = "t.status = '".$mainConn->real_escape_string($_GET['status'])."'";
    }
    if (!empty($_GET['start_date']) && !empty($_GET['end_date'])) {
        $filters[] = "t.period_start BETWEEN '".$mainConn->real_escape_string($_GET['start_date'])."' AND '".$mainConn->real_escape_string($_GET['end_date'])."'";
    }
    
    // Date filter for month/year
    if ($year && $month) {
        $monthStart = date('Y-m-01', strtotime("$year-$month-01"));
        $monthEnd   = date('Y-m-t', strtotime($monthStart));
        $filters[] = "t.period_start BETWEEN '$monthStart' AND '$monthEnd'";
    }
    
    $where = !empty($filters) ? "WHERE " . implode(" AND ", $filters) : "";
    
    // Fetch timesheets
    $sql = "
    SELECT 
        t.*, 
        CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
        d.name AS department_name,
        p.title AS position_title,
        s.shift_code,
        s.start_time AS shift_start,
        s.end_time AS shift_end
    FROM timesheet t
    INNER JOIN hr3_employeedbhr3.employees e ON t.user_id = e.user_id
    LEFT JOIN hr3_employeedbhr3.departments d ON e.department_id = d.department_id
    LEFT JOIN hr3_employeedbhr3.positions p ON e.position_id = p.position_id
    LEFT JOIN employee_schedules es ON t.schedule_id = es.schedule_id
    LEFT JOIN shifts s ON es.shift_id = s.shift_id
    $where
    ORDER BY t.period_start DESC
    ";
    
    $result = $mainConn->query($sql);
    
    if (!$result) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Database query failed: ' . $mainConn->error
        ]);
        exit();
    }
    
    $timesheets = [];
    $totalWorkedHours = 0;
    
    if ($result->num_rows > 0) {
        function formatHours($decimalHours) {
            if ($decimalHours == 0 || $decimalHours == null) {
                return "0";
            }
            $hours = floor($decimalHours);
            $minutes = round(($decimalHours - $hours) * 60);
            return ($hours > 0 ? $hours . ' hr' . ($hours > 1 ? 's ' : ' ') : '') . 
                   ($minutes > 0 ? $minutes . ' min' : '');
        }
        
        while ($row = $result->fetch_assoc()) {
            $totalHours = floatval($row['total_hours']);
            $totalWorkedHours += $totalHours;
            
            $timesheets[] = [
                'timesheet_id'    => $row['timesheet_id'],
                'period_start'    => $row['period_start'],
                'period_end'      => $row['period_end'],
                'total_hours'     => formatHours($totalHours),
                'raw_total_hours' => $row['total_hours'],
                'overtime_hours'  => formatHours(floatval($row['overtime_hours'])),
                'undertime_hours' => formatHours(floatval($row['undertime_hours'])),
                'break_hours'     => formatHours(floatval($row['break_hours'])),
                'status'          => $row['status'],
                'remarks'         => $row['remarks'],
                'employee_name'   => $row['employee_name'],
                'department_name' => $row['department_name'] ?? 'N/A',
                'position_title'  => $row['position_title'] ?? 'N/A',
                'shift_code'      => $row['shift_code'] ?? 'Off',
                'shift_time'      => ($row['shift_start'] && $row['shift_end']) ? 
                                     substr($row['shift_start'], 0, 5).'-'.substr($row['shift_end'], 0, 5) : '',
                'can_edit'        => $canEdit && !in_array($row['status'], ['Approved', 'Rejected'])
            ];
        }
    }
    
    // Format total hours for display
    $totalHrs = floor($totalWorkedHours);
    $totalMins = round(($totalWorkedHours - $totalHrs) * 60);
    
    echo json_encode([
        'status'           => 'success',
        'role'             => $role,
        'can_edit'         => $canEdit,
        'timesheets'       => $timesheets,
        'total_hours'      => $totalHrs . ' hrs ' . $totalMins . ' mins',
        'total_count'      => count($timesheets),
        'employee'         => [
            'employee_id'  => $employeeId,
            'fullname'     => $employee['fullname'],
            'department_id'=> $userDepartmentId
        ]
    ]);
}

// --------------------
// FUNCTION: Approve Timesheet
// --------------------
function approveTimesheet() {
    global $mainConn, $empConn, $userId;
    global $role, $employeeId, $userDepartmentId, $canEdit;
    
    if (!$canEdit) {
        echo json_encode(['status' => 'error', 'message' => 'Permission denied']);
        exit();
    }
    
    $timesheetId = $_POST['timesheet_id'] ?? $_GET['timesheet_id'] ?? null;
    
    if (!$timesheetId) {
        echo json_encode(['status' => 'error', 'message' => 'Timesheet ID required']);
        exit();
    }
    
    // Check if timesheet exists and user has permission
    $checkSql = "
        SELECT t.*, e.department_id, e.employee_id
        FROM timesheet t
        JOIN hr3_employeedbhr3.employees e ON t.user_id = e.user_id
        WHERE t.timesheet_id = '" . $mainConn->real_escape_string($timesheetId) . "'
    ";
    
    $checkResult = $mainConn->query($checkSql);
    if (!$checkResult || $checkResult->num_rows === 0) {
        echo json_encode(['status' => 'error', 'message' => 'Timesheet not found']);
        exit();
    }
    
    $timesheet = $checkResult->fetch_assoc();
    
    // Check if already finalized
    if (in_array($timesheet['status'], ['Approved', 'Rejected'])) {
        echo json_encode(['status' => 'error', 'message' => 'Timesheet already finalized']);
        exit();
    }
    
    // Manager permission check
    if ($role === 'Manager') {
        if ($timesheet['department_id'] != $userDepartmentId) {
            echo json_encode(['status' => 'error', 'message' => 'You can only approve timesheets from your department']);
            exit();
        }
    }
    
    // Update timesheet
    $stmt = $mainConn->prepare("UPDATE timesheet SET status = 'Approved' WHERE timesheet_id = ?");
    $stmt->bind_param('s', $timesheetId);
    
    if ($stmt->execute()) {
        echo json_encode([
            'status' => 'success',
            'message' => 'Timesheet approved successfully',
            'new_status' => 'Approved'
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $stmt->error]);
    }
    
    $stmt->close();
}

// --------------------
// FUNCTION: Reject Timesheet
// --------------------
function rejectTimesheet() {
    global $mainConn, $empConn, $userId;
    global $role, $employeeId, $userDepartmentId, $canEdit;
    
    if (!$canEdit) {
        echo json_encode(['status' => 'error', 'message' => 'Permission denied']);
        exit();
    }
    
    $timesheetId = $_POST['timesheet_id'] ?? $_GET['timesheet_id'] ?? null;
    
    if (!$timesheetId) {
        echo json_encode(['status' => 'error', 'message' => 'Timesheet ID required']);
        exit();
    }
    
    // Check if timesheet exists and user has permission
    $checkSql = "
        SELECT t.*, e.department_id, e.employee_id
        FROM timesheet t
        JOIN hr3_employeedbhr3.employees e ON t.user_id = e.user_id
        WHERE t.timesheet_id = '" . $mainConn->real_escape_string($timesheetId) . "'
    ";
    
    $checkResult = $mainConn->query($checkSql);
    if (!$checkResult || $checkResult->num_rows === 0) {
        echo json_encode(['status' => 'error', 'message' => 'Timesheet not found']);
        exit();
    }
    
    $timesheet = $checkResult->fetch_assoc();
    
    // Check if already finalized
    if (in_array($timesheet['status'], ['Approved', 'Rejected'])) {
        echo json_encode(['status' => 'error', 'message' => 'Timesheet already finalized']);
        exit();
    }
    
    // Manager permission check
    if ($role === 'Manager') {
        if ($timesheet['department_id'] != $userDepartmentId) {
            echo json_encode(['status' => 'error', 'message' => 'You can only reject timesheets from your department']);
            exit();
        }
    }
    
    // Update timesheet
    $stmt = $mainConn->prepare("UPDATE timesheet SET status = 'Rejected' WHERE timesheet_id = ?");
    $stmt->bind_param('s', $timesheetId);
    
    if ($stmt->execute()) {
        echo json_encode([
            'status' => 'success',
            'message' => 'Timesheet rejected successfully',
            'new_status' => 'Rejected'
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $stmt->error]);
    }
    
    $stmt->close();
}

// --------------------
// FUNCTION: Bulk Timesheet Action
// --------------------
function bulkTimesheetAction() {
    global $mainConn, $empConn, $userId;
    global $role, $employeeId, $userDepartmentId, $canEdit;
    
    if (!$canEdit) {
        echo json_encode(['status' => 'error', 'message' => 'Permission denied']);
        exit();
    }
    
    $bulkAction = $_POST['bulk_action'] ?? $_GET['bulk_action'] ?? '';
    $timesheetIds = $_POST['timesheet_ids'] ?? $_GET['timesheet_ids'] ?? [];
    
    if (!in_array($bulkAction, ['Approved', 'Rejected'])) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid action']);
        exit();
    }
    
    if (empty($timesheetIds)) {
        echo json_encode(['status' => 'error', 'message' => 'No timesheets selected']);
        exit();
    }
    
    // Convert to array if it's a comma-separated string
    if (is_string($timesheetIds)) {
        $timesheetIds = explode(',', $timesheetIds);
    }
    
    // For managers, verify all timesheets are from their department
    if ($role === 'Manager') {
        $escapedIds = array_map(function($id) use ($mainConn) {
            return "'" . $mainConn->real_escape_string($id) . "'";
        }, $timesheetIds);
        $idsList = implode(',', $escapedIds);
        
        $checkQuery = $mainConn->query("
            SELECT COUNT(*) as invalid_count
            FROM timesheet t
            JOIN hr3_employeedbhr3.employees e ON t.user_id = e.user_id
            WHERE t.timesheet_id IN ($idsList)
            AND e.department_id != '" . $mainConn->real_escape_string($userDepartmentId) . "'
        ");
        
        $checkResult = $checkQuery->fetch_assoc();
        if ($checkResult['invalid_count'] > 0) {
            echo json_encode(['status' => 'error', 'message' => 'Cannot process timesheets from other departments']);
            exit();
        }
    }
    
    // Update all timesheets
    $escapedIds = array_map(function($id) use ($mainConn) {
        return "'" . $mainConn->real_escape_string($id) . "'";
    }, $timesheetIds);
    $idsList = implode(',', $escapedIds);
    
    $updateSql = "UPDATE timesheet SET status = '$bulkAction' WHERE timesheet_id IN ($idsList) AND status NOT IN ('Approved', 'Rejected')";
    
    if ($mainConn->query($updateSql)) {
        $affectedRows = $mainConn->affected_rows;
        
        echo json_encode([
            'status' => 'success',
            'message' => "$affectedRows timesheet(s) $bulkAction successfully",
            'count' => $affectedRows
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $mainConn->error]);
    }
}

// --------------------
// FUNCTION: Get Filter Data
// --------------------
function getFilterData() {
    global $mainConn, $empConn, $userId;
    global $role, $userDepartmentId;
    
    $response = [
        'status' => 'success',
        'role' => $role,
        'filters' => []
    ];
    
    // Get departments
    $deptQuery = "SELECT department_id, name FROM hr3_employeedbhr3.departments";
    
    if ($role == 'Manager' && $userDepartmentId) {
        $deptQuery .= " WHERE department_id = '" . $empConn->real_escape_string($userDepartmentId) . "'";
    }
    
    $deptQuery .= " ORDER BY name";
    $deptResult = $empConn->query($deptQuery);
    
    $departments = [];
    while ($row = $deptResult->fetch_assoc()) {
        $departments[] = $row;
    }
    $response['filters']['departments'] = $departments;
    
    // Get positions
    if ($role === 'Admin') {
        $posSql = "SELECT position_id, title FROM hr3_employeedbhr3.positions";
    } else if ($role === 'Manager' && $userDepartmentId) {
        $posSql = "
            SELECT DISTINCT p.position_id, p.title
            FROM hr3_employeedbhr3.positions p
            JOIN hr3_employeedbhr3.employees e ON e.position_id = p.position_id
            WHERE e.department_id = '" . $empConn->real_escape_string($userDepartmentId) . "'
        ";
    } else {
        $posSql = "SELECT position_id, title FROM hr3_employeedbhr3.positions LIMIT 0";
    }
    
    $posResult = $empConn->query($posSql);
    $positions = [];
    while ($row = $posResult->fetch_assoc()) {
        $positions[] = $row;
    }
    $response['filters']['positions'] = $positions;
    
    // Status options
    $response['filters']['statuses'] = [
        ['value' => '', 'label' => 'All'],
        ['value' => 'Pending', 'label' => 'Pending'],
        ['value' => 'Approved', 'label' => 'Approved'],
        ['value' => 'Rejected', 'label' => 'Rejected']
    ];
    
    echo json_encode($response);
}

// --------------------
// FUNCTION: Get Departments
// --------------------
function getDepartments() {
    global $empConn, $role, $userDepartmentId;
    
    $deptQuery = "SELECT department_id, name FROM hr3_employeedbhr3.departments";
    
    if ($role === 'Manager' && $userDepartmentId) {
        $deptQuery .= " WHERE department_id = '" . $empConn->real_escape_string($userDepartmentId) . "'";
    }
    
    $deptQuery .= " ORDER BY name";
    $deptResult = $empConn->query($deptQuery);
    
    $departments = [];
    while ($row = $deptResult->fetch_assoc()) {
        $departments[] = $row;
    }
    
    echo json_encode([
        'status' => 'success',
        'departments' => $departments
    ]);
}

// --------------------
// FUNCTION: Get Positions
// --------------------
function getPositions() {
    global $empConn, $role, $userDepartmentId;
    
    if ($role === 'Admin') {
        $posSql = "SELECT position_id, title FROM hr3_employeedbhr3.positions";
    } else if ($role === 'Manager' && $userDepartmentId) {
        $posSql = "
            SELECT DISTINCT p.position_id, p.title
            FROM hr3_employeedbhr3.positions p
            JOIN hr3_employeedbhr3.employees e ON e.position_id = p.position_id
            WHERE e.department_id = '" . $empConn->real_escape_string($userDepartmentId) . "'
        ";
    } else {
        $posSql = "SELECT position_id, title FROM hr3_employeedbhr3.positions LIMIT 0";
    }
    
    $posResult = $empConn->query($posSql);
    $positions = [];
    while ($row = $posResult->fetch_assoc()) {
        $positions[] = $row;
    }
    
    echo json_encode([
        'status' => 'success',
        'positions' => $positions
    ]);
}

// Close connections
$mainConn->close();
$empConn->close();
?>