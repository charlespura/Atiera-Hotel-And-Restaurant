<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
require_once __DIR__ . '/../../app/Support/navigation.php';

// The chat widget uses /api/chatbot.php. This route keeps older clients working.
if (in_array($_GET['action'] ?? '', ['chatbot', 'confirm_hr_action'], true) || in_array($_POST['action'] ?? '', ['chatbot', 'confirm_hr_action'], true)) {
    require dirname(__DIR__) . '/../app/Http/Controllers/Chat/AssistantController.php';
    exit;
}

/**
 * Unified Mobile API
 * Combined API for Leave, Shift, Claims, Timesheet, Profile
 * 
 * File: mobile_api.php
 */

// At the very top - before anything else
ob_start();

header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

date_default_timezone_set('Asia/Manila');

// Load environment variables
loadEnv(__DIR__ . '/../../../.env');

// ==================== INITIALIZATION FUNCTIONS ====================

/**
 * Send JSON response and exit
 */
function sendJsonResponse($data) {
    while (ob_get_level()) ob_end_clean();
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit();
}

/**
 * Custom error handler
 */
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    sendJsonResponse(['success' => false, 'error' => $errstr]);
});

/**
 * Load environment variables from .env file
 */
function loadEnv($path) {
    if (!file_exists($path)) {
        // Try alternative paths
        $alternativePaths = [
            __DIR__ . '/../../.env',
            __DIR__ . '/../../../.env',
            __DIR__ . '/../../../../.env',
            dirname(__DIR__, 3) . '/../.env'
        ];
        
        foreach ($alternativePaths as $altPath) {
            if (file_exists($altPath)) {
                $path = $altPath;
                break;
            }
        }
        
        if (!file_exists($path)) {
            return;
        }
    }
    
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if (!$line || strpos($line, '#') === 0) continue;

        if (strpos($line, '=') !== false) {
            list($name, $value) = explode('=', $line, 2);
            $name = trim($name);
            $value = trim($value);
            // Remove surrounding quotes if present
            $value = preg_replace('/^["\'](.*)["\']$/', '$1', $value);
            putenv($name . "=" . $value);
            $_ENV[$name] = $value;
        }
    }
}

/**
 * Include mobile heartbeat file
 */
require_once __DIR__ . '/../../config/mobile_heartbeat.php';
updateMobileApiHeartbeat('Unified Mobile API', 'success', null, basename(__FILE__));

/**
 * Safe query execution with error handling
 */
function safeQuery($conn, $sql) {
    $result = $conn->query($sql);
    if (!$result) {
        error_log("Query failed: " . $conn->error . " SQL: " . $sql);
        return false;
    }
    return $result;
}

/**
 * Get request data from JSON or POST
 */
function getRequestData() {
    $jsonInput = file_get_contents('php://input');
    if (!empty($jsonInput)) {
        $data = json_decode($jsonInput, true);
        if ($data) {
            return $data;
        }
    }
    return $_POST;
}

// ==================== DATABASE CONNECTIONS ====================

// Include database connections
include __DIR__ . '/../../config/database/employee.php';
if (!isset($conn)) {
    sendJsonResponse(['success' => false, 'error' => 'Employee database connection failed']);
}
$empConn = $conn;

include __DIR__ . '/../../config/database/main.php';
require_once __DIR__ . '/../../app/Support/hr3_notifications.php'; // HR3 notifications (no database triggers)
if (!isset($conn)) {
    sendJsonResponse(['success' => false, 'error' => 'Main database connection failed']);
}
$mainConn = $conn;

// ==================== GET REQUEST PARAMETERS ====================

$userId = $_GET['user_id'] ?? $_POST['user_id'] ?? null;
$action = $_GET['action'] ?? $_POST['action'] ?? 'get_user_role';

if (!$userId) {
    sendJsonResponse(['success' => false, 'error' => 'User ID is required']);
}

// ==================== FETCH EMPLOYEE AND ROLE INFO ====================

// Fetch employee info
$empQuery = $empConn->prepare("
    SELECT 
        e.*,
        d.name AS department_name,
        d.department_id,
        p.title AS position_title
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.department_id
    LEFT JOIN positions p ON e.position_id = p.position_id
    WHERE e.user_id = ?
");
$empQuery->bind_param("s", $userId);
$empQuery->execute();
$result = $empQuery->get_result();
$employee = $result->fetch_assoc();

if (!$employee) {
    sendJsonResponse(['success' => false, 'error' => 'Employee not found']);
}

$employeeId = $employee['employee_id'];
$employeeGender = $employee['gender'] ?? 'Both';
$userDepartmentId = $employee['department_id'] ?? null;
$fullName = $employee['first_name'] . ' ' . $employee['last_name'];

// Get user role
$roleQuery = $mainConn->prepare("
    SELECT r.name AS role_name
    FROM user_roles ur
    LEFT JOIN roles r ON ur.role_id = r.role_id
    WHERE ur.user_id = ?
    LIMIT 1
");
$roleQuery->bind_param("s", $userId);
$roleQuery->execute();
$roleData = $roleQuery->get_result()->fetch_assoc();
// Role from RBAC permissions for the module this action belongs to (rbac.php),
// not the first role name found.
require_once __DIR__ . '/../../bootstrap/paths.php';
require_once __DIR__ . '/../../app/Support/rbac.php';
$actionModule = preg_match('/shift/', (string) $action) ? 'shift'
    : (preg_match('/claim|expense|event_types|currency/', (string) $action) ? 'claims'
    : (preg_match('/leave|balance|request|attachment/', (string) $action) ? 'leave' : 'hr3'));
$role = hr3_role_for_user($mainConn, (string) $userId, $actionModule);

// Handle multiple roles
if (strpos($role, ',') !== false) {
    $roleArray = explode(',', $role);
    $role = trim($roleArray[0]);
}

// Role-based permissions
$isAdmin = ($role === 'Admin');
$isManager = ($role === 'Manager');
$isEmployee = ($role === 'Employee');
$isSupervisor = ($isAdmin || $isManager);
$apiPermissions = hr3_permissions_for_user($mainConn, (string) $userId);
$canApproveReject = isset($apiPermissions['claims.approve']);
$canPay = isset($apiPermissions['claims.pay']);
$canViewAll = in_array($apiPermissions['claims.view'] ?? null, ['department', 'all'], true);

// Base URL for attachments
$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://';
$host = $_SERVER['HTTP_HOST'];
$basePath = dirname($_SERVER['PHP_SELF']);
$baseUrl = rtrim($protocol . $host . $basePath, '/');
$uploadBasePath = dirname(dirname(__FILE__)) . "/";

// ==================== HELPER FUNCTIONS ====================

/**
 * Get image URL
 */
function getImageUrl($imagePath, $defaultImage = 'default-avatar.png') {
    global $baseUrl, $uploadBasePath;
    
    if (empty($imagePath) || $imagePath === 'NULL') {
        return $baseUrl . '/uploads/' . $defaultImage;
    }
    
    // Check if file exists locally
    $fullPath = $uploadBasePath . $imagePath;
    
    if (file_exists($fullPath) && is_file($fullPath)) {
        return $baseUrl . '/' . $imagePath;
    }
    
    return $baseUrl . '/uploads/' . $defaultImage;
}

/**
 * Format hours for display
 */
function formatHours($decimalHours) {
    if ($decimalHours == 0 || $decimalHours == null) {
        return "0";
    }
    $hours = floor($decimalHours);
    $minutes = round(($decimalHours - $hours) * 60);
    return ($hours > 0 ? $hours . ' hr' . ($hours > 1 ? 's ' : ' ') : '') . 
           ($minutes > 0 ? $minutes . ' min' : '');
}

/**
 * Generate unique ID
 */
function generateUniqueId($prefix = '') {
    return $prefix . uniqid() . '_' . bin2hex(random_bytes(4));
}

/**
 * Send Discord DM
 */
function sendDiscordDM($bot_token, $discord_id, $message) {
    if (!$bot_token || !$discord_id) return false;
    
    // Create DM channel
    $url = "https://discord.com/api/v10/users/@me/channels";
    $data = ['recipient_id' => $discord_id];
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bot $bot_token",
        "Content-Type: application/json"
    ]);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $res = curl_exec($ch);
    curl_close($ch);

    $res_data = json_decode($res, true);
    $channel_id = $res_data['id'] ?? null;

    if ($channel_id) {
        // Send message
        $url = "https://discord.com/api/v10/channels/$channel_id/messages";
        $data = ['content' => $message];
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Authorization: Bot $bot_token",
            "Content-Type: application/json"
        ]);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_exec($ch);
        curl_close($ch);
        return true;
    }
    return false;
}

// ==================== API ACTION ROUTER ====================

try {
    switch ($action) {
        // ========== USER & ROLE INFO ==========
        case 'get_user_role':
            getUserRoleInfo();
            break;
        case 'chatbot':
            handleChatbot();
            break;
        
        // ========== LEAVE MANAGEMENT ==========
        case 'view_balance':
            viewLeaveBalance();
            break;
        case 'submit_request':
            submitLeaveRequest();
            break;
        case 'view_requests':
            viewLeaveRequests();
            break;
        case 'leave_types':
            getLeaveTypes();
            break;
        case 'cancel_request':
            cancelLeaveRequest();
            break;
        case 'approve_request':
            if (!$isSupervisor) sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
            approveLeaveRequest();
            break;
        case 'reject_request':
            if (!$isSupervisor) sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
            rejectLeaveRequest();
            break;
        case 'bulk_leave_action':
            if (!$isSupervisor) sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
            bulkLeaveAction();
            break;
        case 'assign_leave':
            if (!$isSupervisor) sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
            assignLeave();
            break;
        case 'assign_balance':
            if (!$isSupervisor) sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
            assignLeaveBalance();
            break;
        case 'view_all_balances':
            if (!$isSupervisor) sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
            viewAllLeaveBalances();
            break;
        case 'update_balance':
            if (!$isSupervisor) sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
            updateLeaveBalance();
            break;
        case 'delete_balance':
            if (!$isSupervisor) sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
            deleteLeaveBalance();
            break;
        case 'download_attachment':
            downloadAttachment();
            break;
        
        // ========== SHIFT MANAGEMENT ==========
        case 'submit_shift_request':
            handleShiftRequest();
            break;
        case 'get_shift_requests':
            getShiftRequests();
            break;
        case 'approve_shift_request':
            if (!$isSupervisor) sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
            handleApproveShiftRequest();
            break;
        case 'reject_shift_request':
            if (!$isSupervisor) sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
            handleRejectShiftRequest();
            break;
        case 'delete_shift_request':
            handleDeleteShiftRequest();
            break;
        case 'get_shifts':
            getShiftsData();
            break;
        case 'get_shift_dropdowns':
            getShiftDropdowns();
            break;
        case 'get_shift_stats':
            getShiftStats();
            break;
        case 'get_shift_schedule':
            getShiftSchedule();
            break;
        case 'save_shift_schedule':
            if (!$isSupervisor) sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
            saveShiftSchedule();
            break;
        
        // ========== CLAIMS MANAGEMENT ==========
        case 'view_claims':
            viewClaims();
            break;
        case 'view_single_claim':
            viewSingleClaim();
            break;
        case 'create_claim':
            createClaim();
            break;
        case 'update_claim':
            updateClaim();
            break;
        case 'submit_claim':
            submitClaim();
            break;
        case 'cancel_claim':
            cancelClaim();
            break;
        case 'approve_claim':
            if (!$canApproveReject) sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
            approveClaim();
            break;
        case 'reject_claim':
            if (!$canApproveReject) sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
            rejectClaim();
            break;
        case 'pay_claim':
            if (!$canPay) sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
            payClaim();
            break;
        case 'bulk_claim_action':
            if (!$canApproveReject) sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
            bulkClaimAction();
            break;
        case 'event_types':
            getEventTypes();
            break;
        case 'currency_list':
            getCurrencies();
            break;
        case 'expense_types':
            getExpenseTypes();
            break;
        case 'add_expense':
            addExpense();
            break;
        case 'remove_expense':
            removeExpense();
            break;
        case 'add_claim_attachment':
            addClaimAttachment();
            break;
        case 'remove_claim_attachment':
            removeClaimAttachment();
            break;
        case 'add_comment':
            addClaimComment();
            break;
        
        // ========== TIMESHEET MANAGEMENT ==========
        case 'get_timesheets':
            getTimesheets();
            break;
        case 'approve_timesheet':
            if (!$isSupervisor) sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
            approveTimesheet();
            break;
        case 'reject_timesheet':
            if (!$isSupervisor) sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
            rejectTimesheet();
            break;
        case 'bulk_timesheet_action':
            if (!$isSupervisor) sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
            bulkTimesheetAction();
            break;
        
        // ========== PROFILE MANAGEMENT ==========
        case 'get_profile':
            getProfile();
            break;
        
        // ========== FILTERS & STATS ==========
        case 'get_filters':
            getFilterData();
            break;
        case 'get_departments':
            getDepartments();
            break;
        case 'get_positions':
            getPositions();
            break;
        case 'get_employees':
            getEmployees();
            break;
        case 'get_stats':
            getAllStats();
            break;
        case 'get_department_employees':
            getDepartmentEmployees();
            break;
        
        default:
            sendJsonResponse(['success' => false, 'error' => 'Invalid action']);
            break;
    }
} catch (Exception $e) {
    sendJsonResponse(['success' => false, 'error' => 'Server error: ' . $e->getMessage()]);
}

// ==================== USER & ROLE FUNCTIONS ====================

/**
 * Get user role info
 */
function getUserRoleInfo() {
    global $userId, $employeeId, $userDepartmentId, $role, $isAdmin, $isManager, $isEmployee, $employee;
    
    sendJsonResponse([
        'success' => true,
        'role' => $role,
        'user_id' => $userId,
        'employee_id' => $employeeId,
        'department_id' => $userDepartmentId,
        'employee_name' => $employee['first_name'] . ' ' . $employee['last_name'],
        'is_admin' => $isAdmin,
        'is_manager' => $isManager,
        'is_employee' => $isEmployee,
        'permissions' => [
            'can_approve_reject' => in_array($role, ['Admin', 'Manager', 'Finance']),
            'can_pay' => in_array($role, ['Admin', 'Finance']),
            'can_view_all' => in_array($role, ['Admin', 'Manager', 'Finance'])
        ]
    ]);
}

// ==================== LEAVE MANAGEMENT FUNCTIONS ====================

/**
 * Simple chatbot handler that maps keywords to existing data.
 */
