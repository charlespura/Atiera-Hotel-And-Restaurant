<?php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Include mobile heartbeat file
require_once '../config/mobile_heartbeat.php';

// Update heartbeat for this mobile API endpoint with PHP filename
updateMobileApiHeartbeat('Mobile Leave API', 'success', null, 'mobile_leaveApi.php');

// --------------------
// Include databases
// --------------------
include __DIR__ . '/../dbconnection/dbEmployee.php'; // Employee DB
$empConn = $conn;

include __DIR__ . '/../dbconnection/mainDb.php';     // Main DB for leaves
$mainConn = $conn;

// --------------------
// Get user_id from request
// --------------------
$userId = $_GET['user_id'] ?? $_POST['user_id'] ?? null;
$action = $_GET['action'] ?? $_POST['action'] ?? 'view_balance';

if (!$userId) {
    echo json_encode(['success' => false, 'error' => 'User ID is required']);
    exit();
}

// --------------------
// Fetch employee info
// --------------------
$empQuery = $empConn->prepare("
    SELECT employee_id, CONCAT(first_name,' ',last_name) AS fullname, 
           gender, department_id
    FROM employees
    WHERE user_id = ?
");
$empQuery->bind_param("s", $userId);
$empQuery->execute();
$result = $empQuery->get_result();
$employee = $result->fetch_assoc();

if (!$employee) {
    echo json_encode(['success' => false, 'error' => 'Employee not found']);
    exit();
}

$employeeId = $employee['employee_id'];
$employeeGender = $employee['gender'] ?? 'Both';
$userDepartmentId = $employee['department_id'] ?? null;

// --------------------
// Get user role
// --------------------
$roleQuery = $mainConn->query("
    SELECT r.name AS role_name
    FROM user_roles ur
    LEFT JOIN roles r ON ur.role_id = r.role_id
    WHERE ur.user_id = '$userId'
    LIMIT 1
");

$roleData = $roleQuery->fetch_assoc();
$role = $roleData['role_name'] ?? 'Employee';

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

// --------------------
// API Action Router
// --------------------
switch ($action) {
    // User role info
    case 'get_user_role':
        echo json_encode([
            'success' => true,
            'role' => $role,
            'user_id' => $userId,
            'employee_id' => $employeeId,
            'department_id' => $userDepartmentId,
            'is_admin' => $isAdmin,
            'is_manager' => $isManager,
            'is_employee' => $isEmployee
        ]);
        break;
    
    // Employee actions
    case 'view_balance':
        viewLeaveBalance($mainConn, $employeeId, $employeeGender);
        break;
    
    case 'submit_request':
        submitLeaveRequest($mainConn, $employeeId, $employee);
        break;
    
    case 'view_requests':
        viewLeaveRequests($mainConn, $empConn, $employeeId, $role, $userDepartmentId, $isSupervisor, $employee);
        break;
    
    case 'leave_types':
        getLeaveTypes($mainConn, $employeeGender, $employeeId);
        break;
    
    case 'cancel_request':
        cancelLeaveRequest($mainConn, $empConn, $employeeId, $role, $userDepartmentId);
        break;
    
    // Admin/Manager actions
    case 'approve_request':
        if (!$isSupervisor) {
            echo json_encode(['success' => false, 'error' => 'Permission denied']);
            break;
        }
        approveLeaveRequest($mainConn, $empConn, $employeeId, $role, $userDepartmentId, $userId);
        break;
    
    case 'reject_request':
        if (!$isSupervisor) {
            echo json_encode(['success' => false, 'error' => 'Permission denied']);
            break;
        }
        rejectLeaveRequest($mainConn, $empConn, $employeeId, $role, $userDepartmentId, $userId);
        break;
    
    case 'bulk_action':
        if (!$isSupervisor) {
            echo json_encode(['success' => false, 'error' => 'Permission denied']);
            break;
        }
        bulkLeaveAction($mainConn, $empConn, $employeeId, $role, $userDepartmentId, $userId);
        break;
    
    case 'assign_leave':
        if (!$isSupervisor) {
            echo json_encode(['success' => false, 'error' => 'Permission denied']);
            break;
        }
        assignLeave($mainConn, $empConn, $role, $userDepartmentId, $userId);
        break;
    
    case 'assign_balance':
        if (!$isSupervisor) {
            echo json_encode(['success' => false, 'error' => 'Permission denied']);
            break;
        }
        assignLeaveBalance($mainConn, $empConn, $role, $userDepartmentId);
        break;
    
    case 'view_all_balances':
        if (!$isSupervisor) {
            echo json_encode(['success' => false, 'error' => 'Permission denied']);
            break;
        }
        viewAllLeaveBalances($mainConn, $empConn, $role, $userDepartmentId);
        break;
    
    case 'update_balance':
        if (!$isSupervisor) {
            echo json_encode(['success' => false, 'error' => 'Permission denied']);
            break;
        }
        updateLeaveBalance($mainConn, $role);
        break;
    
    case 'delete_balance':
        if (!$isSupervisor) {
            echo json_encode(['success' => false, 'error' => 'Permission denied']);
            break;
        }
        deleteLeaveBalance($mainConn, $role);
        break;
    
    // Filter data for supervisors
    case 'get_filters':
        if (!$isSupervisor) {
            echo json_encode(['success' => false, 'error' => 'Permission denied']);
            break;
        }
        getLeaveFilterData($mainConn, $empConn, $role, $userDepartmentId);
        break;
    
    case 'get_departments':
        getDepartments($empConn, $role, $userDepartmentId);
        break;
    
    case 'get_employees':
        if (!$isSupervisor) {
            echo json_encode(['success' => false, 'error' => 'Permission denied']);
            break;
        }
        getEmployeesForLeave($empConn, $role, $userDepartmentId);
        break;
    
    case 'get_stats':
        getLeaveStats($mainConn, $empConn, $role, $userDepartmentId, $employeeId);
        break;
    
    case 'download_attachment':
        downloadAttachment($mainConn, $empConn, $employeeId, $role, $userDepartmentId);
        break;
    
    // Department filter for managers
    case 'get_department_employees':
        if (!$isSupervisor) {
            echo json_encode(['success' => false, 'error' => 'Permission denied']);
            break;
        }
        getDepartmentEmployees($empConn, $role, $userDepartmentId);
        break;
    
    default:
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
        break;
}

// ==================== EMPLOYEE FUNCTIONS ====================

/**
 * View Leave Balance for Employee
 */
function viewLeaveBalance($conn, $employeeId, $employeeGender) {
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
    
    $query = $conn->prepare("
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
    $query->bind_param("ss", $employeeId, $employeeGender);
    $query->execute();
    $result = $query->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $response['leave_balance'][] = [
            'leave_type_id' => $row['leave_type_id'],
            'leave_name' => $row['leave_name'],
            'description' => $row['description'],
            'max_days_per_year' => $row['max_days_per_year'],
            'gender' => $row['gender'],
            'is_paid' => (bool)$row['is_paid'],
            'total_days' => floatval($row['total_days']),
            'used_days' => floatval($row['used_days']),
            'remaining_days' => floatval($row['remaining_days']),
            'usage_percentage' => floatval($row['total_days']) > 0 ? round((floatval($row['used_days']) / floatval($row['total_days'])) * 100, 1) : 0
        ];
        
        $response['total_summary']['total_days'] += floatval($row['total_days']);
        $response['total_summary']['used_days'] += floatval($row['used_days']);
        $response['total_summary']['remaining_days'] += floatval($row['remaining_days']);
    }
    
    echo json_encode($response);
}

/**
 * Submit Leave Request
 */
function submitLeaveRequest($conn, $employeeId, $employee) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'error' => 'Invalid request method']);
        return;
    }
    
    $leave_type_id = intval($_POST['leave_type_id'] ?? 0);
    $start_date = $_POST['start_date'] ?? '';
    $end_date = $_POST['end_date'] ?? '';
    $reason = trim($_POST['reason'] ?? '');
    
    if (!$leave_type_id || !$start_date || !$end_date) {
        echo json_encode(['success' => false, 'error' => 'Missing required fields']);
        return;
    }
    
    $start_ts = strtotime($start_date);
    $end_ts = strtotime($end_date);
    
    if ($start_ts === false || $end_ts === false || $start_ts > $end_ts) {
        echo json_encode(['success' => false, 'error' => 'Invalid date range']);
        return;
    }
    
    $days = ($end_ts - $start_ts) / (60*60*24) + 1;
    
    // Check leave type max days
    $stmt = $conn->prepare("SELECT max_days_per_year, leave_name FROM leave_types WHERE leave_type_id = ?");
    $stmt->bind_param("i", $leave_type_id);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $max_days = $result['max_days_per_year'] ?? 0;
    $leave_name = $result['leave_name'] ?? '';
    $stmt->close();
    
    if ($days > $max_days) {
        echo json_encode([
            'success' => false, 
            'error' => "Requested leave days ($days) exceed the maximum allowed ($max_days) for $leave_name."
        ]);
        return;
    }
    
    // Check available balance
    $balanceQuery = $conn->prepare("
        SELECT total_days, used_days, (total_days - used_days) AS remaining_days
        FROM employee_leave_balance
        WHERE employee_id = ? AND leave_type_id = ?
    ");
    $balanceQuery->bind_param("si", $employeeId, $leave_type_id);
    $balanceQuery->execute();
    $balanceResult = $balanceQuery->get_result()->fetch_assoc();
    $balanceQuery->close();
    
    if (!$balanceResult) {
        echo json_encode([
            'success' => false, 
            'error' => 'No leave balance found for this leave type. Please contact HR.'
        ]);
        return;
    }
    
    $remaining_days = $balanceResult['remaining_days'] ?? 0;
    
    if ($days > $remaining_days) {
        echo json_encode([
            'success' => false, 
            'error' => "Requested leave ($days days) exceeds your remaining balance ($remaining_days days)."
        ]);
        return;
    }
    
    // Check for overlapping leave requests
    $overlapQuery = $conn->prepare("
        SELECT COUNT(*) as count
        FROM leave_requests
        WHERE employee_id = ?
        AND status IN ('Pending', 'Approved')
        AND (
            (start_date BETWEEN ? AND ?) OR
            (end_date BETWEEN ? AND ?) OR
            (? BETWEEN start_date AND end_date)
        )
    ");
    $overlapQuery->bind_param("sssssss", 
        $employeeId, $start_date, $end_date, 
        $start_date, $end_date, $start_date
    );
    $overlapQuery->execute();
    $overlapResult = $overlapQuery->get_result()->fetch_assoc();
    $overlapQuery->close();
    
    if ($overlapResult['count'] > 0) {
        echo json_encode([
            'success' => false, 
            'error' => 'You already have a pending or approved leave request for this date range.'
        ]);
        return;
    }
    
    // Handle file attachment
    $attachmentPath = null;
    if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = __DIR__ . '/../uploads/leave_attachments/';
        
        if (!is_dir($uploadDir)) {
            if (!mkdir($uploadDir, 0777, true)) {
                error_log("Failed to create directory: $uploadDir");
                echo json_encode(['success' => false, 'error' => 'Failed to create upload directory.']);
                return;
            }
        }
        
        if (!is_writable($uploadDir)) {
            error_log("Directory not writable: $uploadDir");
            echo json_encode(['success' => false, 'error' => 'Upload directory is not writable.']);
            return;
        }
        
        $filename = basename($_FILES['attachment']['name']);
        $fileSize = $_FILES['attachment']['size'];
        $fileType = $_FILES['attachment']['type'];
        $fileTmpName = $_FILES['attachment']['tmp_name'];
        $fileError = $_FILES['attachment']['error'];
        
        error_log("File upload attempt: $filename, Size: $fileSize, Type: $fileType, Error: $fileError");
        
        $maxFileSize = 10 * 1024 * 1024;
        if ($fileSize > $maxFileSize) {
            echo json_encode(['success' => false, 'error' => 'File is too large. Maximum size is 10MB.']);
            return;
        }
        
        $allowedTypes = [
            'image/jpeg', 'image/jpg', 'image/png', 'image/gif', 
            'application/pdf', 'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
        ];
        $allowedExt = ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx'];
        
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        
        if (!in_array($fileType, $allowedTypes) || !in_array($ext, $allowedExt)) {
            echo json_encode([
                'success' => false, 
                'error' => 'Invalid file type. Only images (JPG, PNG, GIF), PDF, and DOC files are allowed.'
            ]);
            return;
        }
        
        if (strpos($fileType, 'image/') === 0) {
            $imageInfo = @getimagesize($fileTmpName);
            if ($imageInfo === false) {
                echo json_encode(['success' => false, 'error' => 'File is not a valid image.']);
                return;
            }
            
            $maxWidth = 5000;
            $maxHeight = 5000;
            if ($imageInfo[0] > $maxWidth || $imageInfo[1] > $maxHeight) {
                echo json_encode([
                    'success' => false, 
                    'error' => 'Image dimensions are too large. Maximum is 5000x5000 pixels.'
                ]);
                return;
            }
        }
        
        $newFileName = 'leave_' . uniqid() . '_' . time() . '.' . $ext;
        $newFileName = preg_replace("/[^a-zA-Z0-9._-]/", "", $newFileName);
        $targetFile = $uploadDir . $newFileName;
        
        if (move_uploaded_file($fileTmpName, $targetFile)) {
            if (file_exists($targetFile) && filesize($targetFile) > 0) {
                $attachmentPath = 'uploads/leave_attachments/' . $newFileName;
                error_log("File saved successfully: $attachmentPath");
            } else {
                error_log("File save verification failed: $targetFile");
                echo json_encode(['success' => false, 'error' => 'Failed to save file on server.']);
                return;
            }
        } else {
            $uploadErrors = [
                UPLOAD_ERR_INI_SIZE => 'File exceeds upload_max_filesize',
                UPLOAD_ERR_FORM_SIZE => 'File exceeds MAX_FILE_SIZE',
                UPLOAD_ERR_PARTIAL => 'File was only partially uploaded',
                UPLOAD_ERR_NO_FILE => 'No file was uploaded',
                UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder',
                UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk',
                UPLOAD_ERR_EXTENSION => 'PHP extension stopped the upload'
            ];
            
            $errorMsg = $uploadErrors[$fileError] ?? "Unknown upload error (Code: $fileError)";
            error_log("File move failed: $errorMsg");
            echo json_encode(['success' => false, 'error' => "Failed to upload file: $errorMsg"]);
            return;
        }
    } elseif (isset($_FILES['attachment']) && $_FILES['attachment']['error'] !== UPLOAD_ERR_NO_FILE) {
        $fileError = $_FILES['attachment']['error'];
        $uploadErrors = [
            UPLOAD_ERR_INI_SIZE => 'File exceeds upload_max_filesize',
            UPLOAD_ERR_FORM_SIZE => 'File exceeds MAX_FILE_SIZE',
            UPLOAD_ERR_PARTIAL => 'File was only partially uploaded',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk',
            UPLOAD_ERR_EXTENSION => 'PHP extension stopped the upload'
        ];
        $errorMsg = $uploadErrors[$fileError] ?? "Unknown upload error (Code: $fileError)";
        echo json_encode(['success' => false, 'error' => "File upload error: $errorMsg"]);
        return;
    }
    
    // Insert leave request
    $stmt = $conn->prepare("
        INSERT INTO leave_requests 
        (employee_id, leave_type_id, start_date, end_date, total_days, reason, status, attachment, created_at) 
        VALUES (?, ?, ?, ?, ?, ?, 'Pending', ?, NOW())
    ");
    $stmt->bind_param("sississ", $employeeId, $leave_type_id, $start_date, $end_date, $days, $reason, $attachmentPath);
    
    if ($stmt->execute()) {
        $requestId = $stmt->insert_id;
        $stmt->close();
        
        echo json_encode([
            'success' => true,
            'message' => 'Leave request submitted successfully!',
            'request_id' => $requestId,
            'details' => [
                'leave_type_id' => $leave_type_id,
                'leave_name' => $leave_name,
                'start_date' => $start_date,
                'end_date' => $end_date,
                'total_days' => $days,
                'status' => 'Pending',
                'attachment' => $attachmentPath,
                'employee_name' => $employee['fullname'] ?? ''
            ]
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => 'Database error: ' . $conn->error
        ]);
    }
}

/**
 * View Leave Requests with Role-Based Access Control
 */
function viewLeaveRequests($conn, $empConn, $employeeId, $role, $userDepartmentId, $isSupervisor, $employee) {
    $response = [
        'success' => true,
        'role' => $role,
        'is_supervisor' => $isSupervisor,
        'requests' => []
    ];
    
    // Get filter parameters
    $filterStatus = $_GET['status'] ?? '';
    $filterDept = $_GET['department'] ?? '';
    $filterEmployee = $_GET['employee_id'] ?? '';
    $filterStartDate = $_GET['start_date'] ?? '';
    $filterEndDate = $_GET['end_date'] ?? '';
    $viewMode = $_GET['view_mode'] ?? 'all';
    
    $page = intval($_GET['page'] ?? 1);
    $limit = intval($_GET['limit'] ?? 20);
    $offset = ($page - 1) * $limit;
    
    // Build WHERE clause based on role and view mode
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
    
    // Apply additional filters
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
    
    // Get total count for pagination
    $countQuery = "
        SELECT COUNT(*) as total
        FROM leave_requests lr
        JOIN hr3_employeedbhr3.employees e ON lr.employee_id = e.employee_id
        $whereClause
    ";
    
    $countStmt = $conn->prepare($countQuery);
    if (!empty($params)) {
        $countStmt->bind_param($types, ...$params);
    }
    $countStmt->execute();
    $countResult = $countStmt->get_result()->fetch_assoc();
    $totalRecords = $countResult['total'] ?? 0;
    $countStmt->close();
    
    // Get paginated results
    $query = $conn->prepare("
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
            CONCAT(a.first_name, ' ', a.last_name) AS approver_name,
            a.user_id AS approver_user_id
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
    
    // Add pagination parameters
    $paramsWithPagination = array_merge($params, [$limit, $offset]);
    $typesWithPagination = $types . "ii";
    
    $query->bind_param($typesWithPagination, ...$paramsWithPagination);
    $query->execute();
    $result = $query->get_result();
    
    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://';
    $host = $_SERVER['HTTP_HOST'];
    $basePath = dirname($_SERVER['PHP_SELF']);
    $baseUrl = rtrim($protocol . $host . $basePath, '/');
    
    while ($row = $result->fetch_assoc()) {
        $attachmentUrl = null;
        if (!empty($row['attachment'])) {
            if (filter_var($row['attachment'], FILTER_VALIDATE_URL)) {
                $attachmentUrl = $row['attachment'];
            } else {
                $attachmentUrl = $baseUrl . '/' . ltrim($row['attachment'], '/');
            }
        }
        
        // Determine permissions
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
            'attachment' => $row['attachment'],
            'attachment_url' => $attachmentUrl,
            'approved_by' => $row['approved_by'],
            'approver_name' => $row['approver_name'] ?? null,
            'approved_date' => $row['approved_date'],
            'created_at' => $row['created_at'],
            'employee_id' => $row['employee_id'],
            'employee_name' => $row['employee_name'],
            'department_id' => $row['department_id'],
            'department_name' => $row['department_name'] ?? 'N/A',
            'gender' => $row['gender'],
            'user_id' => $row['user_id'],
            'can_approve' => $canApprove,
            'can_reject' => $canReject,
            'can_cancel' => $canCancel
        ];
    }
    
    $response['pagination'] = [
        'current_page' => $page,
        'per_page' => $limit,
        'total_records' => $totalRecords,
        'total_pages' => ceil($totalRecords / $limit)
    ];
    
    $response['user'] = [
        'employee_id' => $employeeId,
        'fullname' => $employee['fullname'] ?? '',
        'department_id' => $userDepartmentId,
        'role' => $role,
        'is_supervisor' => $isSupervisor
    ];
    
    echo json_encode($response);
}

/**
 * Get Leave Types with Balance
 */
function getLeaveTypes($conn, $employeeGender, $employeeId) {
    $response = [
        'success' => true,
        'employee_gender' => $employeeGender,
        'leave_types' => []
    ];
    
    $query = $conn->prepare("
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
    $query->bind_param("ss", $employeeId, $employeeGender);
    $query->execute();
    $result = $query->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $hasBalance = ($row['remaining_days'] > 0);
        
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
            'has_balance' => $hasBalance
        ];
    }
    
    echo json_encode($response);
}

