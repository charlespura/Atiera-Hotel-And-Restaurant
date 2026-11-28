<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
header('Content-Type: application/json');
error_reporting(E_ALL);

// Include mobile heartbeat file
require_once __DIR__ . '/../../config/mobile_heartbeat.php';
updateMobileApiHeartbeat('Mobile Claims API', 'success', null, 'mobile_claimsApi.php');

// --------------------
// Include databases
// --------------------
include __DIR__ . '/../../config/database/employee.php'; // Employee DB
$empConn = $conn;

include __DIR__ . '/../../config/database/main.php';   // Claims DB (also has user roles)
require_once __DIR__ . '/../../app/Support/hr3_notifications.php'; // HR3 notifications (no database triggers)
$claimsConn = $conn;

// --------------------
// Get parameters
// --------------------
$userId = $_GET['user_id'] ?? null;
$action = $_GET['action'] ?? $_POST['action'] ?? 'view_claims';

// Try to get user_id from JSON input
if (!$userId) {
    $jsonInput = file_get_contents('php://input');
    if (!empty($jsonInput)) {
        $data = json_decode($jsonInput, true);
        if ($data && isset($data['user_id'])) {
            $userId = $data['user_id'];
            if (!isset($_GET['action']) && isset($data['action'])) {
                $action = $data['action'];
            }
        }
    }
}

if (!$userId) {
    echo json_encode(['success' => false, 'error' => 'User ID is required']);
    exit();
}

