<?php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Include mobile heartbeat file
require_once '../config/mobile_heartbeat.php';
updateMobileApiHeartbeat('Mobile Add Shift API', 'success', null, 'mobile_addShiftApi.php');

// --------------------
// Include databases
// --------------------
include __DIR__ . '/../dbconnection/dbEmployee.php'; // Employee DB
$empConn = $conn;

include __DIR__ . '/../dbconnection/mainDb.php';     // Shifts DB
$shiftConn = $conn;

// --------------------
// Get user_id from request
// --------------------
$userId = $_GET['user_id'] ?? $_POST['user_id'] ?? null;
$action = $_GET['action'] ?? $_POST['action'] ?? '';

if (!$userId) {
    echo json_encode(['success' => false, 'error' => 'User ID is required']);
    exit();
}

// --------------------
// Fetch employee info with role
// --------------------
$empQuery = $empConn->query("
    SELECT 
        e.*, 
        d.name AS department_name,
        d.department_id,
        p.title AS position_name
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.department_id
    LEFT JOIN positions p ON e.position_id = p.position_id
    WHERE e.user_id = '$userId'
");

$employee = $empQuery->fetch_assoc();

if (!$employee) {
    echo json_encode(['success' => false, 'error' => 'Employee not found']);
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
    echo json_encode(['success' => false, 'error' => 'Role query failed: ' . $shiftConn->error]);
    exit();
}

$roleData = $roleQuery->fetch_assoc();
$role = $roleData['role_name'] ?? 'Employee';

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
    case 'get_filter_data':
        getFilterData();
        break;
        
    case 'get_employees':
        getEmployeesByFilter();
        break;
        
    case 'get_schedules':
        getSchedulesByWeek();
        break;
        
    case 'save_shift':
        saveShiftAssignment();
        break;
        
    case 'save_note':
        saveShiftNote();
        break;
        
    case 'get_dashboard_stats':
        getDashboardStats();
        break;
        
    case 'get_departments':
        getDepartments();
        break;
        
    case 'get_positions':
        getPositionsByDepartment();
        break;
        
    default:
        echo json_encode([
            'success' => true,
            'message' => 'Mobile Add Shift API',
            'endpoints' => [
                'get_filter_data' => 'Get filter data (departments, positions, shifts)',
                'get_employees' => 'Get employees by department and position',
                'get_schedules' => 'Get schedules by week',
                'save_shift' => 'Save shift assignment',
                'save_note' => 'Save shift note',
                'get_dashboard_stats' => 'Get dashboard statistics',
                'get_departments' => 'Get all departments',
                'get_positions' => 'Get positions by department'
            ]
        ]);
        break;
}