/**
 * Cancel Leave Request
 */
function cancelLeaveRequest($conn, $empConn, $employeeId, $role, $userDepartmentId) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'error' => 'Invalid request method']);
        return;
    }
    
    $requestId = intval($_POST['request_id'] ?? 0);
    
    if (!$requestId) {
        echo json_encode(['success' => false, 'error' => 'Request ID required']);
        return;
    }
    
    // Check ownership
    $checkQuery = "
        SELECT lr.*, e.department_id 
        FROM leave_requests lr
        JOIN hr3_employeedbhr3.employees e ON lr.employee_id = e.employee_id
        WHERE lr.leave_request_id = ?
    ";
    
    $stmt = $conn->prepare($checkQuery);
    $stmt->bind_param("i", $requestId);
    $stmt->execute();
    $result = $stmt->get_result();
    $request = $result->fetch_assoc();
    $stmt->close();
    
    if (!$request) {
        echo json_encode(['success' => false, 'error' => 'Leave request not found']);
        return;
    }
    
    // Check permissions
    $canCancel = false;
    
    if ($role === 'Employee' && $request['employee_id'] == $employeeId) {
        $canCancel = true;
    } elseif ($role === 'Admin') {
        $canCancel = true;
    } elseif ($role === 'Manager' && $request['department_id'] == $userDepartmentId) {
        $canCancel = true;
    }
    
    if (!$canCancel) {
        echo json_encode(['success' => false, 'error' => 'Permission denied']);
        return;
    }
    
    if (!in_array($request['status'], ['Pending', 'Approved'])) {
        echo json_encode(['success' => false, 'error' => 'Only pending or approved requests can be cancelled']);
        return;
    }
    
    $conn->begin_transaction();
    
    try {
        if ($request['status'] === 'Approved') {
            $updateStmt = $conn->prepare("
                UPDATE employee_leave_balance 
                SET used_days = used_days - ? 
                WHERE employee_id = ? AND leave_type_id = ?
            ");
            $updateStmt->bind_param("isi", $request['total_days'], $request['employee_id'], $request['leave_type_id']);
            $updateStmt->execute();
            $updateStmt->close();
        }
        
        $updateStmt = $conn->prepare("
            UPDATE leave_requests 
            SET status = 'Cancelled'
            WHERE leave_request_id = ?
        ");
        $updateStmt->bind_param("i", $requestId);
        $updateStmt->execute();
        $updateStmt->close();
        
        $conn->commit();
        
        echo json_encode([
            'success' => true,
            'message' => 'Leave request cancelled successfully',
            'request_id' => $requestId,
            'previous_status' => $request['status']
        ]);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
    }
}

// ==================== ADMIN/MANAGER FUNCTIONS ====================

/**
 * Approve Leave Request
 */
function approveLeaveRequest($conn, $empConn, $employeeId, $role, $userDepartmentId, $userId) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'error' => 'Invalid request method']);
        return;
    }
    
    $requestId = intval($_POST['request_id'] ?? 0);
    $remarks = trim($_POST['remarks'] ?? '');
    
    if (!$requestId) {
        echo json_encode(['success' => false, 'error' => 'Request ID required']);
        return;
    }
    
    // Get request details
    $checkQuery = "
        SELECT lr.*, e.department_id, e.employee_id
        FROM leave_requests lr
        JOIN hr3_employeedbhr3.employees e ON lr.employee_id = e.employee_id
        WHERE lr.leave_request_id = ?
    ";
    
    $stmt = $conn->prepare($checkQuery);
    $stmt->bind_param("i", $requestId);
    $stmt->execute();
    $result = $stmt->get_result();
    $request = $result->fetch_assoc();
    $stmt->close();
    
    if (!$request) {
        echo json_encode(['success' => false, 'error' => 'Leave request not found']);
        return;
    }
    
    // Permission check
    if ($role === 'Manager' && $request['department_id'] != $userDepartmentId) {
        echo json_encode(['success' => false, 'error' => 'You can only approve requests from your department']);
        return;
    }
    
    if ($request['status'] !== 'Pending') {
        echo json_encode(['success' => false, 'error' => 'Only pending requests can be approved']);
        return;
    }
    
    // Get approver info
    $approverQuery = $empConn->prepare("
        SELECT CONCAT(first_name, ' ', last_name) AS fullname, employee_id
        FROM employees
        WHERE user_id = ?
        LIMIT 1
    ");
    $approverQuery->bind_param("s", $userId);
    $approverQuery->execute();
    $approverResult = $approverQuery->get_result();
    $approver = $approverResult->fetch_assoc();
    $approverQuery->close();
    
    $approverName = $approver['fullname'] ?? 'Unknown User';
    $approverId = $approver['employee_id'] ?? $employeeId;
    
    $currentRemarks = $request['reason'] ?? '';
    $approvalNote = "Approved by $approverName on " . date('Y-m-d H:i:s');
    $newRemarks = !empty($currentRemarks) ? $currentRemarks . " | " . $approvalNote : $approvalNote;
    if (!empty($remarks)) {
        $newRemarks = $currentRemarks . " | " . $remarks . " | " . $approvalNote;
    }
    
    $conn->begin_transaction();
    
    try {
        $updateStmt = $conn->prepare("
            UPDATE leave_requests 
            SET status = 'Approved', 
                approved_by = ?, 
                approved_date = NOW(), 
                reason = ?
            WHERE leave_request_id = ?
        ");
        $updateStmt->bind_param("ssi", $approverId, $newRemarks, $requestId);
        $updateStmt->execute();
        $updateStmt->close();
        
        $balanceStmt = $conn->prepare("
            UPDATE employee_leave_balance 
            SET used_days = used_days + ? 
            WHERE employee_id = ? AND leave_type_id = ?
        ");
        $balanceStmt->bind_param("isi", $request['total_days'], $request['employee_id'], $request['leave_type_id']);
        $balanceStmt->execute();
        $balanceStmt->close();
        
        $conn->commit();
        
        echo json_encode([
            'success' => true,
            'message' => 'Leave request approved successfully',
            'request_id' => $requestId,
            'approved_by' => $approverName,
            'approved_date' => date('Y-m-d H:i:s'),
            'remarks' => $newRemarks
        ]);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
    }
}

/**
 * Reject Leave Request
 */
function rejectLeaveRequest($conn, $empConn, $employeeId, $role, $userDepartmentId, $userId) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'error' => 'Invalid request method']);
        return;
    }
    
    $requestId = intval($_POST['request_id'] ?? 0);
    $rejectionReason = trim($_POST['rejection_reason'] ?? $_POST['remarks'] ?? '');
    
    if (!$requestId) {
        echo json_encode(['success' => false, 'error' => 'Request ID required']);
        return;
    }
    
    if (empty($rejectionReason)) {
        echo json_encode(['success' => false, 'error' => 'Rejection reason is required']);
        return;
    }
    
    // Get request details
    $checkQuery = "
        SELECT lr.*, e.department_id, e.employee_id
        FROM leave_requests lr
        JOIN hr3_employeedbhr3.employees e ON lr.employee_id = e.employee_id
        WHERE lr.leave_request_id = ?
    ";
    
    $stmt = $conn->prepare($checkQuery);
    $stmt->bind_param("i", $requestId);
    $stmt->execute();
    $result = $stmt->get_result();
    $request = $result->fetch_assoc();
    $stmt->close();
    
    if (!$request) {
        echo json_encode(['success' => false, 'error' => 'Leave request not found']);
        return;
    }
    
    // Permission check
    if ($role === 'Manager' && $request['department_id'] != $userDepartmentId) {
        echo json_encode(['success' => false, 'error' => 'You can only reject requests from your department']);
        return;
    }
    
    if ($request['status'] !== 'Pending') {
        echo json_encode(['success' => false, 'error' => 'Only pending requests can be rejected']);
        return;
    }
    
    // Get rejecter info
    $rejecterQuery = $empConn->prepare("
        SELECT CONCAT(first_name, ' ', last_name) AS fullname, employee_id
        FROM employees
        WHERE user_id = ?
        LIMIT 1
    ");
    $rejecterQuery->bind_param("s", $userId);
    $rejecterQuery->execute();
    $rejecterResult = $rejecterQuery->get_result();
    $rejecter = $rejecterResult->fetch_assoc();
    $rejecterQuery->close();
    
    $rejecterName = $rejecter['fullname'] ?? 'Unknown User';
    $rejecterId = $rejecter['employee_id'] ?? $employeeId;
    
    $currentRemarks = $request['reason'] ?? '';
    $rejectionNote = "Rejected by $rejecterName on " . date('Y-m-d H:i:s') . " - Reason: $rejectionReason";
    $newRemarks = !empty($currentRemarks) ? $currentRemarks . " | " . $rejectionNote : $rejectionNote;
    
    $updateStmt = $conn->prepare("
        UPDATE leave_requests 
        SET status = 'Rejected', 
            approved_by = ?, 
            approved_date = NOW(), 
            reason = ?
        WHERE leave_request_id = ?
    ");
    $updateStmt->bind_param("ssi", $rejecterId, $newRemarks, $requestId);
    
    if ($updateStmt->execute()) {
        echo json_encode([
            'success' => true,
            'message' => 'Leave request rejected successfully',
            'request_id' => $requestId,
            'rejected_by' => $rejecterName,
            'rejected_date' => date('Y-m-d H:i:s'),
            'rejection_reason' => $rejectionReason,
            'remarks' => $newRemarks
        ]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Database error: ' . $conn->error]);
    }
    
    $updateStmt->close();
}

/**
 * Bulk Action on Leave Requests
 */
function bulkLeaveAction($conn, $empConn, $employeeId, $role, $userDepartmentId, $userId) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'error' => 'Invalid request method']);
        return;
    }
    
    $bulkAction = $_POST['bulk_action'] ?? '';
    $requestIds = $_POST['request_ids'] ?? [];
    $remarks = trim($_POST['remarks'] ?? '');
    
    if (!in_array($bulkAction, ['Approved', 'Rejected'])) {
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
        return;
    }
    
    if (empty($requestIds)) {
        echo json_encode(['success' => false, 'error' => 'No requests selected']);
        return;
    }
    
    if (is_string($requestIds)) {
        $requestIds = explode(',', $requestIds);
    }
    
    $requestIds = array_map('intval', $requestIds);
    
    // Get user info
    $userQuery = $empConn->prepare("
        SELECT CONCAT(first_name, ' ', last_name) AS fullname, employee_id
        FROM employees
        WHERE user_id = ?
        LIMIT 1
    ");
    $userQuery->bind_param("s", $userId);
    $userQuery->execute();
    $userResult = $userQuery->get_result();
    $user = $userResult->fetch_assoc();
    $userQuery->close();
    
    $userName = $user['fullname'] ?? 'Unknown User';
    $approverId = $user['employee_id'] ?? $employeeId;
    
    $actionNote = $bulkAction . " by $userName on " . date('Y-m-d H:i:s');
    if (!empty($remarks)) {
        $actionNote = $remarks . " | " . $actionNote;
    }
    
    // For managers, verify all requests are from their department
    if ($role === 'Manager') {
        $idsList = implode(',', array_map([$conn, 'real_escape_string'], $requestIds));
        $checkQuery = $conn->query("
            SELECT COUNT(*) as invalid_count
            FROM leave_requests lr
            JOIN hr3_employeedbhr3.employees e ON lr.employee_id = e.employee_id
            WHERE lr.leave_request_id IN ($idsList)
            AND e.department_id != '" . $conn->real_escape_string($userDepartmentId) . "'
        ");
        
        if ($checkQuery) {
            $checkResult = $checkQuery->fetch_assoc();
            if ($checkResult && $checkResult['invalid_count'] > 0) {
                echo json_encode(['success' => false, 'error' => 'Cannot process requests from other departments']);
                return;
            }
        }
    }
    
    $conn->begin_transaction();
    
    try {
        $successCount = 0;
        $failedIds = [];
        
        foreach ($requestIds as $requestId) {
            if ($bulkAction === 'Approved') {
                $requestQuery = $conn->prepare("
                    SELECT employee_id, leave_type_id, total_days, status
                    FROM leave_requests 
                    WHERE leave_request_id = ? AND status = 'Pending'
                ");
                $requestQuery->bind_param("i", $requestId);
                $requestQuery->execute();
                $requestResult = $requestQuery->get_result();
                $request = $requestResult->fetch_assoc();
                $requestQuery->close();
                
                if ($request) {
                    $balanceStmt = $conn->prepare("
                        UPDATE employee_leave_balance 
                        SET used_days = used_days + ? 
                        WHERE employee_id = ? AND leave_type_id = ?
                    ");
                    $balanceStmt->bind_param("isi", $request['total_days'], $request['employee_id'], $request['leave_type_id']);
                    $balanceStmt->execute();
                    $balanceStmt->close();
                }
            }
            
            $updateStmt = $conn->prepare("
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
            } else {
                $failedIds[] = $requestId;
            }
            $updateStmt->close();
        }
        
        $conn->commit();
        
        echo json_encode([
            'success' => true,
            'message' => "$successCount request(s) $bulkAction successfully",
            'action' => $bulkAction,
            'processed_count' => $successCount,
            'failed_ids' => $failedIds,
            'action_by' => $userName
        ]);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
    }
}

/**
 * Assign Leave (Admin/Manager)
 */
function assignLeave($conn, $empConn, $role, $userDepartmentId, $userId) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'error' => 'Invalid request method']);
        return;
    }
    
    $employee_id = $_POST['employee_id'] ?? '';
    $leave_type_id = intval($_POST['leave_type_id'] ?? 0);
    $start_date = $_POST['start_date'] ?? '';
    $end_date = $_POST['end_date'] ?? '';
    $reason = trim($_POST['reason'] ?? '');
    $auto_approve = isset($_POST['auto_approve']) ? (bool)$_POST['auto_approve'] : true;
    
    if (!$employee_id || !$leave_type_id || !$start_date || !$end_date) {
        echo json_encode(['success' => false, 'error' => 'Missing required fields']);
        return;
    }
    
    if ($role === 'Manager') {
        $checkStmt = $empConn->prepare("
            SELECT department_id 
            FROM employees 
            WHERE employee_id = ?
        ");
        $checkStmt->bind_param("s", $employee_id);
        $checkStmt->execute();
        $checkResult = $checkStmt->get_result();
        $employee = $checkResult->fetch_assoc();
        $checkStmt->close();
        
        if (!$employee || $employee['department_id'] != $userDepartmentId) {
            echo json_encode(['success' => false, 'error' => 'You can only assign leave to employees in your department']);
            return;
        }
    }
    
    $start_ts = strtotime($start_date);
    $end_ts = strtotime($end_date);
    
    if ($start_ts === false || $end_ts === false || $start_ts > $end_ts) {
        echo json_encode(['success' => false, 'error' => 'Invalid date range']);
        return;
    }
    
    $days = ($end_ts - $start_ts) / (60*60*24) + 1;
    
    $stmt = $conn->prepare("SELECT max_days_per_year FROM leave_types WHERE leave_type_id = ?");
    $stmt->bind_param("i", $leave_type_id);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $max_days = $result['max_days_per_year'] ?? 0;
    $stmt->close();
    
    if ($days > $max_days) {
        echo json_encode([
            'success' => false, 
            'error' => "Requested leave days ($days) exceed the maximum allowed ($max_days) for this leave type."
        ]);
        return;
    }
    
    $balanceQuery = $conn->prepare("
        SELECT total_days, used_days, (total_days - used_days) AS remaining_days
        FROM employee_leave_balance
        WHERE employee_id = ? AND leave_type_id = ?
    ");
    $balanceQuery->bind_param("si", $employee_id, $leave_type_id);
    $balanceQuery->execute();
    $balanceResult = $balanceQuery->get_result()->fetch_assoc();
    $balanceQuery->close();
    
    if (!$balanceResult) {
        echo json_encode(['success' => false, 'error' => 'No leave balance found for this employee and leave type']);
        return;
    }
    
    $remaining_days = $balanceResult['remaining_days'] ?? 0;
    
    if ($days > $remaining_days) {
        echo json_encode([
            'success' => false, 
            'error' => "Requested leave ($days days) exceeds employee's remaining balance ($remaining_days days)."
        ]);
        return;
    }
    
    $attachmentPath = null;
    if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = __DIR__ . '/../uploads/leave_attachments/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
        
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
    $approverResult = $approverQuery->get_result();
    $approver = $approverResult->fetch_assoc();
    $approverQuery->close();
    
    $approverId = $approver['employee_id'] ?? null;
    $status = $auto_approve ? 'Approved' : 'Pending';
    
    if ($auto_approve) {
        $stmt = $conn->prepare("
            INSERT INTO leave_requests 
            (employee_id, leave_type_id, start_date, end_date, total_days, reason, status, attachment, approved_by, approved_date, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
        ");
        $stmt->bind_param("sississss", $employee_id, $leave_type_id, $start_date, $end_date, $days, $reason, $status, $attachmentPath, $approverId);
    } else {
        $stmt = $conn->prepare("
            INSERT INTO leave_requests 
            (employee_id, leave_type_id, start_date, end_date, total_days, reason, status, attachment, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->bind_param("sississs", $employee_id, $leave_type_id, $start_date, $end_date, $days, $reason, $status, $attachmentPath);
    }
    
    if ($stmt->execute()) {
        $requestId = $stmt->insert_id;
        $stmt->close();
        
        if ($auto_approve) {
            $updateStmt = $conn->prepare("
                UPDATE employee_leave_balance 
                SET used_days = used_days + ? 
                WHERE employee_id = ? AND leave_type_id = ?
            ");
            $updateStmt->bind_param("isi", $days, $employee_id, $leave_type_id);
            $updateStmt->execute();
            $updateStmt->close();
        }
        
        echo json_encode([
            'success' => true,
            'message' => $auto_approve ? 'Leave assigned and approved successfully' : 'Leave assigned successfully (pending approval)',
            'request_id' => $requestId,
            'status' => $status
        ]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Database error: ' . $conn->error]);
    }
}

/**
 * Assign Leave Balance
 */
function assignLeaveBalance($conn, $empConn, $role, $userDepartmentId) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'error' => 'Invalid request method']);
        return;
    }
    
    $employee_id = $_POST['employee_id'] ?? '';
    $leave_type_ids = $_POST['leave_type_ids'] ?? [];
    $total_days = intval($_POST['total_days'] ?? 0);
    $action = $_POST['action'] ?? 'add';
    
    if (!$employee_id || empty($leave_type_ids) || $total_days <= 0) {
        echo json_encode(['success' => false, 'error' => 'Missing required fields']);
        return;
    }
    
    if ($role === 'Manager') {
        $checkStmt = $empConn->prepare("
            SELECT department_id 
            FROM employees 
            WHERE employee_id = ?
        ");
        $checkStmt->bind_param("s", $employee_id);
        $checkStmt->execute();
        $checkResult = $checkStmt->get_result();
        $employee = $checkResult->fetch_assoc();
        $checkStmt->close();
        
        if (!$employee || $employee['department_id'] != $userDepartmentId) {
            echo json_encode(['success' => false, 'error' => 'You can only assign balance to employees in your department']);
            return;
        }
    }
    
    $empStmt = $empConn->prepare("SELECT gender FROM employees WHERE employee_id = ?");
    $empStmt->bind_param("s", $employee_id);
    $empStmt->execute();
    $empResult = $empStmt->get_result();
    $employeeData = $empResult->fetch_assoc();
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
        
        $ltStmt = $conn->prepare("SELECT leave_name, gender FROM leave_types WHERE leave_type_id = ?");
        $ltStmt->bind_param("i", $leave_type_id);
        $ltStmt->execute();
        $ltResult = $ltStmt->get_result();
        $ltData = $ltResult->fetch_assoc();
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
        
        $checkBalance = $conn->prepare("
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
            
            $updateStmt = $conn->prepare("
                UPDATE employee_leave_balance 
                SET total_days = ?, used_days = ?, updated_at = NOW() 
                WHERE id = ?
            ");
            $updateStmt->bind_param("iii", $newTotal, $usedDays, $existingBalance['id']);
            if ($updateStmt->execute()) {
                $successCount++;
            }
            $updateStmt->close();
        } else {
            $insertStmt = $conn->prepare("
                INSERT INTO employee_leave_balance (employee_id, leave_type_id, total_days, used_days, created_at, updated_at) 
                VALUES (?, ?, ?, 0, NOW(), NOW())
            ");
            $insertStmt->bind_param("sii", $employee_id, $leave_type_id, $total_days);
            if ($insertStmt->execute()) {
                $successCount++;
            }
            $insertStmt->close();
        }
    }
    
    $message = "Leave balance assigned for $successCount leave type(s).";
    if (!empty($skipped)) {
        $message .= " Skipped: " . implode(', ', $skipped);
    }
    
    echo json_encode([
        'success' => $successCount > 0,
        'message' => $message,
        'processed_count' => $successCount,
        'skipped' => $skipped
    ]);
}

/**
 * View All Leave Balances
 */
function viewAllLeaveBalances($conn, $empConn, $role, $userDepartmentId) {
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
    
    $result = $conn->query($query);
    if (!$result) {
        echo json_encode(['success' => false, 'error' => 'Query failed: ' . $conn->error]);
        return;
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
            'department_id' => $row['department_id'],
            'department_name' => $row['department_name'] ?? 'N/A',
            'employee_gender' => $row['gender'],
            'leave_type_id' => $row['leave_type_id'],
            'leave_name' => $row['leave_name'],
            'description' => $row['description'],
            'max_days_per_year' => $row['max_days_per_year'],
            'leave_gender' => $row['leave_gender'],
            'is_paid' => (bool)$row['is_paid'],
            'total_days' => floatval($row['total_days']),
            'used_days' => floatval($row['used_days']),
            'remaining_days' => floatval($row['remaining_days']),
            'usage_percentage' => floatval($row['usage_percentage']),
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at']
        ];
        
        $employeeSet[$row['employee_id']] = true;
        
        $totalSummary['total_leave_balances']++;
        $totalSummary['total_days_assigned'] += floatval($row['total_days']);
        $totalSummary['total_days_used'] += floatval($row['used_days']);
        $totalSummary['total_days_remaining'] += floatval($row['remaining_days']);
    }
    
    $totalSummary['total_employees'] = count($employeeSet);
    
    echo json_encode([
        'success' => true,
        'role' => $role,
        'balances' => $balances,
        'summary' => $totalSummary
    ]);
}

/**
 * Update Leave Balance
 */
function updateLeaveBalance($conn, $role) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'error' => 'Invalid request method']);
        return;
    }
    
    $balance_id = intval($_POST['balance_id'] ?? 0);
    $total_days = intval($_POST['total_days'] ?? 0);
    $used_days = isset($_POST['used_days']) ? intval($_POST['used_days']) : null;
    
    if (!$balance_id || $total_days <= 0) {
        echo json_encode(['success' => false, 'error' => 'Invalid parameters']);
        return;
    }
    
    if ($used_days !== null && ($used_days < 0 || $used_days > $total_days)) {
        echo json_encode(['success' => false, 'error' => 'Used days cannot exceed total days or be negative']);
        return;
    }
    
    if ($used_days !== null) {
        $stmt = $conn->prepare("
            UPDATE employee_leave_balance 
            SET total_days = ?, used_days = ?, updated_at = NOW() 
            WHERE id = ?
        ");
        $stmt->bind_param("iii", $total_days, $used_days, $balance_id);
    } else {
        $stmt = $conn->prepare("
            UPDATE employee_leave_balance 
            SET total_days = ?, updated_at = NOW() 
            WHERE id = ?
        ");
        $stmt->bind_param("ii", $total_days, $balance_id);
    }
    
    if ($stmt->execute()) {
        echo json_encode([
            'success' => true,
            'message' => 'Leave balance updated successfully',
            'balance_id' => $balance_id,
            'total_days' => $total_days,
            'used_days' => $used_days
        ]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Database error: ' . $conn->error]);
    }
    
    $stmt->close();
}

/**
 * Delete Leave Balance
 */
function deleteLeaveBalance($conn, $role) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'error' => 'Invalid request method']);
        return;
    }
    
    $balance_id = intval($_POST['balance_id'] ?? 0);
    
    if (!$balance_id) {
        echo json_encode(['success' => false, 'error' => 'Balance ID required']);
        return;
    }
    
    $stmt = $conn->prepare("DELETE FROM employee_leave_balance WHERE id = ?");
    $stmt->bind_param("i", $balance_id);
    
    if ($stmt->execute()) {
        echo json_encode([
            'success' => true,
            'message' => 'Leave balance deleted successfully',
            'balance_id' => $balance_id
        ]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Database error: ' . $conn->error]);
    }
    
    $stmt->close();
}

