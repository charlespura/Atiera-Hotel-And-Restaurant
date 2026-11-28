<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
// At the very top - before anything else
ob_start();

header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

function sendJsonResponse($data) {
    while (ob_get_level()) ob_end_clean();
    echo json_encode($data);
    exit();
}

set_error_handler(function($errno, $errstr, $errfile, $errline) {
    sendJsonResponse(['success' => false, 'error' => $errstr]);
});

require_once __DIR__ . '/../../config/mobile_heartbeat.php';
updateMobileApiHeartbeat('Mobile Leave API', 'success', null, 'mobile_leaveApi.php');

// Include databases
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

// Get request parameters
$userId = $_GET['user_id'] ?? $_POST['user_id'] ?? null;
$action = $_GET['action'] ?? $_POST['action'] ?? 'view_balance';
$year = $_GET['year'] ?? $_POST['year'] ?? null;
$month = $_GET['month'] ?? $_POST['month'] ?? null;

date_default_timezone_set('Asia/Manila');

if (!$userId) {
    sendJsonResponse(['success' => false, 'error' => 'User ID is required']);
}

// Fetch employee info and role
$empQuery = $empConn->prepare("
    SELECT employee_id, CONCAT(first_name,' ',last_name) AS fullname, 
           gender, department_id, position_id
    FROM employees
    WHERE user_id = ?
");
if (!$empQuery) {
    sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $empConn->error]);
}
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