// --------------------
// Fetch employee info from employee DB
// --------------------
$empQuery = $empConn->prepare("
    SELECT employee_id, CONCAT(first_name,' ',last_name) AS fullname, 
           department_id, position_id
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
$userDepartmentId = $employee['department_id'];

// --------------------
// Get user role from main DB (where user_roles table exists)
// --------------------
$roleQuery = $claimsConn->prepare("
    SELECT r.name AS role_name
    FROM user_roles ur
    LEFT JOIN roles r ON ur.role_id = r.role_id
    WHERE ur.user_id = ?
    LIMIT 1
");
$roleQuery->bind_param("s", $userId);
$roleQuery->execute();
$roleResult = $roleQuery->get_result();
$roleData = $roleResult->fetch_assoc();

// Role from RBAC permissions for the claims module (hr3_role_for_user() in rbac.php),
// not the first role name found: Super Admin, HR3 Admin and other roles work too.
require_once __DIR__ . '/../../bootstrap/paths.php';
require_once __DIR__ . '/../../app/Support/rbac.php';
$role = hr3_role_for_user($claimsConn, (string) $userId, 'claims');

// Check if user has multiple roles
if (strpos($role, ',') !== false) {
    $roleArray = explode(',', $role);
    $role = trim($roleArray[0]);
}

// Determine permissions
$claimPermissions = hr3_permissions_for_user($claimsConn, (string) $userId);
$canApproveReject = isset($claimPermissions['claims.approve']);
$canPay = isset($claimPermissions['claims.pay']);
$canViewAll = in_array($claimPermissions['claims.view'] ?? null, ['department', 'all'], true);
$canCancelAll = in_array($role, ['Admin', 'Manager']);

// Debug info (you can remove this in production)
$debugInfo = [
    'user_id' => $userId,
    'employee_id' => $employeeId,
    'department_id' => $userDepartmentId,
    'role' => $role,
    'permissions' => [
        'can_approve_reject' => $canApproveReject,
        'can_pay' => $canPay,
        'can_view_all' => $canViewAll,
        'can_cancel_all' => $canCancelAll
    ]
];

// --------------------
// Get data from JSON or POST
// --------------------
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

// --------------------
// API Action Router with RBAC
// --------------------
switch ($action) {
    case 'view_claims':
        viewClaims($claimsConn, $empConn, $employeeId, $role, $userDepartmentId, $canViewAll);
        break;
    
    case 'view_single':
        viewSingleClaim($claimsConn, $empConn, $employeeId, $role, $userDepartmentId, $canViewAll);
        break;
    
    case 'create':
        createClaim($claimsConn, $employeeId);
        break;
    
    case 'update':
        updateClaim($claimsConn, $employeeId);
        break;
    
    case 'submit':
        submitClaim($claimsConn, $employeeId);
        break;
    
    case 'cancel':
        cancelClaim($claimsConn, $empConn, $employeeId, $role, $userDepartmentId, $canCancelAll);
        break;
    
    case 'approve_claim':
        approveClaim($claimsConn, $empConn, $employeeId, $role, $userDepartmentId, $canApproveReject);
        break;
    
    case 'reject_claim':
        rejectClaim($claimsConn, $empConn, $employeeId, $role, $userDepartmentId, $canApproveReject);
        break;
    
    case 'pay_claim':
        payClaim($claimsConn, $empConn, $employeeId, $role, $canPay);
        break;
    
    case 'bulk_claim_action':
        bulkClaimAction($claimsConn, $empConn, $employeeId, $role, $userDepartmentId, $canApproveReject, $canCancelAll);
        break;
    
    case 'event_types':
        getEventTypes($claimsConn);
        break;
    
    case 'currency_list':
        getCurrencies($claimsConn);
        break;
    
    case 'expense_types':
        getExpenseTypes($claimsConn);
        break;
    
    case 'add_expense':
        addExpense($claimsConn, $employeeId);
        break;
    
    case 'remove_expense':
        removeExpense($claimsConn, $employeeId);
        break;
    
    case 'add_attachment':
        addAttachment($claimsConn, $employeeId);
        break;
    
    case 'remove_attachment':
        removeAttachment($claimsConn, $employeeId);
        break;
    
    case 'add_comment':
        addComment($claimsConn, $employeeId);
        break;
    
    case 'get_filters':
        getClaimFilters($claimsConn, $empConn, $role, $userDepartmentId);
        break;
    
    case 'get_stats':
        getClaimStats($claimsConn, $empConn, $employeeId, $role, $userDepartmentId);
        break;
    
    case 'debug_info':
        // Debug endpoint to check user info
        echo json_encode([
            'success' => true,
            'debug_info' => $debugInfo
        ]);
        break;
    
    default:
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
        break;
}

// --------------------
// Function: View Claims with RBAC
// --------------------
function viewClaims($conn, $empConn, $employeeId, $role, $userDepartmentId, $canViewAll) {
    $response = [
        'success' => true,
        'employee_id' => $employeeId,
        'role' => $role,
        'can_approve_reject' => in_array($role, ['Admin', 'Manager', 'Finance']),
        'can_pay' => in_array($role, ['Admin', 'Finance']),
        'claims' => []
    ];
    
    // Optional filters
    $status = $_GET['status'] ?? null;
    $month = $_GET['month'] ?? null;
    $year = $_GET['year'] ?? null;
    $departmentId = $_GET['department_id'] ?? null;
    $employeeFilterId = $_GET['employee_id'] ?? null;
    $limit = intval($_GET['limit'] ?? 50);
    $offset = intval($_GET['offset'] ?? 0);
    
    // Build WHERE clause with RBAC
    $whereClause = "WHERE 1=1";
    $params = [];
    $paramTypes = "";
    
    // Employee can only see their own claims
    if ($role === 'Employee') {
        $whereClause .= " AND c.employee_id = ?";
        $params[] = $employeeId;
        $paramTypes .= "s";
    }
    // Manager can see claims from their department
    elseif ($role === 'Manager' && $userDepartmentId) {
        $whereClause .= " AND e.department_id = ?";
        $params[] = $userDepartmentId;
        $paramTypes .= "s";
    }
    // Admin/Finance can see all (no restriction)
    
    // Apply additional filters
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
    
    $query = $conn->prepare("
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
        // Determine permissions for this specific claim
        $canEdit = ($row['employee_id'] === $employeeId && $row['status'] === 'Initiated');
        $canCancel = ($row['employee_id'] === $employeeId || 
                     (in_array($role, ['Admin', 'Manager']) && 
                      in_array($row['status'], ['Initiated', 'Submitted'])));
        $canApproveReject = in_array($role, ['Admin', 'Manager', 'Finance']) && 
                           $row['status'] === 'Submitted';
        $canPay = in_array($role, ['Admin', 'Finance']) && 
                  $row['status'] === 'Approved';
        
        // Additional check for managers - only their department
        if ($role === 'Manager') {
            if ($row['department_id'] !== $userDepartmentId) {
                $canCancel = false;
                $canApproveReject = false;
            }
        }
        
        $response['claims'][] = [
            'claim_id' => $row['claim_id'],
            'reference_id' => $row['reference_id'],
            'employee_id' => $row['employee_id'],
            'employee_name' => $row['employee_name'],
            'department_id' => $row['department_id'],
            'department_name' => $row['department_name'],
            'event_type_id' => $row['event_type_id'],
            'event_name' => $row['event_name'],
            'status' => $row['status'],
            'currency_code' => $row['currency_code'],
            'currency_name' => $row['currency_name'],
            'remarks' => $row['remarks'],
            'total_amount' => floatval($row['total_amount']),
            'cancelled_by' => $row['cancelled_by'],
            'cancelled_reason' => $row['cancelled_reason'],
            'cancelled_at' => $row['cancelled_at'],
            'paid_by' => $row['paid_by'],
            'paid_at' => $row['paid_at'],
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
            'expense_count' => intval($row['expense_count']),
            'attachment_count' => intval($row['attachment_count']),
            'permissions' => [
                'can_edit' => $canEdit,
                'can_cancel' => $canCancel,
                'can_approve_reject' => $canApproveReject,
                'can_pay' => $canPay,
                'can_add_comment' => true
            ]
        ];
    }
    
    // Get total count for pagination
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
    
    $countQuery = $conn->prepare("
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
    
    echo json_encode($response);
}

// --------------------
// Function: View Single Claim with RBAC
// --------------------
function viewSingleClaim($conn, $empConn, $employeeId, $role, $userDepartmentId, $canViewAll) {
    $claimId = $_GET['claim_id'] ?? $_POST['claim_id'] ?? null;
    
    if (!$claimId) {
        echo json_encode(['success' => false, 'error' => 'Claim ID is required']);
        return;
    }
    
    // Check if user has permission to view this claim
    $permissionQuery = $conn->prepare("
        SELECT c.*, e.department_id
        FROM claims c
        LEFT JOIN hr3_employeedbhr3.employees e ON c.employee_id = e.employee_id
        WHERE c.claim_id = ?
    ");
    $permissionQuery->bind_param("s", $claimId);
    $permissionQuery->execute();
    $permissionResult = $permissionQuery->get_result()->fetch_assoc();
    
    if (!$permissionResult) {
        echo json_encode(['success' => false, 'error' => 'Claim not found']);
        return;
    }
    
    // RBAC check
    if ($role === 'Employee' && $permissionResult['employee_id'] !== $employeeId) {
        echo json_encode(['success' => false, 'error' => 'Access denied']);
        return;
    }
    
    if ($role === 'Manager' && $permissionResult['department_id'] !== $userDepartmentId) {
        echo json_encode(['success' => false, 'error' => 'Access denied']);
        return;
    }
    
    // Continue with original viewSingleClaim logic...
    $response = [
        'success' => true,
        'claim_id' => $claimId,
        'role' => $role,
        'permissions' => [
            'can_edit' => ($permissionResult['employee_id'] === $employeeId && $permissionResult['status'] === 'Initiated'),
            'can_cancel' => ($permissionResult['employee_id'] === $employeeId || 
                            in_array($role, ['Admin', 'Manager'])) && 
                           in_array($permissionResult['status'], ['Initiated', 'Submitted']),
            'can_approve' => in_array($role, ['Admin', 'Manager', 'Finance']) && 
                            $permissionResult['status'] === 'Submitted',
            'can_reject' => in_array($role, ['Admin', 'Manager', 'Finance']) && 
                           $permissionResult['status'] === 'Submitted',
            'can_pay' => in_array($role, ['Admin', 'Finance']) && 
                        $permissionResult['status'] === 'Approved'
        ],
        'claim_details' => null,
        'expenses' => [],
        'attachments' => [],
        'comments' => []
    ];
    
    // Additional manager department check
    if ($role === 'Manager') {
        if ($permissionResult['department_id'] !== $userDepartmentId) {
            $response['permissions']['can_cancel'] = false;
            $response['permissions']['can_approve'] = false;
            $response['permissions']['can_reject'] = false;
        }
    }
    
    // Get claim details
    $query = $conn->prepare("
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
    $result = $query->get_result();
    $claim = $result->fetch_assoc();
    
    $response['claim_details'] = [
        'claim_id' => $claim['claim_id'],
        'reference_id' => $claim['reference_id'],
        'employee_id' => $claim['employee_id'],
        'employee_name' => $claim['employee_name'],
        'department_id' => $claim['department_id'],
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
    
    // Get expenses
    $expQuery = $conn->prepare("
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
            'amount' => floatval($expense['amount']),
            'created_at' => $expense['created_at']
        ];
    }
    
    // Get attachments
    $attQuery = $conn->prepare("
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
            $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://';
            $host = $_SERVER['HTTP_HOST'];
            $baseUrl = $protocol . $host . dirname($_SERVER['PHP_SELF']);
            $attachmentUrl = rtrim($baseUrl, '/') . '/' . ltrim($attachment['file_path'], '/');
        }
        
        $response['attachments'][] = [
            'attachment_id' => $attachment['attachment_id'],
            'file_name' => $attachment['file_name'],
            'file_type' => $attachment['file_type'],
            'file_size' => intval($attachment['file_size']),
            'description' => $attachment['description'],
            'file_path' => $attachment['file_path'],
            'file_url' => $attachmentUrl,
            'date_added' => $attachment['date_added'],
            'added_by' => $attachment['added_by'],
            'added_by_name' => $attachment['added_by_name']
        ];
    }
    
    // Get comments
    $comQuery = $conn->prepare("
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
            'employee_id' => $comment['employee_id'],
            'employee_name' => $comment['employee_name'],
            'comment_text' => $comment['comment_text'],
            'created_at' => $comment['created_at']
        ];
    }
    
    echo json_encode($response);
}

// --------------------
// Function: Approve Claim
// --------------------
function approveClaim($conn, $empConn, $employeeId, $role, $userDepartmentId, $canApproveReject) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'error' => 'Invalid request method. Use POST.']);
        return;
    }
    
    if (!$canApproveReject) {
        echo json_encode(['success' => false, 'error' => 'Permission denied']);
        return;
    }
    
    $data = getRequestData();
    $claimId = $data['claim_id'] ?? null;
    $remarks = trim($data['remarks'] ?? '');
    
    if (!$claimId) {
        echo json_encode(['success' => false, 'error' => 'Claim ID is required']);
        return;
    }
    
    // Check claim exists and get details for permission check
    $checkQuery = $conn->prepare("
        SELECT c.*, e.department_id
        FROM claims c
        LEFT JOIN hr3_employeedbhr3.employees e ON c.employee_id = e.employee_id
        WHERE c.claim_id = ?
    ");
    $checkQuery->bind_param("s", $claimId);
    $checkQuery->execute();
    $checkResult = $checkQuery->get_result()->fetch_assoc();
    
    if (!$checkResult) {
        echo json_encode(['success' => false, 'error' => 'Claim not found']);
        return;
    }
    
    // Check claim is in correct status
    if ($checkResult['status'] !== 'Submitted') {
        echo json_encode(['success' => false, 'error' => 'Only Submitted claims can be approved']);
        return;
    }
    
    // RBAC permission check
    if ($role === 'Manager' && $checkResult['department_id'] !== $userDepartmentId) {
        echo json_encode(['success' => false, 'error' => 'You can only approve claims from your department']);
        return;
    }
    
    // Get approver name
    $approverQuery = $empConn->prepare("
        SELECT CONCAT(first_name, ' ', last_name) AS fullname
        FROM employees
        WHERE employee_id = ?
    ");
    $approverQuery->bind_param("s", $employeeId);
    $approverQuery->execute();
    $approverResult = $approverQuery->get_result()->fetch_assoc();
    $approverName = $approverResult['fullname'] ?? 'Unknown User';
    
    // Update claim
    $stmt = $conn->prepare("
        UPDATE claims 
        SET status = 'Approved',
            remarks = CONCAT(COALESCE(remarks, ''), ' | Approved by ', ?, ' on ', NOW()),
            updated_at = NOW()
        WHERE claim_id = ?
    ");
    $stmt->bind_param("ss", $approverName, $claimId);
    
    if ($stmt->execute()) {
        // Add comment about approval
        $commentId = uniqid('com_', true);
        $commentStmt = $conn->prepare("
            INSERT INTO claim_comments 
            (comment_id, claim_id, employee_id, comment_text) 
            VALUES (?, ?, ?, ?)
        ");
        $commentText = "Claim approved by " . $approverName . (!empty($remarks) ? ". Remarks: " . $remarks : "");
        $commentStmt->bind_param("ssss", $commentId, $claimId, $employeeId, $commentText);
        $commentStmt->execute();
        
        hr3_claim_decided($claimId, $GLOBALS['userId'] ?? null); // tell the employee, and whoever pays it
        echo json_encode([
            'success' => true,
            'message' => 'Claim approved successfully',
            'new_status' => 'Approved'
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => 'Database error: ' . $conn->error
        ]);
    }
}

// --------------------
// Function: Reject Claim
// --------------------
function rejectClaim($conn, $empConn, $employeeId, $role, $userDepartmentId, $canApproveReject) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'error' => 'Invalid request method. Use POST.']);
        return;
    }
    
    if (!$canApproveReject) {
        echo json_encode(['success' => false, 'error' => 'Permission denied']);
        return;
    }
    
    $data = getRequestData();
    $claimId = $data['claim_id'] ?? null;
    $reason = trim($data['reason'] ?? '');
    
    if (!$claimId || empty($reason)) {
        echo json_encode(['success' => false, 'error' => 'Claim ID and rejection reason are required']);
        return;
    }
    
    // Check claim exists and get details for permission check
    $checkQuery = $conn->prepare("
        SELECT c.*, e.department_id
        FROM claims c
        LEFT JOIN hr3_employeedbhr3.employees e ON c.employee_id = e.employee_id
        WHERE c.claim_id = ?
    ");
    $checkQuery->bind_param("s", $claimId);
    $checkQuery->execute();
    $checkResult = $checkQuery->get_result()->fetch_assoc();
    
    if (!$checkResult) {
        echo json_encode(['success' => false, 'error' => 'Claim not found']);
        return;
    }
    
    // Check claim is in correct status
    if ($checkResult['status'] !== 'Submitted') {
        echo json_encode(['success' => false, 'error' => 'Only Submitted claims can be rejected']);
        return;
    }
    
    // RBAC permission check
    if ($role === 'Manager' && $checkResult['department_id'] !== $userDepartmentId) {
        echo json_encode(['success' => false, 'error' => 'You can only reject claims from your department']);
        return;
    }
    
    // Get rejecter name
    $rejecterQuery = $empConn->prepare("
        SELECT CONCAT(first_name, ' ', last_name) AS fullname
        FROM employees
        WHERE employee_id = ?
    ");
    $rejecterQuery->bind_param("s", $employeeId);
    $rejecterQuery->execute();
    $rejecterResult = $rejecterQuery->get_result()->fetch_assoc();
    $rejecterName = $rejecterResult['fullname'] ?? 'Unknown User';
    
    // Update claim
    $stmt = $conn->prepare("
        UPDATE claims 
        SET status = 'Rejected',
            remarks = CONCAT(COALESCE(remarks, ''), ' | Rejected by ', ?, ' on ', NOW(), '. Reason: ', ?),
            updated_at = NOW()
        WHERE claim_id = ?
    ");
    $stmt->bind_param("sss", $rejecterName, $reason, $claimId);
    
    if ($stmt->execute()) {
        // Add comment about rejection
        $commentId = uniqid('com_', true);
        $commentStmt = $conn->prepare("
            INSERT INTO claim_comments 
            (comment_id, claim_id, employee_id, comment_text) 
            VALUES (?, ?, ?, ?)
        ");
        $commentText = "Claim rejected by " . $rejecterName . ". Reason: " . $reason;
        $commentStmt->bind_param("ssss", $commentId, $claimId, $employeeId, $commentText);
        $commentStmt->execute();
        
        hr3_claim_decided($claimId, $GLOBALS['userId'] ?? null, $reason); // tell the employee, with the reason
        echo json_encode([
            'success' => true,
            'message' => 'Claim rejected successfully',
            'new_status' => 'Rejected'
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => 'Database error: ' . $conn->error
        ]);
    }
}

// --------------------
// Function: Pay Claim
// --------------------
function payClaim($conn, $empConn, $employeeId, $role, $canPay) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'error' => 'Invalid request method. Use POST.']);
        return;
    }
    
    if (!$canPay) {
        echo json_encode(['success' => false, 'error' => 'Permission denied. Only Admin or Finance can mark claims as paid.']);
        return;
    }
    
    $data = getRequestData();
    $claimId = $data['claim_id'] ?? null;
    $paidBy = trim($data['paid_by'] ?? '');
    
    if (!$claimId) {
        echo json_encode(['success' => false, 'error' => 'Claim ID is required']);
        return;
    }
    
    // Check claim exists and is approved
    $checkQuery = $conn->prepare("
        SELECT * FROM claims 
        WHERE claim_id = ? AND status = 'Approved'
    ");
    $checkQuery->bind_param("s", $claimId);
    $checkQuery->execute();
    $checkResult = $checkQuery->get_result()->fetch_assoc();
    
    if (!$checkResult) {
        echo json_encode(['success' => false, 'error' => 'Claim not found or not approved']);
        return;
    }
    
    // Get payer name
    $payerQuery = $empConn->prepare("
        SELECT CONCAT(first_name, ' ', last_name) AS fullname
        FROM employees
        WHERE employee_id = ?
    ");
    $payerQuery->bind_param("s", $employeeId);
    $payerQuery->execute();
    $payerResult = $payerQuery->get_result()->fetch_assoc();
    $payerName = $payerResult['fullname'] ?? 'Unknown User';
    
    // Update claim
    $stmt = $conn->prepare("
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
        // Add comment about payment
        $commentId = uniqid('com_', true);
        $commentStmt = $conn->prepare("
            INSERT INTO claim_comments 
            (comment_id, claim_id, employee_id, comment_text) 
            VALUES (?, ?, ?, ?)
        ");
        $commentText = "Claim marked as paid by " . $payerName;
        $commentStmt->bind_param("ssss", $commentId, $claimId, $employeeId, $commentText);
        $commentStmt->execute();
        
        hr3_claim_decided($claimId, $GLOBALS['userId'] ?? null); // tell the employee
        echo json_encode([
            'success' => true,
            'message' => 'Claim marked as paid successfully',
            'new_status' => 'Paid',
            'paid_by' => $paidByName,
            'paid_at' => date('Y-m-d H:i:s')
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => 'Database error: ' . $conn->error
        ]);
    }
}

// --------------------
// Function: Cancel Claim with RBAC
// --------------------
function cancelClaim($conn, $empConn, $employeeId, $role, $userDepartmentId, $canCancelAll) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'error' => 'Invalid request method. Use POST.']);
        return;
    }
    
    $data = getRequestData();
    $claimId = $data['claim_id'] ?? null;
    $reason = trim($data['reason'] ?? '');
    
    if (!$claimId) {
        echo json_encode(['success' => false, 'error' => 'Claim ID is required']);
        return;
    }
    
    if (empty($reason)) {
        echo json_encode(['success' => false, 'error' => 'Cancellation reason is required']);
        return;
    }
    
    // Check claim exists and get details for permission check
    $checkQuery = $conn->prepare("
        SELECT c.*, e.department_id
        FROM claims c
        LEFT JOIN hr3_employeedbhr3.employees e ON c.employee_id = e.employee_id
        WHERE c.claim_id = ?
    ");
    $checkQuery->bind_param("s", $claimId);
    $checkQuery->execute();
    $checkResult = $checkQuery->get_result()->fetch_assoc();
    
    if (!$checkResult) {
        echo json_encode(['success' => false, 'error' => 'Claim not found']);
        return;
    }
    
    // Check claim is in cancelable status
    if (!in_array($checkResult['status'], ['Initiated', 'Submitted'])) {
        echo json_encode(['success' => false, 'error' => 'Only Initiated or Submitted claims can be cancelled']);
        return;
    }
    
    // RBAC permission check
    $canCancel = false;
    if ($checkResult['employee_id'] === $employeeId) {
        $canCancel = true;
    } elseif ($canCancelAll) {
        if ($role === 'Manager' && $checkResult['department_id'] !== $userDepartmentId) {
            echo json_encode(['success' => false, 'error' => 'You can only cancel claims from your department']);
            return;
        }
        $canCancel = true;
    }
    
    if (!$canCancel) {
        echo json_encode(['success' => false, 'error' => 'Permission denied']);
        return;
    }
    
    $stmt = $conn->prepare("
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
        echo json_encode([
            'success' => true,
            'message' => 'Claim cancelled successfully'
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => 'Failed to cancel claim'
        ]);
    }
}

