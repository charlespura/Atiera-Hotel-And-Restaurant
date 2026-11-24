<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
session_start();
require_once __DIR__ . '/../../app/Support/page_access.php'; // RBAC page gate (endpoint without the bootstrap)
hr_enforce_page_access();

// ==========================
// AUTH
// ==========================
if (!isset($_SESSION['user_id'])) {
    $_SESSION['message'] = 'Unauthorized access';
    $_SESSION['message_type'] = 'error';
    header('Location: employee.php');
    exit;
}

// Only users whose roles may edit every employee record (RBAC employee.edit, all scope).
$canDelete = !empty($_SESSION['rbac_loaded']) ? hr_scope('employee.edit') === 'all' : (($_SESSION['roles'] ?? '') === 'Admin');
if (!$canDelete) {
    $_SESSION['message'] = 'You do not have permission to delete employees';
    $_SESSION['message_type'] = 'error';
    header('Location: employee.php');
    exit;
}

// ==========================
// DB CONNECTION
// ==========================
include __DIR__ . '/../../config/database/employee.php';

// Check if it's AJAX request
$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
          strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';

// ==========================
// PROCESS DELETE
// ==========================
if (isset($_REQUEST['confirm']) && $_REQUEST['confirm'] === 'yes') {
    
    if (isset($_POST['ids']) || isset($_GET['ids']) || isset($_GET['id'])) {
        
        // Get IDs from POST or GET
        if (isset($_POST['ids'])) {
            $ids = $_POST['ids'];
        } elseif (isset($_GET['ids'])) {
            $ids = $_GET['ids'];
        } elseif (isset($_GET['id'])) {
            $ids = $_GET['id'];
        }
        
        // Convert to array
        $idArray = explode(',', $ids);
        $idArray = array_map('trim', $idArray);
        $idArray = array_filter($idArray);
        
        if (empty($idArray)) {
            $message = 'No employees selected for deletion';
            $messageType = 'error';
        } else {
            // Prepare placeholders
            $placeholders = implode(',', array_fill(0, count($idArray), '?'));
            $types = str_repeat('s', count($idArray));
            
            // Audit trail: keep the names, because the rows are about to be removed.
            $auditStmt = $conn->prepare("SELECT employee_id, employee_code, CONCAT(first_name, ' ', last_name) AS name FROM employees WHERE employee_id IN ($placeholders)");
            $auditStmt->bind_param($types, ...$idArray);
            $auditStmt->execute();
            $auditDeleted = $auditStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $auditStmt->close();

            // Delete from employees table
            $sql = "DELETE FROM employees WHERE employee_id IN ($placeholders)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param($types, ...$idArray);
            
            if ($stmt->execute()) {
                $deletedCount = $stmt->affected_rows;
                $message = $deletedCount . ' employee(s) deleted successfully';
                $messageType = 'success';
                hr3_audit('employee.employee.delete', [
                    'description' => 'Deleted ' . $deletedCount . ' employee(s): ' . implode(', ', array_column($auditDeleted, 'name')),
                    'details' => ['employees' => $auditDeleted],
                ]);
            } else {
                $message = 'Error deleting employees: ' . $conn->error;
                $messageType = 'error';
            }
            $stmt->close();
        }
    } else {
        $message = 'No employee ID provided';
        $messageType = 'error';
    }
    
    $conn->close();
    
    // Handle response based on request type
    if ($isAjax) {
        // Return JSON for AJAX requests
        header('Content-Type: application/json');
        echo json_encode([
            'success' => ($messageType === 'success'),
            'message' => $message,
            'messageType' => $messageType
        ]);
        exit;
    } else {
        // Set session message for regular requests
        $_SESSION['message'] = $message;
        $_SESSION['message_type'] = $messageType;
        header('Location: employee.php');
        exit;
    }
}

// If no confirmation, redirect back
if ($isAjax) {
    echo json_encode(['success' => false, 'message' => 'Deletion not confirmed']);
} else {
    header('Location: employee.php');
}
exit;
?>