// Get user role
$roleQuery = $mainConn->query("
    SELECT r.name AS role_name
    FROM user_roles ur
    LEFT JOIN roles r ON ur.role_id = r.role_id
    WHERE ur.user_id = '$userId'
    LIMIT 1
");

if (!$roleQuery) {
    sendJsonResponse(['success' => false, 'error' => 'Role query failed: ' . $mainConn->error]);
}

$roleData = $roleQuery->fetch_assoc();
// Role from RBAC permissions for the leave module (hr3_role_for_user() in rbac.php),
// not the first role name found: Super Admin, HR3 Admin and other roles work too.
require_once __DIR__ . '/../../bootstrap/paths.php';
require_once __DIR__ . '/../../app/Support/rbac.php';
$role = hr3_role_for_user($mainConn, (string) $userId, 'leave');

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

// API Action Router
try {
    switch ($action) {
        // User role info
        case 'get_user_role':
            sendJsonResponse([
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
                sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
            }
            approveLeaveRequest($mainConn, $empConn, $employeeId, $role, $userDepartmentId, $userId);
            break;
        
        case 'reject_request':
            if (!$isSupervisor) {
                sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
            }
            rejectLeaveRequest($mainConn, $empConn, $employeeId, $role, $userDepartmentId, $userId);
            break;
        
        case 'bulk_action':
            if (!$isSupervisor) {
                sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
            }
            bulkLeaveAction($mainConn, $empConn, $employeeId, $role, $userDepartmentId, $userId);
            break;
        
        case 'assign_leave':
            if (!$isSupervisor) {
                sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
            }
            assignLeave($mainConn, $empConn, $role, $userDepartmentId, $userId);
            break;
        
        case 'assign_balance':
            if (!$isSupervisor) {
                sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
            }
            assignLeaveBalance($mainConn, $empConn, $role, $userDepartmentId);
            break;
        
        case 'view_all_balances':
            if (!$isSupervisor) {
                sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
            }
            viewAllLeaveBalances($mainConn, $empConn, $role, $userDepartmentId);
            break;
        
        case 'update_balance':
            if (!$isSupervisor) {
                sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
            }
            updateLeaveBalance($mainConn, $role);
            break;
        
        case 'delete_balance':
            if (!$isSupervisor) {
                sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
            }
            deleteLeaveBalance($mainConn, $role);
            break;
        
        // Filter data for supervisors
        case 'get_filters':
            if (!$isSupervisor) {
                sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
            }
            getLeaveFilterData($mainConn, $empConn, $role, $userDepartmentId);
            break;
        
        case 'get_departments':
            getDepartments($empConn, $role, $userDepartmentId);
            break;
        
        case 'get_employees':
            if (!$isSupervisor) {
                sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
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
                sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
            }
            getDepartmentEmployees($empConn, $role, $userDepartmentId);
            break;
        
        default:
            sendJsonResponse(['success' => false, 'error' => 'Invalid action']);
            break;
    }
} catch (Exception $e) {
    sendJsonResponse(['success' => false, 'error' => 'Server error: ' . $e->getMessage()]);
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
    
    if (!$query) {
        sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $conn->error]);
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


// --------------------
// Function: Submit Leave Request
// --------------------
function submitLeaveRequest($conn, $employeeId) {
   // Check if POST request
   if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
       echo json_encode(['success' => false, 'error' => 'Invalid request method']);
       return;
   }
  
   // Get POST data
   $leave_type_id = intval($_POST['leave_type_id'] ?? 0);
   $start_date = $_POST['start_date'] ?? '';
   $end_date = $_POST['end_date'] ?? '';
   $reason = trim($_POST['reason'] ?? '');
  
   // Validate required fields
   if (!$leave_type_id || !$start_date || !$end_date) {
       echo json_encode(['success' => false, 'error' => 'Missing required fields']);
       return;
   }
  
   // Calculate total days
   $start_ts = strtotime($start_date);
   $end_ts = strtotime($end_date);
  
   if ($start_ts === false || $end_ts === false || $start_ts > $end_ts) {
       echo json_encode(['success' => false, 'error' => 'Invalid date range']);
       return;
   }
  
   $days = ($end_ts - $start_ts) / (60*60*24) + 1;
  
   // Check leave type max days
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
  
   $remaining_days = $balanceResult['remaining_days'] ?? 0;
  
   if ($days > $remaining_days) {
       echo json_encode([
           'success' => false,
           'error' => "Requested leave ($days days) exceeds your remaining balance ($remaining_days days)."
       ]);
       return;
   }
  
   // ==========================
   // IMPROVED FILE ATTACHMENT HANDLING
   // ==========================
   $attachmentPath = null;
   if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] === UPLOAD_ERR_OK) {
       $uploadDir = __DIR__ . '/../uploads/leave_attachments/';
      
       // Create directory if it doesn't exist
       if (!is_dir($uploadDir)) {
           if (!mkdir($uploadDir, 0777, true)) {
               error_log("Failed to create directory: $uploadDir");
               echo json_encode([
                   'success' => false,
                   'error' => 'Failed to create upload directory.'
               ]);
               return;
           }
       }
      
       // Check directory permissions
       if (!is_writable($uploadDir)) {
           error_log("Directory not writable: $uploadDir");
           echo json_encode([
               'success' => false,
               'error' => 'Upload directory is not writable.'
           ]);
           return;
       }
      
       $filename = basename($_FILES['attachment']['name']);
       $fileSize = $_FILES['attachment']['size'];
       $fileType = $_FILES['attachment']['type'];
       $fileTmpName = $_FILES['attachment']['tmp_name'];
       $fileError = $_FILES['attachment']['error'];
      
       // Log file info for debugging
       error_log("File upload attempt: $filename, Size: $fileSize, Type: $fileType, Tmp: $fileTmpName, Error: $fileError");
      
       // Validate file size (max 10MB)
       $maxFileSize = 10 * 1024 * 1024; // 10MB
       if ($fileSize > $maxFileSize) {
           echo json_encode([
               'success' => false,
               'error' => 'File is too large. Maximum size is 10MB.'
           ]);
           return;
       }
      
       // Validate file type
       $allowedTypes = [
           'image/jpeg', 'image/jpg', 'image/png', 'image/gif',
           'application/pdf', 'application/msword',
           'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
       ];
       $allowedExt = ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx'];
      
       // Get file extension
       $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
      
       // Check if file type is allowed
       if (!in_array($fileType, $allowedTypes) || !in_array($ext, $allowedExt)) {
           echo json_encode([
               'success' => false,
               'error' => 'Invalid file type. Only images (JPG, PNG, GIF), PDF, and DOC files are allowed.'
           ]);
           return;
       }
      
       // Additional validation for images
       if (strpos($fileType, 'image/') === 0) {
           $imageInfo = @getimagesize($fileTmpName);
           if ($imageInfo === false) {
               echo json_encode([
                   'success' => false,
                   'error' => 'File is not a valid image.'
               ]);
               return;
           }
          
           // Check image dimensions (optional)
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
      
       // Generate unique filename with original extension
       $newFileName = uniqid('leave_', true) . '_' . time() . '.' . $ext;
       $targetFile = $uploadDir . $newFileName;
      
       // Sanitize filename
       $newFileName = preg_replace("/[^a-zA-Z0-9._-]/", "", $newFileName);
      
       // Move uploaded file
       if (move_uploaded_file($fileTmpName, $targetFile)) {
           // Verify file was saved
           if (file_exists($targetFile) && filesize($targetFile) > 0) {
               $attachmentPath = 'uploads/leave_attachments/' . $newFileName;
               error_log("File saved successfully: $attachmentPath, Size: " . filesize($targetFile));
           } else {
               error_log("File save verification failed: $targetFile");
               echo json_encode([
                   'success' => false,
                   'error' => 'Failed to save file on server.'
               ]);
               return;
           }
       } else {
           // Get PHP upload error message
           $uploadErrors = [
               UPLOAD_ERR_INI_SIZE => 'File exceeds upload_max_filesize directive in php.ini',
               UPLOAD_ERR_FORM_SIZE => 'File exceeds MAX_FILE_SIZE directive in HTML form',
               UPLOAD_ERR_PARTIAL => 'File was only partially uploaded',
               UPLOAD_ERR_NO_FILE => 'No file was uploaded',
               UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder',
               UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk',
               UPLOAD_ERR_EXTENSION => 'PHP extension stopped the file upload'
           ];
          
           $errorMsg = $uploadErrors[$fileError] ?? "Unknown upload error (Code: $fileError)";
           error_log("File move failed: $errorMsg, Tmp: $fileTmpName, Target: $targetFile");
          
           echo json_encode([
               'success' => false,
               'error' => "Failed to upload file: $errorMsg"
           ]);
           return;
       }
   } elseif (isset($_FILES['attachment'])) {
       // File upload error
       $fileError = $_FILES['attachment']['error'];
       if ($fileError !== UPLOAD_ERR_OK && $fileError !== UPLOAD_ERR_NO_FILE) {
           $uploadErrors = [
               UPLOAD_ERR_INI_SIZE => 'File exceeds upload_max_filesize directive in php.ini',
               UPLOAD_ERR_FORM_SIZE => 'File exceeds MAX_FILE_SIZE directive in HTML form',
               UPLOAD_ERR_PARTIAL => 'File was only partially uploaded',
               UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder',
               UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk',
               UPLOAD_ERR_EXTENSION => 'PHP extension stopped the file upload'
           ];
          
           $errorMsg = $uploadErrors[$fileError] ?? "Unknown upload error (Code: $fileError)";
           echo json_encode([
               'success' => false,
               'error' => "File upload error: $errorMsg"
           ]);
           return;
       }
   }
  
   // Insert leave request
   $stmt = $conn->prepare("
       INSERT INTO leave_requests
       (employee_id, leave_type_id, start_date, end_date, total_days, reason, status, attachment)
       VALUES (?, ?, ?, ?, ?, ?, 'Pending', ?)
   ");
   $stmt->bind_param("sississ", $employeeId, $leave_type_id, $start_date, $end_date, $days, $reason, $attachmentPath);
  
   if ($stmt->execute()) {
       $requestId = $stmt->insert_id;
       hr3_leave_requested($requestId, hr3_employee_info($employeeId)[0] ?? null); // tell the approvers
       $stmt->close();
      
       echo json_encode([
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
       echo json_encode([
           'success' => false,
           'error' => 'Database error: ' . $conn->error
       ]);
   }
}




// REST OF YOUR FUNCTIONS (viewLeaveRequests, getLeaveTypes, cancelLeaveRequest, approveLeaveRequest, rejectLeaveRequest, etc.) 
// REMAIN THE SAME AS IN YOUR ORIGINAL CODE...
// [Keep all your other functions exactly as they are]
/**
 * View Leave Requests with Role-Based Access Control
 * FIXED: Removed updated_at column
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
    $viewMode = $_GET['view_mode'] ?? 'all'; // all, pending, department, my
    
    $page = intval($_GET['page'] ?? 1);
    $limit = intval($_GET['limit'] ?? 20);
    $offset = ($page - 1) * $limit;
    
    // Build WHERE clause based on role and view mode
    $whereConditions = [];
    $params = [];
    $types = "";
    
    if ($role === 'Employee') {
        // Employees only see their own requests
        $whereConditions[] = "lr.employee_id = ?";
        $params[] = $employeeId;
        $types .= "s";
    } elseif ($role === 'Manager') {
        if ($viewMode === 'my') {
            // Manager viewing their own requests
            $whereConditions[] = "lr.employee_id = ?";
            $params[] = $employeeId;
            $types .= "s";
        } elseif ($viewMode === 'pending' && $userDepartmentId) {
            // Manager viewing pending requests in their department
            $whereConditions[] = "e.department_id = ?";
            $whereConditions[] = "lr.status = 'Pending'";
            $params[] = $userDepartmentId;
            $types .= "s";
        } elseif ($viewMode === 'department' && $userDepartmentId) {
            // Manager viewing all requests in their department
            $whereConditions[] = "e.department_id = ?";
            $params[] = $userDepartmentId;
            $types .= "s";
        } else {
            // Default: all department requests
            $whereConditions[] = "e.department_id = ?";
            $params[] = $userDepartmentId;
            $types .= "s";
        }
    }
    // Admin: no restriction - sees everything
    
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
    if (!$countStmt) {
        sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $conn->error]);
    }
    if (!empty($params)) {
        $countStmt->bind_param($types, ...$params);
    }
    $countStmt->execute();
    $countResult = $countStmt->get_result()->fetch_assoc();
    $totalRecords = $countResult['total'] ?? 0;
    $countStmt->close();
    
    // Get paginated results - FIXED: Removed updated_at from SELECT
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
    
    if (!$query) {
        sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $conn->error]);
    }
    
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
        
        // Determine if current user can approve/reject this request
        $canApprove = false;
        $canReject = false;
        $canCancel = false;
        
        if ($isSupervisor && $row['status'] === 'Pending') {
            if ($role === 'Admin') {
                $canApprove = true;
                $canReject = true;
            } elseif ($role === 'Manager') {
                // Manager can only approve requests from their department
                if ($row['department_id'] == $userDepartmentId) {
                    $canApprove = true;
                    $canReject = true;
                }
            }
        }
        
        // Employee can cancel their own pending requests
        if ($role === 'Employee' && $row['employee_id'] == $employeeId && $row['status'] === 'Pending') {
            $canCancel = true;
        }
        
        // Manager can cancel requests from their department (pending or approved)
        if ($role === 'Manager' && $row['department_id'] == $userDepartmentId && 
            in_array($row['status'], ['Pending', 'Approved'])) {
            $canCancel = true;
        }
        
        // Admin can cancel any request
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
    
    sendJsonResponse($response);
}

/**
 * Get Leave Types (Gender-based)
 */
function getLeaveTypes($conn, $employeeGender, $employeeId) {
    $response = [
        'success' => true,
        'employee_gender' => $employeeGender,
        'leave_types' => []
    ];
    
    // Get leave types with remaining balance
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
    if (!$query) {
        sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $conn->error]);
    }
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
    
    sendJsonResponse($response);
}

/**
 * Cancel Leave Request
 * FIXED: Removed updated_at references
 */
function cancelLeaveRequest($conn, $empConn, $employeeId, $role, $userDepartmentId) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'error' => 'Invalid request method']);
    }
    
    $requestId = intval($_POST['request_id'] ?? 0);
    
    if (!$requestId) {
        sendJsonResponse(['success' => false, 'error' => 'Request ID required']);
    }
    
    // Check ownership
    $checkQuery = "
        SELECT lr.*, e.department_id 
        FROM leave_requests lr
        JOIN hr3_employeedbhr3.employees e ON lr.employee_id = e.employee_id
        WHERE lr.leave_request_id = ?
    ";
    
    $stmt = $conn->prepare($checkQuery);
    if (!$stmt) {
        sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $conn->error]);
    }
    $stmt->bind_param("i", $requestId);
    $stmt->execute();
    $result = $stmt->get_result();
    $request = $result->fetch_assoc();
    $stmt->close();
    
    if (!$request) {
        sendJsonResponse(['success' => false, 'error' => 'Leave request not found']);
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
        sendJsonResponse(['success' => false, 'error' => 'Permission denied']);
    }
    
    // Check if request can be cancelled
    if (!in_array($request['status'], ['Pending', 'Approved'])) {
        sendJsonResponse(['success' => false, 'error' => 'Only pending or approved requests can be cancelled']);
    }
    
    $conn->begin_transaction();
    
    try {
        // Only if the status is still the one checked above: a second tap must not refund the days twice.
        $updateStmt = $conn->prepare("
            UPDATE leave_requests
            SET status = 'Cancelled'
            WHERE leave_request_id = ? AND status = ?
        ");
        if (!$updateStmt) {
            throw new Exception('Database prepare error: ' . $conn->error);
        }
        $updateStmt->bind_param("is", $requestId, $request['status']);
        $updateStmt->execute();
        $changed = $updateStmt->affected_rows;
        $updateStmt->close();
        if ($changed !== 1) {
            $conn->rollback();
            sendJsonResponse(['success' => false, 'error' => 'This request was already changed. Refresh and try again.']);
        }

        // For approved leaves, need to refund balance
        if ($request['status'] === 'Approved') {
            $updateStmt = $conn->prepare("
                UPDATE employee_leave_balance
                SET used_days = GREATEST(used_days - ?, 0)
                WHERE employee_id = ? AND leave_type_id = ?
            ");
            if ($updateStmt) {
                $updateStmt->bind_param("dsi", $request['total_days'], $request['employee_id'], $request['leave_type_id']);
                $updateStmt->execute();
                $updateStmt->close();
            }
        }

        $conn->commit();
        hr3_leave_decided($requestId, hr3_employee_info($employeeId)[0] ?? null); // tell the employee
        
        sendJsonResponse([
            'success' => true,
            'message' => 'Leave request cancelled successfully',
            'request_id' => $requestId,
            'previous_status' => $request['status']
        ]);
    } catch (Exception $e) {
        $conn->rollback();
        sendJsonResponse(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
    }
}

// ==================== ADMIN/MANAGER FUNCTIONS ====================

/**
 * Approve Leave Request
 * FIXED: Removed updated_at references
 */
function approveLeaveRequest($conn, $empConn, $employeeId, $role, $userDepartmentId, $userId) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'error' => 'Invalid request method']);
    }
    
    $requestId = intval($_POST['request_id'] ?? 0);
    $remarks = trim($_POST['remarks'] ?? '');
    
    if (!$requestId) {
        sendJsonResponse(['success' => false, 'error' => 'Request ID required']);
    }
    
    // Get request details with department
    $checkQuery = "
        SELECT lr.*, e.department_id, e.employee_id, e.user_id
        FROM leave_requests lr
        JOIN hr3_employeedbhr3.employees e ON lr.employee_id = e.employee_id
        WHERE lr.leave_request_id = ?
    ";
    
    $stmt = $conn->prepare($checkQuery);
    if (!$stmt) {
        sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $conn->error]);
    }
    $stmt->bind_param("i", $requestId);
    $stmt->execute();
    $result = $stmt->get_result();
    $request = $result->fetch_assoc();
    $stmt->close();
    
    if (!$request) {
        sendJsonResponse(['success' => false, 'error' => 'Leave request not found']);
    }
    
    // Permission check
    if ($role === 'Manager' && $request['department_id'] != $userDepartmentId) {
        sendJsonResponse(['success' => false, 'error' => 'You can only approve requests from your department']);
    }
    
    if ($request['status'] !== 'Pending') {
        sendJsonResponse(['success' => false, 'error' => 'Only pending requests can be approved']);
    }
    
    // Get approver's name and employee_id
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
    
    // Prepare remarks with approver info
    $currentRemarks = $request['reason'] ?? '';
    $approvalNote = "Approved by $approverName on " . date('Y-m-d H:i:s');
    
    if (!empty($remarks)) {
        $newRemarks = $currentRemarks . " | " . $remarks . " | " . $approvalNote;
    } else {
        $newRemarks = $currentRemarks . " | " . $approvalNote;
    }
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        // Update request status
        $updateStmt = $conn->prepare("
            UPDATE leave_requests 
            SET status = 'Approved', 
                approved_by = ?, 
                approved_date = NOW(),
                reason = ?
            WHERE leave_request_id = ? AND status = 'Pending'
        ");
        if (!$updateStmt) {
            throw new Exception('Database prepare error: ' . $conn->error);
        }
        $updateStmt->bind_param("ssi", $approverId, $newRemarks, $requestId);
        $updateStmt->execute();
        $changed = $updateStmt->affected_rows;
        $updateStmt->close();
        if ($changed !== 1) { // a second tap must not deduct the days twice
            $conn->rollback();
            sendJsonResponse(['success' => false, 'error' => 'This request was already decided. Refresh and try again.']);
        }
        
        // Update leave balance - add used days
        $balanceStmt = $conn->prepare("
            UPDATE employee_leave_balance 
            SET used_days = used_days + ? 
            WHERE employee_id = ? AND leave_type_id = ?
        ");
        if (!$balanceStmt) {
            throw new Exception('Database prepare error: ' . $conn->error);
        }
        $balanceStmt->bind_param("dsi", $request['total_days'], $request['employee_id'], $request['leave_type_id']);
        $balanceStmt->execute();
        $balanceStmt->close();
        
        $conn->commit();
        hr3_leave_decided($requestId, $userId); // tell the employee, with the days left
        
        sendJsonResponse([
            'success' => true,
            'message' => 'Leave request approved successfully',
            'request_id' => $requestId,
            'approved_by' => $approverName,
            'approved_date' => date('Y-m-d H:i:s'),
            'remarks' => $newRemarks
        ]);
    } catch (Exception $e) {
        $conn->rollback();
        sendJsonResponse(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
    }
}

/**
 * Reject Leave Request
 * FIXED: Removed updated_at references
 */
function rejectLeaveRequest($conn, $empConn, $employeeId, $role, $userDepartmentId, $userId) {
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
    
    // Get request details with department
    $checkQuery = "
        SELECT lr.*, e.department_id, e.employee_id
        FROM leave_requests lr
        JOIN hr3_employeedbhr3.employees e ON lr.employee_id = e.employee_id
        WHERE lr.leave_request_id = ?
    ";
    
    $stmt = $conn->prepare($checkQuery);
    if (!$stmt) {
        sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $conn->error]);
    }
    $stmt->bind_param("i", $requestId);
    $stmt->execute();
    $result = $stmt->get_result();
    $request = $result->fetch_assoc();
    $stmt->close();
    
    if (!$request) {
        sendJsonResponse(['success' => false, 'error' => 'Leave request not found']);
    }
    
    // Permission check
    if ($role === 'Manager' && $request['department_id'] != $userDepartmentId) {
        sendJsonResponse(['success' => false, 'error' => 'You can only reject requests from your department']);
    }
    
    if ($request['status'] !== 'Pending') {
        sendJsonResponse(['success' => false, 'error' => 'Only pending requests can be rejected']);
    }
    
    // Get rejecter's name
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
    
    // Prepare remarks with rejecter info
    $currentRemarks = $request['reason'] ?? '';
    $rejectionNote = "Rejected by $rejecterName on " . date('Y-m-d H:i:s') . " - Reason: $rejectionReason";
    $newRemarks = !empty($currentRemarks) ? $currentRemarks . " | " . $rejectionNote : $rejectionNote;
    
    $updateStmt = $conn->prepare("
        UPDATE leave_requests 
        SET status = 'Rejected', 
            approved_by = ?, 
            approved_date = NOW(), 
            reason = ?
        WHERE leave_request_id = ? AND status = 'Pending'
    ");
    if (!$updateStmt) {
        sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $conn->error]);
    }
    $updateStmt->bind_param("ssi", $rejecterId, $newRemarks, $requestId);

    if (!$updateStmt->execute()) {
        sendJsonResponse(['success' => false, 'error' => 'Database error: ' . $conn->error]);
    } elseif ($updateStmt->affected_rows !== 1) {
        sendJsonResponse(['success' => false, 'error' => 'This request was already decided. Refresh and try again.']);
    } else {
        hr3_leave_decided($requestId, $userId); // tell the employee
        sendJsonResponse([
            'success' => true,
            'message' => 'Leave request rejected successfully',
            'request_id' => $requestId,
            'rejected_by' => $rejecterName,
            'rejected_date' => date('Y-m-d H:i:s'),
            'rejection_reason' => $rejectionReason,
            'remarks' => $newRemarks
        ]);
    }
    
    $updateStmt->close();
}