// --------------------
// Function: Bulk Claim Action
// --------------------
function bulkClaimAction($conn, $empConn, $employeeId, $role, $userDepartmentId, $canApproveReject, $canCancelAll) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'error' => 'Invalid request method. Use POST.']);
        return;
    }
    
    $data = getRequestData();
    $bulkAction = $data['bulk_action'] ?? '';
    $claimIds = $data['claim_ids'] ?? [];
    $remarks = $data['remarks'] ?? '';
    
    if (!in_array($bulkAction, ['Approved', 'Rejected', 'Cancelled'])) {
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
        return;
    }
    
    if (empty($claimIds)) {
        echo json_encode(['success' => false, 'error' => 'No claims selected']);
        return;
    }
    
    // Convert to array if it's a comma-separated string
    if (is_string($claimIds)) {
        $claimIds = explode(',', $claimIds);
    }
    
    // Check permissions for each action
    if (in_array($bulkAction, ['Approved', 'Rejected']) && !$canApproveReject) {
        echo json_encode(['success' => false, 'error' => 'Permission denied for ' . $bulkAction]);
        return;
    }
    
    if ($bulkAction === 'Cancelled' && !$canCancelAll) {
        echo json_encode(['success' => false, 'error' => 'Permission denied for cancellation']);
        return;
    }
    
    // Get user who is performing the action
    $userQuery = $empConn->prepare("
        SELECT CONCAT(first_name, ' ', last_name) AS fullname
        FROM employees
        WHERE employee_id = ?
    ");
    $userQuery->bind_param("s", $employeeId);
    $userQuery->execute();
    $userResult = $userQuery->get_result()->fetch_assoc();
    $userName = $userResult['fullname'] ?? 'Unknown User';
    
    // For managers, verify all claims are from their department
    if ($role === 'Manager') {
        $escapedIds = array_map(function($id) use ($conn) {
            return "'" . $conn->real_escape_string($id) . "'";
        }, $claimIds);
        $idsList = implode(',', $escapedIds);
        
        $checkQuery = $conn->query("
            SELECT COUNT(*) as invalid_count
            FROM claims c
            LEFT JOIN hr3_employeedbhr3.employees e ON c.employee_id = e.employee_id
            WHERE c.claim_id IN ($idsList)
            AND e.department_id != '" . $conn->real_escape_string($userDepartmentId) . "'
        ");
        
        $checkResult = $checkQuery->fetch_assoc();
        if ($checkResult['invalid_count'] > 0) {
            echo json_encode(['success' => false, 'message' => 'Cannot process claims from other departments']);
            return;
        }
    }
    
    // Update all claims
    $escapedIds = array_map(function($id) use ($conn) {
        return "'" . $conn->real_escape_string($id) . "'";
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
                $updateSql .= ". Reason: " . $conn->real_escape_string($remarks);
            }
            $updateSql .= "')";
            break;
        case 'Cancelled':
            $updateSql .= "status = 'Cancelled', ";
            $updateSql .= "cancelled_by = '$employeeId', ";
            $updateSql .= "cancelled_reason = '" . $conn->real_escape_string($remarks) . "', ";
            $updateSql .= "cancelled_at = NOW(), ";
            $updateSql .= "remarks = CONCAT(COALESCE(remarks, ''), ' | Bulk cancelled by $userName on " . date('Y-m-d H:i:s') . "')";
            break;
    }
    
    $updateSql .= ", updated_at = NOW() WHERE claim_id IN ($idsList)";
    
    // Add status filters based on action: approve and reject submitted claims, cancel drafts and submitted ones
    $statusFilter = $bulkAction === 'Cancelled' ? "status IN ('Initiated', 'Submitted')" : "status = 'Submitted'";
    $updateSql .= " AND $statusFilter";
    // Only the claims this update changes get a message (the others were already decided)
    $changing = $conn->query("SELECT claim_id FROM claims WHERE claim_id IN ($idsList) AND $statusFilter")->fetch_all(MYSQLI_ASSOC);

    if ($conn->query($updateSql)) {
        $affectedRows = $conn->affected_rows;
        foreach ($changing as $row) {
            hr3_claim_decided($row['claim_id'], $GLOBALS['userId'] ?? null, $bulkAction === 'Rejected' ? $remarks : null); // tell each employee
        }

        echo json_encode([
            'success' => true,
            'message' => "$affectedRows claim(s) $bulkAction successfully",
            'count' => $affectedRows,
            'action_by' => $userName
        ]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Database error: ' . $conn->error]);
    }
}

// --------------------
// Function: Get Claim Filters
// --------------------
function getClaimFilters($conn, $empConn, $role, $userDepartmentId) {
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
    while ($row = $deptResult->fetch_assoc()) {
        $departments[] = ['value' => $row['department_id'], 'label' => $row['name']];
    }
    $response['filters']['departments'] = $departments;
    
    // Get employees for filter
    $empFilterQuery = "SELECT employee_id, CONCAT(first_name, ' ', last_name) as name FROM hr3_employeedbhr3.employees";
    
    if ($role === 'Manager' && $userDepartmentId) {
        $empFilterQuery .= " WHERE department_id = '" . $empConn->real_escape_string($userDepartmentId) . "'";
    }
    
    $empFilterQuery .= " ORDER BY first_name, last_name";
    $empFilterResult = $empConn->query($empFilterQuery);
    
    $employees = [];
    while ($row = $empFilterResult->fetch_assoc()) {
        $employees[] = ['value' => $row['employee_id'], 'label' => $row['name']];
    }
    $response['filters']['employees'] = $employees;
    
    // Status options
    $response['filters']['statuses'] = [
        ['value' => '', 'label' => 'All'],
        ['value' => 'Initiated', 'label' => 'Initiated'],
        ['value' => 'Submitted', 'label' => 'Submitted'],
        ['value' => 'Approved', 'label' => 'Approved'],
        ['value' => 'Rejected', 'label' => 'Rejected'],
        ['value' => 'Cancelled', 'label' => 'Cancelled'],
        ['value' => 'Paid', 'label' => 'Paid']
    ];
    
    echo json_encode($response);
}

// --------------------
// Function: Get Claim Stats
// --------------------
function getClaimStats($conn, $empConn, $employeeId, $role, $userDepartmentId) {
    // Build WHERE clause with RBAC
    $whereClause = "WHERE 1=1";
    
    if ($role === 'Employee') {
        $whereClause .= " AND c.employee_id = '" . $conn->real_escape_string($employeeId) . "'";
    } elseif ($role === 'Manager' && $userDepartmentId) {
        $whereClause .= " AND e.department_id = '" . $conn->real_escape_string($userDepartmentId) . "'";
    }
    
    $sql = "
    SELECT 
        COUNT(*) as total_claims,
        COUNT(CASE WHEN c.status = 'Initiated' THEN 1 END) as initiated_count,
        COUNT(CASE WHEN c.status = 'Submitted' THEN 1 END) as submitted_count,
        COUNT(CASE WHEN c.status = 'Approved' THEN 1 END) as approved_count,
        COUNT(CASE WHEN c.status = 'Rejected' THEN 1 END) as rejected_count,
        COUNT(CASE WHEN c.status = 'Cancelled' THEN 1 END) as cancelled_count,
        COUNT(CASE WHEN c.status = 'Paid' THEN 1 END) as paid_count,
        SUM(c.total_amount) as total_amount_sum,
        AVG(c.total_amount) as average_amount,
        COUNT(DISTINCT c.employee_id) as unique_employees,
        COUNT(DISTINCT e.department_id) as unique_departments
    FROM claims c
    LEFT JOIN hr3_employeedbhr3.employees e ON c.employee_id = e.employee_id
    $whereClause
    ";
    
    $result = $conn->query($sql);
    $stats = $result->fetch_assoc();
    
    echo json_encode([
        'success' => true,
        'stats' => $stats
    ]);
}

// --------------------
// Function: Create Claim (Updated to read JSON)
// --------------------
function createClaim($conn, $employeeId) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'error' => 'Invalid request method. Use POST.']);
        return;
    }
    
    // Get data from JSON or POST
    $data = getRequestData();
    
    // Generate reference ID (YYYYMMDDHHMMSS)
    $referenceId = date('YmdHis');
    
    // Get data
    $eventTypeId = $data['event_type_id'] ?? null;
    $currencyCode = $data['currency_code'] ?? 'PHP';
    $remarks = trim($data['remarks'] ?? '');
    
    // Validate required fields
    if (!$eventTypeId) {
        echo json_encode(['success' => false, 'error' => 'Event type is required']);
        return;
    }
    
    // Generate claim ID
    $claimId = 'claim_' . uniqid();
    
    // Insert claim
    $stmt = $conn->prepare("
        INSERT INTO claims 
        (claim_id, employee_id, reference_id, event_type_id, status, currency_code, remarks) 
        VALUES (?, ?, ?, ?, 'Initiated', ?, ?)
    ");
    $stmt->bind_param("ssssss", $claimId, $employeeId, $referenceId, $eventTypeId, $currencyCode, $remarks);
    
    if ($stmt->execute()) {
        $stmt->close();
        
        echo json_encode([
            'success' => true,
            'message' => 'Claim created successfully',
            'claim_id' => $claimId,
            'reference_id' => $referenceId,
            'details' => [
                'event_type_id' => $eventTypeId,
                'currency_code' => $currencyCode,
                'status' => 'Initiated',
                'remarks' => $remarks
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
// Function: Update Claim (Updated to read JSON)
// --------------------
function updateClaim($conn, $employeeId) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'error' => 'Invalid request method. Use POST.']);
        return;
    }
    
    // Get data from JSON or POST
    $data = getRequestData();
    
    $claimId = $data['claim_id'] ?? null;
    $eventTypeId = $data['event_type_id'] ?? null;
    $currencyCode = $data['currency_code'] ?? null;
    $remarks = trim($data['remarks'] ?? '');
    
    if (!$claimId) {
        echo json_encode(['success' => false, 'error' => 'Claim ID is required']);
        return;
    }
    
    // Check if claim belongs to employee and is in editable state
    $checkQuery = $conn->prepare("
        SELECT status FROM claims 
        WHERE claim_id = ? AND employee_id = ?
    ");
    $checkQuery->bind_param("ss", $claimId, $employeeId);
    $checkQuery->execute();
    $checkResult = $checkQuery->get_result()->fetch_assoc();
    
    if (!$checkResult) {
        echo json_encode(['success' => false, 'error' => 'Claim not found or access denied']);
        return;
    }
    
    if ($checkResult['status'] !== 'Initiated') {
        echo json_encode(['success' => false, 'error' => 'Only Initiated claims can be modified']);
        return;
    }
    
    // Build update query dynamically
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
        echo json_encode(['success' => false, 'error' => 'No fields to update']);
        return;
    }
    
    $params[] = $claimId;
    $params[] = $employeeId;
    $paramTypes .= "ss";
    
    $query = "UPDATE claims SET " . implode(', ', $updates) . " 
              WHERE claim_id = ? AND employee_id = ?";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param($paramTypes, ...$params);
    
    if ($stmt->execute()) {
        echo json_encode([
            'success' => true,
            'message' => 'Claim updated successfully'
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => 'Database error: ' . $conn->error
        ]);
    }
}

// --------------------
// Function: Submit Claim (Updated to read JSON)
// --------------------
function submitClaim($conn, $employeeId) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'error' => 'Invalid request method. Use POST.']);
        return;
    }
    
    // Get data from JSON or POST
    $data = getRequestData();
    
    $claimId = $data['claim_id'] ?? null;
    
    if (!$claimId) {
        echo json_encode(['success' => false, 'error' => 'Claim ID is required']);
        return;
    }
    
    // Check if claim has at least one expense
    $expenseCheck = $conn->prepare("
        SELECT COUNT(*) as expense_count 
        FROM claim_expenses 
        WHERE claim_id = ?
    ");
    $expenseCheck->bind_param("s", $claimId);
    $expenseCheck->execute();
    $expenseResult = $expenseCheck->get_result()->fetch_assoc();
    
    if ($expenseResult['expense_count'] == 0) {
        echo json_encode(['success' => false, 'error' => 'Cannot submit claim without expenses']);
        return;
    }
    
    // Update claim status
    $stmt = $conn->prepare("
        UPDATE claims 
        SET status = 'Submitted', updated_at = NOW() 
        WHERE claim_id = ? AND employee_id = ? AND status = 'Initiated'
    ");
    $stmt->bind_param("ss", $claimId, $employeeId);
    
    if ($stmt->execute() && $stmt->affected_rows > 0) {
        hr3_claim_submitted($claimId, $GLOBALS['userId'] ?? null); // tell the approvers
        echo json_encode([
            'success' => true,
            'message' => 'Claim submitted successfully'
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => 'Failed to submit claim. Make sure it exists and is in Initiated status.'
        ]);
    }
}

// --------------------
// Function: Get Event Types
// --------------------
function getEventTypes($conn) {
    $response = [
        'success' => true,
        'event_types' => []
    ];
    
    $query = $conn->prepare("
        SELECT 
            event_type_id,
            event_name,
            description
        FROM claim_event_types
        WHERE is_active = 1
        ORDER BY event_name
    ");
    $query->execute();
    $result = $query->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $response['event_types'][] = [
            'event_type_id' => $row['event_type_id'],
            'event_name' => $row['event_name'],
            'description' => $row['description']
        ];
    }
    
    echo json_encode($response);
}

// --------------------
// Function: Get Currencies
// --------------------
function getCurrencies($conn) {
    $response = [
        'success' => true,
        'currencies' => []
    ];
    
    $query = $conn->prepare("
        SELECT 
            currency_code,
            currency_name
        FROM currencies
        WHERE is_active = 1
        ORDER BY currency_code
    ");
    $query->execute();
    $result = $query->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $response['currencies'][] = [
            'currency_code' => $row['currency_code'],
            'currency_name' => $row['currency_name']
        ];
    }
    
    echo json_encode($response);
}

// --------------------
// Function: Get Expense Types
// --------------------
function getExpenseTypes($conn) {
    $response = [
        'success' => true,
        'expense_types' => []
    ];
    
    $query = $conn->prepare("
        SELECT 
            expense_type_id,
            expense_name,
            description
        FROM claim_expense_types
        WHERE is_active = 1
        ORDER BY expense_name
    ");
    $query->execute();
    $result = $query->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $response['expense_types'][] = [
            'expense_type_id' => $row['expense_type_id'],
            'expense_name' => $row['expense_name'],
            'description' => $row['description']
        ];
    }
    
    echo json_encode($response);
}

// --------------------
// Function: Add Expense (Updated to read JSON)
// --------------------
function addExpense($conn, $employeeId) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'error' => 'Invalid request method. Use POST.']);
        return;
    }
    
    // Get data from JSON or POST
    $data = getRequestData();
    
    $claimId = $data['claim_id'] ?? null;
    $expenseTypeId = $data['expense_type_id'] ?? null;
    $expenseDate = $data['expense_date'] ?? null;
    $note = trim($data['note'] ?? '');
    $amount = floatval($data['amount'] ?? 0);
    
    // Validate required fields
    if (!$claimId || !$expenseTypeId || !$expenseDate || $amount <= 0) {
        echo json_encode(['success' => false, 'error' => 'Missing required fields or invalid amount']);
        return;
    }
    
    // Check if claim belongs to employee and is in editable state
    $checkQuery = $conn->prepare("
        SELECT status FROM claims 
        WHERE claim_id = ? AND employee_id = ?
    ");
    $checkQuery->bind_param("ss", $claimId, $employeeId);
    $checkQuery->execute();
    $checkResult = $checkQuery->get_result()->fetch_assoc();
    
    if (!$checkResult) {
        echo json_encode(['success' => false, 'error' => 'Claim not found or access denied']);
        return;
    }
    
    if ($checkResult['status'] !== 'Initiated') {
        echo json_encode(['success' => false, 'error' => 'Expenses can only be added to Initiated claims']);
        return;
    }
    
    // Generate expense ID
    $expenseId = 'exp_' . uniqid();
    
    // Insert expense
    $stmt = $conn->prepare("
        INSERT INTO claim_expenses 
        (expense_id, claim_id, expense_type_id, expense_date, note, amount) 
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmt->bind_param("sssssd", $expenseId, $claimId, $expenseTypeId, $expenseDate, $note, $amount);
    
    if ($stmt->execute()) {
        // Update total amount in claim
        $updateTotal = $conn->prepare("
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
        
        echo json_encode([
            'success' => true,
            'message' => 'Expense added successfully',
            'expense_id' => $expenseId,
            'details' => [
                'expense_type_id' => $expenseTypeId,
                'expense_date' => $expenseDate,
                'note' => $note,
                'amount' => $amount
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
// Function: Remove Expense (Updated to read JSON)
// --------------------
function removeExpense($conn, $employeeId) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'error' => 'Invalid request method. Use POST.']);
        return;
    }
    
    // Get data from JSON or POST
    $data = getRequestData();
    
    $claimId = $data['claim_id'] ?? null;
    $expenseId = $data['expense_id'] ?? null;
    
    if (!$claimId || !$expenseId) {
        echo json_encode(['success' => false, 'error' => 'Claim ID and Expense ID are required']);
        return;
    }
    
    // Check if claim belongs to employee and is in editable state
    $checkQuery = $conn->prepare("
        SELECT status FROM claims 
        WHERE claim_id = ? AND employee_id = ?
    ");
    $checkQuery->bind_param("ss", $claimId, $employeeId);
    $checkQuery->execute();
    $checkResult = $checkQuery->get_result()->fetch_assoc();
    
    if (!$checkResult) {
        echo json_encode(['success' => false, 'error' => 'Claim not found or access denied']);
        return;
    }
    
    if ($checkResult['status'] !== 'Initiated') {
        echo json_encode(['success' => false, 'error' => 'Expenses can only be removed from Initiated claims']);
        return;
    }
    
    // Delete expense
    $stmt = $conn->prepare("
        DELETE FROM claim_expenses 
        WHERE expense_id = ? AND claim_id = ?
    ");
    $stmt->bind_param("ss", $expenseId, $claimId);
    
    if ($stmt->execute() && $stmt->affected_rows > 0) {
        // Update total amount in claim
        $updateTotal = $conn->prepare("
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
        
        echo json_encode([
            'success' => true,
            'message' => 'Expense removed successfully'
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => 'Failed to remove expense'
        ]);
    }
}
// --------------------
// Function: Add Attachment (Updated to handle multipart/form-data)
// --------------------
// --------------------
// Function: Add Attachment (Fixed to handle multipart/form-data correctly)
// --------------------
function addAttachment($conn, $defaultEmployeeId) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'error' => 'Invalid request method. Use POST.']);
        return;
    }
    
    // Get user_id from GET parameters (since it's in the URL)
    $userId = $_GET['user_id'] ?? null;
    
    // Also check POST for backward compatibility
    if (!$userId) {
$userId = $_GET['user_id'] ?? $_POST['user_id'] ?? null;
    }
    
    // If still not found, use default
    if (!$userId) {
        $userId = $defaultEmployeeId;
    }
    
    // Debug logging
    error_log("addAttachment - User ID: " . $userId);
    
    // For file uploads, use $_POST to get parameters
    $claimId = $_POST['claim_id'] ?? null;
    $description = trim($_POST['description'] ?? '');
 $userId = $_GET['user_id'] ?? $_POST['user_id'] ?? null;
    $employeeIdFromPost = $_POST['employee_id'] ?? null; // Get employee_id directly from POST
    
    // Debug logging
    error_log("addAttachment - User ID from POST: " . $userId);
    error_log("addAttachment - Employee ID from parameter: " . $defaultEmployeeId);
    error_log("addAttachment - Employee ID from POST: " . $employeeIdFromPost);
    error_log("addAttachment - Claim ID: " . $claimId);
    
    if (!$claimId) {
        echo json_encode(['success' => false, 'error' => 'Claim ID is required']);
        return;
    }
    
    if (!$userId) {
        echo json_encode(['success' => false, 'error' => 'User ID is required']);
        return;
    }
    
    // Determine which employee ID to use
    $employeeId = $employeeIdFromPost ?: $defaultEmployeeId;
    
    // If we still don't have employeeId, try to get it from the database using userId
    if (!$employeeId) {
        error_log("addAttachment - No employee ID provided, trying to get from database");
        
        // Try to query the employee database
        // Note: This assumes the claims database can access the employee database
        $empQuery = $conn->prepare("
            SELECT employee_id
            FROM hr3_employeedbhr3.employees
            WHERE user_id = ?
        ");
        if ($empQuery) {
            $empQuery->bind_param("s", $userId);
            $empQuery->execute();
            $result = $empQuery->get_result();
            $employee = $result->fetch_assoc();
            
            if ($employee) {
                $employeeId = $employee['employee_id'];
                error_log("addAttachment - Found employee_id from DB: " . $employeeId);
            } else {
                echo json_encode(['success' => false, 'error' => 'Employee not found for user_id: ' . $userId]);
                return;
            }
        } else {
            error_log("addAttachment - Failed to prepare employee query: " . $conn->error);
            echo json_encode(['success' => false, 'error' => 'Cannot retrieve employee information']);
            return;
        }
    }
    
    if (!$employeeId) {
        echo json_encode(['success' => false, 'error' => 'Employee ID is required and could not be determined']);
        return;
    }
    
    // Check if claim belongs to employee
    $checkQuery = $conn->prepare("
        SELECT status FROM claims 
        WHERE claim_id = ? AND employee_id = ?
    ");
    $checkQuery->bind_param("ss", $claimId, $employeeId);
    $checkQuery->execute();
    $checkResult = $checkQuery->get_result()->fetch_assoc();
    
    if (!$checkResult) {
        echo json_encode(['success' => false, 'error' => 'Claim not found or access denied']);
        return;
    }
    
    // Check if claim is not cancelled or paid
    if (in_array($checkResult['status'], ['Cancelled', 'Paid'])) {
        echo json_encode(['success' => false, 'error' => 'Cannot add attachments to ' . $checkResult['status'] . ' claims']);
        return;
    }
    
    // File upload handling
    if (!isset($_FILES['attachment']) || $_FILES['attachment']['error'] !== UPLOAD_ERR_OK) {
        $errorCode = $_FILES['attachment']['error'] ?? 'UPLOAD_ERR_NO_FILE';
        echo json_encode(['success' => false, 'error' => 'File upload failed. Error code: ' . $errorCode]);
        return;
    }
    
    $uploadDir = __DIR__ . '/../claims/uploads/';
    
    // Create directory if it doesn't exist
    if (!is_dir($uploadDir)) {
        if (!mkdir($uploadDir, 0777, true)) {
            error_log("Failed to create directory: $uploadDir");
            echo json_encode(['success' => false, 'error' => 'Failed to create upload directory']);
            return;
        }
    }
    
    // Check directory permissions
    if (!is_writable($uploadDir)) {
        error_log("Directory not writable: $uploadDir");
        echo json_encode(['success' => false, 'error' => 'Upload directory is not writable']);
        return;
    }
    
    $filename = basename($_FILES['attachment']['name']);
    $fileSize = $_FILES['attachment']['size'];
    $fileType = $_FILES['attachment']['type'];
    $fileTmpName = $_FILES['attachment']['tmp_name'];
    
    // Validate file size (max 10MB)
    $maxFileSize = 10 * 1024 * 1024;
    if ($fileSize > $maxFileSize) {
        echo json_encode(['success' => false, 'error' => 'File is too large. Maximum size is 10MB']);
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
        echo json_encode(['success' => false, 'error' => 'Invalid file type. Only images (JPG, PNG, GIF), PDF, and DOC files are allowed']);
        return;
    }
    
    // Generate unique filename
    $newFileName = uniqid('claim_', true) . '_' . time() . '.' . $ext;
    $targetFile = $uploadDir . $newFileName;
    
    // Move uploaded file
    if (move_uploaded_file($fileTmpName, $targetFile)) {
        // Generate attachment ID
        $attachmentId = uniqid('att_', true);
        
        // Insert attachment record
        $stmt = $conn->prepare("
            INSERT INTO claim_attachments 
            (attachment_id, claim_id, file_name, file_type, file_size, description, file_path, added_by) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $relativePath = 'claims/uploads/' . $newFileName;
        $stmt->bind_param("ssssisss", $attachmentId, $claimId, $filename, $fileType, $fileSize, $description, $relativePath, $employeeId);
        
        if ($stmt->execute()) {
            echo json_encode([
                'success' => true,
                'message' => 'Attachment added successfully',
                'attachment_id' => $attachmentId,
                'file_name' => $filename,
                'file_url' => $relativePath
            ]);
        } else {
            // Delete uploaded file if DB insert failed
            unlink($targetFile);
            echo json_encode([
                'success' => false,
                'error' => 'Database error: ' . $conn->error
            ]);
        }
    } else {
        echo json_encode(['success' => false, 'error' => 'Failed to save file']);
    }
}
// --------------------
// Function: Remove Attachment (Updated to read JSON)
// --------------------
function removeAttachment($conn, $employeeId) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'error' => 'Invalid request method. Use POST.']);
        return;
    }
    
    // Get data from JSON or POST
    $data = getRequestData();
    
    $claimId = $data['claim_id'] ?? null;
    $attachmentId = $data['attachment_id'] ?? null;
    
    if (!$claimId || !$attachmentId) {
        echo json_encode(['success' => false, 'error' => 'Claim ID and Attachment ID are required']);
        return;
    }
    
    // Check if claim belongs to employee and attachment exists
    $checkQuery = $conn->prepare("
        SELECT ca.file_path, c.status 
        FROM claim_attachments ca
        JOIN claims c ON ca.claim_id = c.claim_id
        WHERE ca.attachment_id = ? AND ca.claim_id = ? AND c.employee_id = ?
    ");
    $checkQuery->bind_param("sss", $attachmentId, $claimId, $employeeId);
    $checkQuery->execute();
    $checkResult = $checkQuery->get_result()->fetch_assoc();
    
    if (!$checkResult) {
        echo json_encode(['success' => false, 'error' => 'Attachment not found or access denied']);
        return;
    }
    
    // Check if claim is in editable state
    if ($checkResult['status'] !== 'Initiated') {
        echo json_encode(['success' => false, 'error' => 'Attachments can only be removed from Initiated claims']);
        return;
    }
    
    // Delete attachment record
    $stmt = $conn->prepare("
        DELETE FROM claim_attachments 
        WHERE attachment_id = ? AND claim_id = ?
    ");
    $stmt->bind_param("ss", $attachmentId, $claimId);
    
    if ($stmt->execute() && $stmt->affected_rows > 0) {
        // Delete file from server
        $filePath = __DIR__ . '/../' . $checkResult['file_path'];
        if (file_exists($filePath)) {
            unlink($filePath);
        }
        
        echo json_encode([
            'success' => true,
            'message' => 'Attachment removed successfully'
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => 'Failed to remove attachment'
        ]);
    }
}

// --------------------
// Function: Add Comment (Updated to read JSON)
// --------------------
function addComment($conn, $employeeId) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'error' => 'Invalid request method. Use POST.']);
        return;
    }
    
    // Get data from JSON or POST
    $data = getRequestData();
    
    $claimId = $data['claim_id'] ?? null;
    $commentText = trim($data['comment_text'] ?? '');
    
    if (!$claimId || empty($commentText)) {
        echo json_encode(['success' => false, 'error' => 'Claim ID and comment text are required']);
        return;
    }
    
    // Check if claim exists and belongs to employee or is viewable
    $checkQuery = $conn->prepare("
        SELECT claim_id FROM claims 
        WHERE claim_id = ? AND (employee_id = ? OR status IN ('Submitted', 'Approved', 'Rejected'))
    ");
    $checkQuery->bind_param("ss", $claimId, $employeeId);
    $checkQuery->execute();
    $checkResult = $checkQuery->get_result()->fetch_assoc();
    
    if (!$checkResult) {
        echo json_encode(['success' => false, 'error' => 'Claim not found or access denied']);
        return;
    }
    
    // Generate comment ID
    $commentId = uniqid('com_', true);
    
    // Insert comment
    $stmt = $conn->prepare("
        INSERT INTO claim_comments 
        (comment_id, claim_id, employee_id, comment_text) 
        VALUES (?, ?, ?, ?)
    ");
    $stmt->bind_param("ssss", $commentId, $claimId, $employeeId, $commentText);
    
    if ($stmt->execute()) {
        echo json_encode([
            'success' => true,
            'message' => 'Comment added successfully',
            'comment_id' => $commentId
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => 'Database error: ' . $conn->error
        ]);
    }
}
// --------------------
// KEEP ALL OTHER EXISTING FUNCTIONS AS THEY ARE
// (createClaim, updateClaim, submitClaim, getEventTypes, getCurrencies,
//  getExpenseTypes, addExpense, removeExpense, addAttachment, 
//  removeAttachment, addComment)
// --------------------

// Note: The functions above (createClaim, updateClaim, etc.) remain unchanged
// from your original code. Only the RBAC-related functions and modifications
// have been shown here for clarity.

// Close connections at the end
$claimsConn->close();
$empConn->close();
?>