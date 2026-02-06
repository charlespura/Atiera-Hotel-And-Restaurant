<?php
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);
// Include mobile heartbeat file
require_once '../config/mobile_heartbeat.php';

// Update heartbeat for this mobile API endpoint with PHP filename
updateMobileApiHeartbeat('Mobile Claims API', 'success', null, 'mobile_claimsApi.php');

// --------------------
// Include databases
// --------------------
include __DIR__ . '/../dbconnection/dbEmployee.php'; // Employee DB
$empConn = $conn;

include __DIR__ . '/../dbconnection/mainDb.php';   // Claims DB
$claimsConn = $conn;

// --------------------
// Get parameters from both GET and JSON POST
// --------------------
$userId = $_GET['user_id'] ?? null;
$action = $_GET['action'] ?? $_POST['action'] ?? 'view_claims'; // Default action

// If no user_id in GET, check POST data
if (!$userId) {
    // Try to get from POST
    $userId = $_POST['user_id'] ?? null;
}

// If still no user_id, check JSON input
if (!$userId) {
    // Read JSON input
    $jsonInput = file_get_contents('php://input');
    if (!empty($jsonInput)) {
        $data = json_decode($jsonInput, true);
        if ($data && isset($data['user_id'])) {
            $userId = $data['user_id'];
            // Also get action from JSON if not already set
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
// Fetch employee info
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

// --------------------
// Get data from JSON or POST for POST actions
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
// API Action Router
// --------------------
switch ($action) {
    case 'view_claims':
        viewClaims($claimsConn, $employeeId);
        break;
    
    case 'view_single':
        viewSingleClaim($claimsConn, $_GET['claim_id'] ?? null);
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
        cancelClaim($claimsConn, $employeeId);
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
    
    default:
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
        break;
}

// --------------------
// Function: View Claims
// --------------------
function viewClaims($conn, $employeeId) {
    $response = [
        'success' => true,
        'employee_id' => $employeeId,
        'claims' => []
    ];
    
    // Optional filters
    $status = $_GET['status'] ?? null;
    $month = $_GET['month'] ?? null;
    $year = $_GET['year'] ?? null;
    $limit = intval($_GET['limit'] ?? 50);
    $offset = intval($_GET['offset'] ?? 0);
    
    // Build WHERE clause
    $whereClause = "WHERE c.employee_id = ?";
    $params = [$employeeId];
    $paramTypes = "s";
    
    if ($status) {
        $whereClause .= " AND c.status = ?";
        $params[] = $status;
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
            c.event_type_id,
            cet.event_name,
            c.status,
            c.currency_code,
            cur.currency_name,
            c.remarks,
            c.total_amount,
            c.created_at,
            c.updated_at,
            COUNT(ce.expense_id) as expense_count,
            COUNT(ca.attachment_id) as attachment_count
        FROM claims c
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
    
    $query->bind_param($paramTypes, ...$params);
    $query->execute();
    $result = $query->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $response['claims'][] = [
            'claim_id' => $row['claim_id'],
            'reference_id' => $row['reference_id'],
            'event_type_id' => $row['event_type_id'],
            'event_name' => $row['event_name'],
            'status' => $row['status'],
            'currency_code' => $row['currency_code'],
            'currency_name' => $row['currency_name'],
            'remarks' => $row['remarks'],
            'total_amount' => floatval($row['total_amount']),
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
            'expense_count' => intval($row['expense_count']),
            'attachment_count' => intval($row['attachment_count'])
        ];
    }
    
    // Get total count for pagination
    $countQuery = $conn->prepare("
        SELECT COUNT(*) as total 
        FROM claims c
        WHERE c.employee_id = ?
    ");
    $countQuery->bind_param("s", $employeeId);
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
// Function: View Single Claim
// --------------------
function viewSingleClaim($conn, $claimId) {
    if (!$claimId) {
        echo json_encode(['success' => false, 'error' => 'Claim ID is required']);
        return;
    }
    
    $response = [
        'success' => true,
        'claim_id' => $claimId,
        'claim_details' => null,
        'expenses' => [],
        'attachments' => [],
        'comments' => []
    ];
    
    // Get claim details
    $query = $conn->prepare("
        SELECT 
            c.*,
            cet.event_name,
            cur.currency_name,
            e.first_name,
            e.last_name,
            CONCAT(e.first_name, ' ', e.last_name) as employee_name
        FROM claims c
        LEFT JOIN claim_event_types cet ON c.event_type_id = cet.event_type_id
        LEFT JOIN currencies cur ON c.currency_code = cur.currency_code
        LEFT JOIN hr3_employeedbhr3.employees e ON c.employee_id = e.employee_id
        WHERE c.claim_id = ?
    ");
    $query->bind_param("s", $claimId);
    $query->execute();
    $result = $query->get_result();
    
    $claim = $result->fetch_assoc();
    
    if (!$claim) {
        echo json_encode(['success' => false, 'error' => 'Claim not found']);
        return;
    }
    
    $response['claim_details'] = [
        'claim_id' => $claim['claim_id'],
        'reference_id' => $claim['reference_id'],
        'employee_id' => $claim['employee_id'],
        'employee_name' => $claim['employee_name'],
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
        // Build full URL for attachment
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
// Function: Cancel Claim (Updated to read JSON)
// --------------------
function cancelClaim($conn, $employeeId) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'error' => 'Invalid request method. Use POST.']);
        return;
    }
    
    // Get data from JSON or POST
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
    
    $stmt = $conn->prepare("
        UPDATE claims 
        SET status = 'Cancelled', 
            cancelled_by = ?,
            cancelled_reason = ?,
            cancelled_at = NOW(),
            updated_at = NOW()
        WHERE claim_id = ? AND employee_id = ? 
        AND status IN ('Initiated', 'Submitted')
    ");
    $stmt->bind_param("ssss", $employeeId, $reason, $claimId, $employeeId);
    
    if ($stmt->execute() && $stmt->affected_rows > 0) {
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
// Function: Add Attachment (Updated to read JSON)
// --------------------
function addAttachment($conn, $employeeId) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'error' => 'Invalid request method. Use POST.']);
        return;
    }
    
    // Get data from JSON or POST
    $data = getRequestData();
    
    $claimId = $data['claim_id'] ?? null;
    $description = trim($data['description'] ?? '');
    
    if (!$claimId) {
        echo json_encode(['success' => false, 'error' => 'Claim ID is required']);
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
        echo json_encode(['success' => false, 'error' => 'File upload failed']);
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
?>