function handleChatbot() {
    global $mainConn, $empConn, $employeeId, $employeeGender, $employee, $role, $userDepartmentId, $userId, $protocol, $host;

    $data = getRequestData();
    $message = strtolower(trim($data['message'] ?? ''));

    if ($message === '') {
        sendJsonResponse(['success' => false, 'error' => 'Message is required']);
    }

    $baseWebUrl = ($protocol ?? 'https://') . ($host ?? '');
    if (($host ?? '') === 'localhost') {
        $baseWebUrl .= hr3_url('');
    }

    if (str_contains($message, 'link') || str_contains($message, 'open')) {
        if (str_contains($message, 'claim')) {
            sendJsonResponse(['success' => true, 'reply' => "Claims page: $baseWebUrl/claims/claims.php"]);
        }
        if (str_contains($message, 'timesheet')) {
            sendJsonResponse(['success' => true, 'reply' => "Timesheet page: $baseWebUrl/timesheet/timesheet.php"]);
        }
        if (str_contains($message, 'leave')) {
            if (str_contains($message, 'assign')) {
                sendJsonResponse(['success' => true, 'reply' => "Assign leave page: $baseWebUrl/leave/assignLeave.php"]);
            }
            sendJsonResponse(['success' => true, 'reply' => "Leave page: $baseWebUrl/leave/assignLeave.php"]);
        }
        if (str_contains($message, 'shift') || str_contains($message, 'schedule')) {
            sendJsonResponse(['success' => true, 'reply' => "Shift schedule page: $baseWebUrl/shift/shiftSchedulereport.php"]);
        }
    }

    if (str_starts_with($message, '/request_shift')) {
        sendJsonResponse([
            'success' => true,
            'reply' => 'Shift requests are not available in this chatbot yet.'
        ]);
    }

    if ((str_contains($message, 'leave request') || str_contains($message, 'leave requests')) && str_contains($message, 'pending')) {
        $where = "WHERE lr.status = 'Pending'";
        $params = [];
        $types = "";

        if ($role === 'Employee') {
            $where .= " AND lr.employee_id = ?";
            $params[] = $employeeId;
            $types .= "s";
        } elseif ($role === 'Manager' && $userDepartmentId) {
            $where .= " AND e.department_id = ?";
            $params[] = $userDepartmentId;
            $types .= "s";
        }

        $countStmt = $mainConn->prepare("
            SELECT COUNT(*) AS total
            FROM leave_requests lr
            JOIN hr3_employeedbhr3.employees e ON lr.employee_id = e.employee_id
            $where
        ");
        if (!$countStmt) {
            sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $mainConn->error]);
        }
        if (!empty($params)) {
            $countStmt->bind_param($types, ...$params);
        }
        $countStmt->execute();
        $total = intval($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
        $countStmt->close();

        $listStmt = $mainConn->prepare("
            SELECT 
                lr.start_date,
                lr.end_date,
                lt.leave_name,
                CONCAT(e.first_name, ' ', e.last_name) AS employee_name
            FROM leave_requests lr
            JOIN leave_types lt ON lr.leave_type_id = lt.leave_type_id
            JOIN hr3_employeedbhr3.employees e ON lr.employee_id = e.employee_id
            $where
            ORDER BY lr.created_at DESC
            LIMIT 5
        ");
        if (!$listStmt) {
            sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $mainConn->error]);
        }
        if (!empty($params)) {
            $listStmt->bind_param($types, ...$params);
        }
        $listStmt->execute();
        $res = $listStmt->get_result();
        $lines = [];
        while ($row = $res->fetch_assoc()) {
            $name = ($role === 'Employee') ? 'Me' : $row['employee_name'];
            $lines[] = $name . ': ' . $row['leave_name'] . ' (' . $row['start_date'] . ' to ' . $row['end_date'] . ')';
        }
        $listStmt->close();

        $reply = "Pending leave requests: $total";
        if (!empty($lines)) {
            $reply .= "\n- " . implode("\n- ", $lines);
        }
        sendJsonResponse(['success' => true, 'reply' => $reply]);
    }

    if (str_contains($message, 'leave') || str_contains($message, 'balance')) {
        $stmt = $mainConn->prepare("
            SELECT 
                lt.leave_name,
                elb.total_days,
                elb.used_days,
                (elb.total_days - elb.used_days) AS remaining_days
            FROM employee_leave_balance elb
            JOIN leave_types lt ON elb.leave_type_id = lt.leave_type_id
            WHERE elb.employee_id = ?
            AND (lt.gender = 'Both' OR lt.gender = ?)
            ORDER BY lt.leave_name
        ");
        if (!$stmt) {
            sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $mainConn->error]);
        }
        $stmt->bind_param("ss", $employeeId, $employeeGender);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 0) {
            $stmt->close();
            sendJsonResponse(['success' => true, 'reply' => 'You have no leave balance records.']);
        }

        $lines = [];
        while ($row = $result->fetch_assoc()) {
            $lines[] = $row['leave_name'] . ': ' . $row['remaining_days'] . ' remaining (Used ' . $row['used_days'] . ')';
        }
        $stmt->close();

        sendJsonResponse([
            'success' => true,
            'reply' => "Your leave balance:\n- " . implode("\n- ", $lines)
        ]);
    }

    if ((str_contains($message, 'shift of') || str_contains($message, 'schedule of')) && (str_contains($message, 'past 1 month') || str_contains($message, 'last month') || str_contains($message, 'past month'))) {
        if (!in_array($role, ['Admin', 'Manager'])) {
            sendJsonResponse(['success' => true, 'reply' => 'You do not have permission to view other employees\' schedules.']);
        }

        $namePart = $message;
        if (str_contains($message, 'shift of')) {
            $namePart = trim(substr($message, strpos($message, 'shift of') + strlen('shift of')));
        } elseif (str_contains($message, 'schedule of')) {
            $namePart = trim(substr($message, strpos($message, 'schedule of') + strlen('schedule of')));
        }
        $namePart = preg_replace('/past 1 month|last month|past month/i', '', $namePart);
        $namePart = trim($namePart);

        if ($namePart === '') {
            sendJsonResponse(['success' => true, 'reply' => 'Please provide the employee name. Example: shift of John Doe past 1 month.']);
        }

        $nameLike = '%' . $empConn->real_escape_string($namePart) . '%';
        $empSql = "SELECT employee_id, first_name, last_name, department_id FROM employees WHERE CONCAT(first_name, ' ', last_name) LIKE ? LIMIT 1";
        $empStmt = $empConn->prepare($empSql);
        if (!$empStmt) {
            sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $empConn->error]);
        }
        $empStmt->bind_param("s", $nameLike);
        $empStmt->execute();
        $empRow = $empStmt->get_result()->fetch_assoc();
        $empStmt->close();

        if (!$empRow) {
            sendJsonResponse(['success' => true, 'reply' => 'No employee found with that name.']);
        }

        if ($role === 'Manager' && $userDepartmentId && $empRow['department_id'] !== $userDepartmentId) {
            sendJsonResponse(['success' => true, 'reply' => 'You do not have permission to view schedules outside your department.']);
        }

        $startDate = date('Y-m-d', strtotime('-1 month'));
        $endDate = date('Y-m-d');

        $schedStmt = $mainConn->prepare("
            SELECT es.work_date, s.shift_code, s.start_time, s.end_time
            FROM employee_schedules es
            LEFT JOIN shifts s ON es.shift_id = s.shift_id
            WHERE es.employee_id = ? AND es.work_date BETWEEN ? AND ?
            ORDER BY es.work_date ASC
        ");
        if (!$schedStmt) {
            sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $mainConn->error]);
        }
        $schedStmt->bind_param("sss", $empRow['employee_id'], $startDate, $endDate);
        $schedStmt->execute();
        $schedRes = $schedStmt->get_result();
        $lines = [];
        $count = 0;
        while ($row = $schedRes->fetch_assoc()) {
            $count++;
            if (count($lines) < 10) {
                $code = $row['shift_code'] ? strtoupper($row['shift_code']) : 'Off';
                $time = $row['shift_code'] ? ($row['start_time'] . ' - ' . $row['end_time']) : '';
                $lines[] = $row['work_date'] . ': ' . $code . ($time ? " ($time)" : '');
            }
        }
        $schedStmt->close();

        $fullName = $empRow['first_name'] . ' ' . $empRow['last_name'];
        if ($count === 0) {
            sendJsonResponse(['success' => true, 'reply' => "No schedules found for $fullName in the past month."]);
        }

        $reply = "Schedules for $fullName (past month):\n- " . implode("\n- ", $lines);
        if ($count > count($lines)) {
            $reply .= "\nShowing " . count($lines) . " of $count days.";
        }
        sendJsonResponse(['success' => true, 'reply' => $reply]);
    }

    if (str_contains($message, 'shift request') || str_contains($message, 'request shift') || str_contains($message, 'request_shift')) {
        $statusFilter = null;
        if (str_contains($message, 'pending')) $statusFilter = 'pending';
        if (str_contains($message, 'approved')) $statusFilter = 'approved';
        if (str_contains($message, 'rejected')) $statusFilter = 'rejected';

        $where = "WHERE 1=1";
        $params = [];
        $types = "";

        if ($role === 'Manager' && $userDepartmentId) {
            $where .= " AND e.department_id = ?";
            $params[] = $userDepartmentId;
            $types .= "s";
        } elseif ($role === 'Employee') {
            $where .= " AND r.employee_id = ?";
            $params[] = $employeeId;
            $types .= "s";
        }

        if ($statusFilter) {
            $where .= " AND rs.status_name = ?";
            $params[] = $statusFilter;
            $types .= "s";
        }

        $countStmt = $mainConn->prepare("
            SELECT rs.status_name, COUNT(*) AS total
            FROM employee_shift_requests r
            LEFT JOIN request_statuses rs ON r.status_id = rs.status_id
            LEFT JOIN hr3_employeedbhr3.employees e ON e.employee_id = r.employee_id
            $where
            GROUP BY rs.status_name
        ");
        if (!$countStmt) {
            sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $mainConn->error]);
        }
        if (!empty($params)) {
            $countStmt->bind_param($types, ...$params);
        }
        $countStmt->execute();
        $countRes = $countStmt->get_result();
        $counts = [];
        while ($row = $countRes->fetch_assoc()) {
            $counts[$row['status_name']] = intval($row['total']);
        }
        $countStmt->close();

        $listStmt = $mainConn->prepare("
            SELECT 
                r.request_date,
                rt.type_name AS request_type,
                rs.status_name AS status,
                s.shift_code,
                CONCAT(e.first_name, ' ', e.last_name) AS employee_name
            FROM employee_shift_requests r
            LEFT JOIN request_types rt ON r.request_type_id = rt.type_id
            LEFT JOIN request_statuses rs ON r.status_id = rs.status_id
            LEFT JOIN shifts s ON r.shift_id = s.shift_id
            LEFT JOIN hr3_employeedbhr3.employees e ON e.employee_id = r.employee_id
            $where
            ORDER BY r.created_at DESC
            LIMIT 5
        ");
        if (!$listStmt) {
            sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $mainConn->error]);
        }
        if (!empty($params)) {
            $listStmt->bind_param($types, ...$params);
        }
        $listStmt->execute();
        $res = $listStmt->get_result();
        $lines = [];
        while ($row = $res->fetch_assoc()) {
            $name = ($role === 'Employee') ? 'Me' : $row['employee_name'];
            $shiftCode = $row['shift_code'] ? strtoupper($row['shift_code']) : 'N/A';
            $lines[] = $name . ': ' . $row['request_type'] . ' ' . $row['request_date'] . ' (' . $shiftCode . ', ' . $row['status'] . ')';
        }
        $listStmt->close();

        $summary = "Shift requests";
        if ($statusFilter) {
            $summary .= " (" . $statusFilter . ")";
        }
        $summary .= ":\n";
        foreach ($counts as $status => $total) {
            $summary .= "- $status: $total\n";
        }
        if (empty($lines)) {
            $summary .= "No shift requests found.";
        } else {
            $summary .= "Recent shift requests:\n- " . implode("\n- ", $lines);
        }
        sendJsonResponse(['success' => true, 'reply' => $summary]);
    }

    if (str_contains($message, 'no shift') || str_contains($message, 'without shift') || str_contains($message, 'no shifts')) {
        [$startDate, $endDate] = parseChatbotDateRange($message);

        if ($role === 'Employee') {
            $stmt = $mainConn->prepare("
                SELECT COUNT(*) AS total
                FROM employee_schedules
                WHERE employee_id = ? AND work_date BETWEEN ? AND ? AND shift_id IS NOT NULL
            ");
            if (!$stmt) {
                sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $mainConn->error]);
            }
            $stmt->bind_param("sss", $employeeId, $startDate, $endDate);
            $stmt->execute();
            $total = intval($stmt->get_result()->fetch_assoc()['total'] ?? 0);
            $stmt->close();

            if ($total === 0) {
                sendJsonResponse(['success' => true, 'reply' => "You have no shifts from $startDate to $endDate."]);
            }
            sendJsonResponse(['success' => true, 'reply' => "You have shifts assigned from $startDate to $endDate."]);
        }

        if (!in_array($role, ['Admin', 'Manager'])) {
            sendJsonResponse(['success' => true, 'reply' => 'You do not have permission to view no-shift employees.']);
        }

        $where = "";
        $params = [$startDate, $endDate];
        $types = "ss";
        if ($role === 'Manager' && $userDepartmentId) {
            $where = "AND e.department_id = ?";
            $params[] = $userDepartmentId;
            $types .= "s";
        }

        $countStmt = $mainConn->prepare("
            SELECT COUNT(*) AS total
            FROM hr3_employeedbhr3.employees e
            LEFT JOIN employee_schedules es
              ON es.employee_id = e.employee_id
             AND es.work_date BETWEEN ? AND ?
             AND es.shift_id IS NOT NULL
            WHERE es.employee_id IS NULL
            $where
        ");
        if (!$countStmt) {
            sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $mainConn->error]);
        }
        $countStmt->bind_param($types, ...$params);
        $countStmt->execute();
        $total = intval($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
        $countStmt->close();

        if ($total === 0) {
            sendJsonResponse(['success' => true, 'reply' => "No employees without shifts from $startDate to $endDate."]);
        }

        $listStmt = $mainConn->prepare("
            SELECT CONCAT(e.first_name, ' ', e.last_name) AS employee_name
            FROM hr3_employeedbhr3.employees e
            LEFT JOIN employee_schedules es
              ON es.employee_id = e.employee_id
             AND es.work_date BETWEEN ? AND ?
             AND es.shift_id IS NOT NULL
            WHERE es.employee_id IS NULL
            $where
            ORDER BY e.first_name, e.last_name
            LIMIT 10
        ");
        if (!$listStmt) {
            sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $mainConn->error]);
        }
        $listStmt->bind_param($types, ...$params);
        $listStmt->execute();
        $res = $listStmt->get_result();
        $lines = [];
        while ($row = $res->fetch_assoc()) {
            $lines[] = $row['employee_name'];
        }
        $listStmt->close();

        $reply = "Employees without shifts from $startDate to $endDate: $total";
        if (!empty($lines)) {
            $reply .= "\n- " . implode("\n- ", $lines);
            if ($total > count($lines)) {
                $reply .= "\nShowing " . count($lines) . " of $total employees.";
            }
        }
        sendJsonResponse(['success' => true, 'reply' => $reply]);
    }

    if (str_contains($message, 'shift') || str_contains($message, 'schedule')) {
        $targetDate = date('Y-m-d');
        if (str_contains($message, 'tomorrow') || str_contains($message, 'tom')) {
            $targetDate = date('Y-m-d', strtotime('+1 day'));
        }
        if (preg_match('/\d{4}-\d{2}-\d{2}/', $message, $m)) {
            $targetDate = $m[0];
        }

        if ($role === 'Admin' || $role === 'Manager') {
            $where = "WHERE es.work_date = ?";
            $params = [$targetDate];
            $types = "s";
            $join = "";

            if ($role === 'Manager' && $userDepartmentId) {
                $join = "JOIN hr3_employeedbhr3.employees e ON es.employee_id = e.employee_id";
                $where .= " AND e.department_id = ?";
                $params[] = $userDepartmentId;
                $types .= "s";
            }

            $stmt = $mainConn->prepare("
                SELECT 
                    COUNT(*) AS total,
                    SUM(CASE WHEN es.shift_id IS NULL THEN 1 ELSE 0 END) AS off_count
                FROM employee_schedules es
                $join
                $where
            ");
            if (!$stmt) {
                sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $mainConn->error]);
            }
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            $total = intval($row['total'] ?? 0);
            $offCount = intval($row['off_count'] ?? 0);
            $scheduled = $total - $offCount;
            $reply = "Schedule summary for $targetDate:\n- Scheduled: $scheduled\n- Off: $offCount\n- Total: $total";
            sendJsonResponse(['success' => true, 'reply' => $reply]);
        }

        $stmt = $mainConn->prepare("
            SELECT es.work_date, s.shift_code, s.start_time, s.end_time
            FROM employee_schedules es
            LEFT JOIN shifts s ON es.shift_id = s.shift_id
            WHERE es.employee_id = ? AND es.work_date = ?
            LIMIT 1
        ");
        if (!$stmt) {
            sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $mainConn->error]);
        }
        $stmt->bind_param("ss", $employeeId, $targetDate);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();

        if (!$row || !$row['shift_code']) {
            sendJsonResponse(['success' => true, 'reply' => "You have no shift on $targetDate."]);
        }

        $reply = "Your shift on {$row['work_date']}: " .
            strtoupper($row['shift_code']) . " " .
            $row['start_time'] . " - " . $row['end_time'];
        sendJsonResponse(['success' => true, 'reply' => $reply]);
    }

    if (str_contains($message, 'timesheet')) {
        $where = "WHERE 1=1";
        $params = [];
        $types = "";

        if ($role === 'Employee') {
            $where .= " AND t.user_id = ?";
            $params[] = $userId;
            $types .= "s";
        } elseif ($role === 'Manager' && $userDepartmentId) {
            $where .= " AND e.department_id = ?";
            $params[] = $userDepartmentId;
            $types .= "s";
        }

        $countStmt = $mainConn->prepare("
            SELECT t.status, COUNT(*) AS total
            FROM timesheet t
            INNER JOIN hr3_employeedbhr3.employees e ON t.user_id = e.user_id
            $where
            GROUP BY t.status
        ");
        if (!$countStmt) {
            sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $mainConn->error]);
        }
        if (!empty($params)) {
            $countStmt->bind_param($types, ...$params);
        }
        $countStmt->execute();
        $countsRes = $countStmt->get_result();
        $counts = [];
        while ($row = $countsRes->fetch_assoc()) {
            $counts[$row['status']] = intval($row['total']);
        }
        $countStmt->close();

        $listStmt = $mainConn->prepare("
            SELECT 
                t.status,
                t.period_start,
                t.period_end,
                t.total_hours,
                CONCAT(e.first_name, ' ', e.last_name) AS employee_name
            FROM timesheet t
            INNER JOIN hr3_employeedbhr3.employees e ON t.user_id = e.user_id
            $where
            ORDER BY t.period_start DESC
            LIMIT 5
        ");
        if (!$listStmt) {
            sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $mainConn->error]);
        }
        if (!empty($params)) {
            $listStmt->bind_param($types, ...$params);
        }
        $listStmt->execute();
        $listRes = $listStmt->get_result();
        $lines = [];
        while ($row = $listRes->fetch_assoc()) {
            $name = ($role === 'Employee') ? 'Me' : $row['employee_name'];
            $lines[] = $name . ': ' . $row['period_start'] . ' to ' . $row['period_end'] . ' (' . $row['status'] . ', ' . $row['total_hours'] . ' hrs)';
        }
        $listStmt->close();

        $summary = "Timesheet summary:\n";
        foreach ($counts as $status => $total) {
            $summary .= "- $status: $total\n";
        }
        if (empty($lines)) {
            $summary .= "No timesheets found.";
        } else {
            $summary .= "Recent timesheets:\n- " . implode("\n- ", $lines);
        }
        sendJsonResponse(['success' => true, 'reply' => $summary]);
    }

    if (str_contains($message, 'claim') || str_contains($message, 'reimburse')) {
        $where = "WHERE 1=1";
        $params = [];
        $types = "";

        if ($role === 'Employee') {
            $where .= " AND c.employee_id = ?";
            $params[] = $employeeId;
            $types .= "s";
        } elseif ($role === 'Manager' && $userDepartmentId) {
            $where .= " AND e.department_id = ?";
            $params[] = $userDepartmentId;
            $types .= "s";
        }

        $countStmt = $mainConn->prepare("
            SELECT c.status, COUNT(*) AS total
            FROM claims c
            LEFT JOIN hr3_employeedbhr3.employees e ON c.employee_id = e.employee_id
            $where
            GROUP BY c.status
        ");
        if (!$countStmt) {
            sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $mainConn->error]);
        }
        if (!empty($params)) {
            $countStmt->bind_param($types, ...$params);
        }
        $countStmt->execute();
        $countsRes = $countStmt->get_result();
        $counts = [];
        while ($row = $countsRes->fetch_assoc()) {
            $counts[$row['status']] = intval($row['total']);
        }
        $countStmt->close();

        $listStmt = $mainConn->prepare("
            SELECT 
                c.status,
                c.total_amount,
                c.currency_code,
                c.created_at,
                CONCAT(e.first_name, ' ', e.last_name) AS employee_name
            FROM claims c
            LEFT JOIN hr3_employeedbhr3.employees e ON c.employee_id = e.employee_id
            $where
            ORDER BY c.created_at DESC
            LIMIT 5
        ");
        if (!$listStmt) {
            sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $mainConn->error]);
        }
        if (!empty($params)) {
            $listStmt->bind_param($types, ...$params);
        }
        $listStmt->execute();
        $listRes = $listStmt->get_result();
        $lines = [];
        while ($row = $listRes->fetch_assoc()) {
            $name = ($role === 'Employee') ? 'Me' : $row['employee_name'];
            $amount = $row['currency_code'] . ' ' . number_format((float) $row['total_amount'], 2);
            $lines[] = $name . ': ' . $amount . ' (' . $row['status'] . ', ' . $row['created_at'] . ')';
        }
        $listStmt->close();

        $summary = "Claims summary:\n";
        foreach ($counts as $status => $total) {
            $summary .= "- $status: $total\n";
        }
        if (empty($lines)) {
            $summary .= "No claims found.";
        } else {
            $summary .= "Recent claims:\n- " . implode("\n- ", $lines);
        }
        sendJsonResponse(['success' => true, 'reply' => $summary]);
    }

    if (str_contains($message, 'profile') || str_contains($message, 'info')) {
        $dept = $employee['department_name'] ?? 'N/A';
        $pos = $employee['position_title'] ?? 'N/A';
        $name = $employee['first_name'] . ' ' . $employee['last_name'];
        $reply = "Profile:\n- Name: $name\n- Role: $role\n- Department: $dept\n- Position: $pos";
        sendJsonResponse(['success' => true, 'reply' => $reply]);
    }

    if (str_contains($message, 'clock in') && str_contains($message, 'employee')) {
        if (!in_array($role, ['Admin', 'Manager'])) {
            sendJsonResponse(['success' => true, 'reply' => 'You do not have permission to view attendance totals.']);
        }
        $where = "WHERE DATE(a.clock_in) = CURDATE()";
        $params = [];
        $types = "";

        if ($role === 'Manager' && $userDepartmentId) {
            $where .= " AND e.department_id = ?";
            $params[] = $userDepartmentId;
            $types .= "s";
        }

        $stmt = $mainConn->prepare("
            SELECT COUNT(DISTINCT a.user_id) AS total
            FROM attendance a
            JOIN hr3_employeedbhr3.employees e ON a.user_id = e.user_id
            $where
        ");
        if (!$stmt) {
            sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $mainConn->error]);
        }
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $total = intval($stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $stmt->close();

        sendJsonResponse(['success' => true, 'reply' => "Total employees clocked in today: $total"]);
    }

    if ((str_contains($message, 'employee') || str_contains($message, 'user management')) && !str_contains($message, 'anomal') && !str_contains($message, 'discord')) {
        if (!in_array($role, ['Admin', 'Manager', 'Finance'])) {
            sendJsonResponse(['success' => true, 'reply' => 'You do not have permission to view employee totals.']);
        }
        $count = 0;
        if ($role === 'Manager' && $userDepartmentId) {
            $stmt = $empConn->prepare("SELECT COUNT(*) AS total FROM employees WHERE department_id = ?");
            if (!$stmt) {
                sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $empConn->error]);
            }
            $stmt->bind_param("s", $userDepartmentId);
            $stmt->execute();
            $count = intval($stmt->get_result()->fetch_assoc()['total'] ?? 0);
            $stmt->close();
            sendJsonResponse(['success' => true, 'reply' => "Total employees in your department: $count"]);
        }
        $res = $empConn->query("SELECT COUNT(*) AS total FROM employees");
        if ($res) {
            $count = intval($res->fetch_assoc()['total'] ?? 0);
        }
        sendJsonResponse(['success' => true, 'reply' => "Total employees: $count"]);
    }

    if (str_contains($message, 'discord')) {
        if (!in_array($role, ['Admin', 'Manager', 'Finance'])) {
            sendJsonResponse(['success' => true, 'reply' => 'You do not have permission to view Discord connections.']);
        }
        $res = $mainConn->query("SELECT COUNT(*) AS total FROM employee_discord");
        $count = 0;
        if ($res) {
            $count = intval($res->fetch_assoc()['total'] ?? 0);
        }
        sendJsonResponse(['success' => true, 'reply' => "Employees connected to Discord: $count"]);
    }

    if (str_contains($message, 'how many users') || str_contains($message, 'total users')) {
        if (!in_array($role, ['Admin', 'Manager', 'Finance'])) {
            sendJsonResponse(['success' => true, 'reply' => 'You do not have permission to view user totals.']);
        }
        $res = $mainConn->query("SELECT COUNT(*) AS total FROM users");
        $count = 0;
        if ($res) {
            $count = intval($res->fetch_assoc()['total'] ?? 0);
        }
        sendJsonResponse(['success' => true, 'reply' => "Total users: $count"]);
    }

    if (str_contains($message, 'verify') || str_contains($message, 'verified')) {
        if (!in_array($role, ['Admin', 'Manager', 'Finance'])) {
            sendJsonResponse(['success' => true, 'reply' => 'You do not have permission to view verification totals.']);
        }
        $res = $mainConn->query("SELECT COUNT(*) AS total FROM users WHERE is_verified = 1");
        $count = 0;
        if ($res) {
            $count = intval($res->fetch_assoc()['total'] ?? 0);
        }
        sendJsonResponse(['success' => true, 'reply' => "Verified users: $count"]);
    }

    if (preg_match('/empl/', $message) && !str_contains($message, 'anomal') && !str_contains($message, 'discord')) {
        if (!in_array($role, ['Admin', 'Manager', 'Finance'])) {
            sendJsonResponse(['success' => true, 'reply' => 'You do not have permission to view employee totals.']);
        }
        $res = $empConn->query("SELECT COUNT(*) AS total FROM employees");
        $count = 0;
        if ($res) {
            $count = intval($res->fetch_assoc()['total'] ?? 0);
        }
        sendJsonResponse(['success' => true, 'reply' => "Total employees: $count"]);
    }

    if (str_contains($message, 'department')) {
        if (!in_array($role, ['Admin', 'Manager', 'Finance'])) {
            sendJsonResponse(['success' => true, 'reply' => 'You do not have permission to view department totals.']);
        }
        $res = $empConn->query("SELECT COUNT(*) AS total FROM departments");
        $count = 0;
        if ($res) {
            $count = intval($res->fetch_assoc()['total'] ?? 0);
        }
        sendJsonResponse(['success' => true, 'reply' => "Total departments: $count"]);
    }

    if (str_contains($message, 'position')) {
        if (!in_array($role, ['Admin', 'Manager', 'Finance'])) {
            sendJsonResponse(['success' => true, 'reply' => 'You do not have permission to view position totals.']);
        }
        $res = $empConn->query("SELECT COUNT(*) AS total FROM positions");
        $count = 0;
        if ($res) {
            $count = intval($res->fetch_assoc()['total'] ?? 0);
        }
        sendJsonResponse(['success' => true, 'reply' => "Total positions: $count"]);
    }

    if (str_contains($message, 'employee anomaly')) {
        $message = 'anomaly';
    }

    if (str_contains($message, 'anomal')) {
        $targetEmployeeId = $employeeId;
        $targetName = 'Me';

        if (str_contains($message, 'anomaly for ') || str_contains($message, 'anomalies for ')) {
            if (!in_array($role, ['Admin', 'Manager'])) {
                sendJsonResponse(['success' => true, 'reply' => 'You do not have permission to view other employees\' anomalies.']);
            }
            $namePart = $message;
            if (str_contains($message, 'anomaly for ')) {
                $namePart = trim(substr($message, strpos($message, 'anomaly for ') + strlen('anomaly for ')));
            } elseif (str_contains($message, 'anomalies for ')) {
                $namePart = trim(substr($message, strpos($message, 'anomalies for ') + strlen('anomalies for ')));
            }
            $namePart = trim($namePart);

            if ($namePart !== '') {
                $nameLike = '%' . $empConn->real_escape_string($namePart) . '%';
                $empStmt = $empConn->prepare("
                    SELECT employee_id, CONCAT(first_name, ' ', last_name) AS fullname, department_id
                    FROM employees
                    WHERE CONCAT(first_name, ' ', last_name) LIKE ?
                    LIMIT 1
                ");
                if (!$empStmt) {
                    sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $empConn->error]);
                }
                $empStmt->bind_param("s", $nameLike);
                $empStmt->execute();
                $empRow = $empStmt->get_result()->fetch_assoc();
                $empStmt->close();

                if (!$empRow) {
                    sendJsonResponse(['success' => true, 'reply' => 'No employee found with that name.']);
                }
                if ($role === 'Manager' && $userDepartmentId && $empRow['department_id'] !== $userDepartmentId) {
                    sendJsonResponse(['success' => true, 'reply' => 'You do not have permission to view anomalies outside your department.']);
                }
                $targetEmployeeId = $empRow['employee_id'];
                $targetName = $empRow['fullname'];
            }
        }

        $stmt = $mainConn->prepare("
            SELECT work_date, anomalies, explanation
            FROM attendance_anomalies
            WHERE employee_id = ?
            ORDER BY work_date DESC
            LIMIT 5
        ");
        if (!$stmt) {
            sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $mainConn->error]);
        }
        $stmt->bind_param("s", $targetEmployeeId);
        $stmt->execute();
        $res = $stmt->get_result();
        $lines = [];
        while ($row = $res->fetch_assoc()) {
            $lines[] = $row['work_date'] . ': ' . $row['explanation'];
        }
        $stmt->close();

        if (empty($lines)) {
            sendJsonResponse(['success' => true, 'reply' => "No anomalies found for $targetName."]);
        }
        sendJsonResponse(['success' => true, 'reply' => "Recent anomalies for $targetName:\n- " . implode("\n- ", $lines)]);
    }

    if (str_contains($message, 'attendance')) {
        $where = "WHERE DATE(a.clock_in) = CURDATE()";
        $params = [];
        $types = "";

        if ($role === 'Employee') {
            $where .= " AND a.user_id = ?";
            $params[] = $userId;
            $types .= "s";
        } elseif ($role === 'Manager' && $userDepartmentId) {
            $where .= " AND e.department_id = ?";
            $params[] = $userDepartmentId;
            $types .= "s";
        }

        $countStmt = $mainConn->prepare("
            SELECT COUNT(DISTINCT a.user_id) AS total
            FROM attendance a
            JOIN hr3_employeedbhr3.employees e ON a.user_id = e.user_id
            $where
        ");
        if (!$countStmt) {
            sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $mainConn->error]);
        }
        if (!empty($params)) {
            $countStmt->bind_param($types, ...$params);
        }
        $countStmt->execute();
        $total = intval($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
        $countStmt->close();

        $listStmt = $mainConn->prepare("
            SELECT 
                a.clock_in,
                a.clock_out,
                CONCAT(e.first_name, ' ', e.last_name) AS employee_name
            FROM attendance a
            JOIN hr3_employeedbhr3.employees e ON a.user_id = e.user_id
            $where
            ORDER BY a.clock_in DESC
            LIMIT 5
        ");
        if (!$listStmt) {
            sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $mainConn->error]);
        }
        if (!empty($params)) {
            $listStmt->bind_param($types, ...$params);
        }
        $listStmt->execute();
        $res = $listStmt->get_result();
        $lines = [];
        while ($row = $res->fetch_assoc()) {
            $name = ($role === 'Employee') ? 'Me' : $row['employee_name'];
            $in = $row['clock_in'] ?? 'N/A';
            $out = $row['clock_out'] ?? 'N/A';
            $lines[] = $name . ': IN ' . $in . ' | OUT ' . $out;
        }
        $listStmt->close();

        $reply = "Attendance today: $total";
        if (!empty($lines)) {
            $reply .= "\n- " . implode("\n- ", $lines);
        }
        sendJsonResponse(['success' => true, 'reply' => $reply]);
    }

    if (str_contains($message, 'recent login') || str_contains($message, 'recently logged in')) {
        if (!in_array($role, ['Admin', 'Manager'])) {
            sendJsonResponse(['success' => true, 'reply' => 'You do not have permission to view recent logins.']);
        }

        $where = "WHERE u.last_login IS NOT NULL";
        $params = [];
        $types = "";

        if ($role === 'Manager' && $userDepartmentId) {
            $where .= " AND e.department_id = ?";
            $params[] = $userDepartmentId;
            $types .= "s";
        }

        $stmt = $mainConn->prepare("
            SELECT 
                u.username,
                u.email,
                u.last_login,
                CONCAT(e.first_name, ' ', e.last_name) AS employee_name
            FROM users u
            LEFT JOIN hr3_employeedbhr3.employees e ON u.user_id = e.user_id
            $where
            ORDER BY u.last_login DESC
            LIMIT 5
        ");
        if (!$stmt) {
            sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $mainConn->error]);
        }
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        $lines = [];
        while ($row = $res->fetch_assoc()) {
            $name = $row['employee_name'] ?: $row['username'] ?: $row['email'];
            $lines[] = $name . ': ' . $row['last_login'];
        }
        $stmt->close();

        if (empty($lines)) {
            sendJsonResponse(['success' => true, 'reply' => 'No recent logins found.']);
        }
        sendJsonResponse(['success' => true, 'reply' => "Recent logins:\n- " . implode("\n- ", $lines)]);
    }

    if (str_contains($message, 'mostly log') || str_contains($message, 'most login') || str_contains($message, 'most log')) {
        if (!in_array($role, ['Admin', 'Manager'])) {
            sendJsonResponse(['success' => true, 'reply' => 'You do not have permission to view login stats.']);
        }

        $where = "WHERE l.login_status = 'SUCCESS'";
        $params = [];
        $types = "";

        if ($role === 'Manager' && $userDepartmentId) {
            $where .= " AND e.department_id = ?";
            $params[] = $userDepartmentId;
            $types .= "s";
        }

        $stmt = $mainConn->prepare("
            SELECT 
                l.user_id,
                COUNT(*) AS total,
                MAX(l.login_time) AS last_login,
                CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
                u.username,
                u.email
            FROM user_logins l
            LEFT JOIN hr3_employeedbhr3.employees e ON l.user_id = e.user_id
            LEFT JOIN users u ON l.user_id = u.user_id
            $where
            GROUP BY l.user_id
            ORDER BY total DESC
            LIMIT 5
        ");
        if (!$stmt) {
            sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $mainConn->error]);
        }
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        $lines = [];
        while ($row = $res->fetch_assoc()) {
            $name = $row['employee_name'] ?: $row['username'] ?: $row['email'];
            $lines[] = $name . ': ' . $row['total'] . ' logins (last ' . $row['last_login'] . ')';
        }
        $stmt->close();

        if (empty($lines)) {
            sendJsonResponse(['success' => true, 'reply' => 'No login data found.']);
        }
        sendJsonResponse(['success' => true, 'reply' => "Top logins:\n- " . implode("\n- ", $lines)]);
    }

    if (str_contains($message, 'absence')) {
        if (!in_array($role, ['Admin', 'Manager'])) {
            sendJsonResponse(['success' => true, 'reply' => 'You do not have permission to view absences.']);
        }

        [$startDate, $endDate] = parseChatbotDateRange($message);

        $deptFilter = "";
        $params = [$startDate, $endDate];
        $types = "ss";
        if ($role === 'Manager' && $userDepartmentId) {
            $deptFilter = "AND e.department_id = ?";
            $params[] = $userDepartmentId;
            $types .= "s";
        }

        $stmt = $mainConn->prepare("
            SELECT 
                e.employee_id,
                CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
                COUNT(DISTINCT es.work_date) AS scheduled_days
            FROM employee_schedules es
            JOIN hr3_employeedbhr3.employees e ON es.employee_id = e.employee_id
            WHERE es.work_date BETWEEN ? AND ?
            $deptFilter
            GROUP BY e.employee_id
        ");
        if (!$stmt) {
            sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $mainConn->error]);
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        $scheduled = [];
        while ($row = $res->fetch_assoc()) {
            $scheduled[$row['employee_id']] = $row;
        }
        $stmt->close();

        if (empty($scheduled)) {
            sendJsonResponse(['success' => true, 'reply' => "No scheduled employees found from $startDate to $endDate."]);
        }

        $attStmt = $mainConn->prepare("
            SELECT DISTINCT a.user_id
            FROM attendance a
            JOIN hr3_employeedbhr3.employees e ON a.user_id = e.user_id
            WHERE DATE(a.clock_in) BETWEEN ? AND ?
            $deptFilter
        ");
        if (!$attStmt) {
            sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $mainConn->error]);
        }
        $attStmt->bind_param($types, ...$params);
        $attStmt->execute();
        $attRes = $attStmt->get_result();
        $presentUserIds = [];
        while ($row = $attRes->fetch_assoc()) {
            $presentUserIds[$row['user_id']] = true;
        }
        $attStmt->close();

        $absent = [];
        foreach ($scheduled as $empId => $row) {
            $empUserRes = $empConn->query("SELECT user_id FROM employees WHERE employee_id = '" . $empConn->real_escape_string($empId) . "' LIMIT 1");
            $empUser = $empUserRes ? $empUserRes->fetch_assoc() : null;
            $userIdForEmp = $empUser['user_id'] ?? null;
            if ($userIdForEmp && empty($presentUserIds[$userIdForEmp])) {
                $absent[] = $row['employee_name'];
            }
        }

        if (empty($absent)) {
            sendJsonResponse(['success' => true, 'reply' => "No absences found from $startDate to $endDate."]);
        }

        $reply = "Absences from $startDate to $endDate:\n- " . implode("\n- ", array_slice($absent, 0, 10));
        if (count($absent) > 10) {
            $reply .= "\nShowing 10 of " . count($absent) . " employees.";
        }
        sendJsonResponse(['success' => true, 'reply' => $reply]);
    }


    if (str_contains($message, 'holiday')) {
        $limit = 5;
        $stmt = $mainConn->prepare("
            SELECT h.holiday_name, h.holiday_date, ht.type_name, ht.is_paid
            FROM holidays h
            JOIN holiday_types ht ON h.holiday_type_id = ht.holiday_type_id
            WHERE h.holiday_date >= CURDATE()
              AND (h.status = 'Active' OR h.status IS NULL)
            ORDER BY h.holiday_date ASC
            LIMIT ?
        ");
        if (!$stmt) {
            sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $mainConn->error]);
        }
        $stmt->bind_param("i", $limit);
        $stmt->execute();
        $res = $stmt->get_result();
        $lines = [];
        while ($row = $res->fetch_assoc()) {
            $paid = $row['is_paid'] ? 'Paid' : 'Unpaid';
            $lines[] = $row['holiday_date'] . ': ' . $row['holiday_name'] . " ($paid)";
        }
        $stmt->close();

        if (empty($lines)) {
            sendJsonResponse(['success' => true, 'reply' => 'No upcoming holidays found.']);
        }
        sendJsonResponse(['success' => true, 'reply' => "Upcoming holidays:\n- " . implode("\n- ", $lines)]);
    }

    sendJsonResponse([
        'success' => true,
        'reply' => "Try asking about leave, shift or schedule, timesheet, claims, profile, employees, departments, or positions. You can also say \"link for claims\" or \"open timesheet\"."
    ]);
}