// --------------------
// FUNCTION: Get Filter Data
// --------------------
function getFilterData() {
    global $shiftConn, $empConn, $employeeId, $role, $departmentId, $userId;
    
    $response = [
        'success' => true,
        'role' => $role,
        'filters' => [],
        'shifts' => [],
        'current_week_start' => date('Y-m-d', strtotime('monday this week'))
    ];
    
    // Get departments based on role
    $deptQuery = "SELECT department_id, name FROM departments";
    
    if ($role == 'Manager' && $departmentId) {
        $deptQuery .= " WHERE department_id = '" . $empConn->real_escape_string($departmentId) . "'";
    }
    
    $deptQuery .= " ORDER BY name";
    $deptResult = $empConn->query($deptQuery);
    
    $departments = [];
    if ($deptResult) {
        while ($row = $deptResult->fetch_assoc()) {
            $departments[] = $row;
        }
    }
    $response['filters']['departments'] = $departments;
    
    // Get all shifts
    $shiftsResult = $shiftConn->query("
        SELECT shift_id, shift_code, name, start_time, end_time, is_overnight 
        FROM shifts 
        ORDER BY start_time
    ");
    
    $shifts = [];
    if ($shiftsResult) {
        while ($row = $shiftsResult->fetch_assoc()) {
            $shifts[] = [
                'shift_id' => $row['shift_id'],
                'shift_code' => $row['shift_code'],
                'name' => $row['name'],
                'start_time' => substr($row['start_time'], 0, 5),
                'end_time' => substr($row['end_time'], 0, 5),
                'is_overnight' => $row['is_overnight']
            ];
        }
    }
    $response['filters']['shifts'] = $shifts;
    
    // If manager, get their department's positions
    if ($role == 'Manager' && $departmentId) {
        $posQuery = $empConn->query("
            SELECT position_id, title
            FROM positions
            WHERE department_id = '" . $empConn->real_escape_string($departmentId) . "'
            ORDER BY title
        ");
        
        $positions = [];
        if ($posQuery) {
            while ($row = $posQuery->fetch_assoc()) {
                $positions[] = $row;
            }
        }
        $response['filters']['positions'] = $positions;
    }
    
    echo json_encode($response);
}

// --------------------
// FUNCTION: Get Departments
// --------------------
function getDepartments() {
    global $empConn, $role, $departmentId;
    
    $deptQuery = "SELECT department_id, name FROM departments";
    
    if ($role == 'Manager' && $departmentId) {
        $deptQuery .= " WHERE department_id = '" . $empConn->real_escape_string($departmentId) . "'";
    }
    
    $deptQuery .= " ORDER BY name";
    $deptResult = $empConn->query($deptQuery);
    
    $departments = [];
    if ($deptResult) {
        while ($row = $deptResult->fetch_assoc()) {
            $departments[] = $row;
        }
    }
    
    echo json_encode([
        'success' => true,
        'departments' => $departments
    ]);
}

// --------------------
// FUNCTION: Get Positions by Department - FIXED VERSION
// --------------------
function getPositionsByDepartment() {
    global $empConn, $shiftConn, $role, $userId, $departmentId;
    
    // Get department ID from request
    $deptId = $_GET['department_id'] ?? $_POST['department_id'] ?? '';
    
    // DEBUG: Log the received department ID
    error_log("getPositionsByDepartment called with department_id: " . $deptId);
    
    // For Managers, they can only see positions from their own department
    if ($role == 'Manager' && $departmentId) {
        $deptId = $departmentId;
    }
    
    if (!$deptId) {
        echo json_encode([
            'success' => false, 
            'error' => 'Department ID is required',
            'debug' => [
                'role' => $role,
                'requested_dept' => $_GET['department_id'] ?? 'none',
                'manager_dept' => $departmentId ?? 'none'
            ]
        ]);
        exit();
    }
    
    // First, verify the department exists and get its name
    $deptCheck = $empConn->query("
        SELECT department_id, name 
        FROM departments 
        WHERE department_id = '" . $empConn->real_escape_string($deptId) . "'
    ");
    
    if (!$deptCheck || $deptCheck->num_rows === 0) {
        echo json_encode([
            'success' => false, 
            'error' => 'Department not found',
            'debug' => [
                'department_id' => $deptId,
                'query' => 'SELECT department_id, name FROM departments WHERE department_id = \'' . $deptId . '\''
            ]
        ]);
        exit();
    }
    
    $deptData = $deptCheck->fetch_assoc();
    $deptName = $deptData['name'];
    
    // Get positions for this department - TWO METHODS:
    // Method 1: Get positions from positions table that belong to this department
    $posQuery = $empConn->query("
        SELECT position_id, title
        FROM positions
        WHERE department_id = '" . $empConn->real_escape_string($deptId) . "'
        ORDER BY title
    ");
    
    $positions = [];
    
    if ($posQuery && $posQuery->num_rows > 0) {
        // Method 1: Positions from positions table
        while ($row = $posQuery->fetch_assoc()) {
            $positions[] = [
                'position_id' => $row['position_id'],
                'title' => $row['title']
            ];
        }
    } else {
        // Method 2: Get DISTINCT positions based on employees who have those positions in the department
        $posQuery2 = $empConn->query("
            SELECT DISTINCT p.position_id, p.title
            FROM positions p
            INNER JOIN employees e ON e.position_id = p.position_id
            WHERE e.department_id = '" . $empConn->real_escape_string($deptId) . "'
            ORDER BY p.title
        ");
        
        if ($posQuery2 && $posQuery2->num_rows > 0) {
            while ($row = $posQuery2->fetch_assoc()) {
                $positions[] = [
                    'position_id' => $row['position_id'],
                    'title' => $row['title']
                ];
            }
        }
    }
    
    // Log for debugging
    error_log("Found " . count($positions) . " positions for department: " . $deptName . " (ID: " . $deptId . ")");
    
    echo json_encode([
        'success' => true,
        'positions' => $positions,
        'count' => count($positions),
        'department' => [
            'id' => $deptData['department_id'],
            'name' => $deptData['name']
        ],
        'role' => $role,
        'debug' => [
            'query_type' => 'department_positions',
            'department_id' => $deptId,
            'department_name' => $deptName,
            'positions_found' => count($positions)
        ]
    ]);
}

// --------------------
// FUNCTION: Get Employees by Filter
// --------------------
function getEmployeesByFilter() {
    global $empConn, $shiftConn, $role, $departmentId;
    
    $deptId = $_GET['department_id'] ?? $_POST['department_id'] ?? '';
    $positionId = $_GET['position_id'] ?? $_POST['position_id'] ?? '';
    
    // For Managers, force their department
    if ($role == 'Manager' && empty($deptId) && $departmentId) {
        $deptId = $departmentId;
    }
    
    if (!$deptId || !$positionId) {
        echo json_encode(['success' => false, 'error' => 'Department and Position are required']);
        exit();
    }
    
    // Get employees
    $empQuery = $empConn->query("
        SELECT 
            employee_id, 
            employee_code, 
            CONCAT(first_name, ' ', last_name) AS fullname,
            department_id, 
            position_id
        FROM employees
        WHERE department_id = '" . $empConn->real_escape_string($deptId) . "' 
        AND position_id = '" . $empConn->real_escape_string($positionId) . "'
        ORDER BY first_name
    ");
    
    $employees = [];
    if ($empQuery) {
        while ($row = $empQuery->fetch_assoc()) {
            $employees[] = $row;
        }
    }
    
    echo json_encode([
        'success' => true,
        'employees' => $employees,
        'count' => count($employees)
    ]);
}

// --------------------
// FUNCTION: Get Schedules by Week
// --------------------
function getSchedulesByWeek() {
    global $shiftConn, $empConn, $role, $departmentId;
    
    $deptId = $_GET['department_id'] ?? $_POST['department_id'] ?? '';
    $positionId = $_GET['position_id'] ?? $_POST['position_id'] ?? '';
    $weekStart = $_GET['week_start'] ?? $_POST['week_start'] ?? date('Y-m-d', strtotime('monday this week'));
    
    // Validate inputs
    if (!$deptId || !$positionId) {
        echo json_encode(['success' => false, 'error' => 'Department and Position are required']);
        exit();
    }
    
    // For Managers, force their department
    if ($role == 'Manager' && $departmentId) {
        $deptId = $departmentId;
    }
    
    $response = [
        'success' => true,
        'week_start' => $weekStart,
        'week_days' => [],
        'employees' => [],
        'schedules' => [],
        'notes' => [],
        'leaves' => [],
        'shifts' => []
    ];
    
    // Generate week days
    $weekEnd = date('Y-m-d', strtotime("$weekStart +6 days"));
    $days = [];
    for ($i = 0; $i < 7; $i++) {
        $days[] = date('Y-m-d', strtotime("$weekStart +$i days"));
    }
    $response['week_days'] = $days;
    
    // Get shifts
    $shiftsResult = $shiftConn->query("
        SELECT shift_id, shift_code, name, start_time, end_time 
        FROM shifts 
        ORDER BY start_time
    ");
    
    $shifts = [];
    if ($shiftsResult) {
        while ($row = $shiftsResult->fetch_assoc()) {
            $shifts[$row['shift_id']] = [
                'shift_id' => $row['shift_id'],
                'shift_code' => $row['shift_code'],
                'name' => $row['name'],
                'start_time' => substr($row['start_time'], 0, 5),
                'end_time' => substr($row['end_time'], 0, 5)
            ];
        }
    }
    $response['shifts'] = $shifts;
    
    // Get employees
    $empQuery = $empConn->query("
        SELECT 
            employee_id, 
            employee_code, 
            CONCAT(first_name, ' ', last_name) AS fullname,
            department_id, 
            position_id
        FROM employees
        WHERE department_id = '" . $empConn->real_escape_string($deptId) . "' 
        AND position_id = '" . $empConn->real_escape_string($positionId) . "'
        ORDER BY first_name
    ");
    
    $employeeIds = [];
    $employees = [];
    if ($empQuery) {
        while ($row = $empQuery->fetch_assoc()) {
            $employees[] = $row;
            $employeeIds[] = $row['employee_id'];
        }
    }
    $response['employees'] = $employees;
    
    if (empty($employeeIds)) {
        echo json_encode($response);
        exit();
    }
    
    // Get employee IDs string for queries
    $employeeIdsStr = "'" . implode("','", array_map([$shiftConn, 'real_escape_string'], $employeeIds)) . "'";
    
    // Get schedules
    $schedQuery = $shiftConn->query("
        SELECT employee_id, work_date, shift_id, notes
        FROM employee_schedules
        WHERE employee_id IN ($employeeIdsStr)
        AND work_date BETWEEN '$weekStart' AND '$weekEnd'
    ");
    
    $schedules = [];
    $notes = [];
    if ($schedQuery) {
        while ($row = $schedQuery->fetch_assoc()) {
            $schedules[$row['employee_id']][$row['work_date']] = $row['shift_id'];
            if ($row['notes']) {
                $notes[$row['employee_id']][$row['work_date']] = $row['notes'];
            }
        }
    }
    $response['schedules'] = $schedules;
    $response['notes'] = $notes;
    
    // Get approved leaves
    $leavesQuery = $shiftConn->query("
        SELECT employee_id, start_date, end_date, status 
        FROM leave_requests 
        WHERE status = 'Approved'
        AND employee_id IN ($employeeIdsStr)
        AND (
            (start_date BETWEEN '$weekStart' AND '$weekEnd') 
            OR (end_date BETWEEN '$weekStart' AND '$weekEnd') 
            OR ('$weekStart' BETWEEN start_date AND end_date)
        )
    ");
    
    $leaves = [];
    if ($leavesQuery) {
        while ($row = $leavesQuery->fetch_assoc()) {
            $empId = $row['employee_id'];
            $start = strtotime($row['start_date']);
            $end = strtotime($row['end_date']);
            while ($start <= $end) {
                $date = date('Y-m-d', $start);
                if (strtotime($date) >= strtotime($weekStart) && strtotime($date) <= strtotime($weekEnd)) {
                    $leaves[$empId][$date] = true;
                }
                $start = strtotime('+1 day', $start);
            }
        }
    }
    $response['leaves'] = $leaves;
    
    echo json_encode($response);
}

// --------------------
// FUNCTION: Save Shift Assignment
// --------------------
function saveShiftAssignment() {
    global $shiftConn, $empConn, $role, $employeeId;
    
    // Check permission
    if (!in_array($role, ['Admin', 'Manager'])) {
        echo json_encode(['success' => false, 'error' => 'Permission denied. Only Admin/Manager can assign shifts.']);
        exit();
    }
    
    $targetEmployeeId = $_POST['employee_id'] ?? $_GET['employee_id'] ?? '';
    $workDate = $_POST['work_date'] ?? $_GET['work_date'] ?? '';
    $shiftId = $_POST['shift_id'] ?? $_GET['shift_id'] ?? '';
    
    if (!$targetEmployeeId || !$workDate) {
        echo json_encode(['success' => false, 'error' => 'Employee ID and Work Date are required']);
        exit();
    }
    
    // Validate shift_id - can be empty for "Off"
    if ($shiftId === '') {
        $shiftId = null;
    } elseif ($shiftId !== null) {
        // Validate shift exists
        $shiftCheck = $shiftConn->query("SELECT shift_id FROM shifts WHERE shift_id = '" . $shiftConn->real_escape_string($shiftId) . "'");
        if (!$shiftCheck || $shiftCheck->num_rows === 0) {
            echo json_encode(['success' => false, 'error' => 'Invalid shift ID']);
            exit();
        }
    }
    
    // Check if employee exists and get their department (for manager validation)
    $empCheck = $empConn->query("
        SELECT department_id 
        FROM employees 
        WHERE employee_id = '" . $empConn->real_escape_string($targetEmployeeId) . "'
    ");
    
    if (!$empCheck || $empCheck->num_rows === 0) {
        echo json_encode(['success' => false, 'error' => 'Employee not found']);
        exit();
    }
    
    $empData = $empCheck->fetch_assoc();
    
    // If manager, check if employee is in their department
    if ($role == 'Manager') {
        $managerDeptQuery = $empConn->query("
            SELECT department_id 
            FROM employees 
            WHERE employee_id = '$employeeId'
        ");
        
        if ($managerDeptQuery && $managerDeptQuery->num_rows > 0) {
            $managerDept = $managerDeptQuery->fetch_assoc();
            if ($empData['department_id'] != $managerDept['department_id']) {
                echo json_encode(['success' => false, 'error' => 'You can only assign shifts to employees in your department']);
                exit();
            }
        }
    }
    
    // Check for leave on that date
    $leaveCheck = $shiftConn->query("
        SELECT 1 
        FROM leave_requests 
        WHERE employee_id = '" . $shiftConn->real_escape_string($targetEmployeeId) . "'
        AND status = 'Approved'
        AND '$workDate' BETWEEN start_date AND end_date
        LIMIT 1
    ");
    
    if ($leaveCheck && $leaveCheck->num_rows > 0) {
        echo json_encode(['success' => false, 'error' => 'Employee is on approved leave for this date']);
        exit();
    }
    
    // Save or update schedule
    if ($shiftId === null) {
        // Remove shift (set to Off) - DELETE the record
        $stmt = $shiftConn->prepare("
            DELETE FROM employee_schedules 
            WHERE employee_id = ? AND work_date = ?
        ");
        
        if (!$stmt) {
            echo json_encode(['success' => false, 'error' => 'Database prepare error: ' . $shiftConn->error]);
            exit();
        }
        
        $stmt->bind_param("ss", $targetEmployeeId, $workDate);
        
        if ($stmt->execute()) {
            $affectedRows = $stmt->affected_rows;
            $message = $affectedRows > 0 ? 'Shift removed successfully' : 'No shift was assigned';
            
            // Log the action
            logShiftAction($targetEmployeeId, $workDate, null, $employeeId, 'removed');
            
            echo json_encode([
                'success' => true,
                'message' => $message,
                'action' => 'removed'
            ]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Database error: ' . $stmt->error]);
        }
        
        $stmt->close();
    } else {
        // Insert or update shift
        $stmt = $shiftConn->prepare("
            INSERT INTO employee_schedules (employee_id, work_date, shift_id, created_at, updated_at)
            VALUES (?, ?, ?, NOW(), NOW())
            ON DUPLICATE KEY UPDATE 
                shift_id = VALUES(shift_id),
                updated_at = NOW()
        ");
        
        if (!$stmt) {
            echo json_encode(['success' => false, 'error' => 'Database prepare error: ' . $shiftConn->error]);
            exit();
        }
        
        $stmt->bind_param("sss", $targetEmployeeId, $workDate, $shiftId);
        
        if ($stmt->execute()) {
            // Log the action - this goes to a separate audit table
            logShiftAction($targetEmployeeId, $workDate, $shiftId, $employeeId, 'assigned');
            
            echo json_encode([
                'success' => true,
                'message' => 'Shift assigned successfully',
                'action' => 'assigned'
            ]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Database error: ' . $stmt->error]);
        }
        
        $stmt->close();
    }
}

// --------------------
// FUNCTION: Save Shift Note
// --------------------
function saveShiftNote() {
    global $shiftConn, $empConn, $role, $employeeId;
    
    // Check permission
    if (!in_array($role, ['Admin', 'Manager'])) {
        echo json_encode(['success' => false, 'error' => 'Permission denied. Only Admin/Manager can add notes.']);
        exit();
    }
    
    $targetEmployeeId = $_POST['employee_id'] ?? $_GET['employee_id'] ?? '';
    $workDate = $_POST['work_date'] ?? $_GET['work_date'] ?? '';
    $notes = trim($_POST['notes'] ?? $_GET['notes'] ?? '');
    
    if (!$targetEmployeeId || !$workDate) {
        echo json_encode(['success' => false, 'error' => 'Employee ID and Work Date are required']);
        exit();
    }
    
    // If manager, check if employee is in their department
    if ($role == 'Manager') {
        $managerDeptQuery = $empConn->query("
            SELECT e1.department_id AS manager_dept, e2.department_id AS emp_dept
            FROM employees e1, employees e2
            WHERE e1.employee_id = '$employeeId'
            AND e2.employee_id = '" . $empConn->real_escape_string($targetEmployeeId) . "'
        ");
        
        if ($managerDeptQuery && $managerDeptQuery->num_rows > 0) {
            $depts = $managerDeptQuery->fetch_assoc();
            if ($depts['manager_dept'] != $depts['emp_dept']) {
                echo json_encode(['success' => false, 'error' => 'You can only add notes for employees in your department']);
                exit();
            }
        }
    }
    
    // Check if schedule exists
    $scheduleCheck = $shiftConn->query("
        SELECT 1 
        FROM employee_schedules 
        WHERE employee_id = '" . $shiftConn->real_escape_string($targetEmployeeId) . "'
        AND work_date = '" . $shiftConn->real_escape_string($workDate) . "'
        LIMIT 1
    ");
    
    if ($scheduleCheck && $scheduleCheck->num_rows > 0) {
        // Update existing schedule with note
        $stmt = $shiftConn->prepare("
            UPDATE employee_schedules 
            SET notes = ?, updated_at = NOW()
            WHERE employee_id = ? AND work_date = ?
        ");
        
        if (!$stmt) {
            echo json_encode(['success' => false, 'error' => 'Database prepare error: ' . $shiftConn->error]);
            exit();
        }
        
        $stmt->bind_param("sss", $notes, $targetEmployeeId, $workDate);
    } else {
        // Insert new schedule with note (with null shift_id for note-only entry)
        $stmt = $shiftConn->prepare("
            INSERT INTO employee_schedules (employee_id, work_date, shift_id, notes, created_at, updated_at)
            VALUES (?, ?, NULL, ?, NOW(), NOW())
        ");
        
        if (!$stmt) {
            echo json_encode(['success' => false, 'error' => 'Database prepare error: ' . $shiftConn->error]);
            exit();
        }
        
        $stmt->bind_param("sss", $targetEmployeeId, $workDate, $notes);
    }
    
    if ($stmt->execute()) {
        echo json_encode([
            'success' => true,
            'message' => 'Note saved successfully'
        ]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Database error: ' . $stmt->error]);
    }
    
    $stmt->close();
}

// --------------------
// FUNCTION: Get Dashboard Stats
// --------------------
function getDashboardStats() {
    global $shiftConn, $empConn, $role, $departmentId, $employeeId;
    
    $today = date('Y-m-d');
    $weekStart = date('Y-m-d', strtotime('monday this week'));
    $weekEnd = date('Y-m-d', strtotime('sunday this week'));
    
    // Build department filter for managers
    $deptFilter = '';
    if ($role === 'Manager' && $departmentId) {
        $deptFilter = " AND e.department_id = '" . $empConn->real_escape_string($departmentId) . "'";
    }
    
    // Total employees
    $empCountQuery = "SELECT COUNT(*) AS total FROM employees e";
    if ($role === 'Manager' && $departmentId) {
        $empCountQuery .= " WHERE e.department_id = '" . $empConn->real_escape_string($departmentId) . "'";
    }
    $empCountResult = $empConn->query($empCountQuery);
    $empCount = $empCountResult ? $empCountResult->fetch_assoc()['total'] ?? 0 : 0;
    
    // Employees scheduled today
    $schedTodayQuery = "
        SELECT COUNT(DISTINCT es.employee_id) AS total_sched
        FROM employee_schedules es
        JOIN hr3_employeedbhr3.employees e ON e.employee_id = es.employee_id
        WHERE es.work_date = '$today' $deptFilter
    ";
    $schedTodayResult = $shiftConn->query($schedTodayQuery);
    $totalSchedToday = $schedTodayResult ? $schedTodayResult->fetch_assoc()['total_sched'] ?? 0 : 0;
    
    // Employees with no shift today
    $noShiftToday = max(0, $empCount - $totalSchedToday);
    
    // Weekly stats
    $weekQuery = "
        SELECT COUNT(DISTINCT es.employee_id) AS total_sched_week
        FROM employee_schedules es
        JOIN hr3_employeedbhr3.employees e ON e.employee_id = es.employee_id
        WHERE es.work_date BETWEEN '$weekStart' AND '$weekEnd' $deptFilter
    ";
    $weekResult = $shiftConn->query($weekQuery);
    $totalSchedWeek = $weekResult ? $weekResult->fetch_assoc()['total_sched_week'] ?? 0 : 0;
    
    $withShiftThisWeek = $totalSchedWeek;
    $noShiftThisWeek = max(0, $empCount - $withShiftThisWeek);
    
    // Additional stats for Admin/Manager
    $additionalStats = [];
    if (in_array($role, ['Admin', 'Manager'])) {
        // Total shifts assigned this week
        $totalShiftsQuery = "
            SELECT COUNT(*) AS total_shifts
            FROM employee_schedules es
            JOIN hr3_employeedbhr3.employees e ON e.employee_id = es.employee_id
            WHERE es.work_date BETWEEN '$weekStart' AND '$weekEnd' $deptFilter
            AND es.shift_id IS NOT NULL
        ";
        $totalShiftsResult = $shiftConn->query($totalShiftsQuery);
        $additionalStats['total_shifts_week'] = $totalShiftsResult ? $totalShiftsResult->fetch_assoc()['total_shifts'] ?? 0 : 0;
        
        // Employees with complete week schedule (all 7 days)
        $completeWeekQuery = "
            SELECT es.employee_id, COUNT(*) as days_scheduled
            FROM employee_schedules es
            JOIN hr3_employeedbhr3.employees e ON e.employee_id = es.employee_id
            WHERE es.work_date BETWEEN '$weekStart' AND '$weekEnd' $deptFilter
            AND es.shift_id IS NOT NULL
            GROUP BY es.employee_id
            HAVING days_scheduled = 7
        ";
        $completeWeekResult = $shiftConn->query($completeWeekQuery);
        $additionalStats['complete_week_schedule'] = $completeWeekResult ? $completeWeekResult->num_rows : 0;
    }
    
    echo json_encode([
        'success' => true,
        'role' => $role,
        'stats' => [
            'emp_count' => (int)$empCount,
            'scheduled_today' => (int)$totalSchedToday,
            'no_shift_today' => (int)$noShiftToday,
            'with_shift_week' => (int)$withShiftThisWeek,
            'no_shift_week' => (int)$noShiftThisWeek,
            'today' => $today,
            'week_start' => $weekStart,
            'week_end' => $weekEnd
        ],
        'additional_stats' => $additionalStats
    ]);
}

// --------------------
// FUNCTION: Log Shift Action (for audit trail)
// --------------------
function logShiftAction($employeeId, $workDate, $shiftId, $assignedBy, $action) {
    global $shiftConn;
    
    $stmt = $shiftConn->prepare("
        INSERT INTO shift_assignment_logs 
        (employee_id, work_date, shift_id, assigned_by, action, logged_at)
        VALUES (?, ?, ?, ?, ?, NOW())
    ");
    
    if ($stmt) {
        $stmt->bind_param("sssss", $employeeId, $workDate, $shiftId, $assignedBy, $action);
        $stmt->execute();
        $stmt->close();
    }
}
?>