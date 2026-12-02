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
$canDelete = hr_scope('employee.edit') === 'all';
if (!$canDelete) {
    $_SESSION['message'] = 'You do not have permission to delete employees';
    $_SESSION['message_type'] = 'error';
    header('Location: employee.php');
    exit;
}

require_once __DIR__ . '/../../app/Support/db.php';

// Check if it's AJAX request
$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
          strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';

// ==========================
// PROCESS DELETE
// ==========================
// A POST with the form token (app/Support/csrf_guard.php): a link can no longer delete employees.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['confirm'] ?? '') === 'yes') {
    
    if (isset($_POST['ids']) || isset($_POST['id'])) {
        
        // One ID (id) or a comma-separated list (ids)
        $ids = (string) ($_POST['ids'] ?? $_POST['id']);
        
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
            $idArray = array_values(array_map('strval', $idArray));
            
            // Audit trail: keep the names, because the rows are about to be removed.
            $auditDeleted = hr_all("SELECT employee_id, employee_code, CONCAT(first_name, ' ', last_name) AS name FROM employees WHERE employee_id IN ($placeholders)", $idArray);

            // Delete from employees table
            $sql = "DELETE FROM employees WHERE employee_id IN ($placeholders)";
            try {
                $deletedCount = hr_exec($sql, $idArray);
                $message = $deletedCount . ' employee(s) deleted successfully';
                $messageType = 'success';
                hr3_audit('employee.employee.delete', [
                    'description' => 'Deleted ' . $deletedCount . ' employee(s): ' . implode(', ', array_column($auditDeleted, 'name')),
                    'details' => ['employees' => $auditDeleted],
                ]);
            } catch (mysqli_sql_exception $e) {
                $message = 'Error deleting employees: ' . $e->getMessage();
                $messageType = 'error';
            }
        }
    } else {
        $message = 'No employee ID provided';
        $messageType = 'error';
    }
    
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