/**
 * Bulk Action on Leave Requests
 * FIXED: Removed updated_at references
 */
function bulkLeaveAction($conn, $empConn, $employeeId, $role, $userDepartmentId, $userId) {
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
    
    // Convert to array if string
    if (is_string($requestIds)) {
        $requestIds = explode(',', $requestIds);
    }
    
    $requestIds = array_map('intval', $requestIds);
    
    // Get user name and employee_id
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
                sendJsonResponse(['success' => false, 'error' => 'Cannot process requests from other departments']);
            }
        }
    }
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        $successCount = 0;
        $failedIds = [];
        
        foreach ($requestIds as $requestId) {
            // Get request details for balance update if approving
            if ($bulkAction === 'Approved') {
                $requestQuery = $conn->prepare("
                    SELECT employee_id, leave_type_id, total_days, status
                    FROM leave_requests
                    WHERE leave_request_id = ? AND status = 'Pending'
                    FOR UPDATE
                "); // locked: a second run waits, then finds it approved and deducts nothing
                if ($requestQuery) {
                    $requestQuery->bind_param("i", $requestId);
                    $requestQuery->execute();
                    $requestResult = $requestQuery->get_result();
                    $request = $requestResult->fetch_assoc();
                    $requestQuery->close();
                    
                    if ($request) {
                        // Update balance
                        $balanceStmt = $conn->prepare("
                            UPDATE employee_leave_balance 
                            SET used_days = used_days + ? 
                            WHERE employee_id = ? AND leave_type_id = ?
                        ");
                        if ($balanceStmt) {
                            $balanceStmt->bind_param("dsi", $request['total_days'], $request['employee_id'], $request['leave_type_id']);
                            $balanceStmt->execute();
                            $balanceStmt->close();
                        }
                    }
                }
            }
            
            // Update request status
            $updateStmt = $conn->prepare("
                UPDATE leave_requests 
                SET status = ?, 
                    approved_by = ?, 
                    approved_date = NOW(), 
                    reason = CONCAT(COALESCE(reason, ''), ' | ', ?)
                WHERE leave_request_id = ? AND status = 'Pending'
            ");
            if ($updateStmt) {
                $updateStmt->bind_param("sssi", $bulkAction, $approverId, $actionNote, $requestId);
                
                if ($updateStmt->execute() && $updateStmt->affected_rows > 0) {
                    $successCount++;
                    hr3_leave_decided($requestId, $userId); // tell each employee
                } else {
                    $failedIds[] = $requestId;
                }
                $updateStmt->close();
            }
        }
        
        $conn->commit();
        
        sendJsonResponse([
            'success' => true,
            'message' => "$successCount request(s) $bulkAction successfully",
            'action' => $bulkAction,
            'processed_count' => $successCount,
            'failed_ids' => $failedIds,
            'action_by' => $userName
        ]);
    } catch (Exception $e) {
        $conn->rollback();
        sendJsonResponse(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
    }
}

/**
 * Assign Leave (Admin/Manager)
 */
function assignLeave($conn, $empConn, $role, $userDepartmentId, $userId) {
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
    
    // Check if manager has permission for this employee
    if ($role === 'Manager') {
        $checkStmt = $empConn->prepare("
            SELECT department_id 
            FROM employees 
            WHERE employee_id = ?
        ");
        if ($checkStmt) {
            $checkStmt->bind_param("s", $employee_id);
            $checkStmt->execute();
            $checkResult = $checkStmt->get_result();
            $employee = $checkResult->fetch_assoc();
            $checkStmt->close();
            
            if (!$employee || $employee['department_id'] != $userDepartmentId) {
                sendJsonResponse(['success' => false, 'error' => 'You can only assign leave to employees in your department']);
            }
        }
    }
    
    // Calculate days
    $start_ts = strtotime($start_date);
    $end_ts = strtotime($end_date);
    
    if ($start_ts === false || $end_ts === false || $start_ts > $end_ts) {
        sendJsonResponse(['success' => false, 'error' => 'Invalid date range']);
    }
    
    $days = ($end_ts - $start_ts) / (60*60*24) + 1;
    
    // Get max days
    $stmt = $conn->prepare("SELECT max_days_per_year FROM leave_types WHERE leave_type_id = ?");
    if (!$stmt) {
        sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $conn->error]);
    }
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
    
    // Check balance
    $balanceQuery = $conn->prepare("
        SELECT total_days, used_days, (total_days - used_days) AS remaining_days
        FROM employee_leave_balance
        WHERE employee_id = ? AND leave_type_id = ?
    ");
    if (!$balanceQuery) {
        sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $conn->error]);
    }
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
    
    // Handle attachment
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
    
    // Get approver ID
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
    
    // Insert leave request
    if ($auto_approve) {
        $stmt = $conn->prepare("
            INSERT INTO leave_requests 
            (employee_id, leave_type_id, start_date, end_date, total_days, reason, status, attachment, approved_by, approved_date, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
        ");
        if (!$stmt) {
            sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $conn->error]);
        }
        $stmt->bind_param("sississss", $employee_id, $leave_type_id, $start_date, $end_date, $days, $reason, $status, $attachmentPath, $approverId);
    } else {
        $stmt = $conn->prepare("
            INSERT INTO leave_requests 
            (employee_id, leave_type_id, start_date, end_date, total_days, reason, status, attachment, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        if (!$stmt) {
            sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $conn->error]);
        }
        $stmt->bind_param("sississs", $employee_id, $leave_type_id, $start_date, $end_date, $days, $reason, $status, $attachmentPath);
    }
    
    if ($stmt->execute()) {
        $requestId = $stmt->insert_id;
        hr3_leave_requested($requestId, $userId); // approvers, or the employee when approved at once
        $stmt->close();
        
        // If auto-approved, update balance
        if ($auto_approve) {
            $updateStmt = $conn->prepare("
                UPDATE employee_leave_balance 
                SET used_days = used_days + ? 
                WHERE employee_id = ? AND leave_type_id = ?
            ");
            if ($updateStmt) {
                $updateStmt->bind_param("dsi", $days, $employee_id, $leave_type_id);
                $updateStmt->execute();
                $updateStmt->close();
            }
        }
        
        sendJsonResponse([
            'success' => true,
            'message' => $auto_approve ? 'Leave assigned and approved successfully' : 'Leave assigned successfully (pending approval)',
            'request_id' => $requestId,
            'status' => $status
        ]);
    } else {
        sendJsonResponse(['success' => false, 'error' => 'Database error: ' . $conn->error]);
    }
}

/**
 * Assign Leave Balance (Admin/Manager)
 */
function assignLeaveBalance($conn, $empConn, $role, $userDepartmentId) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'error' => 'Invalid request method']);
    }
    
    $employee_id = $_POST['employee_id'] ?? '';
    $leave_type_ids = $_POST['leave_type_ids'] ?? [];
    $total_days = intval($_POST['total_days'] ?? 0);
    $action = $_POST['action'] ?? 'add'; // add, update, set
    
    if (!$employee_id || empty($leave_type_ids) || $total_days <= 0) {
        sendJsonResponse(['success' => false, 'error' => 'Missing required fields']);
    }
    
    // Check manager permission
    if ($role === 'Manager') {
        $checkStmt = $empConn->prepare("
            SELECT department_id 
            FROM employees 
            WHERE employee_id = ?
        ");
        if ($checkStmt) {
            $checkStmt->bind_param("s", $employee_id);
            $checkStmt->execute();
            $checkResult = $checkStmt->get_result();
            $employee = $checkResult->fetch_assoc();
            $checkStmt->close();
            
            if (!$employee || $employee['department_id'] != $userDepartmentId) {
                sendJsonResponse(['success' => false, 'error' => 'You can only assign balance to employees in your department']);
            }
        }
    }
    
    // Get employee gender
    $empStmt = $empConn->prepare("SELECT gender FROM employees WHERE employee_id = ?");
    if (!$empStmt) {
        sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $empConn->error]);
    }
    $empStmt->bind_param("s", $employee_id);
    $empStmt->execute();
    $empResult = $empStmt->get_result();
    $employeeData = $empResult->fetch_assoc();
    $empStmt->close();
    
    $empGender = $employeeData['gender'] ?? 'Both';
    
    // Convert to array if string
    if (is_string($leave_type_ids)) {
        $leave_type_ids = explode(',', $leave_type_ids);
    }
    
    $leave_type_ids = array_map('intval', $leave_type_ids);
    $successCount = 0;
    $skipped = [];
    
    foreach ($leave_type_ids as $leave_type_id) {
        if ($leave_type_id <= 0) continue;
        
        // Check leave type gender compatibility
        $ltStmt = $conn->prepare("SELECT leave_name, gender FROM leave_types WHERE leave_type_id = ?");
        if (!$ltStmt) continue;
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
        
        // Check if balance exists
        $checkBalance = $conn->prepare("
            SELECT id, total_days, used_days 
            FROM employee_leave_balance 
            WHERE employee_id = ? AND leave_type_id = ?
        ");
        if (!$checkBalance) continue;
        $checkBalance->bind_param("si", $employee_id, $leave_type_id);
        $checkBalance->execute();
        $existingBalance = $checkBalance->get_result()->fetch_assoc();
        $checkBalance->close();
        
        if ($existingBalance) {
            // Update existing
            if ($action === 'add') {
                $newTotal = $existingBalance['total_days'] + $total_days;
            } elseif ($action === 'set') {
                $newTotal = $total_days;
            } else {
                $newTotal = $total_days; // default
            }
            
            // Ensure used_days doesn't exceed new total
            $usedDays = min($existingBalance['used_days'], $newTotal);
            
            $updateStmt = $conn->prepare("
                UPDATE employee_leave_balance 
                SET total_days = ?, used_days = ? 
                WHERE id = ?
            ");
            if ($updateStmt) {
                $updateStmt->bind_param("iii", $newTotal, $usedDays, $existingBalance['id']);
                if ($updateStmt->execute()) {
                    $successCount++;
                    hr3_notify_leave_balance($employee_id, $leave_type_id, $existingBalance['total_days'], $newTotal, $GLOBALS['userId'] ?? null); // bell only
                }
                $updateStmt->close();
            }
        } else {
            // Insert new
            $insertStmt = $conn->prepare("
                INSERT INTO employee_leave_balance (employee_id, leave_type_id, total_days, used_days) 
                VALUES (?, ?, ?, 0)
            ");
            if ($insertStmt) {
                $insertStmt->bind_param("sii", $employee_id, $leave_type_id, $total_days);
                if ($insertStmt->execute()) {
                    $successCount++;
                    hr3_notify_leave_balance($employee_id, $leave_type_id, null, $total_days, $GLOBALS['userId'] ?? null); // bell only
                }
                $insertStmt->close();
            }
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
        sendJsonResponse(['success' => false, 'error' => 'Query failed: ' . $conn->error]);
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
    
    sendJsonResponse([
        'success' => true,
        'role' => $role,
        'balances' => $balances,
        'summary' => $totalSummary
    ]);
}

/**
 * Update Leave Balance (Admin/Manager)
 */
function updateLeaveBalance($conn, $role) {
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
        $stmt = $conn->prepare("
            UPDATE employee_leave_balance 
            SET total_days = ?, used_days = ?, updated_at = NOW() 
            WHERE id = ?
        ");
        if (!$stmt) {
            sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $conn->error]);
        }
        $stmt->bind_param("iii", $total_days, $used_days, $balance_id);
    } else {
        $stmt = $conn->prepare("
            UPDATE employee_leave_balance 
            SET total_days = ?, updated_at = NOW() 
            WHERE id = ?
        ");
        if (!$stmt) {
            sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $conn->error]);
        }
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
            'balance_id' => $balance_id,
            'total_days' => $total_days,
            'used_days' => $used_days
        ]);
    } else {
        sendJsonResponse(['success' => false, 'error' => 'Database error: ' . $conn->error]);
    }
    
    $stmt->close();
}