// ==================== FILTER FUNCTIONS ====================

/**
 * Get Department Employees
 */
function getDepartmentEmployees($empConn, $role, $userDepartmentId) {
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
    
    echo json_encode([
        'success' => true,
        'department_id' => $deptId,
        'employees' => $employees
    ]);
}

/**
 * Get Leave Filter Data
 */
function getLeaveFilterData($conn, $empConn, $role, $userDepartmentId) {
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
    if ($deptResult) {
        while ($row = $deptResult->fetch_assoc()) {
            $departments[] = $row;
        }
    }
    $response['filters']['departments'] = $departments;
    
    $ltResult = $conn->query("
        SELECT leave_type_id, leave_name, gender 
        FROM leave_types 
        ORDER BY leave_name
    ");
    
    $leaveTypes = [];
    if ($ltResult) {
        while ($row = $ltResult->fetch_assoc()) {
            $leaveTypes[] = $row;
        }
    }
    $response['filters']['leave_types'] = $leaveTypes;
    
    $response['filters']['statuses'] = [
        ['value' => '', 'label' => 'All'],
        ['value' => 'Pending', 'label' => 'Pending'],
        ['value' => 'Approved', 'label' => 'Approved'],
        ['value' => 'Rejected', 'label' => 'Rejected'],
        ['value' => 'Cancelled', 'label' => 'Cancelled']
    ];
    
    echo json_encode($response);
}

/**
 * Get Departments
 */
function getDepartments($empConn, $role, $userDepartmentId) {
    $deptQuery = "SELECT department_id, name FROM hr3_employeedbhr3.departments";
    
    if ($role === 'Manager' && $userDepartmentId) {
        $deptQuery .= " WHERE department_id = '" . $empConn->real_escape_string($userDepartmentId) . "'";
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

/**
 * Get Employees for Leave
 */
function getEmployeesForLeave($empConn, $role, $userDepartmentId) {
    $deptId = $_GET['department_id'] ?? $_POST['department_id'] ?? '';
    
    $empQuery = "
        SELECT 
            e.employee_id,
            CONCAT(e.first_name, ' ', e.last_name) AS name,
            e.department_id,
            d.name AS department_name,
            e.gender
        FROM employees e
        LEFT JOIN departments d ON e.department_id = d.department_id
        WHERE e.status = 1
    ";
    
    if (!empty($deptId)) {
        $empQuery .= " AND e.department_id = '" . $empConn->real_escape_string($deptId) . "'";
    } elseif ($role === 'Manager' && $userDepartmentId) {
        $empQuery .= " AND e.department_id = '" . $empConn->real_escape_string($userDepartmentId) . "'";
    }
    
    $empQuery .= " ORDER BY e.first_name, e.last_name";
    
    $empResult = $empConn->query($empQuery);
    $employees = [];
    if ($empResult) {
        while ($row = $empResult->fetch_assoc()) {
            $employees[] = $row;
        }
    }
    
    echo json_encode([
        'success' => true,
        'employees' => $employees
    ]);
}

/**
 * Get Leave Statistics
 */
function getLeaveStats($conn, $empConn, $role, $userDepartmentId, $employeeId) {
    $filterDept = $_GET['department'] ?? '';
    $filterYear = $_GET['year'] ?? date('Y');
    $filterMonth = $_GET['month'] ?? '';
    
    $whereConditions = [];
    
    if ($role === 'Employee') {
        $whereConditions[] = "lr.employee_id = '" . $conn->real_escape_string($employeeId) . "'";
    } elseif ($role === 'Manager' && $userDepartmentId) {
        $whereConditions[] = "e.department_id = '" . $empConn->real_escape_string($userDepartmentId) . "'";
    }
    
    if (!empty($filterDept) && $role !== 'Employee') {
        $whereConditions[] = "e.department_id = '" . $empConn->real_escape_string($filterDept) . "'";
    }
    
    if (!empty($filterYear)) {
        $whereConditions[] = "YEAR(lr.created_at) = " . intval($filterYear);
    }
    
    if (!empty($filterMonth)) {
        $whereConditions[] = "MONTH(lr.created_at) = " . intval($filterMonth);
    }
    
    $whereClause = !empty($whereConditions) ? "WHERE " . implode(" AND ", $whereConditions) : "";
    
    $statsQuery = "
        SELECT 
            COUNT(*) as total_requests,
            COUNT(CASE WHEN lr.status = 'Pending' THEN 1 END) as pending_count,
            COUNT(CASE WHEN lr.status = 'Approved' THEN 1 END) as approved_count,
            COUNT(CASE WHEN lr.status = 'Rejected' THEN 1 END) as rejected_count,
            COUNT(CASE WHEN lr.status = 'Cancelled' THEN 1 END) as cancelled_count,
            SUM(CASE WHEN lr.status = 'Approved' THEN lr.total_days ELSE 0 END) as total_approved_days,
            SUM(lr.total_days) as total_days_requested,
            COUNT(DISTINCT lr.employee_id) as unique_employees
        FROM leave_requests lr
        JOIN hr3_employeedbhr3.employees e ON lr.employee_id = e.employee_id
        $whereClause
    ";
    
    $statsResult = $conn->query($statsQuery);
    if (!$statsResult) {
        echo json_encode(['success' => false, 'error' => 'Stats query failed: ' . $conn->error]);
        return;
    }
    $stats = $statsResult->fetch_assoc();
    
    $monthlyQuery = "
        SELECT 
            DATE_FORMAT(lr.created_at, '%Y-%m') as month,
            COUNT(*) as total,
            SUM(CASE WHEN lr.status = 'Approved' THEN 1 ELSE 0 END) as approved,
            SUM(lr.total_days) as days
        FROM leave_requests lr
        JOIN hr3_employeedbhr3.employees e ON lr.employee_id = e.employee_id
        $whereClause
        GROUP BY DATE_FORMAT(lr.created_at, '%Y-%m')
        ORDER BY month DESC
        LIMIT 12
    ";
    
    $monthlyResult = $conn->query($monthlyQuery);
    $monthly = [];
    if ($monthlyResult) {
        while ($row = $monthlyResult->fetch_assoc()) {
            $monthly[] = $row;
        }
    }
    
    $typeQuery = "
        SELECT 
            lt.leave_name,
            COUNT(*) as request_count,
            SUM(lr.total_days) as total_days,
            SUM(CASE WHEN lr.status = 'Approved' THEN lr.total_days ELSE 0 END) as approved_days
        FROM leave_requests lr
        JOIN leave_types lt ON lr.leave_type_id = lt.leave_type_id
        JOIN hr3_employeedbhr3.employees e ON lr.employee_id = e.employee_id
        $whereClause
        GROUP BY lt.leave_type_id, lt.leave_name
        ORDER BY request_count DESC
    ";
    
    $typeResult = $conn->query($typeQuery);
    $leaveTypes = [];
    if ($typeResult) {
        while ($row = $typeResult->fetch_assoc()) {
            $leaveTypes[] = $row;
        }
    }
    
    echo json_encode([
        'success' => true,
        'role' => $role,
        'stats' => [
            'total_requests' => intval($stats['total_requests'] ?? 0),
            'pending_count' => intval($stats['pending_count'] ?? 0),
            'approved_count' => intval($stats['approved_count'] ?? 0),
            'rejected_count' => intval($stats['rejected_count'] ?? 0),
            'cancelled_count' => intval($stats['cancelled_count'] ?? 0),
            'total_approved_days' => floatval($stats['total_approved_days'] ?? 0),
            'total_days_requested' => floatval($stats['total_days_requested'] ?? 0),
            'unique_employees' => intval($stats['unique_employees'] ?? 0),
            'monthly_breakdown' => $monthly,
            'leave_type_breakdown' => $leaveTypes
        ]
    ]);
}

/**
 * Download Attachment
 */
function downloadAttachment($conn, $empConn, $employeeId, $role, $userDepartmentId) {
    $requestId = intval($_GET['request_id'] ?? $_POST['request_id'] ?? 0);
    
    if (!$requestId) {
        echo json_encode(['success' => false, 'error' => 'Request ID required']);
        return;
    }
    
    $query = "
        SELECT lr.attachment, lr.employee_id, e.department_id
        FROM leave_requests lr
        JOIN hr3_employeedbhr3.employees e ON lr.employee_id = e.employee_id
        WHERE lr.leave_request_id = ?
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $requestId);
    $stmt->execute();
    $result = $stmt->get_result();
    $request = $result->fetch_assoc();
    $stmt->close();
    
    if (!$request || empty($request['attachment'])) {
        echo json_encode(['success' => false, 'error' => 'Attachment not found']);
        return;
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
        echo json_encode(['success' => false, 'error' => 'Permission denied']);
        return;
    }
    
    $attachmentPath = __DIR__ . '/../' . $request['attachment'];
    
    if (!file_exists($attachmentPath)) {
        echo json_encode(['success' => false, 'error' => 'File not found on server']);
        return;
    }
    
    $fileName = basename($attachmentPath);
    $fileSize = filesize($attachmentPath);
    $fileType = mime_content_type($attachmentPath);
    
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

// Close connections
$mainConn->close();
$empConn->close();
?>