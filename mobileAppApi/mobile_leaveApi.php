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
$action = $_GET['action'] ?? $_POST['action'] ?? 'view_balance'; // Default action

if (!$userId) {
    echo json_encode(['success' => false, 'error' => 'User ID is required']);
    exit();
}

// --------------------
// Fetch employee info
// --------------------
$empQuery = $empConn->prepare("
    SELECT employee_id, CONCAT(first_name,' ',last_name) AS fullname, gender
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

// --------------------
// API Action Router
// --------------------
switch ($action) {
    case 'view_balance':
        viewLeaveBalance($mainConn, $employeeId, $employeeGender);
        break;
    
    case 'submit_request':
        submitLeaveRequest($mainConn, $employeeId);
        break;
    
    case 'view_requests':
        viewLeaveRequests($mainConn, $employeeId);
        break;
    
    case 'leave_types':
        getLeaveTypes($mainConn, $employeeGender);
        break;
    
    default:
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
        break;
}

// --------------------
// Function: View Leave Balance
// --------------------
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
    
    // Get leave balance with leave type info
    $query = $conn->prepare("
        SELECT 
            elb.leave_type_id,
            lt.leave_name,
            lt.description,
            lt.max_days_per_year,
            lt.gender,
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
            'total_days' => floatval($row['total_days']),
            'used_days' => floatval($row['used_days']),
            'remaining_days' => floatval($row['remaining_days'])
        ];
        
        // Update totals
        $response['total_summary']['total_days'] += floatval($row['total_days']);
        $response['total_summary']['used_days'] += floatval($row['used_days']);
        $response['total_summary']['remaining_days'] += floatval($row['remaining_days']);
    }
    
    echo json_encode($response);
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

// --------------------
// Function: View Leave Requests
// --------------------
function viewLeaveRequests($conn, $employeeId) {
    $response = [
        'success' => true,
        'employee_id' => $employeeId,
        'requests' => []
    ];
    
    // Get leave requests with leave type info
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
            CONCAT(e.first_name, ' ', e.last_name) AS approver_name
        FROM leave_requests lr
        JOIN leave_types lt ON lr.leave_type_id = lt.leave_type_id
        LEFT JOIN hr3_employeedbhr3.employees e ON lr.approved_by = e.employee_id
        WHERE lr.employee_id = ?
        ORDER BY lr.created_at DESC
    ");
    $query->bind_param("s", $employeeId);
    $query->execute();
    $result = $query->get_result();
    
    while ($row = $result->fetch_assoc()) {
        // Build full URL for attachment if it exists
        $attachmentUrl = null;
        if (!empty($row['attachment'])) {
            // Check if it's already a full URL
            if (filter_var($row['attachment'], FILTER_VALIDATE_URL)) {
                $attachmentUrl = $row['attachment'];
            } else {
                // Build full URL
                $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://';
                $host = $_SERVER['HTTP_HOST'];
                $baseUrl = $protocol . $host . dirname($_SERVER['PHP_SELF']);
                $attachmentUrl = rtrim($baseUrl, '/') . '/' . ltrim($row['attachment'], '/');
            }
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
            'approver_name' => $row['approver_name'],
            'approved_date' => $row['approved_date'],
            'created_at' => $row['created_at']
        ];
    }
    
    echo json_encode($response);
}

// --------------------
// Function: Get Available Leave Types
// --------------------
function getLeaveTypes($conn, $employeeGender) {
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
            lt.is_paid
        FROM leave_types lt
        WHERE lt.gender = 'Both' OR lt.gender = ?
        ORDER BY lt.leave_name
    ");
    $query->bind_param("s", $employeeGender);
    $query->execute();
    $result = $query->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $response['leave_types'][] = [
            'leave_type_id' => $row['leave_type_id'],
            'leave_name' => $row['leave_name'],
            'description' => $row['description'],
            'max_days_per_year' => $row['max_days_per_year'],
            'gender' => $row['gender'],
            'is_paid' => (bool)$row['is_paid']
        ];
    }
    
    echo json_encode($response);
}

// --------------------
// Function: Download Attachment (New)
// --------------------
function downloadAttachment($conn, $requestId, $employeeId) {
    // Verify the request belongs to the employee
    $stmt = $conn->prepare("
        SELECT attachment 
        FROM leave_requests 
        WHERE leave_request_id = ? AND employee_id = ?
    ");
    $stmt->bind_param("is", $requestId, $employeeId);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    if (!$result || empty($result['attachment'])) {
        echo json_encode(['success' => false, 'error' => 'Attachment not found']);
        return;
    }
    
    $attachmentPath = __DIR__ . '/../' . $result['attachment'];
    
    if (!file_exists($attachmentPath)) {
        echo json_encode(['success' => false, 'error' => 'File not found on server']);
        return;
    }
    
    // Get file info
    $fileName = basename($attachmentPath);
    $fileSize = filesize($attachmentPath);
    $fileType = mime_content_type($attachmentPath);
    
    // Send file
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
?>