/**
 * Parse date range from message for chatbot queries.
 */
function parseChatbotDateRange($message) {
    $startDate = date('Y-m-d');
    $endDate = $startDate;

    if (preg_match_all('/\d{4}-\d{2}-\d{2}/', $message, $m) && count($m[0]) >= 1) {
        $startDate = $m[0][0];
        $endDate = $m[0][1] ?? $startDate;
        return [$startDate, $endDate];
    }

    $monthMap = [
        'jan' => '01', 'feb' => '02', 'mar' => '03', 'apr' => '04',
        'may' => '05', 'jun' => '06', 'jul' => '07', 'aug' => '08',
        'sep' => '09', 'sept' => '09', 'oct' => '10', 'nov' => '11', 'dec' => '12'
    ];

    $year = date('Y');
    if (preg_match('/\b(19|20)\d{2}\b/', $message, $yMatch)) {
        $year = $yMatch[0];
    }

    if (preg_match_all('/(jan|feb|mar|apr|may|jun|jul|aug|sep|sept|oct|nov|dec)[a-z]*\s+(\d{1,2})(?:,?\s*(\d{4}))?/i', $message, $mDates)) {
        $yearA = $mDates[3][0] ?? '';
        $yearB = $mDates[3][1] ?? '';
        if ($yearA !== '') {
            $year = $yearA;
        } elseif ($yearB !== '') {
            $year = $yearB;
        }

        $monthA = strtolower($mDates[1][0]);
        $dayA = str_pad($mDates[2][0], 2, '0', STR_PAD_LEFT);
        $startDate = $year . '-' . ($monthMap[$monthA] ?? date('m')) . '-' . $dayA;

        if (!empty($mDates[1][1])) {
            $monthB = strtolower($mDates[1][1]);
            $dayB = str_pad($mDates[2][1], 2, '0', STR_PAD_LEFT);
            $endDate = $year . '-' . ($monthMap[$monthB] ?? date('m')) . '-' . $dayB;
        } else {
            $endDate = $startDate;
        }
    }

    if (preg_match('/(\d{1,2})\s*[-–]\s*(\d{1,2})/i', $message, $rangeMatch) &&
        preg_match('/(jan|feb|mar|apr|may|jun|jul|aug|sep|sept|oct|nov|dec)/i', $message, $m3)) {
        $monthNum = $monthMap[strtolower($m3[1])] ?? date('m');
        $startDate = $year . '-' . $monthNum . '-' . str_pad($rangeMatch[1], 2, '0', STR_PAD_LEFT);
        $endDate = $year . '-' . $monthNum . '-' . str_pad($rangeMatch[2], 2, '0', STR_PAD_LEFT);
    }

    return [$startDate, $endDate];
}

/**
 * View Leave Balance
 */
function viewLeaveBalance() {
    global $mainConn, $employeeId, $employeeGender;
    
    $response = [
        'success' => true,
        'employee_id' => $employeeId,
        'leave_balance' => [],
        'total_summary' => [
            'total_days' => 0,
            'used_days' => 0,
            'remaining_days' => 0
        ]
    ];
    
    $query = $mainConn->prepare("
        SELECT 
            elb.leave_type_id,
            lt.leave_name,
            lt.description,
            lt.max_days_per_year,
            lt.gender,
            lt.is_paid,
            elb.total_days,
            elb.used_days,
            (elb.total_days - elb.used_days) AS remaining_days
        FROM employee_leave_balance elb
        JOIN leave_types lt ON elb.leave_type_id = lt.leave_type_id
        WHERE elb.employee_id = ?
        AND (lt.gender = 'Both' OR lt.gender = ?)
        ORDER BY lt.leave_name
    ");
    
    if (!$query) {
        sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $mainConn->error]);
    }
    
    $query->bind_param("ss", $employeeId, $employeeGender);
    $query->execute();
    $result = $query->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $remaining = floatval($row['remaining_days']);
        $total = floatval($row['total_days']);
        $used = floatval($row['used_days']);
        
        $response['leave_balance'][] = [
            'leave_type_id' => $row['leave_type_id'],
            'leave_name' => $row['leave_name'],
            'description' => $row['description'],
            'max_days_per_year' => $row['max_days_per_year'],
            'gender' => $row['gender'],
            'is_paid' => (bool)$row['is_paid'],
            'total_days' => $total,
            'used_days' => $used,
            'remaining_days' => $remaining,
            'usage_percentage' => $total > 0 ? round(($used / $total) * 100, 1) : 0
        ];
        
        $response['total_summary']['total_days'] += $total;
        $response['total_summary']['used_days'] += $used;
        $response['total_summary']['remaining_days'] += $remaining;
    }
    
    sendJsonResponse($response);
}

/**
 * Submit Leave Request
 */
function submitLeaveRequest() {
    global $mainConn, $employeeId;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'error' => 'Invalid request method']);
    }
    
    $leave_type_id = intval($_POST['leave_type_id'] ?? 0);
    $start_date = $_POST['start_date'] ?? '';
    $end_date = $_POST['end_date'] ?? '';
    $reason = trim($_POST['reason'] ?? '');
    
    if (!$leave_type_id || !$start_date || !$end_date) {
        sendJsonResponse(['success' => false, 'error' => 'Missing required fields']);
    }
    
    $start_ts = strtotime($start_date);
    $end_ts = strtotime($end_date);
    
    if ($start_ts === false || $end_ts === false || $start_ts > $end_ts) {
        sendJsonResponse(['success' => false, 'error' => 'Invalid date range']);
    }
    
    $days = ($end_ts - $start_ts) / (60*60*24) + 1;
    
    // Check leave type max days
    $stmt = $mainConn->prepare("SELECT max_days_per_year FROM leave_types WHERE leave_type_id = ?");
    $stmt->bind_param("i", $leave_type_id);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $max_days = $result['max_days_per_year'] ?? 0;
    $stmt->close();
    
    if ($days > $max_days) {
        sendJsonResponse([
            'success' => false,
            'error' => "Requested leave days ($days) exceed the maximum allowed ($max_days) for this leave type."
        ]);
    }
    
    // Check available balance
    $balanceQuery = $mainConn->prepare("
        SELECT total_days, used_days, (total_days - used_days) AS remaining_days
        FROM employee_leave_balance
        WHERE employee_id = ? AND leave_type_id = ?
    ");
    $balanceQuery->bind_param("si", $employeeId, $leave_type_id);
    $balanceQuery->execute();
    $balanceResult = $balanceQuery->get_result()->fetch_assoc();
    $balanceQuery->close();
    
    $remaining_days = $balanceResult['remaining_days'] ?? 0;
    
    if ($days > $remaining_days) {
        sendJsonResponse([
            'success' => false,
            'error' => "Requested leave ($days days) exceeds your remaining balance ($remaining_days days)."
        ]);
    }
    
    // Handle file attachment
    $attachmentPath = null;
    if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = __DIR__ . '/../uploads/leave_attachments/';
        
        if (!is_dir($uploadDir)) {
            if (!mkdir($uploadDir, 0777, true)) {
                sendJsonResponse(['success' => false, 'error' => 'Failed to create upload directory']);
            }
        }
        
        if (!is_writable($uploadDir)) {
            sendJsonResponse(['success' => false, 'error' => 'Upload directory is not writable']);
        }
        
        $filename = basename($_FILES['attachment']['name']);
        $fileSize = $_FILES['attachment']['size'];
        $fileType = $_FILES['attachment']['type'];
        $fileTmpName = $_FILES['attachment']['tmp_name'];
        $fileError = $_FILES['attachment']['error'];
        
        $maxFileSize = 10 * 1024 * 1024; // 10MB
        if ($fileSize > $maxFileSize) {
            sendJsonResponse(['success' => false, 'error' => 'File is too large. Maximum size is 10MB.']);
        }
        
        $allowedTypes = [
            'image/jpeg', 'image/jpg', 'image/png', 'image/gif',
            'application/pdf', 'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
        ];
        $allowedExt = ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx'];
        
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        
        if (!in_array($fileType, $allowedTypes) || !in_array($ext, $allowedExt)) {
            sendJsonResponse(['success' => false, 'error' => 'Invalid file type']);
        }
        
        $newFileName = 'leave_' . uniqid() . '_' . time() . '.' . $ext;
        $targetFile = $uploadDir . $newFileName;
        
        if (move_uploaded_file($fileTmpName, $targetFile)) {
            $attachmentPath = 'uploads/leave_attachments/' . $newFileName;
        } else {
            sendJsonResponse(['success' => false, 'error' => 'Failed to upload file']);
        }
    }
    
    // Insert leave request
    $stmt = $mainConn->prepare("
        INSERT INTO leave_requests
        (employee_id, leave_type_id, start_date, end_date, total_days, reason, status, attachment)
        VALUES (?, ?, ?, ?, ?, ?, 'Pending', ?)
    ");
    $stmt->bind_param("sississ", $employeeId, $leave_type_id, $start_date, $end_date, $days, $reason, $attachmentPath);
    
    if ($stmt->execute()) {
        $requestId = $stmt->insert_id;
        hr3_leave_requested($requestId, hr3_employee_info($employeeId)[0] ?? null); // tell the approvers
        $stmt->close();
        
        sendJsonResponse([
            'success' => true,
            'message' => 'Leave request submitted successfully!',
            'request_id' => $requestId,
            'details' => [
                'leave_type_id' => $leave_type_id,
                'start_date' => $start_date,
                'end_date' => $end_date,
                'total_days' => $days,
                'status' => 'Pending',
                'attachment' => $attachmentPath
            ]
        ]);
    } else {
        sendJsonResponse(['success' => false, 'error' => 'Database error: ' . $mainConn->error]);
    }
}

/**
 * View Leave Requests
 */
function viewLeaveRequests() {
    global $mainConn, $empConn, $employeeId, $role, $userDepartmentId, $isSupervisor, $employee, $baseUrl;
    
    $response = [
        'success' => true,
        'role' => $role,
        'is_supervisor' => $isSupervisor,
        'requests' => []
    ];
    
    $filterStatus = $_GET['status'] ?? '';
    $filterDept = $_GET['department'] ?? '';
    $filterEmployee = $_GET['employee_id'] ?? '';
    $filterStartDate = $_GET['start_date'] ?? '';
    $filterEndDate = $_GET['end_date'] ?? '';
    $viewMode = $_GET['view_mode'] ?? 'all';
    
    $page = intval($_GET['page'] ?? 1);
    $limit = intval($_GET['limit'] ?? 20);
    $offset = ($page - 1) * $limit;
    
    $whereConditions = [];
    $params = [];
    $types = "";
    
    if ($role === 'Employee') {
        $whereConditions[] = "lr.employee_id = ?";
        $params[] = $employeeId;
        $types .= "s";
    } elseif ($role === 'Manager') {
        if ($viewMode === 'my') {
            $whereConditions[] = "lr.employee_id = ?";
            $params[] = $employeeId;
            $types .= "s";
        } elseif ($viewMode === 'pending' && $userDepartmentId) {
            $whereConditions[] = "e.department_id = ?";
            $whereConditions[] = "lr.status = 'Pending'";
            $params[] = $userDepartmentId;
            $types .= "s";
        } elseif ($viewMode === 'department' && $userDepartmentId) {
            $whereConditions[] = "e.department_id = ?";
            $params[] = $userDepartmentId;
            $types .= "s";
        } else {
            $whereConditions[] = "e.department_id = ?";
            $params[] = $userDepartmentId;
            $types .= "s";
        }
    }
    
    if (!empty($filterStatus)) {
        $whereConditions[] = "lr.status = ?";
        $params[] = $filterStatus;
        $types .= "s";
    }
    
    if (!empty($filterDept) && ($role === 'Admin' || ($role === 'Manager' && $filterDept == $userDepartmentId))) {
        $whereConditions[] = "e.department_id = ?";
        $params[] = $filterDept;
        $types .= "s";
    }
    
    if (!empty($filterEmployee) && $role !== 'Employee') {
        $whereConditions[] = "lr.employee_id = ?";
        $params[] = $filterEmployee;
        $types .= "s";
    }
    
    if (!empty($filterStartDate) && !empty($filterEndDate)) {
        $whereConditions[] = "lr.start_date BETWEEN ? AND ?";
        $params[] = $filterStartDate;
        $params[] = $filterEndDate;
        $types .= "ss";
    }
    
    $whereClause = !empty($whereConditions) ? "WHERE " . implode(" AND ", $whereConditions) : "";
    
    $query = $mainConn->prepare("
        SELECT 
            lr.leave_request_id,
            lr.leave_type_id,
            lt.leave_name,
            lr.start_date,
            lr.end_date,
            lr.total_days,
            lr.status,
            lr.reason,
            lr.attachment,
            lr.approved_by,
            lr.approved_date,
            lr.created_at,
            e.employee_id,
            CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
            e.department_id,
            d.name AS department_name,
            e.gender,
            e.user_id,
            CONCAT(a.first_name, ' ', a.last_name) AS approver_name
        FROM leave_requests lr
        JOIN leave_types lt ON lr.leave_type_id = lt.leave_type_id
        JOIN hr3_employeedbhr3.employees e ON lr.employee_id = e.employee_id
        LEFT JOIN hr3_employeedbhr3.departments d ON e.department_id = d.department_id
        LEFT JOIN hr3_employeedbhr3.employees a ON lr.approved_by = a.employee_id
        $whereClause
        ORDER BY 
            CASE lr.status 
                WHEN 'Pending' THEN 1 
                WHEN 'Approved' THEN 2 
                WHEN 'Rejected' THEN 3 
                ELSE 4 
            END,
            lr.created_at DESC
        LIMIT ? OFFSET ?
    ");
    
    if (!$query) {
        sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $mainConn->error]);
    }
    
    $paramsWithPagination = array_merge($params, [$limit, $offset]);
    $typesWithPagination = $types . "ii";
    
    $query->bind_param($typesWithPagination, ...$paramsWithPagination);
    $query->execute();
    $result = $query->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $attachmentUrl = null;
        if (!empty($row['attachment'])) {
            if (filter_var($row['attachment'], FILTER_VALIDATE_URL)) {
                $attachmentUrl = $row['attachment'];
            } else {
                $attachmentUrl = $baseUrl . '/' . ltrim($row['attachment'], '/');
            }
        }
        
        $canApprove = false;
        $canReject = false;
        $canCancel = false;
        
        if ($isSupervisor && $row['status'] === 'Pending') {
            if ($role === 'Admin') {
                $canApprove = true;
                $canReject = true;
            } elseif ($role === 'Manager' && $row['department_id'] == $userDepartmentId) {
                $canApprove = true;
                $canReject = true;
            }
        }
        
        if ($role === 'Employee' && $row['employee_id'] == $employeeId && $row['status'] === 'Pending') {
            $canCancel = true;
        }
        
        if ($role === 'Manager' && $row['department_id'] == $userDepartmentId && 
            in_array($row['status'], ['Pending', 'Approved'])) {
            $canCancel = true;
        }
        
        if ($role === 'Admin') {
            $canCancel = true;
        }
        
        $response['requests'][] = [
            'leave_request_id' => $row['leave_request_id'],
            'leave_type_id' => $row['leave_type_id'],
            'leave_name' => $row['leave_name'],
            'start_date' => $row['start_date'],
            'end_date' => $row['end_date'],
            'total_days' => floatval($row['total_days']),
            'status' => $row['status'],
            'reason' => $row['reason'],
            'attachment_url' => $attachmentUrl,
            'approver_name' => $row['approver_name'] ?? null,
            'approved_date' => $row['approved_date'],
            'created_at' => $row['created_at'],
            'employee_id' => $row['employee_id'],
            'employee_name' => $row['employee_name'],
            'department_name' => $row['department_name'] ?? 'N/A',
            'can_approve' => $canApprove,
            'can_reject' => $canReject,
            'can_cancel' => $canCancel
        ];
    }
    
    $response['pagination'] = [
        'current_page' => $page,
        'per_page' => $limit,
        'total_records' => count($response['requests'])
    ];
    
    $response['user'] = [
        'employee_id' => $employeeId,
        'fullname' => $employee['first_name'] . ' ' . $employee['last_name'],
        'role' => $role,
        'is_supervisor' => $isSupervisor
    ];
    
    sendJsonResponse($response);
}

/**
 * Get Leave Types
 */
function getLeaveTypes() {
    global $mainConn, $employeeGender, $employeeId;
    
    $response = [
        'success' => true,
        'employee_gender' => $employeeGender,
        'leave_types' => []
    ];
    
    $query = $mainConn->prepare("
        SELECT 
            lt.leave_type_id,
            lt.leave_name,
            lt.description,
            lt.max_days_per_year,
            lt.gender,
            lt.is_paid,
            COALESCE(elb.remaining_days, 0) as remaining_days,
            elb.total_days,
            elb.used_days
        FROM leave_types lt
        LEFT JOIN (
            SELECT leave_type_id, 
                   (total_days - used_days) as remaining_days,
                   total_days,
                   used_days
            FROM employee_leave_balance 
            WHERE employee_id = ?
        ) elb ON lt.leave_type_id = elb.leave_type_id
        WHERE (lt.gender = 'Both' OR lt.gender = ?)
        ORDER BY lt.leave_name
    ");
    if (!$query) {
        sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $mainConn->error]);
    }
    $query->bind_param("ss", $employeeId, $employeeGender);
    $query->execute();
    $result = $query->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $response['leave_types'][] = [
            'leave_type_id' => $row['leave_type_id'],
            'leave_name' => $row['leave_name'],
            'description' => $row['description'],
            'max_days_per_year' => $row['max_days_per_year'],
            'gender' => $row['gender'],
            'is_paid' => (bool)$row['is_paid'],
            'remaining_days' => floatval($row['remaining_days']),
            'total_days' => floatval($row['total_days'] ?? 0),
            'used_days' => floatval($row['used_days'] ?? 0),
            'has_balance' => ($row['remaining_days'] > 0)
        ];
    }
    
    sendJsonResponse($response);
}

/**
 * Cancel Leave Request
 */