/**
 * Delete Leave Balance (Admin/Manager)
 */
function deleteLeaveBalance($conn, $role) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(['success' => false, 'error' => 'Invalid request method']);
    }
    
    $balance_id = intval($_POST['balance_id'] ?? 0);
    
    if (!$balance_id) {
        sendJsonResponse(['success' => false, 'error' => 'Balance ID required']);
    }
    
    $stmt = $conn->prepare("DELETE FROM employee_leave_balance WHERE id = ?");
    if (!$stmt) {
        sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $conn->error]);
    }
    $stmt->bind_param("i", $balance_id);
    
    if ($stmt->execute()) {
        sendJsonResponse([
            'success' => true,
            'message' => 'Leave balance deleted successfully',
            'balance_id' => $balance_id
        ]);
    } else {
        sendJsonResponse(['success' => false, 'error' => 'Database error: ' . $conn->error]);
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
    
    sendJsonResponse([
        'success' => true,
        'department_id' => $deptId,
        'employees' => $employees
    ]);
}

/**
 * Get Leave Filter Data (Admin/Manager)
 */
function getLeaveFilterData($conn, $empConn, $role, $userDepartmentId) {
    $response = [
        'success' => true,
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
    if ($deptResult) {
        while ($row = $deptResult->fetch_assoc()) {
            $departments[] = $row;
        }
    }
    $response['filters']['departments'] = $departments;
    
    // Get leave types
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
    
    // Status options
    $response['filters']['statuses'] = [
        ['value' => '', 'label' => 'All'],
        ['value' => 'Pending', 'label' => 'Pending'],
        ['value' => 'Approved', 'label' => 'Approved'],
        ['value' => 'Rejected', 'label' => 'Rejected'],
        ['value' => 'Cancelled', 'label' => 'Cancelled']
    ];
    
    sendJsonResponse($response);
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
    
    sendJsonResponse([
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
    
    sendJsonResponse([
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
    
    // Build WHERE clause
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
    
    // Overall stats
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
        sendJsonResponse(['success' => false, 'error' => 'Stats query failed: ' . $conn->error]);
    }
    $stats = $statsResult->fetch_assoc();
    
    // Monthly breakdown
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
    
    // Leave type breakdown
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
    
    sendJsonResponse([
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
 * Download Attachment (Role-based)
 */
function downloadAttachment($conn, $empConn, $employeeId, $role, $userDepartmentId) {
    $requestId = intval($_GET['request_id'] ?? $_POST['request_id'] ?? 0);
    
    if (!$requestId) {
        sendJsonResponse(['success' => false, 'error' => 'Request ID required']);
    }
    
    // Get attachment path with permission check
    $query = "
        SELECT lr.attachment, lr.employee_id, e.department_id
        FROM leave_requests lr
        JOIN hr3_employeedbhr3.employees e ON lr.employee_id = e.employee_id
        WHERE lr.leave_request_id = ?
    ";
    
    $stmt = $conn->prepare($query);
    if (!$stmt) {
        sendJsonResponse(['success' => false, 'error' => 'Database prepare error: ' . $conn->error]);
    }
    $stmt->bind_param("i", $requestId);
    $stmt->execute();
    $result = $stmt->get_result();
    $request = $result->fetch_assoc();
    $stmt->close();
    
    if (!$request || empty($request['attachment'])) {
        sendJsonResponse(['success' => false, 'error' => 'Attachment not found']);
    }
    
    // Check permissions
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
    
    // Clear output buffer before sending file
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

// Close connections
$mainConn->close();
$empConn->close();
?>





