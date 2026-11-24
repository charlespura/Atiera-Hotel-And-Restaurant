<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
header('Content-Type: application/json');
error_reporting(E_ALL);

// Include mobile heartbeat file
require_once __DIR__ . '/../../config/mobile_heartbeat.php';
updateMobileApiHeartbeat('Mobile Dashboard API', 'success', null, 'mobile_dashboardApi.php');

// --------------------
// Include databases
// --------------------
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn; // hr3_employeedbhr3

include __DIR__ . '/../../config/database/main.php';
$shiftConn = $conn; // hr3_maindbhr3

// --------------------
// Get user_id from request
// --------------------
$userId = $_GET['user_id'] ?? $_POST['user_id'] ?? null;

if (!$userId) {
    echo json_encode(['error' => 'Not logged in']);
    exit();
}

// --------------------
// Fetch employee info with role (using main DB for roles)
// --------------------
$empQuery = $empConn->query("
    SELECT 
        e.*, 
        d.name AS department_name, 
        p.title AS position_name, 
        c.name AS contract_name
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.department_id
    LEFT JOIN positions p ON e.position_id = p.position_id
    LEFT JOIN contract_types c ON e.contract_type_id = c.contract_type_id
    WHERE e.user_id = '$userId'
");

if (!$empQuery) {
    echo json_encode(['error' => 'Database query failed: ' . $empConn->error]);
    exit();
}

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
// Role from RBAC permissions for the attendance module (hr3_role_for_user() in rbac.php),
// not the first role name found: Super Admin, HR3 Admin and other roles work too.
require_once __DIR__ . '/../../bootstrap/paths.php';
require_once __DIR__ . '/../../app/Support/rbac.php';
$role = hr3_role_for_user($shiftConn, (string) $userId, 'attendance');

// Add role to employee data
$employee['role_name'] = $role;

// Initialize response array
$response = [
    'employee' => $employee,
    'role' => $role,
    'dashboard' => []
];

// Helper function to safely execute queries
function safeQuery($conn, $sql) {
    $result = $conn->query($sql);
    if (!$result) {
        error_log("Query failed: " . $conn->error . " SQL: " . $sql);
        return ['c' => 0, 'total' => 0]; // Return default values
    }
    return $result->fetch_assoc();
}

// --------------------
// ROLE-BASED DASHBOARD DATA
// --------------------
if ($role === 'Admin') {
    // ADMIN DASHBOARD - Organization-wide data
    
    // Total Employees (from employee DB)
    $totalEmployees = safeQuery($empConn, "SELECT COUNT(*) AS c FROM employees")['c'];
    $activeEmployees = safeQuery($empConn, "SELECT COUNT(*) AS c FROM employees WHERE status = 1")['c'];
    
    // Total Claims (from main DB)
    $totalClaims = safeQuery($shiftConn, "SELECT COUNT(*) AS c FROM claims")['c'];
    $pendingClaims = safeQuery($shiftConn, "SELECT COUNT(*) AS c FROM claims WHERE status IN ('Initiated','Submitted')")['c'];
    $totalClaimsAmount = safeQuery($shiftConn, "SELECT IFNULL(SUM(total_amount),0) AS total FROM claims")['total'];
    
    // Total Leave (from main DB)
    $totalLeave = safeQuery($shiftConn, "SELECT COUNT(*) AS c FROM leave_requests")['c'];
    $pendingLeave = safeQuery($shiftConn, "SELECT COUNT(*) AS c FROM leave_requests WHERE status = 'Pending'")['c'];
    
    // Attendance (from main DB)
    $totalAttendance = safeQuery($shiftConn, "SELECT COUNT(*) AS c FROM attendance")['c'];
    $attendanceToday = safeQuery($shiftConn, "
        SELECT COUNT(DISTINCT user_id) AS c 
        FROM attendance 
        WHERE DATE(clock_in) = CURDATE()
    ")['c'];
    $totalAnomalies = safeQuery($shiftConn, "SELECT COUNT(*) AS c FROM attendance_anomalies")['c'];
    
    // Salary (from employee DB)
    $totalSalary = safeQuery($empConn, "SELECT IFNULL(SUM(salary_amount),0) AS s FROM employees")['s'];
    
    $response['dashboard'] = [
        'summary' => [
            'total_employees' => (int)$totalEmployees,
            'active_employees' => (int)$activeEmployees,
            'total_claims' => (int)$totalClaims,
            'pending_claims' => (int)$pendingClaims,
            'total_leave' => (int)$totalLeave,
            'pending_leave' => (int)$pendingLeave,
            'attendance_today' => (int)$attendanceToday,
            'total_anomalies' => (int)$totalAnomalies,
            'total_salary' => (float)$totalSalary,
            'total_claims_amount' => (float)$totalClaimsAmount
        ]
    ];
    
} elseif ($role === 'Manager') {
    // MANAGER DASHBOARD - Department data
    
    if (!$departmentId) {
        $response['dashboard']['error'] = 'Manager is not assigned to a department';
    } else {
        // Get department employees count (employee DB)
        $deptEmployees = safeQuery($empConn, "
            SELECT COUNT(*) AS c FROM employees 
            WHERE department_id = '$departmentId'
        ")['c'];
        
        $deptActiveEmployees = safeQuery($empConn, "
            SELECT COUNT(*) AS c FROM employees 
            WHERE department_id = '$departmentId' AND status = 1
        ")['c'];
        
        // Department Claims - simplified without cross-database join
        // First get employee IDs in this department
        $deptEmployeeIds = [];
        $empIdsQuery = $empConn->query("
            SELECT employee_id FROM employees 
            WHERE department_id = '$departmentId'
        ");
        
        if ($empIdsQuery) {
            while ($row = $empIdsQuery->fetch_assoc()) {
                $deptEmployeeIds[] = $shiftConn->real_escape_string($row['employee_id']);
            }
        }
        
        if (!empty($deptEmployeeIds)) {
            $idsString = "'" . implode("','", $deptEmployeeIds) . "'";
            $deptClaims = safeQuery($shiftConn, "
                SELECT COUNT(*) AS c FROM claims 
                WHERE employee_id IN ($idsString)
            ")['c'];
            
            $deptPendingClaims = safeQuery($shiftConn, "
                SELECT COUNT(*) AS c FROM claims 
                WHERE employee_id IN ($idsString) AND status IN ('Initiated','Submitted')
            ")['c'];
            
            $deptLeave = safeQuery($shiftConn, "
                SELECT COUNT(*) AS c FROM leave_requests 
                WHERE employee_id IN ($idsString)
            ")['c'];
            
            $deptPendingLeave = safeQuery($shiftConn, "
                SELECT COUNT(*) AS c FROM leave_requests 
                WHERE employee_id IN ($idsString) AND status = 'Pending'
            ")['c'];
            
            $deptAttendanceToday = safeQuery($shiftConn, "
                SELECT COUNT(DISTINCT user_id) AS c FROM attendance 
                WHERE DATE(clock_in) = CURDATE() 
                AND user_id IN ($idsString)
            ")['c'];
        } else {
            $deptClaims = 0;
            $deptPendingClaims = 0;
            $deptLeave = 0;
            $deptPendingLeave = 0;
            $deptAttendanceToday = 0;
        }
        
        // Pending approvals for manager
        $pendingApprovals = (int)$deptPendingClaims + (int)$deptPendingLeave;
        
        // Get team members list (employee DB)
        $teamMembers = [];
        $teamRes = $empConn->query("
            SELECT employee_code, first_name, last_name, 
                   (SELECT title FROM positions WHERE position_id = e.position_id) as position_name, 
                   status
            FROM employees e
            WHERE department_id = '$departmentId' AND employee_id != '$employeeId'
            LIMIT 10
        ");
        
        if ($teamRes) {
            while ($member = $teamRes->fetch_assoc()) {
                $teamMembers[] = $member;
            }
        }
        
        $response['dashboard'] = [
            'summary' => [
                'department_employees' => (int)$deptEmployees,
                'department_active_employees' => (int)$deptActiveEmployees,
                'department_claims' => (int)$deptClaims,
                'department_pending_claims' => (int)$deptPendingClaims,
                'department_leave' => (int)$deptLeave,
                'department_pending_leave' => (int)$deptPendingLeave,
                'department_attendance_today' => (int)$deptAttendanceToday,
                'pending_approvals' => $pendingApprovals
            ],
            'team_members' => $teamMembers,
            'department_id' => $departmentId
        ];
    }
    
} else {
    // EMPLOYEE DASHBOARD - Personal data
    
    // Personal Attendance
    $attendanceData = safeQuery($shiftConn, "
        SELECT 
            COUNT(*) AS total, 
            SUM(MONTH(clock_in) = MONTH(CURDATE()) AND YEAR(clock_in) = YEAR(CURDATE())) AS presentThisMonth
        FROM attendance
        WHERE user_id = '$userId'
    ");
    
    $totalAttendance = (int)($attendanceData['total'] ?? 0);
    $presentThisMonth = (int)($attendanceData['presentThisMonth'] ?? 0);
    $absentDays = date('t') - $presentThisMonth;
    
    // Personal Claims
    $totalClaims = safeQuery($shiftConn, "
        SELECT COUNT(*) AS c FROM claims WHERE employee_id = '$employeeId'
    ")['c'];
    
    $pendingClaims = safeQuery($shiftConn, "
        SELECT COUNT(*) AS c FROM claims 
        WHERE employee_id = '$employeeId' AND status IN ('Initiated','Submitted')
    ")['c'];
    
    $approvedClaims = safeQuery($shiftConn, "
        SELECT COUNT(*) AS c FROM claims 
        WHERE employee_id = '$employeeId' AND status = 'Approved'
    ")['c'];
    
    $totalClaimAmount = safeQuery($shiftConn, "
        SELECT IFNULL(SUM(total_amount),0) AS total 
        FROM claims WHERE employee_id = '$employeeId'
    ")['total'];
    
    // Personal Leave
    $totalLeave = safeQuery($shiftConn, "
        SELECT COUNT(*) AS c FROM leave_requests WHERE employee_id = '$employeeId'
    ")['c'];
    
    $pendingLeave = safeQuery($shiftConn, "
        SELECT COUNT(*) AS c FROM leave_requests 
        WHERE employee_id = '$employeeId' AND status = 'Pending'
    ")['c'];
    
    $approvedLeave = safeQuery($shiftConn, "
        SELECT COUNT(*) AS c FROM leave_requests 
        WHERE employee_id = '$employeeId' AND status = 'Approved'
    ")['c'];
    
    // Today's attendance status
    $todayResult = $shiftConn->query("
        SELECT clock_in, clock_out 
        FROM attendance 
        WHERE user_id = '$userId' AND DATE(clock_in) = CURDATE()
        LIMIT 1
    ");
    
    $todayAttendance = $todayResult ? $todayResult->fetch_assoc() : null;
    
    // Recent activities (last 5 records)
    $recentClaims = [];
    $res = $shiftConn->query("
        SELECT claim_id, event_type_id, status, total_amount, DATE(created_at) as date
        FROM claims 
        WHERE employee_id = '$employeeId' 
        ORDER BY created_at DESC 
        LIMIT 5
    ");
    
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $recentClaims[] = $row;
        }
    }
    
    $recentLeave = [];
    $res = $shiftConn->query("
        SELECT leave_request_id, leave_type_id, status, start_date, end_date
        FROM leave_requests 
        WHERE employee_id = '$employeeId' 
        ORDER BY created_at DESC 
        LIMIT 5
    ");
    
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $recentLeave[] = $row;
        }
    }
    
    $response['dashboard'] = [
        'summary' => [
            'total_attendance' => $totalAttendance,
            'present_this_month' => $presentThisMonth,
            'absent_days' => $absentDays,
            'total_claims' => (int)$totalClaims,
            'pending_claims' => (int)$pendingClaims,
            'approved_claims' => (int)$approvedClaims,
            'total_claim_amount' => (float)$totalClaimAmount,
            'total_leave' => (int)$totalLeave,
            'pending_leave' => (int)$pendingLeave,
            'approved_leave' => (int)$approvedLeave
        ],
        'today_attendance' => $todayAttendance ?: ['status' => 'not_checked_in'],
        'recent_activities' => [
            'claims' => $recentClaims,
            'leave_requests' => $recentLeave
        ]
    ];
}

// --------------------
// COMMON DATA FOR ALL ROLES
// --------------------
// Today's date
$response['today'] = date('Y-m-d');
$response['timestamp'] = date('Y-m-d H:i:s');

// Quick stats for all roles
$attendanceTodayResult = safeQuery($shiftConn, "
    SELECT COUNT(DISTINCT user_id) AS c 
    FROM attendance 
    WHERE DATE(clock_in) = CURDATE()
");

$pendingLeaveResult = safeQuery($shiftConn, "
    SELECT COUNT(*) AS c 
    FROM leave_requests 
    WHERE status = 'Pending'
");

$response['quick_stats'] = [
    'attendance_today' => $attendanceTodayResult['c'] ?? 0,
    'pending_leave_company' => $pendingLeaveResult['c'] ?? 0
];

// --------------------
// Return JSON
// --------------------
echo json_encode($response);