function cancelLeaveRequest() {
    global $mainConn, $empConn, $employeeId, $role, $userDepartmentId;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'error' => 'Invalid request method']);
    }
    
    $requestId = intval($_POST['request_id'] ?? 0);
    
    if (!$requestId) {
        sendJsonResponse(['success' => false, 'error' => 'Request ID required']);
    }
    
    $checkQuery = $mainConn->prepare("
        SELECT lr.*, e.department_id 
        FROM leave_requests lr
        JOIN hr3_employeedbhr3.employees e ON lr.employee_id = e.employee_id
        WHERE lr.leave_request_id = ?
    ");
    $checkQuery->bind_param("i", $requestId);
    $checkQuery->execute();
    $request = $checkQuery->get_result()->fetch_assoc();
    $checkQuery->close();
    
    if (!$request) {
        sendJsonResponse(['success' => false, 'error' => 'Leave request not found']);
    }
    
    $canCancel = false;
    
    if ($role === 'Employee' && $request['employee_id'] == $employeeId) {
        $canCancel = true;
    } elseif ($role === 'Admin') {
        $canCancel = true;
    } elseif ($role === 'Manager' && $request['department_id'] == $userDepartmentId) {
        $canCancel = true;
    }
    
    if (!$canCancel) {
        sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
    }
    
    if (!in_array($request['status'], ['Pending', 'Approved'])) {
        sendJsonResponse(['success' => false, 'error' => 'Only pending or approved requests can be cancelled']);
    }
    
    $mainConn->begin_transaction();

    try {
        // Only if the status is still the one checked above: a second tap must not return the days twice.
        $updateStmt = $mainConn->prepare("
            UPDATE leave_requests
            SET status = 'Cancelled'
            WHERE leave_request_id = ? AND status = ?
        ");
        $updateStmt->bind_param("is", $requestId, $request['status']);
        $updateStmt->execute();
        $changed = $updateStmt->affected_rows;
        $updateStmt->close();
        if ($changed !== 1) {
            $mainConn->rollback();
            sendJsonResponse(['success' => false, 'error' => 'This request was already changed. Refresh and try again.']);
        }

        if ($request['status'] === 'Approved') {
            $updateStmt = $mainConn->prepare("
                UPDATE employee_leave_balance
                SET used_days = GREATEST(used_days - ?, 0)
                WHERE employee_id = ? AND leave_type_id = ?
            ");
            $updateStmt->bind_param("dsi", $request['total_days'], $request['employee_id'], $request['leave_type_id']);
            $updateStmt->execute();
            $updateStmt->close();
        }

        $mainConn->commit();
        hr3_leave_decided($requestId, hr3_employee_info($employeeId)[0] ?? null); // tell the employee
        
        sendJsonResponse([
            'success' => true,
            'message' => 'Leave request cancelled successfully',
            'request_id' => $requestId
        ]);
    } catch (Exception $e) {
        $mainConn->rollback();
        sendJsonResponse(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
    }
}

/**
 * Approve Leave Request
 */
function approveLeaveRequest() {
    global $mainConn, $empConn, $employeeId, $role, $userDepartmentId, $userId;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'error' => 'Invalid request method']);
    }
    
    $requestId = intval($_POST['request_id'] ?? 0);
    $remarks = trim($_POST['remarks'] ?? '');
    
    if (!$requestId) {
        sendJsonResponse(['success' => false, 'error' => 'Request ID required']);
    }
    
    $checkQuery = $mainConn->prepare("
        SELECT lr.*, e.department_id, e.employee_id, e.user_id
        FROM leave_requests lr
        JOIN hr3_employeedbhr3.employees e ON lr.employee_id = e.employee_id
        WHERE lr.leave_request_id = ?
    ");
    $checkQuery->bind_param("i", $requestId);
    $checkQuery->execute();
    $request = $checkQuery->get_result()->fetch_assoc();
    $checkQuery->close();
    
    if (!$request) {
        sendJsonResponse(['success' => false, 'error' => 'Leave request not found']);
    }
    
    if ($role === 'Manager' && $request['department_id'] != $userDepartmentId) {
        sendJsonResponse(['success' => false, 'error' => 'You can only approve requests from your department']);
    }
    
    if ($request['status'] !== 'Pending') {
        sendJsonResponse(['success' => false, 'error' => 'Only pending requests can be approved']);
    }
    
    $approverQuery = $empConn->prepare("
        SELECT CONCAT(first_name, ' ', last_name) AS fullname, employee_id
        FROM employees
        WHERE user_id = ?
        LIMIT 1
    ");
    $approverQuery->bind_param("s", $userId);
    $approverQuery->execute();
    $approver = $approverQuery->get_result()->fetch_assoc();
    $approverQuery->close();
    
    $approverName = $approver['fullname'] ?? 'Unknown User';
    $approverId = $approver['employee_id'] ?? $employeeId;
    
    $currentRemarks = $request['reason'] ?? '';
    $approvalNote = "Approved by $approverName on " . date('Y-m-d H:i:s');
    $newRemarks = !empty($remarks) ? $remarks . " | " . $approvalNote : 
                 (!empty($currentRemarks) ? $currentRemarks . " | " . $approvalNote : $approvalNote);
    
    $mainConn->begin_transaction();
    
    try {
        $updateStmt = $mainConn->prepare("
            UPDATE leave_requests 
            SET status = 'Approved', 
                approved_by = ?, 
                approved_date = NOW(),
                reason = ?
            WHERE leave_request_id = ? AND status = 'Pending'
        ");
        $updateStmt->bind_param("ssi", $approverId, $newRemarks, $requestId);
        $updateStmt->execute();
        $changed = $updateStmt->affected_rows;
        $updateStmt->close();
        if ($changed !== 1) { // a second tap must not deduct the days twice
            $mainConn->rollback();
            sendJsonResponse(['success' => false, 'error' => 'This request was already decided. Refresh and try again.']);
        }

        $balanceStmt = $mainConn->prepare("
            UPDATE employee_leave_balance 
            SET used_days = used_days + ? 
            WHERE employee_id = ? AND leave_type_id = ?
        ");
        $balanceStmt->bind_param("dsi", $request['total_days'], $request['employee_id'], $request['leave_type_id']);
        $balanceStmt->execute();
        $balanceStmt->close();
        
        $mainConn->commit();
        hr3_leave_decided($requestId, $userId); // tell the employee, with the days left
        
        sendJsonResponse([
            'success' => true,
            'message' => 'Leave request approved successfully',
            'request_id' => $requestId,
            'approved_by' => $approverName
        ]);
    } catch (Exception $e) {
        $mainConn->rollback();
        sendJsonResponse(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
    }
}

/**
 * Reject Leave Request
 */
function rejectLeaveRequest() {
    global $mainConn, $empConn, $employeeId, $role, $userDepartmentId, $userId;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'error' => 'Invalid request method']);
    }
    
    $requestId = intval($_POST['request_id'] ?? 0);
    $rejectionReason = trim($_POST['rejection_reason'] ?? $_POST['remarks'] ?? '');
    
    if (!$requestId) {
        sendJsonResponse(['success' => false, 'error' => 'Request ID required']);
    }
    
    if (empty($rejectionReason)) {
        sendJsonResponse(['success' => false, 'error' => 'Rejection reason is required']);
    }
    
    $checkQuery = $mainConn->prepare("
        SELECT lr.*, e.department_id, e.employee_id
        FROM leave_requests lr
        JOIN hr3_employeedbhr3.employees e ON lr.employee_id = e.employee_id
        WHERE lr.leave_request_id = ?
    ");
    $checkQuery->bind_param("i", $requestId);
    $checkQuery->execute();
    $request = $checkQuery->get_result()->fetch_assoc();
    $checkQuery->close();
    
    if (!$request) {
        sendJsonResponse(['success' => false, 'error' => 'Leave request not found']);
    }
    
    if ($role === 'Manager' && $request['department_id'] != $userDepartmentId) {
        sendJsonResponse(['success' => false, 'error' => 'You can only reject requests from your department']);
    }
    
    if ($request['status'] !== 'Pending') {
        sendJsonResponse(['success' => false, 'error' => 'Only pending requests can be rejected']);
    }
    
    $rejecterQuery = $empConn->prepare("
        SELECT CONCAT(first_name, ' ', last_name) AS fullname, employee_id
        FROM employees
        WHERE user_id = ?
        LIMIT 1
    ");
    $rejecterQuery->bind_param("s", $userId);
    $rejecterQuery->execute();
    $rejecter = $rejecterQuery->get_result()->fetch_assoc();
    $rejecterQuery->close();
    
    $rejecterName = $rejecter['fullname'] ?? 'Unknown User';
    $rejecterId = $rejecter['employee_id'] ?? $employeeId;
    
    $currentRemarks = $request['reason'] ?? '';
    $rejectionNote = "Rejected by $rejecterName on " . date('Y-m-d H:i:s') . " - Reason: $rejectionReason";
    $newRemarks = !empty($currentRemarks) ? $currentRemarks . " | " . $rejectionNote : $rejectionNote;
    
    $updateStmt = $mainConn->prepare("
        UPDATE leave_requests 
        SET status = 'Rejected', 
            approved_by = ?, 
            approved_date = NOW(),
            reason = ?
        WHERE leave_request_id = ? AND status = 'Pending'
    ");
    $updateStmt->bind_param("ssi", $rejecterId, $newRemarks, $requestId);

    if (!$updateStmt->execute()) {
        sendJsonResponse(['success' => false, 'error' => 'Database error: ' . $mainConn->error]);
    } elseif ($updateStmt->affected_rows !== 1) {
        sendJsonResponse(['success' => false, 'error' => 'This request was already decided. Refresh and try again.']);
    } else {
        hr3_leave_decided($requestId, $userId); // tell the employee
        sendJsonResponse([
            'success' => true,
            'message' => 'Leave request rejected successfully',
            'request_id' => $requestId,
            'rejected_by' => $rejecterName
        ]);
    }
    
    $updateStmt->close();
}

/**
 * Bulk Leave Action
 */
function bulkLeaveAction() {
    global $mainConn, $empConn, $employeeId, $role, $userDepartmentId, $userId;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'error' => 'Invalid request method']);
    }
    
    $bulkAction = $_POST['bulk_action'] ?? '';
    $requestIds = $_POST['request_ids'] ?? [];
    $remarks = trim($_POST['remarks'] ?? '');
    
    if (!in_array($bulkAction, ['Approved', 'Rejected'])) {
        sendJsonResponse(['success' => false, 'error' => 'Invalid action']);
    }
    
    if (empty($requestIds)) {
        sendJsonResponse(['success' => false, 'error' => 'No requests selected']);
    }
    
    if (is_string($requestIds)) {
        $requestIds = explode(',', $requestIds);
    }
    
    $requestIds = array_map('intval', $requestIds);
    
    $userQuery = $empConn->prepare("
        SELECT CONCAT(first_name, ' ', last_name) AS fullname, employee_id
        FROM employees
        WHERE user_id = ?
        LIMIT 1
    ");
    $userQuery->bind_param("s", $userId);
    $userQuery->execute();
    $user = $userQuery->get_result()->fetch_assoc();
    $userQuery->close();
    
    $userName = $user['fullname'] ?? 'Unknown User';
    $approverId = $user['employee_id'] ?? $employeeId;
    
    $actionNote = $bulkAction . " by $userName on " . date('Y-m-d H:i:s');
    if (!empty($remarks)) {
        $actionNote = $remarks . " | " . $actionNote;
    }
    
    if ($role === 'Manager') {
        $idsList = implode(',', array_map([$mainConn, 'real_escape_string'], $requestIds));
        $checkQuery = $mainConn->query("
            SELECT COUNT(*) as invalid_count
            FROM leave_requests lr
            JOIN hr3_employeedbhr3.employees e ON lr.employee_id = e.employee_id
            WHERE lr.leave_request_id IN ($idsList)
            AND e.department_id != '" . $mainConn->real_escape_string($userDepartmentId) . "'
        ");
        
        $checkResult = $checkQuery->fetch_assoc();
        if ($checkResult['invalid_count'] > 0) {
            sendJsonResponse(['success' => false, 'error' => 'Cannot process requests from other departments']);
        }
    }
    
    $mainConn->begin_transaction();
    
    try {
        $successCount = 0;
        $failedIds = [];
        
        foreach ($requestIds as $requestId) {
            if ($bulkAction === 'Approved') {
                $requestQuery = $mainConn->prepare("
                    SELECT employee_id, leave_type_id, total_days, status
                    FROM leave_requests
                    WHERE leave_request_id = ? AND status = 'Pending'
                    FOR UPDATE
                "); // locked: a second run waits, then finds it approved and deducts nothing
                $requestQuery->bind_param("i", $requestId);
                $requestQuery->execute();
                $request = $requestQuery->get_result()->fetch_assoc();
                $requestQuery->close();
                
                if ($request) {
                    $balanceStmt = $mainConn->prepare("
                        UPDATE employee_leave_balance 
                        SET used_days = used_days + ? 
                        WHERE employee_id = ? AND leave_type_id = ?
                    ");
                    $balanceStmt->bind_param("dsi", $request['total_days'], $request['employee_id'], $request['leave_type_id']);
                    $balanceStmt->execute();
                    $balanceStmt->close();
                }
            }
            
            $updateStmt = $mainConn->prepare("
                UPDATE leave_requests 
                SET status = ?, 
                    approved_by = ?, 
                    approved_date = NOW(), 
                    reason = CONCAT(COALESCE(reason, ''), ' | ', ?)
                WHERE leave_request_id = ? AND status = 'Pending'
            ");
            $updateStmt->bind_param("sssi", $bulkAction, $approverId, $actionNote, $requestId);
            
            if ($updateStmt->execute() && $updateStmt->affected_rows > 0) {
                $successCount++;
                hr3_leave_decided($requestId, $userId); // tell each employee
            } else {
                $failedIds[] = $requestId;
            }
            $updateStmt->close();
        }
        
        $mainConn->commit();
        
        sendJsonResponse([
            'success' => true,
            'message' => "$successCount request(s) $bulkAction successfully",
            'processed_count' => $successCount,
            'failed_ids' => $failedIds
        ]);
    } catch (Exception $e) {
        $mainConn->rollback();
        sendJsonResponse(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
    }
}

/**
 * Assign Leave (Admin/Manager)
 */
function assignLeave() {
    global $mainConn, $empConn, $role, $userDepartmentId, $userId;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'error' => 'Invalid request method']);
    }
    
    $employee_id = $_POST['employee_id'] ?? '';
    $leave_type_id = intval($_POST['leave_type_id'] ?? 0);
    $start_date = $_POST['start_date'] ?? '';
    $end_date = $_POST['end_date'] ?? '';
    $reason = trim($_POST['reason'] ?? '');
    $auto_approve = isset($_POST['auto_approve']) ? (bool)$_POST['auto_approve'] : true;
    
    if (!$employee_id || !$leave_type_id || !$start_date || !$end_date) {
        sendJsonResponse(['success' => false, 'error' => 'Missing required fields']);
    }
    
    if ($role === 'Manager') {
        $checkStmt = $empConn->prepare("
            SELECT department_id 
            FROM employees 
            WHERE employee_id = ?
        ");
        $checkStmt->bind_param("s", $employee_id);
        $checkStmt->execute();
        $employee = $checkStmt->get_result()->fetch_assoc();
        $checkStmt->close();
        
        if (!$employee || $employee['department_id'] != $userDepartmentId) {
            sendJsonResponse(['success' => false, 'error' => 'You can only assign leave to employees in your department']);
        }
    }
    
    $start_ts = strtotime($start_date);
    $end_ts = strtotime($end_date);
    
    if ($start_ts === false || $end_ts === false || $start_ts > $end_ts) {
        sendJsonResponse(['success' => false, 'error' => 'Invalid date range']);
    }
    
    $days = ($end_ts - $start_ts) / (60*60*24) + 1;
    
    $stmt = $mainConn->prepare("SELECT max_days_per_year FROM leave_types WHERE leave_type_id = ?");
    $stmt->bind_param("i", $leave_type_id);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $max_days = $result['max_days_per_year'] ?? 0;
    $stmt->close();
    
    if ($days > $max_days) {
        sendJsonResponse([
            'success' => false, 
            'error' => "Requested leave days ($days) exceed the maximum allowed ($max_days) for this leave type."
        ]);
    }
    
    $balanceQuery = $mainConn->prepare("
        SELECT total_days, used_days, (total_days - used_days) AS remaining_days
        FROM employee_leave_balance
        WHERE employee_id = ? AND leave_type_id = ?
    ");
    $balanceQuery->bind_param("si", $employee_id, $leave_type_id);
    $balanceQuery->execute();
    $balanceResult = $balanceQuery->get_result()->fetch_assoc();
    $balanceQuery->close();
    
    if (!$balanceResult) {
        sendJsonResponse(['success' => false, 'error' => 'No leave balance found for this employee and leave type']);
    }
    
    $remaining_days = $balanceResult['remaining_days'] ?? 0;
    
    if ($days > $remaining_days) {
        sendJsonResponse([
            'success' => false, 
            'error' => "Requested leave ($days days) exceeds employee's remaining balance ($remaining_days days)."
        ]);
    }
    
    $attachmentPath = null;
    if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = __DIR__ . '/../uploads/leave_attachments/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
        
        $ext = strtolower(pathinfo($_FILES['attachment']['name'], PATHINFO_EXTENSION));
        $newFileName = 'assign_' . uniqid() . '.' . $ext;
        $targetFile = $uploadDir . $newFileName;
        
        if (move_uploaded_file($_FILES['attachment']['tmp_name'], $targetFile)) {
            $attachmentPath = 'uploads/leave_attachments/' . $newFileName;
        }
    }
    
    $approverQuery = $empConn->prepare("
        SELECT employee_id 
        FROM employees 
        WHERE user_id = ? 
        LIMIT 1
    ");
    $approverQuery->bind_param("s", $userId);
    $approverQuery->execute();
    $approver = $approverQuery->get_result()->fetch_assoc();
    $approverQuery->close();
    
    $approverId = $approver['employee_id'] ?? null;
    $status = $auto_approve ? 'Approved' : 'Pending';
    
    if ($auto_approve) {
        $stmt = $mainConn->prepare("
            INSERT INTO leave_requests 
            (employee_id, leave_type_id, start_date, end_date, total_days, reason, status, attachment, approved_by, approved_date, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
        ");
        $stmt->bind_param("sississss", $employee_id, $leave_type_id, $start_date, $end_date, $days, $reason, $status, $attachmentPath, $approverId);
    } else {
        $stmt = $mainConn->prepare("
            INSERT INTO leave_requests 
            (employee_id, leave_type_id, start_date, end_date, total_days, reason, status, attachment, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->bind_param("sississs", $employee_id, $leave_type_id, $start_date, $end_date, $days, $reason, $status, $attachmentPath);
    }
    
    if ($stmt->execute()) {
        $requestId = $stmt->insert_id;
        hr3_leave_requested($requestId, $userId); // approvers, or the employee when approved at once
        $stmt->close();
        
        if ($auto_approve) {
            $updateStmt = $mainConn->prepare("
                UPDATE employee_leave_balance 
                SET used_days = used_days + ? 
                WHERE employee_id = ? AND leave_type_id = ?
            ");
            $updateStmt->bind_param("dsi", $days, $employee_id, $leave_type_id);
            $updateStmt->execute();
            $updateStmt->close();
        }
        
        sendJsonResponse([
            'success' => true,
            'message' => $auto_approve ? 'Leave assigned and approved successfully' : 'Leave assigned successfully (pending approval)',
            'request_id' => $requestId,
            'status' => $status
        ]);
    } else {
        sendJsonResponse(['success' => false, 'error' => 'Database error: ' . $mainConn->error]);
    }
}

/**
 * Assign Leave Balance (Admin/Manager)
 */
function assignLeaveBalance() {
    global $mainConn, $empConn, $role, $userDepartmentId;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'error' => 'Invalid request method']);
    }
    
    $employee_id = $_POST['employee_id'] ?? '';
    $leave_type_ids = $_POST['leave_type_ids'] ?? [];
    $total_days = intval($_POST['total_days'] ?? 0);
    $action = $_POST['action'] ?? 'add';
    
    if (!$employee_id || empty($leave_type_ids) || $total_days <= 0) {
        sendJsonResponse(['success' => false, 'error' => 'Missing required fields']);
    }
    
    if ($role === 'Manager') {
        $checkStmt = $empConn->prepare("
            SELECT department_id 
            FROM employees 
            WHERE employee_id = ?
        ");
        $checkStmt->bind_param("s", $employee_id);
        $checkStmt->execute();
        $employee = $checkStmt->get_result()->fetch_assoc();
        $checkStmt->close();
        
        if (!$employee || $employee['department_id'] != $userDepartmentId) {
            sendJsonResponse(['success' => false, 'error' => 'You can only assign balance to employees in your department']);
        }
    }
    
    $empStmt = $empConn->prepare("SELECT gender FROM employees WHERE employee_id = ?");
    $empStmt->bind_param("s", $employee_id);
    $empStmt->execute();
    $employeeData = $empStmt->get_result()->fetch_assoc();
    $empStmt->close();
    
    $empGender = $employeeData['gender'] ?? 'Both';
    
    if (is_string($leave_type_ids)) {
        $leave_type_ids = explode(',', $leave_type_ids);
    }
    
    $leave_type_ids = array_map('intval', $leave_type_ids);
    $successCount = 0;
    $skipped = [];
    
    foreach ($leave_type_ids as $leave_type_id) {
        if ($leave_type_id <= 0) continue;
        
        $ltStmt = $mainConn->prepare("SELECT leave_name, gender FROM leave_types WHERE leave_type_id = ?");
        $ltStmt->bind_param("i", $leave_type_id);
        $ltStmt->execute();
        $ltData = $ltStmt->get_result()->fetch_assoc();
        $ltStmt->close();
        
        if (!$ltData) {
            $skipped[] = "Leave type ID $leave_type_id (not found)";
            continue;
        }
        
        $ltGender = $ltData['gender'] ?? 'Both';
        if ($ltGender !== 'Both' && strcasecmp($ltGender, $empGender) !== 0) {
            $skipped[] = $ltData['leave_name'] . " (gender mismatch)";
            continue;
        }
        
        $checkBalance = $mainConn->prepare("
            SELECT id, total_days, used_days 
            FROM employee_leave_balance 
            WHERE employee_id = ? AND leave_type_id = ?
        ");
        $checkBalance->bind_param("si", $employee_id, $leave_type_id);
        $checkBalance->execute();
        $existingBalance = $checkBalance->get_result()->fetch_assoc();
        $checkBalance->close();
        
        if ($existingBalance) {
            if ($action === 'add') {
                $newTotal = $existingBalance['total_days'] + $total_days;
            } elseif ($action === 'set') {
                $newTotal = $total_days;
            } else {
                $newTotal = $total_days;
            }
            
            $usedDays = min($existingBalance['used_days'], $newTotal);
            
            $updateStmt = $mainConn->prepare("
                UPDATE employee_leave_balance 
                SET total_days = ?, used_days = ? 
                WHERE id = ?
            ");
            $updateStmt->bind_param("iii", $newTotal, $usedDays, $existingBalance['id']);
            if ($updateStmt->execute()) {
                $successCount++;
                hr3_notify_leave_balance($employee_id, $leave_type_id, $existingBalance['total_days'], $newTotal, $GLOBALS['userId'] ?? null); // bell only
            }
            $updateStmt->close();
        } else {
            $insertStmt = $mainConn->prepare("
                INSERT INTO employee_leave_balance (employee_id, leave_type_id, total_days, used_days) 
                VALUES (?, ?, ?, 0)
            ");
            $insertStmt->bind_param("sii", $employee_id, $leave_type_id, $total_days);
            if ($insertStmt->execute()) {
                $successCount++;
                hr3_notify_leave_balance($employee_id, $leave_type_id, null, $total_days, $GLOBALS['userId'] ?? null); // bell only
            }
            $insertStmt->close();
        }
    }
    
    $message = "Leave balance assigned for $successCount leave type(s).";
    if (!empty($skipped)) {
        $message .= " Skipped: " . implode(', ', $skipped);
    }
    
    sendJsonResponse([
        'success' => $successCount > 0,
        'message' => $message,
        'processed_count' => $successCount,
        'skipped' => $skipped
    ]);
}

/**
 * View All Leave Balances (Admin/Manager)
 */
function viewAllLeaveBalances() {
    global $mainConn, $empConn, $role, $userDepartmentId;
    
    $filterDept = $_GET['department'] ?? '';
    $filterEmployee = $_GET['employee_id'] ?? '';
    $filterLeaveType = $_GET['leave_type_id'] ?? '';
    
    $whereConditions = [];
    
    if ($role === 'Manager' && $userDepartmentId) {
        $whereConditions[] = "e.department_id = '" . $empConn->real_escape_string($userDepartmentId) . "'";
    }
    
    if (!empty($filterDept) && ($role === 'Admin' || $filterDept == $userDepartmentId)) {
        $whereConditions[] = "e.department_id = '" . $empConn->real_escape_string($filterDept) . "'";
    }
    
    if (!empty($filterEmployee)) {
        $whereConditions[] = "elb.employee_id = '" . $empConn->real_escape_string($filterEmployee) . "'";
    }
    
    if (!empty($filterLeaveType)) {
        $whereConditions[] = "elb.leave_type_id = '" . $empConn->real_escape_string($filterLeaveType) . "'";
    }
    
    $whereClause = !empty($whereConditions) ? "WHERE " . implode(" AND ", $whereConditions) : "";
    
    $query = "
        SELECT 
            elb.id AS balance_id,
            elb.employee_id,
            CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
            e.department_id,
            d.name AS department_name,
            e.gender,
            elb.leave_type_id,
            lt.leave_name,
            lt.description,
            lt.max_days_per_year,
            lt.gender AS leave_gender,
            lt.is_paid,
            elb.total_days,
            elb.used_days,
            (elb.total_days - elb.used_days) AS remaining_days,
            ROUND((elb.used_days / NULLIF(elb.total_days, 0)) * 100, 1) AS usage_percentage,
            elb.created_at,
            elb.updated_at
        FROM employee_leave_balance elb
        JOIN hr3_employeedbhr3.employees e ON elb.employee_id = e.employee_id
        LEFT JOIN hr3_employeedbhr3.departments d ON e.department_id = d.department_id
        JOIN leave_types lt ON elb.leave_type_id = lt.leave_type_id
        $whereClause
        ORDER BY e.first_name, lt.leave_name
    ";
    
    $result = $mainConn->query($query);
    if (!$result) {
        sendJsonResponse(['success' => false, 'error' => 'Query failed: ' . $mainConn->error]);
    }
    
    $balances = [];
    $totalSummary = [
        'total_employees' => 0,
        'total_leave_balances' => 0,
        'total_days_assigned' => 0,
        'total_days_used' => 0,
        'total_days_remaining' => 0
    ];
    
    $employeeSet = [];
    
    while ($row = $result->fetch_assoc()) {
        $balances[] = [
            'balance_id' => $row['balance_id'],
            'employee_id' => $row['employee_id'],
            'employee_name' => $row['employee_name'],
            'department_name' => $row['department_name'] ?? 'N/A',
            'leave_type_id' => $row['leave_type_id'],
            'leave_name' => $row['leave_name'],
            'total_days' => floatval($row['total_days']),
            'used_days' => floatval($row['used_days']),
            'remaining_days' => floatval($row['remaining_days']),
            'usage_percentage' => floatval($row['usage_percentage'])
        ];
        
        $employeeSet[$row['employee_id']] = true;
        
        $totalSummary['total_leave_balances']++;
        $totalSummary['total_days_assigned'] += floatval($row['total_days']);
        $totalSummary['total_days_used'] += floatval($row['used_days']);
        $totalSummary['total_days_remaining'] += floatval($row['remaining_days']);
    }
    
    $totalSummary['total_employees'] = count($employeeSet);
    
    sendJsonResponse([
        'success' => true,
        'balances' => $balances,
        'summary' => $totalSummary
    ]);
}

/**
 * Update Leave Balance
 */
function updateLeaveBalance() {
    global $mainConn;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'error' => 'Invalid request method']);
    }
    
    $balance_id = intval($_POST['balance_id'] ?? 0);
    $total_days = intval($_POST['total_days'] ?? 0);
    $used_days = isset($_POST['used_days']) ? intval($_POST['used_days']) : null;
    
    if (!$balance_id || $total_days <= 0) {
        sendJsonResponse(['success' => false, 'error' => 'Invalid parameters']);
    }
    
    if ($used_days !== null && ($used_days < 0 || $used_days > $total_days)) {
        sendJsonResponse(['success' => false, 'error' => 'Used days cannot exceed total days or be negative']);
    }
    
    if ($used_days !== null) {
        $stmt = $mainConn->prepare("
            UPDATE employee_leave_balance 
            SET total_days = ?, used_days = ?, updated_at = NOW() 
            WHERE id = ?
        ");
        $stmt->bind_param("iii", $total_days, $used_days, $balance_id);
    } else {
        $stmt = $mainConn->prepare("
            UPDATE employee_leave_balance 
            SET total_days = ?, updated_at = NOW() 
            WHERE id = ?
        ");
        $stmt->bind_param("ii", $total_days, $balance_id);
    }
    
    $before = hr3n_rows(hr3n_db('main'), 'SELECT employee_id, leave_type_id, total_days FROM employee_leave_balance WHERE id = ?', [$balance_id])[0] ?? null;
    if ($stmt->execute()) {
        if ($before) {
            hr3_notify_leave_balance($before['employee_id'], $before['leave_type_id'], $before['total_days'], $total_days, $GLOBALS['userId'] ?? null); // bell only
        }
        sendJsonResponse([
            'success' => true,
            'message' => 'Leave balance updated successfully',
            'balance_id' => $balance_id
        ]);
    } else {
        sendJsonResponse(['success' => false, 'error' => 'Database error: ' . $mainConn->error]);
    }
    
    $stmt->close();
}

/**
 * Delete Leave Balance
 */
function deleteLeaveBalance() {
    global $mainConn;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'error' => 'Invalid request method']);
    }
    
    $balance_id = intval($_POST['balance_id'] ?? 0);
    
    if (!$balance_id) {
        sendJsonResponse(['success' => false, 'error' => 'Balance ID required']);
    }
    
    $stmt = $mainConn->prepare("DELETE FROM employee_leave_balance WHERE id = ?");
    $stmt->bind_param("i", $balance_id);
    
    if ($stmt->execute()) {
        sendJsonResponse([
            'success' => true,
            'message' => 'Leave balance deleted successfully',
            'balance_id' => $balance_id
        ]);
    } else {
        sendJsonResponse(['success' => false, 'error' => 'Database error: ' . $mainConn->error]);
    }
    
    $stmt->close();
}

/**
 * Download Attachment
 */
function downloadAttachment() {
    global $mainConn, $empConn, $employeeId, $role, $userDepartmentId;
    
    $requestId = intval($_GET['request_id'] ?? $_POST['request_id'] ?? 0);
    
    if (!$requestId) {
        sendJsonResponse(['success' => false, 'error' => 'Request ID required']);
    }
    
    $query = $mainConn->prepare("
        SELECT lr.attachment, lr.employee_id, e.department_id
        FROM leave_requests lr
        JOIN hr3_employeedbhr3.employees e ON lr.employee_id = e.employee_id
        WHERE lr.leave_request_id = ?
    ");
    $query->bind_param("i", $requestId);
    $query->execute();
    $request = $query->get_result()->fetch_assoc();
    $query->close();
    
    if (!$request || empty($request['attachment'])) {
        sendJsonResponse(['success' => false, 'error' => 'Attachment not found']);
    }
    
    $canAccess = false;
    
    if ($role === 'Admin') {
        $canAccess = true;
    } elseif ($role === 'Manager' && $request['department_id'] == $userDepartmentId) {
        $canAccess = true;
    } elseif ($role === 'Employee' && $request['employee_id'] == $employeeId) {
        $canAccess = true;
    }
    
    if (!$canAccess) {
        sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
    }
    
    $attachmentPath = __DIR__ . '/../' . $request['attachment'];
    
    if (!file_exists($attachmentPath)) {
        sendJsonResponse(['success' => false, 'error' => 'File not found on server']);
    }
    
    $fileName = basename($attachmentPath);
    $fileSize = filesize($attachmentPath);
    $fileType = mime_content_type($attachmentPath);
    
    while (ob_get_level()) ob_end_clean();
    
    header('Content-Description: File Transfer');
    header('Content-Type: ' . $fileType);
    header('Content-Disposition: attachment; filename="' . $fileName . '"');
    header('Expires: 0');
    header('Cache-Control: must-revalidate');
    header('Pragma: public');
    header('Content-Length: ' . $fileSize);
    
    readfile($attachmentPath);
    exit;
}

// ==================== SHIFT MANAGEMENT FUNCTIONS ====================

/**
 * Handle Shift Request
 */
function handleShiftRequest() {
    global $mainConn, $empConn, $employeeId, $role, $userId;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'error' => 'Invalid request method']);
    }
    
    $request_date = $_POST['request_date'] ?? $_GET['request_date'] ?? '';
    $request_type = $_POST['request_type'] ?? $_GET['request_type'] ?? '';
    $shift_id = $_POST['shift_id'] ?? $_GET['shift_id'] ?? null;
    $notes = trim($_POST['notes'] ?? $_GET['notes'] ?? '');
    $target_employee_id = $_POST['employee_id'] ?? $_GET['employee_id'] ?? null;
    
    if (empty($request_date) || empty($request_type)) {
        sendJsonResponse(['success' => false, 'error' => 'Required fields missing: request_date and request_type']);
    }
    
    $typeQuery = $mainConn->query("SELECT type_id FROM request_types WHERE type_name = '" . $mainConn->real_escape_string($request_type) . "' LIMIT 1");
    if (!$typeQuery || $typeQuery->num_rows === 0) {
        sendJsonResponse(['success' => false, 'error' => 'Invalid request type']);
    }
    $typeRow = $typeQuery->fetch_assoc();
    $request_type_id = $typeRow['type_id'];
    
    if (empty($target_employee_id)) {
        $empQuery = $empConn->query("SELECT employee_id FROM employees WHERE user_id = '$userId' LIMIT 1");
        if ($empQuery && $empQuery->num_rows > 0) {
            $empRow = $empQuery->fetch_assoc();
            $target_employee_id = $empRow['employee_id'];
        } else {
            sendJsonResponse(['success' => false, 'error' => 'Employee not found for this user']);
        }
    }
    
    if (in_array($role, ['Admin', 'Manager'])) {
        $statusQuery = $mainConn->query("SELECT status_id FROM request_statuses WHERE status_name = 'approved'");
        $statusRow = $statusQuery->fetch_assoc();
        $status_id = $statusRow['status_id'];
        $approved_by = $employeeId;
        $approved_at = date('Y-m-d H:i:s');
    } else {
        $statusQuery = $mainConn->query("SELECT status_id FROM request_statuses WHERE status_name = 'pending'");
        $statusRow = $statusQuery->fetch_assoc();
        $status_id = $statusRow['status_id'];
        $approved_by = null;
        $approved_at = null;
    }
    
    if ($request_type === 'day_off' || empty($shift_id)) {
        $shift_id = null;
    }
    
    $request_id = generateUniqueId('req_');
    
    $stmt = $mainConn->prepare("
        INSERT INTO employee_shift_requests 
        (request_id, employee_id, shift_id, request_date, request_type_id, status_id, 
         approver_id, approved_at, notes, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
    ");
    
    if (!$stmt) {
        sendJsonResponse(['success' => false, 'error' => 'Prepare failed: ' . $mainConn->error]);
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
            applyShiftRequestToSchedule($request_id, $target_employee_id, $request_date, $request_type, $shift_id);
            hr3_notify_shift_request_decided($request_id, true, $userId);
        } else {
            hr3_notify_shift_request_submitted($request_id, $userId);
        }
        
        sendJsonResponse([
            'success' => true,
            'message' => in_array($role, ['Admin', 'Manager']) 
                ? 'Shift request submitted and auto-approved!' 
                : 'Shift request submitted successfully!',
            'request_id' => $request_id
        ]);
    } else {
        sendJsonResponse(['success' => false, 'error' => 'Database error: ' . $stmt->error]);
    }
    $stmt->close();
}

/**
 * Apply Shift Request to Schedule
 */
function applyShiftRequestToSchedule($request_id, $employee_id, $request_date, $request_type, $shift_id) {
    global $mainConn;
    
    switch ($request_type) {
        case 'extra_shift':
            $status = 'scheduled';
            $sql = "
                INSERT INTO employee_schedules
                    (employee_id, work_date, shift_id, status, created_at, updated_at)
                VALUES (?, ?, ?, ?, NOW(), NOW())
                ON DUPLICATE KEY UPDATE
                    shift_id = VALUES(shift_id),
                    status = VALUES(status),
                    updated_at = NOW()
            ";
            $stmt = $mainConn->prepare($sql);
            $stmt->bind_param("ssss", $employee_id, $request_date, $shift_id, $status);
            $stmt->execute();
            $stmt->close();
            break;
            
        case 'day_off':
            $stmt = $mainConn->prepare("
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
                    shift_id = VALUES(shift_id),
                    status = VALUES(status),
                    updated_at = NOW()
            ";
            $stmt = $mainConn->prepare($sql);
            $stmt->bind_param("ssss", $employee_id, $request_date, $shift_id, $status);
            $stmt->execute();
            $stmt->close();
            break;
    }
}

/**
 * Get Shift Requests
 */
function getShiftRequests() {
    global $mainConn, $empConn, $employeeId, $role, $userDepartmentId;
    
    $filter_status = $_GET['status'] ?? null;
    $filter_employee = $_GET['employee_id'] ?? null;
    
    $whereClause = "WHERE 1=1";
    
    if ($role === 'Manager' && $userDepartmentId) {
        $whereClause .= " AND e.department_id = '" . $empConn->real_escape_string($userDepartmentId) . "'";
    } elseif ($role === 'Employee') {
        $whereClause .= " AND r.employee_id = '" . $mainConn->real_escape_string($employeeId) . "'";
    }
    
    if ($filter_status) {
        $whereClause .= " AND rs.status_name = '" . $mainConn->real_escape_string($filter_status) . "'";
    }
    
    if ($filter_employee) {
        $whereClause .= " AND r.employee_id = '" . $mainConn->real_escape_string($filter_employee) . "'";
    }
    
    $employeeLookup = [];
    $empResult = $empConn->query("SELECT employee_id, CONCAT(first_name, ' ', last_name) AS fullname FROM employees");
    while ($emp = $empResult->fetch_assoc()) {
        $employeeLookup[$emp['employee_id']] = $emp['fullname'];
    }
    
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
    
    $result = $mainConn->query($query);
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
    
    $counts = ['pending' => 0, 'approved' => 0, 'rejected' => 0];
    
    if ($role === 'Admin' || $role === 'Manager') {
        $countQuery = "SELECT rs.status_name, COUNT(*) as count 
                       FROM employee_shift_requests r
                       LEFT JOIN request_statuses rs ON r.status_id = rs.status_id
                       LEFT JOIN hr3_employeedbhr3.employees e ON e.employee_id = r.employee_id";
        
        if ($role === 'Manager' && $userDepartmentId) {
            $countQuery .= " WHERE e.department_id = '" . $empConn->real_escape_string($userDepartmentId) . "'";
        }
        
        $countQuery .= " GROUP BY rs.status_name";
        
        $countResult = $mainConn->query($countQuery);
        if ($countResult) {
            while ($row = $countResult->fetch_assoc()) {
                $counts[$row['status_name']] = $row['count'];
            }
        }
    } else {
        $countResult = $mainConn->query("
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
    
    sendJsonResponse([
        'success' => true,
        'requests' => $requests,
        'counts' => $counts,
        'total' => count($requests)
    ]);
}

/**
 * Handle Approve Shift Request
 */
function handleApproveShiftRequest() {
    global $mainConn, $employeeId, $role;
    
    $request_id = $_POST['request_id'] ?? $_GET['request_id'] ?? null;
    
    if (!$request_id) {
        sendJsonResponse(['success' => false, 'error' => 'Request ID required']);
    }
    
    if (!in_array($role, ['Admin', 'Manager'])) {
        sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
    }
    
    $approvedStatusQuery = $mainConn->query("SELECT status_id FROM request_statuses WHERE status_name = 'approved'");
    if (!$approvedStatusQuery || $approvedStatusQuery->num_rows === 0) {
        sendJsonResponse(['success' => false, 'error' => 'Approved status not found']);
    }
    $approvedStatusRow = $approvedStatusQuery->fetch_assoc();
    $approved_status_id = $approvedStatusRow['status_id'];
    
    $stmt = $mainConn->prepare("
        SELECT r.employee_id, r.shift_id, r.request_date, rt.type_name AS request_type
        FROM employee_shift_requests r
        LEFT JOIN request_types rt ON r.request_type_id = rt.type_id
        WHERE r.request_id = ?
        LIMIT 1
    ");
    $stmt->bind_param("s", $request_id);
    $stmt->execute();
    $requestDetails = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    if (!$requestDetails) {
        sendJsonResponse(['success' => false, 'error' => 'Request not found']);
    }
    
    $updateStmt = $mainConn->prepare("
        UPDATE employee_shift_requests
        SET status_id = ?,
            approver_id = ?, 
            approved_at = NOW(),
            updated_at = NOW()
        WHERE request_id = ?
    ");
    $updateStmt->bind_param("sss", $approved_status_id, $employeeId, $request_id);
    
    if ($updateStmt->execute()) {
        applyShiftRequestToSchedule(
            $request_id,
            $requestDetails['employee_id'],
            $requestDetails['request_date'],
            $requestDetails['request_type'],
            $requestDetails['shift_id']
        );
        hr3_notify_shift_request_decided($request_id, true, hr3_employee_info($employeeId)[0] ?? null);
        
        sendJsonResponse([
            'success' => true,
            'message' => 'Request approved and applied to schedule'
        ]);
    } else {
        sendJsonResponse([
            'success' => false,
            'error' => 'Database error: ' . $updateStmt->error
        ]);
    }
    $updateStmt->close();
}

/**
 * Handle Reject Shift Request
 */
function handleRejectShiftRequest() {
    global $mainConn, $employeeId, $role;
    
    $request_id = $_POST['request_id'] ?? $_GET['request_id'] ?? null;
    
    if (!$request_id) {
        sendJsonResponse(['success' => false, 'error' => 'Request ID required']);
    }
    
    if (!in_array($role, ['Admin', 'Manager'])) {
        sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
    }
    
    $rejectedStatusQuery = $mainConn->query("SELECT status_id FROM request_statuses WHERE status_name = 'rejected'");
    if (!$rejectedStatusQuery || $rejectedStatusQuery->num_rows === 0) {
        sendJsonResponse(['success' => false, 'error' => 'Rejected status not found']);
    }
    $rejectedStatusRow = $rejectedStatusQuery->fetch_assoc();
    $rejected_status_id = $rejectedStatusRow['status_id'];
    
    $stmt = $mainConn->prepare("
        UPDATE employee_shift_requests
        SET status_id = ?,
            approver_id = ?,
            approved_at = NOW(),
            updated_at = NOW()
        WHERE request_id = ?
    ");
    $stmt->bind_param("sss", $rejected_status_id, $employeeId, $request_id);
    
    if ($stmt->execute()) {
        hr3_notify_shift_request_decided($request_id, false, hr3_employee_info($employeeId)[0] ?? null);
        sendJsonResponse([
            'success' => true,
            'message' => 'Request rejected'
        ]);
    } else {
        sendJsonResponse([
            'success' => false,
            'error' => 'Database error: ' . $stmt->error
        ]);
    }
    $stmt->close();
}

/**
 * Handle Delete Shift Request
 */
function handleDeleteShiftRequest() {
    global $mainConn, $employeeId, $role;
    
    $request_ids = $_POST['request_id'] ?? $_GET['request_id'] ?? [];
    
    if (empty($request_ids)) {
        sendJsonResponse(['success' => false, 'error' => 'No requests selected']);
    }
    
    if (!is_array($request_ids)) {
        $request_ids = [$request_ids];
    }
    
    $placeholders = implode(',', array_fill(0, count($request_ids), '?'));
    $types = str_repeat('s', count($request_ids));
    
    if ($role === 'Employee') {
        $pendingStatusQuery = $mainConn->query("SELECT status_id FROM request_statuses WHERE status_name = 'pending'");
        $pendingStatusRow = $pendingStatusQuery->fetch_assoc();
        $pending_status_id = $pendingStatusRow['status_id'];
        
        $stmt = $mainConn->prepare("
            DELETE FROM employee_shift_requests 
            WHERE request_id IN ($placeholders) 
            AND employee_id = ?
            AND status_id = ?
        ");
        
        $params = array_merge($request_ids, [$employeeId, $pending_status_id]);
        $stmt->bind_param($types . 'ss', ...$params);
    } else {
        $stmt = $mainConn->prepare("
            DELETE FROM employee_shift_requests 
            WHERE request_id IN ($placeholders)
        ");
        $stmt->bind_param($types, ...$request_ids);
    }
    
    if ($stmt->execute()) {
        $affected_rows = $stmt->affected_rows;
        sendJsonResponse([
            'success' => true,
            'message' => $affected_rows . ' request(s) deleted',
            'deleted_count' => $affected_rows
        ]);
    } else {
        sendJsonResponse([
            'success' => false,
            'error' => 'Database error: ' . $stmt->error
        ]);
    }
    $stmt->close();
}

/**
 * Get Shifts Data
 */
function getShiftsData() {
    global $mainConn;
    
    $result = $mainConn->query("SELECT shift_id, shift_code, name, start_time, end_time, break_minutes, is_overnight FROM shifts ORDER BY start_time");
    
    if (!$result) {
        sendJsonResponse(['success' => false, 'error' => 'Failed to fetch shifts']);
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
            'is_overnight' => $row['is_overnight']
        ];
    }
    
    sendJsonResponse([
        'success' => true,
        'shifts' => $shifts,
        'total' => count($shifts)
    ]);
}

/**
 * Get Shift Dropdowns
 */
function getShiftDropdowns() {
    global $mainConn, $empConn, $employeeId, $role, $userDepartmentId;
    
    $data = [];
    
    $shiftsResult = $mainConn->query("SELECT shift_id, shift_code, name, start_time, end_time FROM shifts ORDER BY start_time");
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
    
    if (in_array($role, ['Admin', 'Manager'])) {
        $empQuery = "SELECT employee_id, CONCAT(first_name, ' ', last_name) AS fullname FROM employees";
        
        if ($role === 'Manager' && $userDepartmentId) {
            $empQuery .= " WHERE department_id = '" . $empConn->real_escape_string($userDepartmentId) . "'";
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
    
    $typesResult = $mainConn->query("SELECT type_id, type_name FROM request_types WHERE is_active = 1 ORDER BY type_name");
    $request_types = [];
    while ($row = $typesResult->fetch_assoc()) {
        $request_types[] = [
            'type_id' => $row['type_id'],
            'type_name' => $row['type_name']
        ];
    }
    $data['request_types'] = $request_types;
    
    sendJsonResponse([
        'success' => true,
        'dropdowns' => $data
    ]);
}

/**
 * Get Shift Stats
 */
function getShiftStats() {
    global $mainConn, $empConn, $employeeId, $role, $userDepartmentId;
    
    $today = date('Y-m-d');
    
    $deptFilter = '';
    if ($role === 'Manager' && $userDepartmentId) {
        $deptFilter = " AND e.department_id = '" . $empConn->real_escape_string($userDepartmentId) . "'";
    }
    
    $empCountQuery = "SELECT COUNT(*) AS total FROM employees e";
    if ($role === 'Manager' && $userDepartmentId) {
        $empCountQuery .= " WHERE e.department_id = '" . $empConn->real_escape_string($userDepartmentId) . "'";
    }
    $empCountResult = $empConn->query($empCountQuery);
    $empCount = $empCountResult->fetch_assoc()['total'] ?? 0;
    
    $schedTodayQuery = "
        SELECT COUNT(DISTINCT es.employee_id) AS total_sched
        FROM employee_schedules es
        JOIN hr3_employeedbhr3.employees e ON e.employee_id = es.employee_id
        WHERE es.work_date = '$today' $deptFilter
    ";
    $schedTodayResult = $mainConn->query($schedTodayQuery);
    $totalSchedToday = $schedTodayResult->fetch_assoc()['total_sched'] ?? 0;
    
    $noShiftToday = max(0, $empCount - $totalSchedToday);
    
    $weekStart = date('Y-m-d', strtotime('monday this week'));
    $weekEnd = date('Y-m-d', strtotime('sunday this week'));
    
    $weekQuery = "
        SELECT COUNT(DISTINCT es.employee_id) AS total_sched_week
        FROM employee_schedules es
        JOIN hr3_employeedbhr3.employees e ON e.employee_id = es.employee_id
        WHERE es.work_date BETWEEN '$weekStart' AND '$weekEnd' $deptFilter
    ";
    $weekResult = $mainConn->query($weekQuery);
    $totalSchedWeek = $weekResult->fetch_assoc()['total_sched_week'] ?? 0;
    
    $withShiftThisWeek = $totalSchedWeek;
    $noShiftThisWeek = max(0, $empCount - $withShiftThisWeek);
    
    sendJsonResponse([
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

/**
 * Get Shift Schedule
 */
function getShiftSchedule() {
    global $mainConn, $empConn, $employee, $role, $userDepartmentId, $employeeId;
    
    $year = $_GET['year'] ?? date('Y');
    $month = $_GET['month'] ?? date('m');
    $week_start = $_GET['week_start'] ?? null;
    
    if ($week_start) {
        $week_start = date('Y-m-d', strtotime($week_start));
        $week_end = date('Y-m-d', strtotime("$week_start +6 days"));
        $dateFilter = "AND work_date BETWEEN '$week_start' AND '$week_end'";
        $dateType = 'week';
    } else {
        $month_start = date('Y-m-01', strtotime("$year-$month-01"));
        $month_end = date('Y-m-t', strtotime($month_start));
        $dateFilter = "AND work_date BETWEEN '$month_start' AND '$month_end'";
        $dateType = 'month';
    }
    
    $shiftsArray = [];
    $shiftsResult = $mainConn->query("SELECT shift_id, shift_code, start_time, end_time FROM shifts ORDER BY start_time");
    if ($shiftsResult) {
        while ($row = $shiftsResult->fetch_assoc()) {
            $shiftsArray[$row['shift_id']] = $row;
        }
    }
    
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
    
    $response['dropdowns'] = getShiftDropdownData();
    
    if ($role === 'Admin') {
        $filter_dept = $_GET['department'] ?? null;
        $filter_position = $_GET['position'] ?? null;
        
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
        
        $scheduledEmployees = [];
        $schedulesQuery = $mainConn->query("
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
        
        $employeeDetails = [];
        if (!empty($scheduledEmployees)) {
            $empIds = "'" . implode("','", array_map([$empConn, 'real_escape_string'], $scheduledEmployees)) . "'";
            $empDetailsQuery = $empConn->query("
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
        
        $allSchedules = [];
        if (!empty($scheduledEmployees)) {
            $empIdsString = "'" . implode("','", array_map([$mainConn, 'real_escape_string'], $scheduledEmployees)) . "'";
            $schedulesResult = $mainConn->query("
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
        
        $schedules = [];
        foreach ($employeeDetails as $empId => $empInfo) {
            $employeeSchedules = [];
            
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
        if (!$userDepartmentId) {
            sendJsonResponse(['success' => false, 'error' => 'Manager is not assigned to a department']);
        }
        
        $filter_position = $_GET['position'] ?? null;
        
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
            WHERE e.department_id = '" . $empConn->real_escape_string($userDepartmentId) . "'
        ";
        
        if ($filter_position) {
            $empQueryStr .= " AND e.position_id = '" . $empConn->real_escape_string($filter_position) . "'";
        }
        
        $empQueryStr .= " ORDER BY e.first_name, e.last_name";
        
        $empDetailsQuery = $empConn->query($empQueryStr);
        if ($empDetailsQuery) {
            while ($row = $empDetailsQuery->fetch_assoc()) {
                $departmentEmployees[$row['employee_id']] = $row;
            }
        }
        
        $departmentSchedules = [];
        if (!empty($departmentEmployees)) {
            $empIds = array_keys($departmentEmployees);
            $empIdsString = "'" . implode("','", array_map([$mainConn, 'real_escape_string'], $empIds)) . "'";
            
            $schedulesResult = $mainConn->query("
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
        
        $schedules = [];
        foreach ($departmentEmployees as $empId => $empInfo) {
            $employeeSchedules = [];
            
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
            'id' => $userDepartmentId,
            'name' => $employee['department_name']
        ];
        $response['filter'] = [
            'position' => $filter_position
        ];
        
    } else {
        $schedules = [];
        
        $res = $mainConn->query("
            SELECT es.employee_id, es.shift_id, es.work_date, es.notes 
            FROM employee_schedules es
            WHERE es.employee_id = '$employeeId' $dateFilter
            ORDER BY es.work_date ASC
        ");
        
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $shiftId = $row['shift_id'];
                $shiftCode = ($shiftId && isset($shiftsArray[$shiftId])) ? 
                    strtoupper($shiftsArray[$shiftId]['shift_code']) : 'Off';
                $shiftTime = ($shiftId && isset($shiftsArray[$shiftId])) ? 
                    $shiftsArray[$shiftId]['start_time'] . ' - ' . $shiftsArray[$shiftId]['end_time'] : '';
                
                $schedules[] = [
                    'work_date' => $row['work_date'],
                    'shift_code' => $shiftCode,
                    'shift_time' => $shiftTime,
                    'note' => $row['notes'] ?? ''
                ];
            }
        }
        
        $response['schedules'] = $schedules;
    }
    
    $response['shift_master'] = [];
    foreach ($shiftsArray as $shiftId => $shift) {
        $response['shift_master'][] = [
            'shift_id' => $shiftId,
            'shift_code' => strtoupper($shift['shift_code']),
            'start_time' => $shift['start_time'],
            'end_time' => $shift['end_time']
        ];
    }
    
    if ($role === 'Admin' || $role === 'Manager') {
        $today = date('Y-m-d');
        $totalEmployees = count($response['schedules']);
        $totalSchedules = 0;
        $scheduledToday = 0;
        
        foreach ($response['schedules'] as $employeeSchedule) {
            $totalSchedules += count($employeeSchedule['schedules']);
            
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
    
    sendJsonResponse(['success' => true, 'data' => $response]);
}

/**
 * Save Shift Schedule
 */
function saveShiftSchedule() {
    global $mainConn, $employeeId;
    
    $employeeId = $_POST['employee_id'] ?? '';
    $workDate = $_POST['work_date'] ?? '';
    $shiftId = $_POST['shift_id'] ?? null;
    
    if (!$employeeId || !$workDate) {
        sendJsonResponse(['success' => false, 'error' => 'Missing required data']);
    }
    
    $bot_token = getenv('DISCORD_BOT_TOKEN');
    
    if ($shiftId === "" || strtolower((string)$shiftId) === "null") {
        $shiftId = null;
    }
    
    if ($shiftId) {
        $checkShift = $mainConn->prepare("SELECT shift_id FROM shifts WHERE shift_id = ?");
        $checkShift->bind_param("s", $shiftId);
        $checkShift->execute();
        $checkResult = $checkShift->get_result();
        
        if ($checkResult->num_rows === 0) {
            sendJsonResponse(['success' => false, 'error' => 'Invalid shift ID']);
        }
    }
    
    if ($shiftId === null) {
        $stmt = $mainConn->prepare("DELETE FROM employee_schedules WHERE employee_id = ? AND work_date = ?");
        $stmt->bind_param("ss", $employeeId, $workDate);
        
        if ($stmt->execute()) {
            hr3_schedule_changed($employeeId, $workDate, $GLOBALS['userId'] ?? null);
            if ($bot_token) {
                $discord_stmt = $mainConn->prepare("SELECT discord_id FROM employee_discord WHERE employee_id = ?");
                $discord_stmt->bind_param("s", $employeeId);
                $discord_stmt->execute();
                $discord_data = $discord_stmt->get_result()->fetch_assoc();
                $discord_stmt->close();

                $discord_id = $discord_data['discord_id'] ?? null;
                if ($discord_id) {
                    $discordMessage = "⚠️ Your shift on $workDate has been **removed**.";
                    sendDiscordDM($bot_token, $discord_id, $discordMessage);
                }
            }
            
            sendJsonResponse(['success' => true, 'message' => 'Schedule removed']);
        } else {
            sendJsonResponse(['success' => false, 'error' => $stmt->error]);
        }
        
    } else {
        $status = 'scheduled';
        $stmt = $mainConn->prepare("
            INSERT INTO employee_schedules 
                (employee_id, work_date, shift_id, status, created_at, updated_at)
            VALUES (?, ?, ?, ?, NOW(), NOW())
            ON DUPLICATE KEY UPDATE 
                shift_id = VALUES(shift_id),
                status = VALUES(status),
                updated_at = NOW()
        ");
        $stmt->bind_param("ssss", $employeeId, $workDate, $shiftId, $status);
        
        if ($stmt->execute()) {
            $affectedRows = $mainConn->affected_rows;
            $isUpdate = ($affectedRows === 2);
            hr3_schedule_changed($employeeId, $workDate, $GLOBALS['userId'] ?? null);
            
            if ($bot_token) {
                $shift_stmt = $mainConn->prepare("
                    SELECT shift_code, name AS shift_name, start_time, end_time
                    FROM shifts
                    WHERE shift_id = ?
                ");
                $shift_stmt->bind_param("s", $shiftId);
                $shift_stmt->execute();
                $shift_data = $shift_stmt->get_result()->fetch_assoc();
                $shift_stmt->close();

                $discord_stmt = $mainConn->prepare("SELECT discord_id FROM employee_discord WHERE employee_id = ?");
                $discord_stmt->bind_param("s", $employeeId);
                $discord_stmt->execute();
                $discord_data = $discord_stmt->get_result()->fetch_assoc();
                $discord_stmt->close();

                $discord_id = $discord_data['discord_id'] ?? null;
                
                if ($discord_id && $shift_data) {
                    $actionType = $isUpdate ? "updated" : "added";
                    $discordMessage = "✅ Your shift for $workDate has been **$actionType**:\n";
                    $discordMessage .= "⏰ Shift: {$shift_data['shift_code']} - {$shift_data['shift_name']}\n";
                    $discordMessage .= "🕒 Time: {$shift_data['start_time']} - {$shift_data['end_time']}";
                    
                    try {
                        sendDiscordDM($bot_token, $discord_id, $discordMessage);
                    } catch (Exception $e) {
                        error_log("Discord notification failed: " . $e->getMessage());
                    }
                }
            }
            
            sendJsonResponse(['success' => true, 'message' => 'Schedule saved']);
        } else {
            sendJsonResponse(['success' => false, 'error' => $stmt->error]);
        }
    }
    
    if (isset($stmt)) $stmt->close();
}

/**
 * Get Shift Dropdown Data
 */
function getShiftDropdownData() {
    global $mainConn, $empConn, $employeeId, $role, $userDepartmentId;
    
    $data = [];
    
    if (in_array($role, ['Admin', 'Manager'])) {
        $empQuery = "SELECT employee_id, CONCAT(first_name, ' ', last_name) AS fullname FROM employees";
        
        if ($role === 'Manager' && $userDepartmentId) {
            $empQuery .= " WHERE department_id = '" . $empConn->real_escape_string($userDepartmentId) . "'";
        }
        
        $empQuery .= " ORDER BY first_name, last_name";
        $empResult = $empConn->query($empQuery);
        
        $employees = [];
        while ($row = $empResult->fetch_assoc()) {
            $employees[] = $row;
        }
        $data['employees'] = $employees;
    }
    
    $shiftsResult = $mainConn->query("SELECT shift_id, shift_code, name, start_time, end_time FROM shifts ORDER BY start_time");
    $shifts = [];
    while ($row = $shiftsResult->fetch_assoc()) {
        $shifts[] = $row;
    }
    $data['shifts'] = $shifts;
    
    $typesResult = $mainConn->query("SELECT type_id, type_name FROM request_types WHERE is_active = 1 ORDER BY type_name");
    $request_types = [];
    while ($row = $typesResult->fetch_assoc()) {
        $request_types[] = $row;
    }
    $data['request_types'] = $request_types;
    
    return $data;
}

// ==================== CLAIMS MANAGEMENT FUNCTIONS ====================

/**
 * View Claims
 */
function viewClaims() {
    global $mainConn, $empConn, $employeeId, $role, $userDepartmentId;
    
    $response = [
        'success' => true,
        'employee_id' => $employeeId,
        'role' => $role,
        'can_approve_reject' => in_array($role, ['Admin', 'Manager', 'Finance']),
        'can_pay' => in_array($role, ['Admin', 'Finance']),
        'claims' => []
    ];
    
    $status = $_GET['status'] ?? null;
    $month = $_GET['month'] ?? null;
    $year = $_GET['year'] ?? null;
    $departmentId = $_GET['department_id'] ?? null;
    $employeeFilterId = $_GET['employee_id'] ?? null;
    $limit = intval($_GET['limit'] ?? 50);
    $offset = intval($_GET['offset'] ?? 0);
    
    $whereClause = "WHERE 1=1";
    $params = [];
    $paramTypes = "";
    
    if ($role === 'Employee') {
        $whereClause .= " AND c.employee_id = ?";
        $params[] = $employeeId;
        $paramTypes .= "s";
    } elseif ($role === 'Manager' && $userDepartmentId) {
        $whereClause .= " AND e.department_id = ?";
        $params[] = $userDepartmentId;
        $paramTypes .= "s";
    }
    
    if ($status) {
        $whereClause .= " AND c.status = ?";
        $params[] = $status;
        $paramTypes .= "s";
    }
    
    if ($departmentId && ($role === 'Admin' || $role === 'Finance')) {
        $whereClause .= " AND e.department_id = ?";
        $params[] = $departmentId;
        $paramTypes .= "s";
    }
    
    if ($employeeFilterId && ($role === 'Admin' || $role === 'Finance' || $role === 'Manager')) {
        $whereClause .= " AND c.employee_id = ?";
        $params[] = $employeeFilterId;
        $paramTypes .= "s";
    }
    
    if ($month && $year) {
        $startDate = "$year-$month-01";
        $endDate = date('Y-m-t', strtotime($startDate));
        $whereClause .= " AND DATE(c.created_at) BETWEEN ? AND ?";
        $params[] = $startDate;
        $params[] = $endDate;
        $paramTypes .= "ss";
    }
    
    $query = $mainConn->prepare("
        SELECT 
            c.claim_id,
            c.reference_id,
            c.employee_id,
            CONCAT(e.first_name, ' ', e.last_name) as employee_name,
            e.department_id,
            d.name as department_name,
            c.event_type_id,
            cet.event_name,
            c.status,
            c.currency_code,
            cur.currency_name,
            c.remarks,
            c.total_amount,
            c.cancelled_by,
            c.cancelled_reason,
            c.cancelled_at,
            c.paid_by,
            c.paid_at,
            c.created_at,
            c.updated_at,
            COUNT(ce.expense_id) as expense_count,
            COUNT(ca.attachment_id) as attachment_count
        FROM claims c
        LEFT JOIN hr3_employeedbhr3.employees e ON c.employee_id = e.employee_id
        LEFT JOIN hr3_employeedbhr3.departments d ON e.department_id = d.department_id
        LEFT JOIN claim_event_types cet ON c.event_type_id = cet.event_type_id
        LEFT JOIN currencies cur ON c.currency_code = cur.currency_code
        LEFT JOIN claim_expenses ce ON c.claim_id = ce.claim_id
        LEFT JOIN claim_attachments ca ON c.claim_id = ca.claim_id
        $whereClause
        GROUP BY c.claim_id
        ORDER BY c.created_at DESC
        LIMIT ? OFFSET ?
    ");
    
    $params[] = $limit;
    $params[] = $offset;
    $paramTypes .= "ii";
    
    if (!empty($params)) {
        $query->bind_param($paramTypes, ...$params);
    }
    $query->execute();
    $result = $query->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $canEdit = ($row['employee_id'] === $employeeId && $row['status'] === 'Initiated');
        $canCancel = ($row['employee_id'] === $employeeId || in_array($role, ['Admin', 'Manager'])) && 
                     in_array($row['status'], ['Initiated', 'Submitted']);
        $canApproveReject = in_array($role, ['Admin', 'Manager', 'Finance']) && $row['status'] === 'Submitted';
        $canPay = in_array($role, ['Admin', 'Finance']) && $row['status'] === 'Approved';
        
        if ($role === 'Manager') {
            if ($row['department_id'] !== $userDepartmentId) {
                $canCancel = false;
                $canApproveReject = false;
            }
        }
        
        $response['claims'][] = [
            'claim_id' => $row['claim_id'],
            'reference_id' => $row['reference_id'],
            'employee_name' => $row['employee_name'],
            'department_name' => $row['department_name'] ?? 'N/A',
            'event_name' => $row['event_name'],
            'status' => $row['status'],
            'currency_code' => $row['currency_code'],
            'currency_name' => $row['currency_name'],
            'remarks' => $row['remarks'],
            'total_amount' => floatval($row['total_amount']),
            'created_at' => $row['created_at'],
            'expense_count' => intval($row['expense_count']),
            'attachment_count' => intval($row['attachment_count']),
            'permissions' => [
                'can_edit' => $canEdit,
                'can_cancel' => $canCancel,
                'can_approve_reject' => $canApproveReject,
                'can_pay' => $canPay
            ]
        ];
    }
    
    $countWhere = "WHERE 1=1";
    $countParams = [];
    $countTypes = "";
    
    if ($role === 'Employee') {
        $countWhere .= " AND c.employee_id = ?";
        $countParams[] = $employeeId;
        $countTypes .= "s";
    } elseif ($role === 'Manager' && $userDepartmentId) {
        $countWhere .= " AND e.department_id = ?";
        $countParams[] = $userDepartmentId;
        $countTypes .= "s";
    }
    
    $countQuery = $mainConn->prepare("
        SELECT COUNT(*) as total 
        FROM claims c
        LEFT JOIN hr3_employeedbhr3.employees e ON c.employee_id = e.employee_id
        $countWhere
    ");
    
    if (!empty($countParams)) {
        $countQuery->bind_param($countTypes, ...$countParams);
    }
    $countQuery->execute();
    $countResult = $countQuery->get_result()->fetch_assoc();
    
    $response['pagination'] = [
        'total' => intval($countResult['total']),
        'limit' => $limit,
        'offset' => $offset,
        'has_more' => ($offset + $limit) < $countResult['total']
    ];
    
    sendJsonResponse($response);
}

/**
 * View Single Claim
 */
function viewSingleClaim() {
    global $mainConn, $empConn, $employeeId, $role, $userDepartmentId, $baseUrl;
    
    $claimId = $_GET['claim_id'] ?? $_POST['claim_id'] ?? null;
    
    if (!$claimId) {
        sendJsonResponse(['success' => false, 'error' => 'Claim ID is required']);
    }
    
    $permissionQuery = $mainConn->prepare("
        SELECT c.*, e.department_id
        FROM claims c
        LEFT JOIN hr3_employeedbhr3.employees e ON c.employee_id = e.employee_id
        WHERE c.claim_id = ?
    ");
    $permissionQuery->bind_param("s", $claimId);
    $permissionQuery->execute();
    $permissionResult = $permissionQuery->get_result()->fetch_assoc();
    
    if (!$permissionResult) {
        sendJsonResponse(['success' => false, 'error' => 'Claim not found']);
    }
    
    if ($role === 'Employee' && $permissionResult['employee_id'] !== $employeeId) {
        sendJsonResponse(['success' => false, 'error' => 'Access denied']);
    }
    
    if ($role === 'Manager' && $permissionResult['department_id'] !== $userDepartmentId) {
        sendJsonResponse(['success' => false, 'error' => 'Access denied']);
    }
    
    $response = [
        'success' => true,
        'claim_id' => $claimId,
        'role' => $role,
        'permissions' => [
            'can_edit' => ($permissionResult['employee_id'] === $employeeId && $permissionResult['status'] === 'Initiated'),
            'can_cancel' => ($permissionResult['employee_id'] === $employeeId || in_array($role, ['Admin', 'Manager'])) && 
                           in_array($permissionResult['status'], ['Initiated', 'Submitted']),
            'can_approve' => in_array($role, ['Admin', 'Manager', 'Finance']) && $permissionResult['status'] === 'Submitted',
            'can_reject' => in_array($role, ['Admin', 'Manager', 'Finance']) && $permissionResult['status'] === 'Submitted',
            'can_pay' => in_array($role, ['Admin', 'Finance']) && $permissionResult['status'] === 'Approved'
        ],
        'claim_details' => null,
        'expenses' => [],
        'attachments' => [],
        'comments' => []
    ];
    
    if ($role === 'Manager' && $permissionResult['department_id'] !== $userDepartmentId) {
        $response['permissions']['can_cancel'] = false;
        $response['permissions']['can_approve'] = false;
        $response['permissions']['can_reject'] = false;
    }
    
    $query = $mainConn->prepare("
        SELECT 
            c.*,
            cet.event_name,
            cur.currency_name,
            e.first_name,
            e.last_name,
            e.department_id,
            d.name as department_name,
            CONCAT(e.first_name, ' ', e.last_name) as employee_name
        FROM claims c
        LEFT JOIN claim_event_types cet ON c.event_type_id = cet.event_type_id
        LEFT JOIN currencies cur ON c.currency_code = cur.currency_code
        LEFT JOIN hr3_employeedbhr3.employees e ON c.employee_id = e.employee_id
        LEFT JOIN hr3_employeedbhr3.departments d ON e.department_id = d.department_id
        WHERE c.claim_id = ?
    ");
    $query->bind_param("s", $claimId);
    $query->execute();
    $claim = $query->get_result()->fetch_assoc();
    
    $response['claim_details'] = [
        'claim_id' => $claim['claim_id'],
        'reference_id' => $claim['reference_id'],
        'employee_id' => $claim['employee_id'],
        'employee_name' => $claim['employee_name'],
        'department_name' => $claim['department_name'],
        'event_type_id' => $claim['event_type_id'],
        'event_name' => $claim['event_name'],
        'status' => $claim['status'],
        'currency_code' => $claim['currency_code'],
        'currency_name' => $claim['currency_name'],
        'remarks' => $claim['remarks'],
        'total_amount' => floatval($claim['total_amount']),
        'cancelled_by' => $claim['cancelled_by'],
        'cancelled_reason' => $claim['cancelled_reason'],
        'cancelled_at' => $claim['cancelled_at'],
        'paid_by' => $claim['paid_by'],
        'paid_at' => $claim['paid_at'],
        'created_at' => $claim['created_at'],
        'updated_at' => $claim['updated_at']
    ];
    
    $expQuery = $mainConn->prepare("
        SELECT 
            ce.*,
            cet.expense_name
        FROM claim_expenses ce
        LEFT JOIN claim_expense_types cet ON ce.expense_type_id = cet.expense_type_id
        WHERE ce.claim_id = ?
        ORDER BY ce.expense_date ASC
    ");
    $expQuery->bind_param("s", $claimId);
    $expQuery->execute();
    $expResult = $expQuery->get_result();
    
    while ($expense = $expResult->fetch_assoc()) {
        $response['expenses'][] = [
            'expense_id' => $expense['expense_id'],
            'expense_type_id' => $expense['expense_type_id'],
            'expense_name' => $expense['expense_name'],
            'expense_date' => $expense['expense_date'],
            'note' => $expense['note'],
            'amount' => floatval($expense['amount'])
        ];
    }
    
    $attQuery = $mainConn->prepare("
        SELECT 
            ca.*,
            CONCAT(e.first_name, ' ', e.last_name) as added_by_name
        FROM claim_attachments ca
        LEFT JOIN hr3_employeedbhr3.employees e ON ca.added_by = e.employee_id
        WHERE ca.claim_id = ?
        ORDER BY ca.date_added DESC
    ");
    $attQuery->bind_param("s", $claimId);
    $attQuery->execute();
    $attResult = $attQuery->get_result();
    
    while ($attachment = $attResult->fetch_assoc()) {
        $attachmentUrl = null;
        if (!empty($attachment['file_path'])) {
            $attachmentUrl = $baseUrl . '/' . ltrim($attachment['file_path'], '/');
        }
        
        $response['attachments'][] = [
            'attachment_id' => $attachment['attachment_id'],
            'file_name' => $attachment['file_name'],
            'file_type' => $attachment['file_type'],
            'file_size' => intval($attachment['file_size']),
            'description' => $attachment['description'],
            'file_url' => $attachmentUrl,
            'date_added' => $attachment['date_added'],
            'added_by_name' => $attachment['added_by_name']
        ];
    }
    
    $comQuery = $mainConn->prepare("
        SELECT 
            cc.*,
            CONCAT(e.first_name, ' ', e.last_name) as employee_name
        FROM claim_comments cc
        LEFT JOIN hr3_employeedbhr3.employees e ON cc.employee_id = e.employee_id
        WHERE cc.claim_id = ?
        ORDER BY cc.created_at ASC
    ");
    $comQuery->bind_param("s", $claimId);
    $comQuery->execute();
    $comResult = $comQuery->get_result();
    
    while ($comment = $comResult->fetch_assoc()) {
        $response['comments'][] = [
            'comment_id' => $comment['comment_id'],
            'employee_name' => $comment['employee_name'],
            'comment_text' => $comment['comment_text'],
            'created_at' => $comment['created_at']
        ];
    }
    
    sendJsonResponse($response);
}

/**
 * Create Claim
 */
function createClaim() {
    global $mainConn, $employeeId;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'error' => 'Invalid request method']);
    }
    
    $data = getRequestData();
    
    $referenceId = date('YmdHis');
    $eventTypeId = $data['event_type_id'] ?? null;
    $currencyCode = $data['currency_code'] ?? 'PHP';
    $remarks = trim($data['remarks'] ?? '');
    
    if (!$eventTypeId) {
        sendJsonResponse(['success' => false, 'error' => 'Event type is required']);
    }
    
    $claimId = 'claim_' . uniqid();
    
    $stmt = $mainConn->prepare("
        INSERT INTO claims 
        (claim_id, employee_id, reference_id, event_type_id, status, currency_code, remarks) 
        VALUES (?, ?, ?, ?, 'Initiated', ?, ?)
    ");
    $stmt->bind_param("ssssss", $claimId, $employeeId, $referenceId, $eventTypeId, $currencyCode, $remarks);
    
    if ($stmt->execute()) {
        $stmt->close();
        
        sendJsonResponse([
            'success' => true,
            'message' => 'Claim created successfully',
            'claim_id' => $claimId,
            'reference_id' => $referenceId
        ]);
    } else {
        sendJsonResponse(['success' => false, 'error' => 'Database error: ' . $mainConn->error]);
    }
}

/**
 * Update Claim
 */
function updateClaim() {
    global $mainConn, $employeeId;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'error' => 'Invalid request method']);
    }
    
    $data = getRequestData();
    
    $claimId = $data['claim_id'] ?? null;
    $eventTypeId = $data['event_type_id'] ?? null;
    $currencyCode = $data['currency_code'] ?? null;
    $remarks = trim($data['remarks'] ?? '');
    
    if (!$claimId) {
        sendJsonResponse(['success' => false, 'error' => 'Claim ID is required']);
    }
    
    $checkQuery = $mainConn->prepare("
        SELECT status FROM claims 
        WHERE claim_id = ? AND employee_id = ?
    ");
    $checkQuery->bind_param("ss", $claimId, $employeeId);
    $checkQuery->execute();
    $checkResult = $checkQuery->get_result()->fetch_assoc();
    
    if (!$checkResult) {
        sendJsonResponse(['success' => false, 'error' => 'Claim not found or access denied']);
    }
    
    if ($checkResult['status'] !== 'Initiated') {
        sendJsonResponse(['success' => false, 'error' => 'Only Initiated claims can be modified']);
    }
    
    $updates = [];
    $params = [];
    $paramTypes = "";
    
    if ($eventTypeId) {
        $updates[] = "event_type_id = ?";
        $params[] = $eventTypeId;
        $paramTypes .= "s";
    }
    
    if ($currencyCode) {
        $updates[] = "currency_code = ?";
        $params[] = $currencyCode;
        $paramTypes .= "s";
    }
    
    if ($remarks !== '') {
        $updates[] = "remarks = ?";
        $params[] = $remarks;
        $paramTypes .= "s";
    }
    
    if (empty($updates)) {
        sendJsonResponse(['success' => false, 'error' => 'No fields to update']);
    }
    
    $params[] = $claimId;
    $params[] = $employeeId;
    $paramTypes .= "ss";
    
    $query = "UPDATE claims SET " . implode(', ', $updates) . " WHERE claim_id = ? AND employee_id = ?";
    
    $stmt = $mainConn->prepare($query);
    $stmt->bind_param($paramTypes, ...$params);
    
    if ($stmt->execute()) {
        sendJsonResponse(['success' => true, 'message' => 'Claim updated successfully']);
    } else {
        sendJsonResponse(['success' => false, 'error' => 'Database error: ' . $mainConn->error]);
    }
}

/**
 * Submit Claim
 */
function submitClaim() {
    global $mainConn, $employeeId;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'error' => 'Invalid request method']);
    }
    
    $data = getRequestData();
    $claimId = $data['claim_id'] ?? null;
    
    if (!$claimId) {
        sendJsonResponse(['success' => false, 'error' => 'Claim ID is required']);
    }
    
    $expenseCheck = $mainConn->prepare("
        SELECT COUNT(*) as expense_count 
        FROM claim_expenses 
        WHERE claim_id = ?
    ");
    $expenseCheck->bind_param("s", $claimId);
    $expenseCheck->execute();
    $expenseResult = $expenseCheck->get_result()->fetch_assoc();
    
    if ($expenseResult['expense_count'] == 0) {
        sendJsonResponse(['success' => false, 'error' => 'Cannot submit claim without expenses']);
    }
    
    $stmt = $mainConn->prepare("
        UPDATE claims 
        SET status = 'Submitted', updated_at = NOW() 
        WHERE claim_id = ? AND employee_id = ? AND status = 'Initiated'
    ");
    $stmt->bind_param("ss", $claimId, $employeeId);
    
    if ($stmt->execute() && $stmt->affected_rows > 0) {
        hr3_claim_submitted($claimId, $GLOBALS['userId'] ?? null); // tell the approvers
        sendJsonResponse(['success' => true, 'message' => 'Claim submitted successfully']);
    } else {
        sendJsonResponse(['success' => false, 'error' => 'Failed to submit claim']);
    }
}

/**
 * Cancel Claim
 */
function cancelClaim() {
    global $mainConn, $employeeId, $role, $userDepartmentId;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'error' => 'Invalid request method']);
    }
    
    $data = getRequestData();
    $claimId = $data['claim_id'] ?? null;
    $reason = trim($data['reason'] ?? '');
    
    if (!$claimId) {
        sendJsonResponse(['success' => false, 'error' => 'Claim ID is required']);
    }
    
    if (empty($reason)) {
        sendJsonResponse(['success' => false, 'error' => 'Cancellation reason is required']);
    }
    
    $checkQuery = $mainConn->prepare("
        SELECT c.*, e.department_id
        FROM claims c
        LEFT JOIN hr3_employeedbhr3.employees e ON c.employee_id = e.employee_id
        WHERE c.claim_id = ?
    ");
    $checkQuery->bind_param("s", $claimId);
    $checkQuery->execute();
    $checkResult = $checkQuery->get_result()->fetch_assoc();
    
    if (!$checkResult) {
        sendJsonResponse(['success' => false, 'error' => 'Claim not found']);
    }
    
    if (!in_array($checkResult['status'], ['Initiated', 'Submitted'])) {
        sendJsonResponse(['success' => false, 'error' => 'Only Initiated or Submitted claims can be cancelled']);
    }
    
    $canCancel = false;
    if ($checkResult['employee_id'] === $employeeId) {
        $canCancel = true;
    } elseif (in_array($role, ['Admin', 'Manager'])) {
        if ($role === 'Manager' && $checkResult['department_id'] != $userDepartmentId) {
            sendJsonResponse(['success' => false, 'error' => 'You can only cancel claims from your department']);
        }
        $canCancel = true;
    }
    
    if (!$canCancel) {
        sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
    }
    
    $stmt = $mainConn->prepare("
        UPDATE claims 
        SET status = 'Cancelled', 
            cancelled_by = ?,
            cancelled_reason = ?,
            cancelled_at = NOW(),
            updated_at = NOW()
        WHERE claim_id = ? 
    ");
    $stmt->bind_param("sss", $employeeId, $reason, $claimId);
    
    if ($stmt->execute() && $stmt->affected_rows > 0) {
        hr3_claim_decided($claimId, $GLOBALS['userId'] ?? null); // tell the employee when someone else cancelled it
        sendJsonResponse(['success' => true, 'message' => 'Claim cancelled successfully']);
    } else {
        sendJsonResponse(['success' => false, 'error' => 'Failed to cancel claim']);
    }
}

/**
 * Approve Claim
 */
function approveClaim() {
    global $mainConn, $empConn, $employeeId, $role, $userDepartmentId;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'error' => 'Invalid request method']);
    }
    
    $data = getRequestData();
    $claimId = $data['claim_id'] ?? null;
    $remarks = trim($data['remarks'] ?? '');
    
    if (!$claimId) {
        sendJsonResponse(['success' => false, 'error' => 'Claim ID is required']);
    }
    
    $checkQuery = $mainConn->prepare("
        SELECT c.*, e.department_id
        FROM claims c
        LEFT JOIN hr3_employeedbhr3.employees e ON c.employee_id = e.employee_id
        WHERE c.claim_id = ?
    ");
    $checkQuery->bind_param("s", $claimId);
    $checkQuery->execute();
    $checkResult = $checkQuery->get_result()->fetch_assoc();
    
    if (!$checkResult) {
        sendJsonResponse(['success' => false, 'error' => 'Claim not found']);
    }
    
    if ($checkResult['status'] !== 'Submitted') {
        sendJsonResponse(['success' => false, 'error' => 'Only Submitted claims can be approved']);
    }
    
    if ($role === 'Manager' && $checkResult['department_id'] !== $userDepartmentId) {
        sendJsonResponse(['success' => false, 'error' => 'You can only approve claims from your department']);
    }
    
    $approverQuery = $empConn->prepare("
        SELECT CONCAT(first_name, ' ', last_name) AS fullname
        FROM employees
        WHERE employee_id = ?
    ");
    $approverQuery->bind_param("s", $employeeId);
    $approverQuery->execute();
    $approver = $approverQuery->get_result()->fetch_assoc();
    $approverName = $approver['fullname'] ?? 'Unknown User';
    
    $stmt = $mainConn->prepare("
        UPDATE claims 
        SET status = 'Approved',
            remarks = CONCAT(COALESCE(remarks, ''), ' | Approved by ', ?, ' on ', NOW()),
            updated_at = NOW()
        WHERE claim_id = ?
    ");
    $stmt->bind_param("ss", $approverName, $claimId);
    
    if ($stmt->execute()) {
        $commentId = generateUniqueId('com_');
        $commentStmt = $mainConn->prepare("
            INSERT INTO claim_comments 
            (comment_id, claim_id, employee_id, comment_text) 
            VALUES (?, ?, ?, ?)
        ");
        $commentText = "Claim approved by " . $approverName . (!empty($remarks) ? ". Remarks: " . $remarks : "");
        $commentStmt->bind_param("ssss", $commentId, $claimId, $employeeId, $commentText);
        $commentStmt->execute();
        
        hr3_claim_decided($claimId, $GLOBALS['userId'] ?? null); // tell the employee, and whoever pays it
        sendJsonResponse(['success' => true, 'message' => 'Claim approved successfully']);
    } else {
        sendJsonResponse(['success' => false, 'error' => 'Database error: ' . $mainConn->error]);
    }
}

/**
 * Reject Claim
 */
function rejectClaim() {
    global $mainConn, $empConn, $employeeId, $role, $userDepartmentId;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'error' => 'Invalid request method']);
    }
    
    $data = getRequestData();
    $claimId = $data['claim_id'] ?? null;
    $reason = trim($data['reason'] ?? '');
    
    if (!$claimId || empty($reason)) {
        sendJsonResponse(['success' => false, 'error' => 'Claim ID and rejection reason are required']);
    }
    
    $checkQuery = $mainConn->prepare("
        SELECT c.*, e.department_id
        FROM claims c
        LEFT JOIN hr3_employeedbhr3.employees e ON c.employee_id = e.employee_id
        WHERE c.claim_id = ?
    ");
    $checkQuery->bind_param("s", $claimId);
    $checkQuery->execute();
    $checkResult = $checkQuery->get_result()->fetch_assoc();
    
    if (!$checkResult) {
        sendJsonResponse(['success' => false, 'error' => 'Claim not found']);
    }
    
    if ($checkResult['status'] !== 'Submitted') {
        sendJsonResponse(['success' => false, 'error' => 'Only Submitted claims can be rejected']);
    }
    
    if ($role === 'Manager' && $checkResult['department_id'] !== $userDepartmentId) {
        sendJsonResponse(['success' => false, 'error' => 'You can only reject claims from your department']);
    }
    
    $rejecterQuery = $empConn->prepare("
        SELECT CONCAT(first_name, ' ', last_name) AS fullname
        FROM employees
        WHERE employee_id = ?
    ");
    $rejecterQuery->bind_param("s", $employeeId);
    $rejecterQuery->execute();
    $rejecter = $rejecterQuery->get_result()->fetch_assoc();
    $rejecterName = $rejecter['fullname'] ?? 'Unknown User';
    
    $stmt = $mainConn->prepare("
        UPDATE claims 
        SET status = 'Rejected',
            remarks = CONCAT(COALESCE(remarks, ''), ' | Rejected by ', ?, ' on ', NOW(), '. Reason: ', ?),
            updated_at = NOW()
        WHERE claim_id = ?
    ");
    $stmt->bind_param("sss", $rejecterName, $reason, $claimId);
    
    if ($stmt->execute()) {
        $commentId = generateUniqueId('com_');
        $commentStmt = $mainConn->prepare("
            INSERT INTO claim_comments 
            (comment_id, claim_id, employee_id, comment_text) 
            VALUES (?, ?, ?, ?)
        ");
        $commentText = "Claim rejected by " . $rejecterName . ". Reason: " . $reason;
        $commentStmt->bind_param("ssss", $commentId, $claimId, $employeeId, $commentText);
        $commentStmt->execute();
        
        hr3_claim_decided($claimId, $GLOBALS['userId'] ?? null, $reason); // tell the employee, with the reason
        sendJsonResponse(['success' => true, 'message' => 'Claim rejected successfully']);
    } else {
        sendJsonResponse(['success' => false, 'error' => 'Database error: ' . $mainConn->error]);
    }
}

/**
 * Pay Claim
 */
function payClaim() {
    global $mainConn, $empConn, $employeeId, $role;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'error' => 'Invalid request method']);
    }
    
    $data = getRequestData();
    $claimId = $data['claim_id'] ?? null;
    $paidBy = trim($data['paid_by'] ?? '');
    
    if (!$claimId) {
        sendJsonResponse(['success' => false, 'error' => 'Claim ID is required']);
    }
    
    $checkQuery = $mainConn->prepare("
        SELECT * FROM claims 
        WHERE claim_id = ? AND status = 'Approved'
    ");
    $checkQuery->bind_param("s", $claimId);
    $checkQuery->execute();
    $checkResult = $checkQuery->get_result()->fetch_assoc();
    
    if (!$checkResult) {
        sendJsonResponse(['success' => false, 'error' => 'Claim not found or not approved']);
    }
    
    $payerQuery = $empConn->prepare("
        SELECT CONCAT(first_name, ' ', last_name) AS fullname
        FROM employees
        WHERE employee_id = ?
    ");
    $payerQuery->bind_param("s", $employeeId);
    $payerQuery->execute();
    $payer = $payerQuery->get_result()->fetch_assoc();
    $payerName = $payer['fullname'] ?? 'Unknown User';
    
    $stmt = $mainConn->prepare("
        UPDATE claims 
        SET status = 'Paid',
            paid_by = ?,
            paid_at = NOW(),
            updated_at = NOW()
        WHERE claim_id = ?
    ");
    $paidByName = empty($paidBy) ? $payerName : $paidBy;
    $stmt->bind_param("ss", $paidByName, $claimId);
    
    if ($stmt->execute()) {
        $commentId = generateUniqueId('com_');
        $commentStmt = $mainConn->prepare("
            INSERT INTO claim_comments 
            (comment_id, claim_id, employee_id, comment_text) 
            VALUES (?, ?, ?, ?)
        ");
        $commentText = "Claim marked as paid by " . $payerName;
        $commentStmt->bind_param("ssss", $commentId, $claimId, $employeeId, $commentText);
        $commentStmt->execute();
        
        hr3_claim_decided($claimId, $GLOBALS['userId'] ?? null); // tell the employee
        sendJsonResponse(['success' => true, 'message' => 'Claim marked as paid successfully']);
    } else {
        sendJsonResponse(['success' => false, 'error' => 'Database error: ' . $mainConn->error]);
    }
}

/**
 * Bulk Claim Action
 */
function bulkClaimAction() {
    global $mainConn, $empConn, $employeeId, $role, $userDepartmentId;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'error' => 'Invalid request method']);
    }
    
    $data = getRequestData();
    $bulkAction = $data['bulk_action'] ?? '';
    $claimIds = $data['claim_ids'] ?? [];
    $remarks = $data['remarks'] ?? '';
    
    if (!in_array($bulkAction, ['Approved', 'Rejected', 'Cancelled'])) {
        sendJsonResponse(['success' => false, 'error' => 'Invalid action']);
    }
    
    if (empty($claimIds)) {
        sendJsonResponse(['success' => false, 'error' => 'No claims selected']);
    }
    
    if (is_string($claimIds)) {
        $claimIds = explode(',', $claimIds);
    }
    
    if ($role === 'Manager') {
        $escapedIds = array_map(function($id) use ($mainConn) {
            return "'" . $mainConn->real_escape_string($id) . "'";
        }, $claimIds);
        $idsList = implode(',', $escapedIds);
        
        $checkQuery = $mainConn->query("
            SELECT COUNT(*) as invalid_count
            FROM claims c
            LEFT JOIN hr3_employeedbhr3.employees e ON c.employee_id = e.employee_id
            WHERE c.claim_id IN ($idsList)
            AND e.department_id != '" . $mainConn->real_escape_string($userDepartmentId) . "'
        ");
        
        $checkResult = $checkQuery->fetch_assoc();
        if ($checkResult['invalid_count'] > 0) {
            sendJsonResponse(['success' => false, 'message' => 'Cannot process claims from other departments']);
        }
    }
    
    $userQuery = $empConn->prepare("
        SELECT CONCAT(first_name, ' ', last_name) AS fullname
        FROM employees
        WHERE employee_id = ?
    ");
    $userQuery->bind_param("s", $employeeId);
    $userQuery->execute();
    $user = $userQuery->get_result()->fetch_assoc();
    $userName = $user['fullname'] ?? 'Unknown User';
    
    $escapedIds = array_map(function($id) use ($mainConn) {
        return "'" . $mainConn->real_escape_string($id) . "'";
    }, $claimIds);
    $idsList = implode(',', $escapedIds);
    
    $updateSql = "UPDATE claims SET ";
    
    switch ($bulkAction) {
        case 'Approved':
            $updateSql .= "status = 'Approved', ";
            $updateSql .= "remarks = CONCAT(COALESCE(remarks, ''), ' | Bulk approved by $userName on " . date('Y-m-d H:i:s') . "')";
            break;
        case 'Rejected':
            $updateSql .= "status = 'Rejected', ";
            $updateSql .= "remarks = CONCAT(COALESCE(remarks, ''), ' | Bulk rejected by $userName on " . date('Y-m-d H:i:s');
            if (!empty($remarks)) {
                $updateSql .= ". Reason: " . $mainConn->real_escape_string($remarks);
            }
            $updateSql .= "')";
            break;
        case 'Cancelled':
            $updateSql .= "status = 'Cancelled', ";
            $updateSql .= "cancelled_by = '$employeeId', ";
            $updateSql .= "cancelled_reason = '" . $mainConn->real_escape_string($remarks) . "', ";
            $updateSql .= "cancelled_at = NOW(), ";
            $updateSql .= "remarks = CONCAT(COALESCE(remarks, ''), ' | Bulk cancelled by $userName on " . date('Y-m-d H:i:s') . "')";
            break;
    }
    
    $updateSql .= ", updated_at = NOW() WHERE claim_id IN ($idsList)";
    
    // Approve and reject submitted claims; cancel drafts and submitted ones
    $statusFilter = $bulkAction === 'Cancelled' ? "status IN ('Initiated', 'Submitted')" : "status = 'Submitted'";
    $updateSql .= " AND $statusFilter";
    // Only the claims this update changes get a message (the others were already decided)
    $changing = $mainConn->query("SELECT claim_id FROM claims WHERE claim_id IN ($idsList) AND $statusFilter")->fetch_all(MYSQLI_ASSOC);

    if ($mainConn->query($updateSql)) {
        $affectedRows = $mainConn->affected_rows;
        foreach ($changing as $row) {
            hr3_claim_decided($row['claim_id'], $GLOBALS['userId'] ?? null, $bulkAction === 'Rejected' ? $remarks : null); // tell each employee
        }
        sendJsonResponse(['success' => true, 'message' => "$affectedRows claim(s) $bulkAction successfully"]);
    } else {
        sendJsonResponse(['success' => false, 'error' => 'Database error: ' . $mainConn->error]);
    }
}

/**
 * Get Event Types
 */
function getEventTypes() {
    global $mainConn;
    
    $response = ['success' => true, 'event_types' => []];
    
    $query = $mainConn->prepare("
        SELECT event_type_id, event_name, description
        FROM claim_event_types
        WHERE is_active = 1
        ORDER BY event_name
    ");
    $query->execute();
    $result = $query->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $response['event_types'][] = $row;
    }
    
    sendJsonResponse($response);
}

/**
 * Get Currencies
 */
function getCurrencies() {
    global $mainConn;
    
    $response = ['success' => true, 'currencies' => []];
    
    $query = $mainConn->prepare("
        SELECT currency_code, currency_name
        FROM currencies
        WHERE is_active = 1
        ORDER BY currency_code
    ");
    $query->execute();
    $result = $query->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $response['currencies'][] = $row;
    }
    
    sendJsonResponse($response);
}

/**
 * Get Expense Types
 */
function getExpenseTypes() {
    global $mainConn;
    
    $response = ['success' => true, 'expense_types' => []];
    
    $query = $mainConn->prepare("
        SELECT expense_type_id, expense_name, description
        FROM claim_expense_types
        WHERE is_active = 1
        ORDER BY expense_name
    ");
    $query->execute();
    $result = $query->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $response['expense_types'][] = $row;
    }
    
    sendJsonResponse($response);
}

/**
 * Add Expense
 */
function addExpense() {
    global $mainConn, $employeeId;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'error' => 'Invalid request method']);
    }
    
    $data = getRequestData();
    
    $claimId = $data['claim_id'] ?? null;
    $expenseTypeId = $data['expense_type_id'] ?? null;
    $expenseDate = $data['expense_date'] ?? null;
    $note = trim($data['note'] ?? '');
    $amount = floatval($data['amount'] ?? 0);
    
    if (!$claimId || !$expenseTypeId || !$expenseDate || $amount <= 0) {
        sendJsonResponse(['success' => false, 'error' => 'Missing required fields or invalid amount']);
    }
    
    $checkQuery = $mainConn->prepare("
        SELECT status FROM claims 
        WHERE claim_id = ? AND employee_id = ?
    ");
    $checkQuery->bind_param("ss", $claimId, $employeeId);
    $checkQuery->execute();
    $checkResult = $checkQuery->get_result()->fetch_assoc();
    
    if (!$checkResult) {
        sendJsonResponse(['success' => false, 'error' => 'Claim not found or access denied']);
    }
    
    if ($checkResult['status'] !== 'Initiated') {
        sendJsonResponse(['success' => false, 'error' => 'Expenses can only be added to Initiated claims']);
    }
    
    $expenseId = 'exp_' . uniqid();
    
    $stmt = $mainConn->prepare("
        INSERT INTO claim_expenses 
        (expense_id, claim_id, expense_type_id, expense_date, note, amount) 
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmt->bind_param("sssssd", $expenseId, $claimId, $expenseTypeId, $expenseDate, $note, $amount);
    
    if ($stmt->execute()) {
        $updateTotal = $mainConn->prepare("
            UPDATE claims 
            SET total_amount = (
                SELECT SUM(amount) 
                FROM claim_expenses 
                WHERE claim_id = ?
            ),
            updated_at = NOW()
            WHERE claim_id = ?
        ");
        $updateTotal->bind_param("ss", $claimId, $claimId);
        $updateTotal->execute();
        $updateTotal->close();
        
        sendJsonResponse(['success' => true, 'message' => 'Expense added successfully', 'expense_id' => $expenseId]);
    } else {
        sendJsonResponse(['success' => false, 'error' => 'Database error: ' . $mainConn->error]);
    }
}

/**
 * Remove Expense
 */
function removeExpense() {
    global $mainConn, $employeeId;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'error' => 'Invalid request method']);
    }
    
    $data = getRequestData();
    
    $claimId = $data['claim_id'] ?? null;
    $expenseId = $data['expense_id'] ?? null;
    
    if (!$claimId || !$expenseId) {
        sendJsonResponse(['success' => false, 'error' => 'Claim ID and Expense ID are required']);
    }
    
    $checkQuery = $mainConn->prepare("
        SELECT status FROM claims 
        WHERE claim_id = ? AND employee_id = ?
    ");
    $checkQuery->bind_param("ss", $claimId, $employeeId);
    $checkQuery->execute();
    $checkResult = $checkQuery->get_result()->fetch_assoc();
    
    if (!$checkResult) {
        sendJsonResponse(['success' => false, 'error' => 'Claim not found or access denied']);
    }
    
    if ($checkResult['status'] !== 'Initiated') {
        sendJsonResponse(['success' => false, 'error' => 'Expenses can only be removed from Initiated claims']);
    }
    
    $stmt = $mainConn->prepare("
        DELETE FROM claim_expenses 
        WHERE expense_id = ? AND claim_id = ?
    ");
    $stmt->bind_param("ss", $expenseId, $claimId);
    
    if ($stmt->execute() && $stmt->affected_rows > 0) {
        $updateTotal = $mainConn->prepare("
            UPDATE claims 
            SET total_amount = COALESCE((
                SELECT SUM(amount) 
                FROM claim_expenses 
                WHERE claim_id = ?
            ), 0),
            updated_at = NOW()
            WHERE claim_id = ?
        ");
        $updateTotal->bind_param("ss", $claimId, $claimId);
        $updateTotal->execute();
        $updateTotal->close();
        
        sendJsonResponse(['success' => true, 'message' => 'Expense removed successfully']);
    } else {
        sendJsonResponse(['success' => false, 'error' => 'Failed to remove expense']);
    }
}

/**
 * Add Claim Attachment
 */
function addClaimAttachment() {
    global $mainConn, $employeeId, $baseUrl, $uploadBasePath;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'error' => 'Invalid request method']);
    }
    
    $claimId = $_POST['claim_id'] ?? null;
    $description = trim($_POST['description'] ?? '');
    $employeeIdFromPost = $_POST['employee_id'] ?? $employeeId;
    
    if (!$claimId) {
        sendJsonResponse(['success' => false, 'error' => 'Claim ID is required']);
    }
    
    $checkQuery = $mainConn->prepare("
        SELECT status FROM claims 
        WHERE claim_id = ? AND employee_id = ?
    ");
    $checkQuery->bind_param("ss", $claimId, $employeeIdFromPost);
    $checkQuery->execute();
    $checkResult = $checkQuery->get_result()->fetch_assoc();
    
    if (!$checkResult) {
        sendJsonResponse(['success' => false, 'error' => 'Claim not found or access denied']);
    }
    
    if (in_array($checkResult['status'], ['Cancelled', 'Paid'])) {
        sendJsonResponse(['success' => false, 'error' => 'Cannot add attachments to ' . $checkResult['status'] . ' claims']);
    }
    
    if (!isset($_FILES['attachment']) || $_FILES['attachment']['error'] !== UPLOAD_ERR_OK) {
        $errorCode = $_FILES['attachment']['error'] ?? 'UPLOAD_ERR_NO_FILE';
        sendJsonResponse(['success' => false, 'error' => 'File upload failed. Error code: ' . $errorCode]);
    }
    
    $uploadDir = __DIR__ . '/../claims/uploads/';
    
    if (!is_dir($uploadDir)) {
        if (!mkdir($uploadDir, 0777, true)) {
            sendJsonResponse(['success' => false, 'error' => 'Failed to create upload directory']);
        }
    }
    
    if (!is_writable($uploadDir)) {
        sendJsonResponse(['success' => false, 'error' => 'Upload directory is not writable']);
    }
    
    $filename = basename($_FILES['attachment']['name']);
    $fileSize = $_FILES['attachment']['size'];
    $fileType = $_FILES['attachment']['type'];
    $fileTmpName = $_FILES['attachment']['tmp_name'];
    
    $maxFileSize = 10 * 1024 * 1024;
    if ($fileSize > $maxFileSize) {
        sendJsonResponse(['success' => false, 'error' => 'File is too large. Maximum size is 10MB']);
    }
    
    $allowedTypes = [
        'image/jpeg', 'image/jpg', 'image/png', 'image/gif', 
        'application/pdf', 'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
    ];
    $allowedExt = ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx'];
    
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    
    if (!in_array($fileType, $allowedTypes) || !in_array($ext, $allowedExt)) {
        sendJsonResponse(['success' => false, 'error' => 'Invalid file type']);
    }
    
    $newFileName = 'claim_' . uniqid() . '_' . time() . '.' . $ext;
    $targetFile = $uploadDir . $newFileName;
    
    if (move_uploaded_file($fileTmpName, $targetFile)) {
        $attachmentId = generateUniqueId('att_');
        $relativePath = 'claims/uploads/' . $newFileName;
        
        $stmt = $mainConn->prepare("
            INSERT INTO claim_attachments 
            (attachment_id, claim_id, file_name, file_type, file_size, description, file_path, added_by) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("ssssisss", $attachmentId, $claimId, $filename, $fileType, $fileSize, $description, $relativePath, $employeeIdFromPost);
        
        if ($stmt->execute()) {
            sendJsonResponse([
                'success' => true,
                'message' => 'Attachment added successfully',
                'attachment_id' => $attachmentId,
                'file_name' => $filename,
                'file_url' => $baseUrl . '/' . $relativePath
            ]);
        } else {
            unlink($targetFile);
            sendJsonResponse(['success' => false, 'error' => 'Database error: ' . $mainConn->error]);
        }
    } else {
        sendJsonResponse(['success' => false, 'error' => 'Failed to save file']);
    }
}

/**
 * Remove Claim Attachment
 */
function removeClaimAttachment() {
    global $mainConn, $employeeId;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'error' => 'Invalid request method']);
    }
    
    $data = getRequestData();
    
    $claimId = $data['claim_id'] ?? null;
    $attachmentId = $data['attachment_id'] ?? null;
    
    if (!$claimId || !$attachmentId) {
        sendJsonResponse(['success' => false, 'error' => 'Claim ID and Attachment ID are required']);
    }
    
    $checkQuery = $mainConn->prepare("
        SELECT ca.file_path, c.status 
        FROM claim_attachments ca
        JOIN claims c ON ca.claim_id = c.claim_id
        WHERE ca.attachment_id = ? AND ca.claim_id = ? AND c.employee_id = ?
    ");
    $checkQuery->bind_param("sss", $attachmentId, $claimId, $employeeId);
    $checkQuery->execute();
    $checkResult = $checkQuery->get_result()->fetch_assoc();
    
    if (!$checkResult) {
        sendJsonResponse(['success' => false, 'error' => 'Attachment not found or access denied']);
    }
    
    if ($checkResult['status'] !== 'Initiated') {
        sendJsonResponse(['success' => false, 'error' => 'Attachments can only be removed from Initiated claims']);
    }
    
    $stmt = $mainConn->prepare("
        DELETE FROM claim_attachments 
        WHERE attachment_id = ? AND claim_id = ?
    ");
    $stmt->bind_param("ss", $attachmentId, $claimId);
    
    if ($stmt->execute() && $stmt->affected_rows > 0) {
        $filePath = __DIR__ . '/../' . $checkResult['file_path'];
        if (file_exists($filePath)) {
            unlink($filePath);
        }
        
        sendJsonResponse(['success' => true, 'message' => 'Attachment removed successfully']);
    } else {
        sendJsonResponse(['success' => false, 'error' => 'Failed to remove attachment']);
    }
}

/**
 * Add Claim Comment
 */
function addClaimComment() {
    global $mainConn, $employeeId;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'error' => 'Invalid request method']);
    }
    
    $data = getRequestData();
    
    $claimId = $data['claim_id'] ?? null;
    $commentText = trim($data['comment_text'] ?? '');
    
    if (!$claimId || empty($commentText)) {
        sendJsonResponse(['success' => false, 'error' => 'Claim ID and comment text are required']);
    }
    
    $checkQuery = $mainConn->prepare("
        SELECT claim_id FROM claims 
        WHERE claim_id = ? AND (employee_id = ? OR status IN ('Submitted', 'Approved', 'Rejected'))
    ");
    $checkQuery->bind_param("ss", $claimId, $employeeId);
    $checkQuery->execute();
    $checkResult = $checkQuery->get_result()->fetch_assoc();
    
    if (!$checkResult) {
        sendJsonResponse(['success' => false, 'error' => 'Claim not found or access denied']);
    }
    
    $commentId = generateUniqueId('com_');
    
    $stmt = $mainConn->prepare("
        INSERT INTO claim_comments 
        (comment_id, claim_id, employee_id, comment_text) 
        VALUES (?, ?, ?, ?)
    ");
    $stmt->bind_param("ssss", $commentId, $claimId, $employeeId, $commentText);
    
    if ($stmt->execute()) {
        sendJsonResponse(['success' => true, 'message' => 'Comment added successfully', 'comment_id' => $commentId]);
    } else {
        sendJsonResponse(['success' => false, 'error' => 'Database error: ' . $mainConn->error]);
    }
}

// ==================== TIMESHEET MANAGEMENT FUNCTIONS ====================

/**
 * Get Timesheets
 */
function getTimesheets() {
    global $mainConn, $empConn, $userId, $year, $month;
    global $role, $employeeId, $userDepartmentId, $isSupervisor;
    
    $filterStatus = $_GET['status'] ?? '';
    $filterDept = $_GET['department'] ?? '';
    $filterPos = $_GET['position'] ?? '';
    $filterEmployee = $_GET['employee'] ?? '';
    $filterStartDate = $_GET['start_date'] ?? '';
    $filterEndDate = $_GET['end_date'] ?? '';
    
    $filters = [];
    
    if ($role === 'Employee') {
        $filters[] = "t.user_id = '" . $mainConn->real_escape_string($userId) . "'";
    } elseif ($role === 'Manager' && $userDepartmentId) {
        $filters[] = "e.department_id = '" . $mainConn->real_escape_string($userDepartmentId) . "'";
    }
    
    if (!empty($filterStatus)) {
        $filters[] = "t.status = '" . $mainConn->real_escape_string($filterStatus) . "'";
    }
    
    if (!empty($filterDept)) {
        $filters[] = "e.department_id = '" . $mainConn->real_escape_string($filterDept) . "'";
    }
    
    if (!empty($filterPos)) {
        $filters[] = "e.position_id = '" . $mainConn->real_escape_string($filterPos) . "'";
    }
    
    if (!empty($filterEmployee)) {
        $filters[] = "e.employee_id = '" . $mainConn->real_escape_string($filterEmployee) . "'";
    }
    
    if (!empty($filterStartDate) && !empty($filterEndDate)) {
        $filters[] = "t.period_start BETWEEN '" . $mainConn->real_escape_string($filterStartDate) . "' AND '" . $mainConn->real_escape_string($filterEndDate) . "'";
    }
    
    if ($year && $month) {
        $monthStart = date('Y-m-01', strtotime("$year-$month-01"));
        $monthEnd = date('Y-m-t', strtotime($monthStart));
        $filters[] = "t.period_start BETWEEN '$monthStart' AND '$monthEnd'";
    }
    
    $where = !empty($filters) ? "WHERE " . implode(" AND ", $filters) : "";
    
    $sql = "
    SELECT 
        t.*, 
        CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
        e.employee_id,
        d.name AS department_name,
        e.department_id,
        p.title AS position_title,
        e.position_id,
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
        sendJsonResponse(['success' => false, 'error' => 'Database query failed: ' . $mainConn->error]);
    }
    
    $timesheets = [];
    $totalWorkedHours = 0;
    $pendingCount = 0;
    $approvedCount = 0;
    $rejectedCount = 0;
    
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $totalHours = floatval($row['total_hours']);
            $totalWorkedHours += $totalHours;
            
            if ($row['status'] === 'Pending') $pendingCount++;
            elseif ($row['status'] === 'Approved') $approvedCount++;
            elseif ($row['status'] === 'Rejected') $rejectedCount++;
            
            $timesheets[] = [
                'timesheet_id' => $row['timesheet_id'],
                'period_start' => $row['period_start'],
                'period_end' => $row['period_end'],
                'total_hours' => formatHours($totalHours),
                'raw_total_hours' => $row['total_hours'],
                'overtime_hours' => formatHours(floatval($row['overtime_hours'])),
                'undertime_hours' => formatHours(floatval($row['undertime_hours'])),
                'break_hours' => formatHours(floatval($row['break_hours'])),
                'status' => $row['status'],
                'remarks' => $row['remarks'] ?? 'No Remarks',
                'employee_name' => $row['employee_name'],
                'employee_id' => $row['employee_id'],
                'department_name' => $row['department_name'] ?? 'N/A',
                'department_id' => $row['department_id'] ?? '',
                'position_title' => $row['position_title'] ?? 'N/A',
                'shift_code' => $row['shift_code'] ?? 'Off',
                'can_edit' => $isSupervisor && !in_array($row['status'], ['Approved', 'Rejected'])
            ];
        }
    }
    
    $totalHrs = floor($totalWorkedHours);
    $totalMins = round(($totalWorkedHours - $totalHrs) * 60);
    
    sendJsonResponse([
        'success' => true,
        'role' => $role,
        'can_edit' => $isSupervisor,
        'timesheets' => $timesheets,
        'stats' => [
            'total_hours' => $totalHrs . ' hrs ' . $totalMins . ' mins',
            'total_count' => count($timesheets),
            'pending_count' => $pendingCount,
            'approved_count' => $approvedCount,
            'rejected_count' => $rejectedCount
        ],
        'employee' => [
            'employee_id' => $employeeId,
            'fullname' => $employee['first_name'] . ' ' . $employee['last_name']
        ]
    ]);
}

/**
 * Approve Timesheet
 */
function approveTimesheet() {
    global $mainConn, $empConn, $userId, $role, $employeeId, $userDepartmentId, $isSupervisor;
    
    if (!$isSupervisor) {
        sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
    }
    
    $timesheetId = $_POST['timesheet_id'] ?? $_GET['timesheet_id'] ?? null;
    $remarks = $_POST['remarks'] ?? $_GET['remarks'] ?? '';
    
    if (!$timesheetId) {
        sendJsonResponse(['success' => false, 'error' => 'Timesheet ID required']);
    }
    
    $checkSql = "
        SELECT t.*, e.department_id, e.employee_id
        FROM timesheet t
        JOIN hr3_employeedbhr3.employees e ON t.user_id = e.user_id
        WHERE t.timesheet_id = '" . $mainConn->real_escape_string($timesheetId) . "'
    ";
    
    $checkResult = $mainConn->query($checkSql);
    if (!$checkResult || $checkResult->num_rows === 0) {
        sendJsonResponse(['success' => false, 'error' => 'Timesheet not found']);
    }
    
    $timesheet = $checkResult->fetch_assoc();
    
    if (in_array($timesheet['status'], ['Approved', 'Rejected'])) {
        sendJsonResponse(['success' => false, 'error' => 'Timesheet already finalized']);
    }
    
    if ($role === 'Manager' && $timesheet['department_id'] != $userDepartmentId) {
        sendJsonResponse(['success' => false, 'error' => 'You can only approve timesheets from your department']);
    }
    
    $approverQuery = $empConn->query("
        SELECT CONCAT(first_name, ' ', last_name) AS fullname
        FROM employees
        WHERE user_id = '$userId'
        LIMIT 1
    ");
    $approver = $approverQuery->fetch_assoc();
    $approverName = $approver['fullname'] ?? 'Unknown User';
    
    $currentRemarks = $timesheet['remarks'] ?? '';
    $approvalNote = "Approved by $approverName on " . date('Y-m-d H:i:s');
    
    if (!empty($remarks)) {
        $newRemarks = $remarks . " | " . $approvalNote;
    } else if (!empty($currentRemarks)) {
        $newRemarks = $currentRemarks . " | " . $approvalNote;
    } else {
        $newRemarks = $approvalNote;
    }
    
    $stmt = $mainConn->prepare("UPDATE timesheet SET status = ?, remarks = ?, updated_at = NOW() WHERE timesheet_id = ?");
    $newStatus = 'Approved';
    $changing = hr3_timesheets_changing([$timesheetId], $newStatus);
    $stmt->bind_param('sss', $newStatus, $newRemarks, $timesheetId);
    
    if ($stmt->execute()) {
        hr3_timesheets_decided($changing, $userId); // tell the employee
        sendJsonResponse([
            'success' => true,
            'message' => 'Timesheet approved successfully',
            'new_status' => 'Approved'
        ]);
    } else {
        sendJsonResponse(['success' => false, 'error' => 'Database error: ' . $stmt->error]);
    }
    
    $stmt->close();
}

/**
 * Reject Timesheet
 */
function rejectTimesheet() {
    global $mainConn, $empConn, $userId, $role, $employeeId, $userDepartmentId, $isSupervisor;
    
    if (!$isSupervisor) {
        sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
    }
    
    $timesheetId = $_POST['timesheet_id'] ?? $_GET['timesheet_id'] ?? null;
    $remarks = $_POST['remarks'] ?? $_GET['remarks'] ?? '';
    
    if (!$timesheetId) {
        sendJsonResponse(['success' => false, 'error' => 'Timesheet ID required']);
    }
    
    $checkSql = "
        SELECT t.*, e.department_id, e.employee_id
        FROM timesheet t
        JOIN hr3_employeedbhr3.employees e ON t.user_id = e.user_id
        WHERE t.timesheet_id = '" . $mainConn->real_escape_string($timesheetId) . "'
    ";
    
    $checkResult = $mainConn->query($checkSql);
    if (!$checkResult || $checkResult->num_rows === 0) {
        sendJsonResponse(['success' => false, 'error' => 'Timesheet not found']);
    }
    
    $timesheet = $checkResult->fetch_assoc();
    
    if (in_array($timesheet['status'], ['Approved', 'Rejected'])) {
        sendJsonResponse(['success' => false, 'error' => 'Timesheet already finalized']);
    }
    
    if ($role === 'Manager' && $timesheet['department_id'] != $userDepartmentId) {
        sendJsonResponse(['success' => false, 'error' => 'You can only reject timesheets from your department']);
    }
    
    $rejecterQuery = $empConn->query("
        SELECT CONCAT(first_name, ' ', last_name) AS fullname
        FROM employees
        WHERE user_id = '$userId'
        LIMIT 1
    ");
    $rejecter = $rejecterQuery->fetch_assoc();
    $rejecterName = $rejecter['fullname'] ?? 'Unknown User';
    
    $currentRemarks = $timesheet['remarks'] ?? '';
    $rejectionNote = "Rejected by $rejecterName on " . date('Y-m-d H:i:s');
    
    if (!empty($remarks)) {
        $newRemarks = $remarks . " | " . $rejectionNote;
    } else if (!empty($currentRemarks)) {
        $newRemarks = $currentRemarks . " | " . $rejectionNote;
    } else {
        $newRemarks = $rejectionNote;
    }
    
    $stmt = $mainConn->prepare("UPDATE timesheet SET status = ?, remarks = ?, updated_at = NOW() WHERE timesheet_id = ?");
    $newStatus = 'Rejected';
    $changing = hr3_timesheets_changing([$timesheetId], $newStatus);
    $stmt->bind_param('sss', $newStatus, $newRemarks, $timesheetId);
    
    if ($stmt->execute()) {
        hr3_timesheets_decided($changing, $userId, $remarks); // tell the employee, with the reason
        sendJsonResponse([
            'success' => true,
            'message' => 'Timesheet rejected successfully',
            'new_status' => 'Rejected'
        ]);
    } else {
        sendJsonResponse(['success' => false, 'error' => 'Database error: ' . $stmt->error]);
    }
    
    $stmt->close();
}

/**
 * Bulk Timesheet Action
 */
function bulkTimesheetAction() {
    global $mainConn, $empConn, $userId, $role, $employeeId, $userDepartmentId, $isSupervisor;
    
    if (!$isSupervisor) {
        sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
    }
    
    $bulkAction = $_POST['bulk_action'] ?? $_GET['bulk_action'] ?? '';
    $timesheetIds = $_POST['timesheet_ids'] ?? $_GET['timesheet_ids'] ?? [];
    $remarks = $_POST['remarks'] ?? $_GET['remarks'] ?? '';
    
    if (!in_array($bulkAction, ['Approved', 'Rejected'])) {
        sendJsonResponse(['success' => false, 'error' => 'Invalid action']);
    }
    
    if (empty($timesheetIds)) {
        sendJsonResponse(['success' => false, 'error' => 'No timesheets selected']);
    }
    
    $userQuery = $empConn->query("
        SELECT CONCAT(first_name, ' ', last_name) AS fullname
        FROM employees
        WHERE user_id = '$userId'
        LIMIT 1
    ");
    $user = $userQuery->fetch_assoc();
    $userName = $user['fullname'] ?? 'Unknown User';
    $actionNote = $bulkAction . " by $userName on " . date('Y-m-d H:i:s');
    
    if (is_string($timesheetIds)) {
        $timesheetIds = explode(',', $timesheetIds);
    }
    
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
            sendJsonResponse(['success' => false, 'error' => 'Cannot process timesheets from other departments']);
        }
    }
    
    $escapedIds = array_map(function($id) use ($mainConn) {
        return "'" . $mainConn->real_escape_string($id) . "'";
    }, $timesheetIds);
    $idsList = implode(',', $escapedIds);
    
    if (!empty($remarks)) {
        $newRemarks = "CONCAT(COALESCE(remarks, ''), ' | ', '" . $mainConn->real_escape_string($remarks . " | " . $actionNote) . "')";
    } else {
        $newRemarks = "CONCAT(COALESCE(remarks, ''), ' | ', '" . $mainConn->real_escape_string($actionNote) . "')";
    }
    
    $changing = hr3_timesheets_changing($timesheetIds, $bulkAction, true); // the update changes only pending ones
    $updateSql = "UPDATE timesheet SET status = '$bulkAction', remarks = $newRemarks, updated_at = NOW() WHERE timesheet_id IN ($idsList) AND status NOT IN ('Approved', 'Rejected')";
    
    if ($mainConn->query($updateSql)) {
        hr3_timesheets_decided($changing, $userId, $bulkAction === 'Rejected' ? $remarks : null); // one message per employee
        $affectedRows = $mainConn->affected_rows;
        sendJsonResponse(['success' => true, 'message' => "$affectedRows timesheet(s) $bulkAction successfully"]);
    } else {
        sendJsonResponse(['success' => false, 'error' => 'Database error: ' . $mainConn->error]);
    }
}

// ==================== PROFILE MANAGEMENT FUNCTIONS ====================

/**
 * Get Profile
 */
function getProfile() {
    global $mainConn, $empConn, $userId, $employee, $role, $baseUrl, $uploadBasePath;
    
    $userQuery = $mainConn->prepare("
        SELECT 
            user_id,
            username,
            email,
            reference_image,
            face_token,
            is_active,
            is_system,
            last_login,
            created_at,
            is_verified,
            consent_accepted_at,
            two_factor_enabled,
            failed_login_attempts,
            last_failed_login
        FROM users 
        WHERE user_id = ?
    ");
    $userQuery->bind_param("s", $userId);
    $userQuery->execute();
    $userData = $userQuery->get_result()->fetch_assoc();
    $userQuery->close();
    
    if (!$userData) {
        sendJsonResponse(['success' => false, 'error' => 'User not found']);
    }
    
    $profileImageUrl = getImageUrl($userData['reference_image']);
    
    $response = [
        'success' => true,
        'user' => [
            'user_id' => $userData['user_id'],
            'username' => $userData['username'],
            'email' => $userData['email'],
            'profile_image' => [
                'path' => $userData['reference_image'],
                'url' => $profileImageUrl,
                'exists' => file_exists($uploadBasePath . ($userData['reference_image'] ?: ''))
            ],
            'face_token' => $userData['face_token'],
            'is_active' => (bool)$userData['is_active'],
            'is_system_user' => (bool)$userData['is_system'],
            'last_login' => $userData['last_login'],
            'account_created' => $userData['created_at'],
            'is_verified' => (bool)$userData['is_verified'],
            'two_factor_enabled' => (bool)$userData['two_factor_enabled']
        ],
        'employee' => null,
        'employment_details' => null,
        'summary' => [
            'has_employee_record' => true,
            'is_active_employee' => $employee['status'] == 1,
            'is_currently_employed' => true,
            'has_profile_image' => !empty($userData['reference_image'])
        ]
    ];
    
    $fullName = trim($employee['first_name'] . ' ' . 
                   ($employee['middle_name'] ? $employee['middle_name'] . ' ' : '') . 
                   $employee['last_name']);
    
    $displayName = $employee['preferred_name'] ?: $employee['first_name'];
    
    $response['employee'] = [
        'employee_id' => $employee['employee_id'],
        'employee_code' => $employee['employee_code'],
        'first_name' => $employee['first_name'],
        'middle_name' => $employee['middle_name'],
        'last_name' => $employee['last_name'],
        'preferred_name' => $employee['preferred_name'],
        'full_name' => $fullName,
        'display_name' => $displayName,
        'date_of_birth' => $employee['dob'],
        'gender' => $employee['gender'],
        'personal_email' => $employee['personal_email'],
        'phone' => $employee['phone'],
        'contact_info' => [
            'email' => $employee['personal_email'] ?: $userData['email'],
            'phone' => $employee['phone'],
            'work_email' => $userData['email']
        ]
    ];
    
    $response['employment_details'] = [
        'hire_date' => $employee['hire_date'],
        'end_date' => $employee['end_date'],
        'status' => (int)$employee['status'],
        'status_text' => $employee['status'] == 1 ? 'Active' : 'Inactive',
        'department' => [
            'department_id' => $employee['department_id'],
            'name' => $employee['department_name']
        ],
        'position' => [
            'position_id' => $employee['position_id'],
            'title' => $employee['position_title']
        ]
    ];
    
    if ($employee['dob']) {
        $dob = new DateTime($employee['dob']);
        $today = new DateTime();
        $age = $dob->diff($today)->y;
        $response['employee']['age'] = $age;
    }
    
    if ($employee['hire_date']) {
        $hireDate = new DateTime($employee['hire_date']);
        $today = new DateTime();
        $tenure = $hireDate->diff($today);
        
        $response['employment_details']['tenure'] = [
            'years' => $tenure->y,
            'months' => $tenure->m,
            'formatted' => $tenure->y . ' years, ' . $tenure->m . ' months'
        ];
    }
    
    sendJsonResponse($response);
}

// ==================== FILTERS & STATS FUNCTIONS ====================

/**
 * Get Filter Data
 */
function getFilterData() {
    global $mainConn, $empConn, $role, $userDepartmentId;
    
    $response = [
        'success' => true,
        'role' => $role,
        'filters' => []
    ];
    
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
    
    $posSql = "";
    if ($role === 'Admin') {
        $posSql = "SELECT position_id, title FROM hr3_employeedbhr3.positions";
    } else if ($role === 'Manager' && $userDepartmentId) {
        $posSql = "
            SELECT DISTINCT p.position_id, p.title
            FROM hr3_employeedbhr3.positions p
            JOIN hr3_employeedbhr3.employees e ON e.position_id = p.position_id
            WHERE e.department_id = '" . $empConn->real_escape_string($userDepartmentId) . "'
        ";
    }
    
    if (!empty($posSql)) {
        $posResult = $empConn->query($posSql);
        $positions = [];
        while ($row = $posResult->fetch_assoc()) {
            $positions[] = $row;
        }
        $response['filters']['positions'] = $positions;
    } else {
        $response['filters']['positions'] = [];
    }
    
    $response['filters']['statuses'] = [
        ['value' => '', 'label' => 'All'],
        ['value' => 'Pending', 'label' => 'Pending'],
        ['value' => 'Approved', 'label' => 'Approved'],
        ['value' => 'Rejected', 'label' => 'Rejected'],
        ['value' => 'Cancelled', 'label' => 'Cancelled'],
        ['value' => 'Paid', 'label' => 'Paid']
    ];
    
    sendJsonResponse($response);
}

/**
 * Get Departments
 */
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
    
    sendJsonResponse(['success' => true, 'departments' => $departments]);
}

/**
 * Get Positions
 */
function getPositions() {
    global $empConn, $role, $userDepartmentId;
    
    $deptId = $_GET['department_id'] ?? $_POST['department_id'] ?? '';
    
    if ($role === 'Admin') {
        if (!empty($deptId)) {
            $posSql = "
                SELECT DISTINCT p.position_id, p.title
                FROM hr3_employeedbhr3.positions p
                JOIN hr3_employeedbhr3.employees e ON e.position_id = p.position_id
                WHERE e.department_id = '" . $empConn->real_escape_string($deptId) . "'
            ";
        } else {
            $posSql = "SELECT position_id, title FROM hr3_employeedbhr3.positions";
        }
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
    
    sendJsonResponse(['success' => true, 'positions' => $positions]);
}

/**
 * Get Employees
 */
function getEmployees() {
    global $empConn, $role, $userDepartmentId;
    
    $deptId = $_GET['department_id'] ?? $_POST['department_id'] ?? '';
    $positionId = $_GET['position_id'] ?? $_POST['position_id'] ?? '';
    
    $empQuery = "
        SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name
        FROM employees
        WHERE 1=1
    ";
    
    if (!empty($deptId)) {
        $empQuery .= " AND department_id = '" . $empConn->real_escape_string($deptId) . "'";
    } else if ($role === 'Manager' && $userDepartmentId) {
        $empQuery .= " AND department_id = '" . $empConn->real_escape_string($userDepartmentId) . "'";
    }
    
    if (!empty($positionId)) {
        $empQuery .= " AND position_id = '" . $empConn->real_escape_string($positionId) . "'";
    }
    
    $empQuery .= " ORDER BY first_name, last_name";
    
    $empResult = $empConn->query($empQuery);
    $employees = [];
    while ($row = $empResult->fetch_assoc()) {
        $employees[] = $row;
    }
    
    sendJsonResponse(['success' => true, 'employees' => $employees]);
}

/**
 * Get All Stats
 */
function getAllStats() {
    global $mainConn, $empConn, $employeeId, $role, $userDepartmentId;
    
    $stats = [];
    
    // Leave stats
    if ($role === 'Employee') {
        $leaveQuery = $mainConn->prepare("
            SELECT 
                COUNT(*) as total_requests,
                SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending_count,
                SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END) as approved_count,
                SUM(CASE WHEN status = 'Rejected' THEN 1 ELSE 0 END) as rejected_count
            FROM leave_requests
            WHERE employee_id = ?
        ");
        $leaveQuery->bind_param("s", $employeeId);
        $leaveQuery->execute();
        $stats['leave'] = $leaveQuery->get_result()->fetch_assoc();
    } else {
        $deptFilter = ($role === 'Manager' && $userDepartmentId) 
            ? " AND e.department_id = '" . $empConn->real_escape_string($userDepartmentId) . "'" 
            : "";
        
        $leaveQuery = $mainConn->query("
            SELECT 
                COUNT(*) as total_requests,
                SUM(CASE WHEN lr.status = 'Pending' THEN 1 ELSE 0 END) as pending_count,
                SUM(CASE WHEN lr.status = 'Approved' THEN 1 ELSE 0 END) as approved_count,
                SUM(CASE WHEN lr.status = 'Rejected' THEN 1 ELSE 0 END) as rejected_count
            FROM leave_requests lr
            JOIN hr3_employeedbhr3.employees e ON lr.employee_id = e.employee_id
            WHERE 1=1 $deptFilter
        ");
        $stats['leave'] = $leaveQuery->fetch_assoc();
    }
    
    // Shift stats
    $today = date('Y-m-d');
    if ($role === 'Employee') {
        $shiftQuery = $mainConn->prepare("
            SELECT COUNT(*) as scheduled_today
            FROM employee_schedules
            WHERE employee_id = ? AND work_date = ?
        ");
        $shiftQuery->bind_param("ss", $employeeId, $today);
        $shiftQuery->execute();
        $stats['shift'] = $shiftQuery->get_result()->fetch_assoc();
    } else {
        $deptFilter = ($role === 'Manager' && $userDepartmentId) 
            ? " AND e.department_id = '" . $empConn->real_escape_string($userDepartmentId) . "'" 
            : "";
        
        $shiftQuery = $mainConn->query("
            SELECT COUNT(DISTINCT es.employee_id) as scheduled_today
            FROM employee_schedules es
            JOIN hr3_employeedbhr3.employees e ON es.employee_id = e.employee_id
            WHERE es.work_date = '$today' $deptFilter
        ");
        $stats['shift'] = $shiftQuery->fetch_assoc();
    }
    
    // Claims stats
    if ($role === 'Employee') {
        $claimQuery = $mainConn->prepare("
            SELECT 
                COUNT(*) as total_claims,
                SUM(CASE WHEN status = 'Submitted' THEN 1 ELSE 0 END) as pending_count,
                SUM(CASE WHEN status = 'Approved' THEN 1 ELSE 0 END) as approved_count,
                SUM(CASE WHEN status = 'Paid' THEN 1 ELSE 0 END) as paid_count
            FROM claims
            WHERE employee_id = ?
        ");
        $claimQuery->bind_param("s", $employeeId);
        $claimQuery->execute();
        $stats['claim'] = $claimQuery->get_result()->fetch_assoc();
    } else {
        $deptFilter = ($role === 'Manager' && $userDepartmentId) 
            ? " AND e.department_id = '" . $empConn->real_escape_string($userDepartmentId) . "'" 
            : "";
        
        $claimQuery = $mainConn->query("
            SELECT 
                COUNT(*) as total_claims,
                SUM(CASE WHEN c.status = 'Submitted' THEN 1 ELSE 0 END) as pending_count,
                SUM(CASE WHEN c.status = 'Approved' THEN 1 ELSE 0 END) as approved_count,
                SUM(CASE WHEN c.status = 'Paid' THEN 1 ELSE 0 END) as paid_count
            FROM claims c
            JOIN hr3_employeedbhr3.employees e ON c.employee_id = e.employee_id
            WHERE 1=1 $deptFilter
        ");
        $stats['claim'] = $claimQuery->fetch_assoc();
    }
    
    sendJsonResponse(['success' => true, 'stats' => $stats]);
}

/**
 * Get Department Employees
 */
function getDepartmentEmployees() {
    global $empConn, $role, $userDepartmentId;
    
    $deptId = $_GET['department_id'] ?? $userDepartmentId;
    
    if ($role === 'Manager' && $deptId != $userDepartmentId) {
        $deptId = $userDepartmentId;
    }
    
    $query = "
        SELECT 
            e.employee_id,
            CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
            e.user_id,
            e.department_id,
            d.name AS department_name,
            e.gender,
            e.position_id,
            p.title AS position_title
        FROM employees e
        LEFT JOIN departments d ON e.department_id = d.department_id
        LEFT JOIN positions p ON e.position_id = p.position_id
        WHERE e.status = 1
    ";
    
    if (!empty($deptId) && $deptId !== 'all') {
        $query .= " AND e.department_id = '" . $empConn->real_escape_string($deptId) . "'";
    }
    
    $query .= " ORDER BY e.first_name, e.last_name";
    
    $result = $empConn->query($query);
    $employees = [];
    
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $employees[] = $row;
        }
    }
    
    sendJsonResponse(['success' => true, 'department_id' => $deptId, 'employees' => $employees]);
}

// Close connections at the end
$mainConn->close();
$empConn->close();
?>
