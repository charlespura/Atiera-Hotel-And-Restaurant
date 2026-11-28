<?php
require_once __DIR__ . '/../../app/Support/navigation.php';

require_once __DIR__ . '/../../bootstrap/app.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include __DIR__ . '/../../config/database/main.php';
require_once __DIR__ . '/../../app/Support/hr3_notifications.php'; // HR3 notifications (no database triggers)

error_reporting(E_ALL);

// Must be logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

// Initialize verification variables
$nfc_error = null;
$password_error = null;
$show_nfc_modal = false;
$show_password_modal = false;
$show_content = false;
$verification_method = $_SESSION['verification_method'] ?? null;

// === CHECK FOR EXISTING VALID NFC SESSION FIRST ===
if (isset($_SESSION['nfc_token']) && isset($_SESSION['nfc_verified_at'])) {
    if (time() - $_SESSION['nfc_verified_at'] <= 300) {
        // Valid NFC session exists
        $stmt = $conn->prepare("SELECT used FROM nfc_tokens WHERE token = ? AND user_id = ?");
        $stmt->bind_param("ss", $_SESSION['nfc_token'], $_SESSION['user_id']);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();
        
        if ($row) {
            $show_content = true;
            $show_nfc_modal = false;
            $show_password_modal = false;
        }
    } else {
        // Session expired - clear it
        unset($_SESSION['nfc_token'], $_SESSION['nfc_verified_at']);
    }
}

// === CHECK FOR EXISTING VALID PASSWORD SESSION ===
if (!$show_content && isset($_SESSION['password_verified_at'])) {
    if (time() - $_SESSION['password_verified_at'] <= 300) {
        // Valid password session exists
        $show_content = true;
        $show_nfc_modal = false;
        $show_password_modal = false;
    } else {
        // Session expired - clear it
        unset($_SESSION['password_verified_at']);
    }
}

// Only proceed with verification if we don't already have valid content
if (!$show_content) {
    
    // === CHECK FOR NFC TOKEN IN URL ===
    $has_nfc_token = isset($_GET['token']) && !empty($_GET['token']);
    
    // === CHECK FOR PASSWORD VERIFICATION SUBMISSION ===
    if (isset($_POST['verify_password'])) {
        $entered_password = $_POST['user_password'] ?? '';
        $user_id = $_SESSION['user_id'];
        
        if (empty($entered_password)) {
            $password_error = "Please enter your password.";
            $show_password_modal = true;
        } else {
            // Verify password from main users table
            $stmt = $conn->prepare("SELECT password_hash FROM users WHERE user_id = ?");
            $stmt->bind_param("s", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $user = $result->fetch_assoc();
            $stmt->close();
            
            if ($user && password_verify($entered_password, $user['password_hash'])) {
                // Password verified successfully
                $_SESSION['password_verified_at'] = time();
                $_SESSION['verification_method'] = 'password';
                $show_content = true;
                $show_password_modal = false;
                $show_nfc_modal = false;
            } else {
                $password_error = "Incorrect password. Please try again.";
                $show_password_modal = true;
            }
        }
    }
    
    // === NFC VERIFICATION LOGIC ===
    if (!$has_nfc_token && !$show_content && !isset($_POST['verify_password'])) {
        // No token and no password attempt - show verification choice
        $show_nfc_modal = false;
        $show_password_modal = true;
    }
    
    if ($has_nfc_token && !$show_content) {
        // We have a token in the URL, verify it
        $token = $_GET['token'];
        
        // First check if token exists and is unused in database
        $stmt = $conn->prepare("SELECT used, user_id FROM nfc_tokens WHERE token = ?");
        $stmt->bind_param("s", $token);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();
        
        if (!$row) {
            // Token not in database
            $nfc_error = "Invalid NFC token. Please tap your NFC tag again or use password.";
            $show_password_modal = true;
        } elseif ($row['used'] == 1) {
            // Token already used - check if it's the current session token
            if (isset($_SESSION['nfc_token']) && $_SESSION['nfc_token'] === $token && 
                isset($_SESSION['nfc_verified_at']) && time() - $_SESSION['nfc_verified_at'] <= 300) {
                // This is the same token from an active session - allow access
                $show_content = true;
                $show_password_modal = false;
                $_SESSION['nfc_verified_page'] = true;
            } else {
                // Token already used and not in active session
                $nfc_error = "This NFC token has already been used. Please tap your NFC tag again or use password.";
                $show_password_modal = true;
            }
        } elseif ($row['user_id'] != $_SESSION['user_id']) {
            // Token belongs to different user
            $nfc_error = "This NFC token belongs to another user.";
            $show_password_modal = true;
        } else {
            // Token exists and is unused - check session
            if (!isset($_SESSION['nfc_token']) || !isset($_SESSION['nfc_verified_at'])) {
                // Session lost but token is valid - recreate session
                $_SESSION['nfc_token'] = $token;
                $_SESSION['nfc_verified_at'] = time();
            }
            
            // Now check if session token matches
            if ($_SESSION['nfc_token'] !== $token) {
                $nfc_error = "Session mismatch. Please tap your NFC tag again.";
                $show_password_modal = true;
            } elseif (time() - $_SESSION['nfc_verified_at'] > 300) {
                // Session expired
                unset($_SESSION['nfc_token'], $_SESSION['nfc_verified_at']);
                $nfc_error = "NFC session expired. Please tap your NFC tag again.";
                $show_password_modal = true;
            } else {
                // SUCCESS! All checks passed
                $show_content = true;
                $show_password_modal = false;
                
                // Mark token as used so it can't be reused by others
                $stmt = $conn->prepare("UPDATE nfc_tokens SET used = 1, used_at = NOW() WHERE token = ?");
                $stmt->bind_param("s", $token);
                $stmt->execute();
                $stmt->close();
                
                // Store in session that NFC was verified for this page load
                $_SESSION['nfc_verified_page'] = true;
                $_SESSION['verification_method'] = 'nfc';
            }
        }
    }
}

// Clear verification method if showing modals
if ($show_password_modal || $show_nfc_modal) {
    unset($_SESSION['verification_method']);
}

// Check if amounts are revealed globally
$amounts_revealed = isset($_SESSION['amounts_revealed']) && $_SESSION['amounts_revealed'] === true;

// ✅ RESET CLAIM SESSION IMMEDIATELY IF ?reset=1 IS PRESENT
if (isset($_GET['reset']) && $_GET['reset'] == 1) {
    unset($_SESSION['created_claim_id']);
    header("Location: claims.php"); // redirect to fresh page without ?reset=1
    exit;
}

$employeeId = $_SESSION['employee_id'] ?? null;
$roles = $_SESSION['roles'] ?? 'Employee';

include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;
include __DIR__ . '/../../config/database/main.php';
$shiftConn = $conn;

$message = '';
$messageType = '';

// ✅ Ensure claimId is loaded from session, post, or URL
$claimIdFromUrl  = $_GET['claim_id'] ?? null;
$claimIdFromPost = $_POST['claim_id'] ?? null;
$claimIdFromSession = $_SESSION['created_claim_id'] ?? null;

// ✅ Auto-reset session if claim in URL is different from current session claim
if ($claimIdFromUrl && $claimIdFromSession && $claimIdFromUrl !== $claimIdFromSession) {
    unset($_SESSION['created_claim_id']);
    $claimIdFromSession = null;
}

// ✅ Determine current claimId (priority: POST > URL > SESSION)
$claimId = $claimIdFromPost ?? $claimIdFromUrl ?? $claimIdFromSession;

// ✅ If claim_id comes from URL or POST, store it in session for consistency
if ($claimId && !isset($_SESSION['created_claim_id'])) {
    $_SESSION['created_claim_id'] = $claimId;
}

// ✅ Fetch the employee_id and status for the viewed claim (if any)
$claimEmployeeId = null;
$claimStatus = null;
$claim = null;
if ($claimId) {
    $stmt = $shiftConn->prepare("SELECT employee_id, status FROM claims WHERE claim_id = ?");
    $stmt->bind_param("s", $claimId);
    $stmt->execute();
    $stmt->bind_result($claimEmployeeId, $claimStatus);
    $stmt->fetch();
    $stmt->close();

    // store for display logic
    if ($claimEmployeeId) {
        $_SESSION['created_claim_employee_id'] = $claimEmployeeId;
    }
    
    // Fetch full claim details
    $claimQuery = $shiftConn->query("SELECT c.*, e.event_name FROM claims c LEFT JOIN claim_event_types e ON c.event_type_id=e.event_type_id WHERE claim_id='$claimId'");
    $claim = $claimQuery->fetch_assoc();
}

// ✅ Check if claim is editable (can add expenses/attachments)
// Editable statuses: Initiated, Submitted
// Non-editable statuses: Approved, Rejected, Cancelled, Paid
$editable_statuses = ['Initiated', 'Submitted'];
$isEditable = false;

if ($claimId && $claimStatus) {
    // For employees: only Initiated and Submitted are editable
    // For admins: all claims are editable for adding expenses/attachments (if needed)
    // But typically we want to prevent editing of final statuses even for admins
    if (in_array($claimStatus, $editable_statuses)) {
        $isEditable = true;
    }
}

// ✅ Optional safety: verify claim exists before showing assign view
if ($claimId) {
    $checkClaim = $shiftConn->prepare("SELECT claim_id FROM claims WHERE claim_id = ?");
    $checkClaim->bind_param("s", $claimId);
    $checkClaim->execute();
    $checkClaim->store_result();

    if ($checkClaim->num_rows === 0) {
        unset($_SESSION['created_claim_id']);
        $claimId = null;
    }
    $checkClaim->close();
}

include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;
include __DIR__ . '/../../config/database/main.php';
$shiftConn = $conn;

$message = '';
$messageType = '';

// ============ CREATE CLAIM ============
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_claim'])) {
    // ✅ Get employee_id from the form or fallback to current user
    $selectedEmployeeId = $_POST['employee_id'] ?? $employeeId;

    $eventTypeId = $_POST['event_type_id'];
    $currencyCode = $_POST['currency_code'];
    $remarks = $_POST['remarks'];

    if (empty($selectedEmployeeId)) {
        $message = 'Please select an employee.';
        $messageType = 'error';
    } else {
        $claimId = uniqid('claim_');
        $referenceId = date('YmdHis');

        $stmt = $shiftConn->prepare("
            INSERT INTO claims (claim_id, employee_id, reference_id, event_type_id, status, currency_code, remarks, created_at, updated_at)
            VALUES (?, ?, ?, ?, 'Initiated', ?, ?, NOW(), NOW())
        ");
        $stmt->bind_param("ssssss", $claimId, $selectedEmployeeId, $referenceId, $eventTypeId, $currencyCode, $remarks);

        if ($stmt->execute()) {
            $_SESSION['created_claim_employee_id'] = $selectedEmployeeId;
            $_SESSION['created_claim_id'] = $claimId;
            $message = 'Claim created successfully!';
            $messageType = 'success';

            // ✅ Redirect after creation to reload session properly
            header("Location: claims.php?claim_id=" . urlencode($claimId));
            exit;
        } else {
            $message = 'Error creating claim: ' . $stmt->error;
            $messageType = 'error';
        }
        $stmt->close();
    }
}

// ============ HANDLE CLAIM ACTIONS ============
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $claimId = $_POST['claim_id'] ?? ($_SESSION['created_claim_id'] ?? null);
    $currentUserId = $_SESSION['employee_id'] ?? null;

    if (!$claimId) {
        $message = 'Claim ID is missing.';
        $messageType = 'error';
    } else {
        // Get current claim status
        $statusStmt = $shiftConn->prepare("SELECT status FROM claims WHERE claim_id = ?");
        $statusStmt->bind_param("s", $claimId);
        $statusStmt->execute();
        $statusResult = $statusStmt->get_result();
        $statusRow = $statusResult->fetch_assoc();
        $currentStatus = $statusRow['status'] ?? null;
        $statusStmt->close();
    }

    // Submit Claim (Employee) - Only allowed for Initiated claims
    if (isset($_POST['submit_claim']) && $claimId) {
        if ($currentStatus === 'Initiated') {
            $stmt = $shiftConn->prepare("UPDATE claims SET status='Submitted', updated_at=NOW() WHERE claim_id=?");
            $stmt->bind_param("s", $claimId);
            if ($stmt->execute()) {
                $message = 'Claim submitted successfully!';
                hr3_claim_submitted($claimId); // tell the approvers
                $messageType = 'success';
                unset($_SESSION['created_claim_id']);
            } else {
                $message = 'Error submitting claim: ' . $stmt->error;
                $messageType = 'error';
            }
            $stmt->close();
        } else {
            $message = 'This claim cannot be submitted because it is no longer in Initiated status.';
            $messageType = 'error';
        }
    }

    // Cancel Claim (Employee or Admin)
   // Cancel Claim (Employee or Admin)
if (isset($_POST['cancel_claim']) && $claimId) {
    $cancelReason = trim($_POST['cancel_reason'] ?? '');
    if (empty($cancelReason)) {
        $message = 'Please provide a reason for canceling the claim.';
        $messageType = 'error';
    } else {
        // Allow cancel only from Initiated or Submitted status
        if (in_array($currentStatus, ['Initiated', 'Submitted'])) {
            $stmt = $shiftConn->prepare("
                UPDATE claims 
                SET status='Cancelled', 
                    cancelled_by=?, 
                    cancelled_reason=?, 
                    cancelled_at=NOW(), 
                    updated_at=NOW() 
                WHERE claim_id=?
            ");
            $stmt->bind_param("sss", $currentUserId, $cancelReason, $claimId);

            if ($stmt->execute()) {
                $message = 'Claim cancelled successfully.';
                hr3_claim_decided($claimId); // tell the employee when someone else cancelled it
                $messageType = 'error'; // red
                unset($_SESSION['created_claim_id']);
            } else {
                $message = 'Error canceling claim: ' . $stmt->error;
                $messageType = 'error';
            }
            $stmt->close();
        } else {
            $message = 'This claim cannot be cancelled because it is ' . strtolower($currentStatus) . '. Only Initiated or Submitted claims can be cancelled.';
            $messageType = 'error';
        }
    }
}
    

    // Approve Claim (Admin)
    if (isset($_POST['approve_claim']) && $claimId && $roles === 'Admin') {
        // Can approve from Submitted or Initiated
        if (in_array($currentStatus, ['Submitted', 'Initiated'])) {
            // 1. Get employee_id and reference_id from claims
            $stmtGet = $shiftConn->prepare("SELECT employee_id, reference_id FROM claims WHERE claim_id=?");
            $stmtGet->bind_param("s", $claimId);
            $stmtGet->execute();
            $stmtGet->bind_result($employeeId, $referenceId);
            $stmtGet->fetch();
            $stmtGet->close();

            // 2. Get employee name from employees table
            $stmtEmp = $empConn->prepare("SELECT CONCAT(first_name, ' ', last_name) FROM employees WHERE employee_id=?");
            $stmtEmp->bind_param("s", $employeeId);
            $stmtEmp->execute();
            $stmtEmp->bind_result($employeeName);
            $stmtEmp->fetch();
            $stmtEmp->close();

            // 3. Approve the claim
            $stmt = $shiftConn->prepare("UPDATE claims SET status='Approved', updated_at=NOW() WHERE claim_id=?");
            $stmt->bind_param("s", $claimId);

            if ($stmt->execute()) {
                // Use reference_id in the message
                $message = "Claim {$referenceId} ({$employeeName}) approved successfully!";
                hr3_claim_decided($claimId); // tell the employee, and whoever pays it
                hr3_audit('claims.claim.approve', ['description' => "Approved claim {$referenceId} of {$employeeName}", 'details' => ['claim_id' => $claimId, 'reference_id' => $referenceId, 'employee_id' => $employeeId], 'before' => ['status' => $currentStatus], 'after' => ['status' => 'Approved']]);
                $messageType = 'success';
                unset($_SESSION['created_claim_id']);
            } else {
                $message = 'Error approving claim: ' . $stmt->error;
                $messageType = 'error';
            }
            $stmt->close();
        } else {
            $message = 'This claim cannot be approved because it is not in Submitted or Initiated status.';
            $messageType = 'error';
        }
    }

    // Reject Claim (Admin)
  // Reject Claim (Admin)
if (isset($_POST['reject_claim']) && $claimId && $roles === 'Admin') {
    $rejectReason = trim($_POST['reject_reason'] ?? 'Rejected by admin');
    
    // Can reject only from Submitted or Initiated status (NOT Approved)
    if (in_array($currentStatus, ['Submitted', 'Initiated'])) {
        $stmt = $shiftConn->prepare("
            UPDATE claims 
            SET status='Rejected', 
                cancelled_by=?, 
                cancelled_reason=?, 
                updated_at=NOW() 
            WHERE claim_id=?
        ");
        $stmt->bind_param("sss", $currentUserId, $rejectReason, $claimId);

        if ($stmt->execute()) {
            $message = 'Claim Rejected successfully.';
            hr3_claim_decided($claimId); // tell the employee, with the reason
            hr3_audit('claims.claim.reject', ['description' => 'Rejected claim ' . $claimId . ': ' . $rejectReason, 'details' => ['claim_id' => $claimId, 'reason' => $rejectReason], 'before' => ['status' => $currentStatus], 'after' => ['status' => 'Rejected']]);
            $messageType = 'success';
            unset($_SESSION['created_claim_id']);
        } else {
            $message = 'Error rejecting claim: ' . $stmt->error;
            $messageType = 'error';
        }
        $stmt->close();
    } else {
        $message = 'This claim cannot be rejected because it is ' . strtolower($currentStatus) . '. Only Submitted or Initiated claims can be rejected.';
        $messageType = 'error';
    }
}
}

// Ensure claimId always loaded if already created
$claimId = $_SESSION['created_claim_id'] ?? ($_POST['claim_id'] ?? null);

// ============ ADD EXPENSE ============
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_expense'])) {
    if ($claimId) {
        // Get current claim status
        $statusStmt = $shiftConn->prepare("SELECT status FROM claims WHERE claim_id = ?");
        $statusStmt->bind_param("s", $claimId);
        $statusStmt->execute();
        $statusResult = $statusStmt->get_result();
        $statusRow = $statusResult->fetch_assoc();
        $currentStatus = $statusRow['status'] ?? null;
        $statusStmt->close();
        
        // Check if claim is editable (only Initiated and Submitted)
        if (!in_array($currentStatus, ['Initiated', 'Submitted'])) {
            $message = 'Cannot add expenses to a claim that is ' . strtolower($currentStatus) . '. Only Initiated or Submitted claims can be edited.';
            $messageType = 'error';
        } else {
            $expenseType = $_POST['expense_type_id'];
            $expenseDate = $_POST['expense_date'];
            $note = $_POST['note'];
            $amount = $_POST['amount'];

            $expId = uniqid('exp_');
            $stmt = $shiftConn->prepare("
                INSERT INTO claim_expenses (expense_id, claim_id, expense_type_id, expense_date, note, amount)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("sssssd", $expId, $claimId, $expenseType, $expenseDate, $note, $amount);
            
            if ($stmt->execute()) {
                $message = 'Expense added successfully!';
                $messageType = 'success';
            } else {
                $message = 'Error adding expense: ' . $stmt->error;
                $messageType = 'error';
            }
            $stmt->close();
        }
    } else {
        $message = 'Claim ID not found — please create claim first.';
        $messageType = 'error';
    }
}

// ============ ADD ATTACHMENT ============
if (isset($_POST['add_attachment'])) {
    $claimId = $_POST['claim_id'] ?? ($_SESSION['created_claim_id'] ?? null);

    $description = $_POST['description'] ?? '';
    $addedBy = $_SESSION['employee_id'] ?? null;

    if (empty($claimId)) {
        $message = 'No claim selected for attachment. Please create or select a claim first.';
        $messageType = 'error';
    } else {
        // Get current claim status
        $statusStmt = $shiftConn->prepare("SELECT status FROM claims WHERE claim_id = ?");
        $statusStmt->bind_param("s", $claimId);
        $statusStmt->execute();
        $statusResult = $statusStmt->get_result();
        $statusRow = $statusResult->fetch_assoc();
        $currentStatus = $statusRow['status'] ?? null;
        $statusStmt->close();
        
        // Check if claim is editable (only Initiated and Submitted)
        if (!in_array($currentStatus, ['Initiated', 'Submitted'])) {
            $message = 'Cannot add attachments to a claim that is ' . strtolower($currentStatus) . '. Only Initiated or Submitted claims can be edited.';
            $messageType = 'error';
        } else {
            $uploadDir = __DIR__ . '/uploads/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }

            if (isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
                $fileTmp  = $_FILES['file']['tmp_name'];
                $fileName = basename($_FILES['file']['name']);
                $fileType = $_FILES['file']['type'];
                $fileSize = $_FILES['file']['size'];

                $uniqueName = time() . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', $fileName);
                $targetFile = $uploadDir . $uniqueName;

                if (move_uploaded_file($fileTmp, $targetFile)) {
                    $relativePath = 'claims/uploads/' . $uniqueName;

                    $stmt = $shiftConn->prepare("
                        INSERT INTO claim_attachments 
                            (attachment_id, claim_id, file_name, file_type, file_size, description, file_path, date_added, added_by) 
                        VALUES (UUID(), ?, ?, ?, ?, ?, ?, NOW(), ?)
                    ");
                    $stmt->bind_param(
                        "sssssss",
                        $claimId,
                        $fileName,
                        $fileType,
                        $fileSize,
                        $description,
                        $relativePath,
                        $addedBy
                    );

                    if ($stmt->execute()) {
                        $message = 'File uploaded successfully.';
                        $messageType = 'success';
                    } else {
                        $message = 'Database error: ' . htmlspecialchars($stmt->error);
                        $messageType = 'error';
                    }

                    $stmt->close();
                } else {
                    $message = 'Failed to move uploaded file.';
                    $messageType = 'error';
                }
            } else {
                $message = 'No file selected or upload error occurred.';
                $messageType = 'error';
            }
        }
    }
}

// ======================== DROPDOWN DATA ========================
$events = $shiftConn->query("SELECT event_type_id, event_name FROM claim_event_types WHERE is_active=1");
$currencies = $shiftConn->query("SELECT currency_code, currency_name FROM currencies WHERE is_active=1");
$expenses = $shiftConn->query("SELECT expense_type_id, expense_name FROM claim_expense_types WHERE is_active=1");

// ======================== DETERMINE WHICH EMPLOYEE TO SHOW ========================

// Default to the logged-in employee
$displayEmployeeId = $_SESSION['employee_id'] ?? null;

// If admin or manager AND a claim is being viewed, show that claim's employee
if (in_array(strtolower($roles), ['admin', 'manager'])) {
    if (!empty($claimEmployeeId)) {
        $displayEmployeeId = $claimEmployeeId;
    } elseif (!empty($_SESSION['created_claim_employee_id'])) {
        $displayEmployeeId = $_SESSION['created_claim_employee_id'];
    }
}

// Fetch employee details for display
$employee = null;
if (!empty($displayEmployeeId)) {
    $stmt = $empConn->prepare("SELECT CONCAT(first_name, ' ', last_name) AS fullname FROM employees WHERE employee_id = ?");
    $stmt->bind_param("s", $displayEmployeeId);
    $stmt->execute();
    $employee = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

?>


<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Claims | Create Claim</title>
  <script src="https://unpkg.com/lucide@latest"></script>
  <!-- jQuery + Select2 -->
  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
  <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
  <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

  <link rel="icon" type="image/png" href="../picture/logo2.png" />
  
  <style>
        /* Blur effect for unverified content */
        .blur-content {
            filter: blur(8px);
            pointer-events: none;
            user-select: none;
            position: relative;
            transition: filter 0.3s ease;
        }
        
        .clear-content {
            filter: blur(0);
            pointer-events: auto;
            user-select: auto;
            transition: filter 0.3s ease;
        }
        
        /* Overlay for unverified state */
        .verification-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(4px);
            z-index: 40;
            display: <?php echo (!$show_content) ? 'block' : 'none'; ?>;
        }
        
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        @keyframes pingSlow {
            75%, 100% {
                transform: scale(1.5);
                opacity: 0;
            }
        }
        
        @keyframes ripple {
            0% {
                transform: scale(0.8);
                opacity: 0.5;
            }
            100% {
                transform: scale(2);
                opacity: 0;
            }
        }
        
        @keyframes pingDelayed {
            75%, 100% {
                transform: scale(1.8);
                opacity: 0;
            }
        }
        
        .animate-fade-in-up {
            animation: fadeInUp 0.3s ease-out;
        }
        
        .animate-ping-slow {
            animation: pingSlow 2s cubic-bezier(0, 0, 0.2, 1) infinite;
        }
        
        .animate-ping-delayed {
            animation: pingDelayed 2s cubic-bezier(0, 0, 0.2, 1) 0.5s infinite;
        }
        
        .animate-ripple {
            animation: ripple 2s cubic-bezier(0, 0, 0.2, 1) infinite;
        }
        
        body.modal-open {
            overflow: hidden;
        }
        
        .password-input-wrapper {
            position: relative;
            width: 100%;
        }
        
        .password-input {
            width: 100%;
            padding: 12px 45px 12px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-size: 16px;
            transition: all 0.2s ease;
            background: white;
        }
        
        .password-input:focus {
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.2);
            outline: none;
        }
        
        .dark .password-input {
            background: #2b4670;
            border-color: #334155;
            color: white;
        }
        
        .dark .password-input:focus {
            border-color: #60a5fa;
            box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.2);
        }
        
        .toggle-password {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            cursor: pointer;
            color: #64748b;
            padding: 8px;
            border-radius: 8px;
            transition: background-color 0.2s;
        }
        
        .toggle-password:hover {
            background-color: rgba(0, 0, 0, 0.05);
        }
        
        .dark .toggle-password:hover {
            background-color: rgba(255, 255, 255, 0.1);
        }
        
        .caps-warning {
            font-size: 12px;
            color: #d97706;
            margin-top: 4px;
            display: flex;
            align-items: center;
            gap: 4px;
        }
        
        .main-content-wrapper {
            position: relative;
            width: 100%;
            height: 100%;
        }

        .verification-modal {
            position: fixed;
            z-index: 9999;
        }

        /* Money masking styles */
        .masked-amount {
            cursor: pointer;
            transition: all 0.2s ease;
            position: relative;
            display: inline-block;
            padding: 4px 8px;
            border-radius: 6px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            font-weight: 500;
            letter-spacing: 2px;
            font-size: 0.9rem;
        }

        .masked-amount:hover {
            transform: scale(1.05);
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4);
        }

        .masked-amount i {
            margin-right: 4px;
        }

        .revealed-amount {
            font-weight: 600;
            color: #059669;
            transition: all 0.2s ease;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        /* Money verification modal */
        .money-verify-modal {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            z-index: 10000;
            display: flex;
            align-items: center;
            justify-content: center;
            visibility: hidden;
            opacity: 0;
            transition: all 0.3s ease;
        }

        .money-verify-modal.show {
            visibility: visible;
            opacity: 1;
        }

        .money-verify-modal .modal-backdrop {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.7);
            backdrop-filter: blur(5px);
        }

        .money-verify-modal .modal-content {
            position: relative;
            background: white;
            border-radius: 24px;
            padding: 30px;
            max-width: 400px;
            width: 90%;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
            transform: translateY(20px);
            transition: all 0.3s ease;
        }

        .money-verify-modal.show .modal-content {
            transform: translateY(0);
        }

        .money-password-input {
            width: 100%;
            padding: 14px 45px 14px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-size: 16px;
            transition: all 0.2s;
            margin: 15px 0;
        }

        .money-password-input:focus {
            border-color: #8b5cf6;
            box-shadow: 0 0 0 3px rgba(139, 92, 246, 0.2);
            outline: none;
        }

        .money-verify-btn {
            width: 100%;
            padding: 14px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            margin-bottom: 8px;
        }

        .money-verify-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px -5px rgba(102, 126, 234, 0.5);
        }

        .money-verify-btn:disabled {
            opacity: 0.7;
            cursor: not-allowed;
            transform: none;
        }

        .verification-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 4px 12px;
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
            height: 28px;
        }

        .reveal-all-button {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 20px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
            border: none;
            height: 28px;
            font-size: 12px;
            padding: 0 12px;
        }

        .reveal-all-button i {
            width: 12px;
            height: 12px;
        }

        .reveal-all-button:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 8px rgba(102, 126, 234, 0.3);
        }

        .reveal-all-button.hide-all {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
        }

        .reveal-all-button.hide-all:hover {
            box-shadow: 0 4px 8px rgba(239, 68, 68, 0.3);
        }

        /* Status badge styles */
        .status-badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
        }
        
        .status-initiated {
            background-color: #e0f2fe;
            color: #0369a1;
        }
        
        .status-submitted {
            background-color: #cffafe;
            color: #0e7490;
        }
        
        .status-approved {
            background-color: #dcfce7;
            color: #166534;
        }
        
        .status-rejected {
            background-color: #fee2e2;
            color: #991b1b;
        }
        
        .status-cancelled {
            background-color: #f3f4f6;
            color: #1f2937;
        }
        
        .status-paid {
            background-color: #fef9c3;
            color: #854d0e;
        }
        
        .readonly-banner {
            background-color: #fee2e2;
            border: 1px solid #fecaca;
            color: #991b1b;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
    </style>
    
  <script>document.addEventListener("DOMContentLoaded",()=>{lucide.createIcons();});</script>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body class="h-screen overflow-hidden <?php echo ($show_password_modal || $show_nfc_modal) ? 'modal-open' : ''; ?>">

<?php if ($show_password_modal && !$show_content): ?>
<!-- Password Verification Modal - Hybrid with NFC Option -->
<div id="passwordModal" class="ui-modal verification-modal fixed inset-0 z-[9999] overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true" data-ui-modal="" data-ui-modal-static="">
    <!-- Background overlay with blur effect -->
    <div class="fixed inset-0 bg-gray-900/75 backdrop-blur-sm transition-opacity" aria-hidden="true"></div>
    
    <!-- Center the gate within the available viewport. -->
    <div class="ui-verification-frame">
        <!-- Modal panel - Responsive width and spacing -->
        <div class="ui-modal-panel ui-verification-panel relative w-full max-w-md transform overflow-hidden rounded-2xl bg-white text-left shadow-xl transition-all sm:my-8 animate-fade-in-up">
            
            <!-- Shared verification layout -->
            <div class="ui-verification-content">
                <div class="ui-verification-layout">
                    <!-- Verification icon -->
                    <div class="ui-verification-icon" aria-hidden="true">
                        <i data-lucide="shield" class="h-7 w-7 text-blue-600 sm:h-6 sm:w-6"></i>
                    </div>
                    
                    <!-- Verification heading -->
                    <h3 class="ui-modal-title ui-verification-title" id="modal-title">Verification Required</h3>
                </div>
                <div class="ui-verification-body">
                        
                        <!-- Method Tabs -->
                        <div class="method-tabs ui-verification-tabs" role="group" aria-label="Verification method">
                            <button type="button" onclick="switchMethod('password')" id="tabPassword" class="method-tab ui-verification-tab active" aria-pressed="true" aria-controls="passwordMethod">
                                <i data-lucide="key"></i>
                                Password
                            </button>
                            <button type="button" onclick="switchMethod('nfc')" id="tabNfc" class="method-tab ui-verification-tab" aria-pressed="false" aria-controls="nfcMethod">
                                <i data-lucide="fingerprint"></i>
                                NFC Tag
                            </button>
                        </div>
                        
                        <!-- Password Method Content -->
                        <div id="passwordMethod" class="ui-verification-method" role="region" aria-labelledby="tabPassword" aria-hidden="false">
                            <div class="ui-verification-notice rounded-lg bg-blue-50 p-3 mb-4">
                                <p class="text-sm text-blue-700 flex items-center gap-2">
                                    <i data-lucide="info" class="h-4 w-4 shrink-0"></i>
                                    Enter your account password to access this page.
                                </p>
                            </div>
                            
                            <?php if ($password_error): ?>
                                <div class="mb-4 rounded-lg bg-red-50 p-3">
                                    <p class="text-sm text-red-700 break-words flex items-center gap-2">
                                        <i data-lucide="alert-circle" class="h-4 w-4 shrink-0"></i>
                                        <?= htmlspecialchars($password_error) ?>
                                    </p>
                                </div>
                            <?php endif; ?>
                            
                            <form method="POST" action="" id="passwordForm" aria-label="Verify your account">
                                <input type="text" name="username" autocomplete="username" value="<?= htmlspecialchars((string) ($_SESSION['username'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" class="sr-only" tabindex="-1" aria-hidden="true" readonly>
                                <label for="userPassword" class="sr-only">Account password</label>
                                <input type="hidden" name="verify_password" value="1">
                                
                                <div class="password-input-wrapper ui-field ui-field-has-action">
                                    <input type="password" 
                                           name="user_password" 
                                           id="userPassword" 
                                           class="password-input ui-input"
                                           placeholder="Enter your password"
                                           autocomplete="current-password"
                                           required>
                                    <button type="button" 
                                            class="ui-field-action"
                                            onclick="togglePasswordVisibility()"
                                            aria-label="Toggle password visibility">
                                        <i data-lucide="eye" id="passwordEye" class="h-5 w-5"></i>
                                    </button>
                                </div>
                                
                                <!-- Caps Lock Warning -->
                                <div id="capsWarning" class="caps-warning hidden">
                                    <i data-lucide="alert-triangle" class="h-4 w-4"></i>
                                    Caps Lock is on
                                </div>
                                
                                <!-- Forgot Password Link -->
                                <div class="mt-2 text-right">
                                    <a href="<?= hr3_url() ?>/user/forgotPassword.php"
                                       class="text-xs text-blue-600 hover:underline">
                                        Forgot Password?
                                    </a>
                                </div>
                                
                                <!-- Submit Button -->
                                <button type="submit" 
                                        id="verifyPasswordBtn"
                                        class="ui-button ui-button-primary mt-4 w-full inline-flex items-center justify-center rounded-lg bg-blue-600 px-5 py-3 text-sm font-medium text-white shadow-sm hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 transition-colors min-h-[44px]">
                                    <i data-lucide="log-in" class="mr-2 h-4 w-4"></i>
                                    Verify & Access
                                </button>
                            </form>
                        </div>
                        
                        <!-- NFC Method Content (initially hidden) -->
                        <div id="nfcMethod" class="ui-verification-method hidden" role="region" aria-labelledby="tabNfc" aria-hidden="true">
                            <div class="ui-verification-notice rounded-lg bg-purple-50 p-3 mb-4">
                                <p class="text-sm text-purple-700 flex items-center gap-2">
                                    <i data-lucide="info" class="h-4 w-4 shrink-0"></i>
                                    Tap your NFC tag to verify and access this page.
                                </p>
                            </div>
                            
                            <?php if ($nfc_error): ?>
                                <div class="mb-4 rounded-lg bg-red-50 p-3">
                                    <p class="text-sm text-red-700 break-words">
                                        <?= htmlspecialchars($nfc_error) ?>
                                    </p>
                                </div>
                            <?php endif; ?>
                            
                            <!-- NFC tap animation -->
                            <div class="mt-6 flex justify-center">
                                <div class="relative">
                                    <div class="absolute inset-0 rounded-full animate-ping-slow bg-blue-400 opacity-30"></div>
                                    <div class="absolute inset-0 rounded-full animate-ping-delayed bg-blue-400 opacity-20"></div>
                                    
                                    <div class="relative rounded-full bg-gradient-to-br from-blue-500 to-blue-600 p-5 shadow-lg">
                                        <i data-lucide="smartphone" class="h-10 w-10 text-white"></i>
                                        <div class="absolute -inset-1 rounded-full border-2 border-blue-300 opacity-50 animate-ripple"></div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Instructions -->
                            <div class="ui-verification-instructions mt-6 rounded-lg bg-gray-50 p-4">
                                <p class="text-sm font-semibold text-gray-800 flex items-center gap-2">
                                    <i data-lucide="info" class="h-4 w-4 text-blue-600"></i>
                                    Steps to verify:
                                </p>
                                <ol class="mt-3 space-y-2 text-sm text-gray-600">
                                    <li class="flex gap-3">
                                        <span class="flex h-5 w-5 items-center justify-center rounded-full bg-blue-100 text-xs font-medium text-blue-700">1</span>
                                        <span>Hold your NFC card/tag near the reader</span>
                                    </li>
                                    <li class="flex gap-3">
                                        <span class="flex h-5 w-5 items-center justify-center rounded-full bg-blue-100 text-xs font-medium text-blue-700">2</span>
                                        <span>Wait for the verification process</span>
                                    </li>
                                    <li class="flex gap-3">
                                        <span class="flex h-5 w-5 items-center justify-center rounded-full bg-blue-100 text-xs font-medium text-blue-700">3</span>
                                        <span>You will be automatically redirected</span>
                                    </li>
                                </ol>
                            </div>
                            
                            <!-- Auto-refresh indicator -->
                            <div class="mt-4 text-center">
                                <div class="inline-flex items-center gap-2 rounded-full bg-gray-100 px-3 py-1.5">
                                    <div class="h-2 w-2 rounded-full bg-green-500 animate-pulse"></div>
                                    <span class="text-xs text-gray-600" id="nfcRetryIndicator">Checking for NFC...</span>
                                </div>
                            </div>
                        </div>
                        
                    </div>
                
                <!-- Action buttons -->
                <div class="ui-modal-footer ui-verification-footer">
                    <!-- Cancel button - goes back to previous page -->
                    <button type="button" onclick="goBack()"
                            class="ui-button ui-button-secondary">
                        <i data-lucide="arrow-left" class="mr-2 h-4 w-4"></i>
                        Cancel
                    </button>
                    
                    <!-- Go to Dashboard button -->
                    <a href="../timesheet/dashboard.php" 
                       class="ui-button ui-button-secondary">
                        <i data-lucide="home" class="mr-2 h-4 w-4"></i>
                        Go to Dashboard
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
// Function to go back to previous page
function goBack() {
    // Check if there's a history to go back to
    if (document.referrer) {
        // If there's a referring page, go back to it
        window.history.back();
    } else {
        // If no history, you can redirect to a default page
        // You can change this to any default page you want
        window.location.href = '../timesheet/dashboard.php';
    }
}
</script>
<?php endif; ?>

<!-- Money Verification Modal -->
<div id="moneyVerifyModal" class="ui-modal money-verify-modal" data-ui-modal="" role="dialog" aria-modal="true" aria-labelledby="moneyModalTitle" data-ui-modal-static="">
    <div class="modal-backdrop"></div>
    <form id="moneyPasswordForm" class="ui-modal-panel modal-content" method="POST" aria-label="Verify access to claim amounts">
        <input type="text" name="username" autocomplete="username" value="<?= htmlspecialchars((string) ($_SESSION['username'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" class="sr-only" tabindex="-1" aria-hidden="true" readonly>
        <label for="moneyPassword" class="sr-only">Account password</label>
        <div class="text-center mb-6">
            <div class="mx-auto w-16 h-16 bg-gradient-to-br from-purple-100 to-indigo-100 rounded-full flex items-center justify-center mb-4">
                <i data-lucide="lock" class="w-8 h-8 text-purple-600"></i>
            </div>
            <h3 class="ui-modal-title text-xl font-bold text-gray-900" id="moneyModalTitle">Verify to View Amount</h3>
            <p class="text-sm text-gray-600 mt-2" id="moneyModalDescription">Enter your password to reveal this amount</p>
        </div>
        
        <div id="moneyErrorMsg" class="mb-4 p-3 bg-red-50 rounded-lg text-red-700 text-sm hidden"></div>
        
        <div class="password-input-wrapper">
            <input type="password" 
                   id="moneyPassword" name="money_password"
                   class="money-password-input" 
                   placeholder="Enter your password"
                   autocomplete="current-password">
            <button type="button" 
                    class="toggle-password" 
                    onclick="toggleMoneyPasswordVisibility()"
                    style="right: 12px;">
                <i data-lucide="eye" id="moneyPasswordEye" class="h-5 w-5"></i>
            </button>
        </div>
        
        <div id="moneyCapsWarning" class="caps-warning hidden mb-3">
            <i data-lucide="alert-triangle" class="h-4 w-4"></i>
            Caps Lock is on
        </div>
        
        <button type="submit" id="verifyMoneyBtn" class="ui-button ui-button-primary money-verify-btn">
            <i data-lucide="unlock" class="inline-block mr-2 h-4 w-4"></i>
            Verify & Reveal Amount
        </button>
        
        <?php if (!isset($_SESSION['amounts_revealed']) || $_SESSION['amounts_revealed'] !== true): ?>
        <button type="button" id="verifyAllMoneyBtn" class="money-verify-btn" style="background: linear-gradient(135deg, #10b981 0%, #059669 100%);">
            <i data-lucide="eye" class="inline-block mr-2 h-4 w-4"></i>
            Verify & Reveal All Amounts
        </button>
        <?php endif; ?>
        
        <button type="button" onclick="hideMoneyModal()" class="ui-button ui-button-secondary w-full mt-3 text-sm text-gray-500 hover:text-gray-700" data-ui-modal-close="" aria-label="Cancel">
            Cancel
        </button>
    </form>
</div>

<!-- Main Content - Blurred until verification -->
<div class="main-content-wrapper <?php echo $show_content ? 'clear-content' : 'blur-content'; ?>">
    <div class="flex h-full">
      <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>
      <div class="flex-1 flex flex-col overflow-y-auto">
        <main class="p-6 space-y-4">
          <div class="flex items-center justify-between border-b">
            <div class="flex items-center flex-wrap gap-2">
                <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">
                    Claims | Create Claim
                    <?php if (isset($_SESSION['verification_method'])): ?>
                        <span class="ml-2 text-sm font-normal text-gray-500">
                            (Verified via: <?= $_SESSION['verification_method'] === 'nfc' ? 'NFC Tag' : 'Password' ?>)
                        </span>
                    <?php endif; ?>
                </h2>
                
                <?php if (isset($_SESSION['created_claim_id']) && $claim): ?>
                <div class="flex items-center mt-4">
                    <?php if ($claim['status']): ?>
                    <span class="status-badge status-<?= strtolower($claim['status']) ?> mr-3">
                        <?= htmlspecialchars($claim['status']) ?>
                    </span>
                    <?php endif; ?>
                    
                    <?php if ($amounts_revealed): ?>
                        <span class="verification-badge">
                            <i data-lucide="eye" class="w-3 h-3"></i>
                            All Amounts Revealed
                        </span>
                        <button onclick="hideAllAmounts()" class="reveal-all-button hide-all ml-2 text-xs px-3 py-1.5">
                            <i data-lucide="eye-off" class="w-3 h-3"></i>
                            Hide All
                        </button>
                    <?php else: ?>
                        <button onclick="showRevealAllModal()" class="reveal-all-button ml-2 text-xs px-3 py-1.5">
                            <i data-lucide="eye" class="w-3 h-3"></i>
                            Reveal All
                        </button>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
            <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
          </div>
          <?php include __DIR__ . '/claimsnavbar.php'; ?>

          <div class="bg-white shadow-md rounded-2xl p-10 w-full mx-auto mt-10 mb-10">
            <?php if ($message): ?>
              <div class="mb-4 p-3 rounded <?= $messageType=='success'?'bg-green-100 text-green-700':'bg-red-100 text-red-700' ?>">
                <?= $message ?>
              </div>
            <?php endif; ?>

            <?php if ($claimId && $claim && !in_array($claim['status'], ['Initiated', 'Submitted'])): ?>
            <div class="readonly-banner">
                <i data-lucide="lock" class="w-5 h-5"></i>
                <p>This claim is <strong><?= htmlspecialchars($claim['status']) ?></strong> and is in read-only mode. You cannot add or edit expenses or attachments.</p>
            </div>
            <?php endif; ?>

            <?php if (!isset($_SESSION['created_claim_id'])): ?>
              
           <form method="POST">
      <h3 class="text-lg font-semibold mb-4">Create Claim Request</h3>
      <div class="grid grid-cols-2 gap-4">
        <div>
          
          <label class="block mb-1">Employee Name</label>
          <?php if ($roles === 'Admin'): ?>
            <select id="employeeSelect" name="employee_id" required class="border rounded w-full p-2"></select>

          
            <script>
            $(document).ready(function() {
              $('#employeeSelect').select2({
                placeholder: '-- Search Employee --',
                minimumInputLength: 2,
                ajax: {
                  url: 'search_employee.php',
                  dataType: 'json',
                  delay: 250,
                  data: function (params) {
                    return { q: params.term };
                  },
                  processResults: function (data) {
                    return {
                      results: $.map(data, function (item) {
                        return {
                          id: item.employee_id,
                          text: item.fullname
                        };
                      })
                    };
                  },
                  cache: true
                },
                width: '100%'
              });
            });
            </script>

          <?php else: ?>
            <input type="hidden" name="employee_id" value="<?= htmlspecialchars($employeeId) ?>">
            <input type="text" class="border rounded w-full p-2 bg-gray-100" 
                   value="<?= htmlspecialchars($employee['fullname'] ?? '') ?>" readonly>
          <?php endif; ?>
        </div>

        <div>
          <label class="block mb-1">Event</label>
          <select name="event_type_id" required class="border rounded w-full p-2">
            <option value="">-- Select --</option>
            <?php while($r=$events->fetch_assoc()): ?>
              <option value="<?= $r['event_type_id'] ?>"><?= htmlspecialchars($r['event_name']) ?></option>
            <?php endwhile; ?>
          </select>
        </div>

        <div>
          <label class="block mb-1">Currency</label>
          <select name="currency_code" required class="border rounded w-full p-2">
            <option value="">-- Select --</option>
            <?php while($r=$currencies->fetch_assoc()): ?>
              <option value="<?= $r['currency_code'] ?>"><?= htmlspecialchars($r['currency_name']) ?></option>
            <?php endwhile; ?>
          </select>
        </div>

        <div class="col-span-2">
          <label class="block mb-1">Remarks</label>
          <textarea name="remarks" class="border rounded w-full p-2" required></textarea>
        </div>
      </div>

      <div class="mt-6 text-right">
        <button type="submit" name="create_claim" class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">Create</button>
      </div>
    </form>

            <?php else: ?>
              <?php
              $claimId = $_SESSION['created_claim_id'];
              $claim = $shiftConn->query("SELECT c.*, e.event_name FROM claims c LEFT JOIN claim_event_types e ON c.event_type_id=e.event_type_id WHERE claim_id='$claimId'")->fetch_assoc();
              $expRows = $shiftConn->query("SELECT ex.*, t.expense_name FROM claim_expenses ex LEFT JOIN claim_expense_types t ON ex.expense_type_id=t.expense_type_id WHERE claim_id='$claimId'");
              $attRows = $shiftConn->query("SELECT * FROM claim_attachments WHERE claim_id='$claimId'");
              $total = 0;
              ?>
              <h3 class="text-lg font-semibold mb-4">Assign Claim</h3>
              <div class="grid grid-cols-2 gap-4 mb-6">
                <div><strong>Employee:</strong> <?= htmlspecialchars($employee['fullname']) ?></div>
                <div><strong>Reference ID:</strong> <?= $claim['reference_id'] ?></div>
                <div><strong>Event:</strong> <?= htmlspecialchars($claim['event_name']) ?></div>
                <div><strong>Status:</strong> 
                    <span class="status-badge status-<?= strtolower($claim['status']) ?>">
                        <?= $claim['status'] ?>
                    </span>
                </div>
                <div><strong>Currency:</strong> <?= $claim['currency_code'] ?></div>
                <div><strong>Remarks:</strong> <?= htmlspecialchars($claim['remarks']) ?></div>
              </div>

              <h4 class="font-semibold mb-2">Expenses</h4>
              
              <?php if (in_array($claim['status'], ['Initiated', 'Submitted'])): ?>
              <form method="POST">
                <div class="grid grid-cols-5 gap-2 mb-3">
                  <select name="expense_type_id" required class="border rounded p-2">
                    <option value="">Expense Type</option>
                    <?php 
                    $expenses = $shiftConn->query("SELECT expense_type_id, expense_name FROM claim_expense_types WHERE is_active=1");
                    while($r=$expenses->fetch_assoc()): 
                    ?>
                      <option value="<?= $r['expense_type_id'] ?>"><?= htmlspecialchars($r['expense_name']) ?></option>
                    <?php endwhile; ?>
                  </select>
                  <input type="date" name="expense_date" required class="border rounded p-2">
                  <input type="text" name="note" placeholder="Note" class="border rounded p-2">
                  <input type="number" step="0.01" name="amount" required class="border rounded p-2" placeholder="Amount">
                  <button type="submit" name="add_expense" class="bg-green-600 text-white px-3 rounded">Add</button>
                </div>
              </form>
              <?php else: ?>
              <div class="mb-3 p-3 bg-gray-50 rounded-lg text-gray-600 text-sm flex items-center gap-2">
                  <i data-lucide="lock" class="w-4 h-4"></i>
                  <span>Cannot add expenses to a <strong><?= strtolower($claim['status']) ?></strong> claim.</span>
              </div>
              <?php endif; ?>

              <div class="ui-table-scroll w-full overflow-x-auto">
<table class="ui-table w-full border mb-6">
                <thead class="bg-gray-100">
                  <tr><th class="border p-2">Type</th><th class="border p-2">Date</th><th class="border p-2">Note</th><th class="border p-2">Amount</th></tr>
                </thead>
                <tbody>
                  <?php while($r=$expRows->fetch_assoc()): $total+=$r['amount']; ?>
                    <tr>
                      <td class="border p-2"><?= htmlspecialchars($r['expense_name']) ?></td>
                      <td class="border p-2"><?= $r['expense_date'] ?></td>
                      <td class="border p-2"><?= htmlspecialchars($r['note']) ?></td>
                      <td class="border p-2 text-right">
                        <div class="masked-amount-wrapper inline-block" data-expense-id="<?= $r['expense_id'] ?>" data-amount="<?= $r['amount'] ?>" data-currency="<?= htmlspecialchars($claim['currency_code']) ?>">
                            <?php if ($amounts_revealed): ?>
                                <span class="revealed-amount">
                                    <i data-lucide="eye" class="inline-block w-4 h-4"></i>
                                    <?= number_format($r['amount'],2) ?>
                                </span>
                            <?php else: ?>
                                <span class="masked-amount">
                                    <i data-lucide="eye-off" class="inline-block w-4 h-4"></i>
                                    ****
                                </span>
                            <?php endif; ?>
                        </div>
                      </td>
                    </tr>
                  <?php endwhile; ?>
                </tbody>
              </table>
</div>
              <div class="text-right font-semibold mb-6">
                Total Amount: 
                <span class="masked-amount-wrapper inline-block ml-2" data-total="true" data-amount="<?= $total ?>" data-currency="<?= htmlspecialchars($claim['currency_code']) ?>">
                    <?php if ($amounts_revealed): ?>
                        <span class="revealed-amount">
                            <i data-lucide="eye" class="inline-block w-4 h-4 mr-1"></i>
                            <?= number_format($total,2) . ' ' . htmlspecialchars($claim['currency_code']) ?>
                        </span>
                    <?php else: ?>
                        <span class="masked-amount">
                            <i data-lucide="eye-off" class="inline-block w-4 h-4"></i>
                            ****
                        </span>
                    <?php endif; ?>
                </span>
              </div>

            <h4 class="font-semibold mb-2">Attachments</h4>

            <?php if (in_array($claim['status'], ['Initiated', 'Submitted'])): ?>
            <form method="POST" enctype="multipart/form-data" class="mb-4">
              <div class="grid grid-cols-4 gap-2 mb-3">
                <input type="hidden" name="claim_id" value="<?= htmlspecialchars($claimId ?? '') ?>">
                <input type="file" name="file" required class="border p-2">
                <input type="text" name="description" placeholder="Description" class="border p-2">
                <button type="submit" name="add_attachment" class="bg-blue-600 text-white px-3 rounded">Add</button>
              </div>
            </form>
            <?php else: ?>
            <div class="mb-4 p-3 bg-gray-50 rounded-lg text-gray-600 text-sm flex items-center gap-2">
                <i data-lucide="lock" class="w-4 h-4"></i>
                <span>Cannot add attachments to a <strong><?= strtolower($claim['status']) ?></strong> claim.</span>
            </div>
            <?php endif; ?>

            <div class="w-full border rounded-lg shadow-sm overflow-x-auto">
              <table class="ui-table min-w-full border-collapse border border-gray-300">
                <thead class="bg-gray-100">
                  <tr>
                    <th class="border p-2 text-left">File Name</th>
                    <th class="border p-2 text-left hidden sm:table-cell">Description</th>
                    <th class="border p-2 text-left hidden sm:table-cell">Size</th>
                    <th class="border p-2 text-left hidden sm:table-cell">Type</th>
                    <th class="border p-2 text-center">Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <?php if($attRows->num_rows > 0): ?>
                    <?php while($r = $attRows->fetch_assoc()): ?>
                    <tr class="hover:bg-gray-50">
                      <td class="border p-2 break-words">
                        <div class="sm:block">
                          <?php if (!empty($r['file_path'])): ?>
                            <a href="<?= hr3_url() ?>/<?= htmlspecialchars($r['file_path']) ?>" target="_blank" class="text-blue-600 hover:underline">
                              <?= htmlspecialchars($r['file_name']) ?>
                            </a>
                          <?php else: ?>
                            <?= htmlspecialchars($r['file_name'] ?? '-') ?>
                          <?php endif; ?>
                        </div>
                        <!-- Mobile stacked info -->
                        <div class="sm:hidden mt-1 text-gray-500 text-sm">
                          <div>Description: <?= htmlspecialchars($r['description'] ?? '-') ?></div>
                          <div>Size: <?= number_format($r['file_size']/1024,1) ?> KB</div>
                          <div>Type: <?= htmlspecialchars($r['file_type'] ?? '-') ?></div>
                        </div>
                      </td>
                      <td class="border p-2 text-left hidden sm:table-cell"><?= htmlspecialchars($r['description'] ?? '-') ?></td>
                      <td class="border p-2 text-left hidden sm:table-cell"><?= number_format($r['file_size']/1024,1) ?> KB</td>
                      <td class="border p-2 text-left hidden sm:table-cell"><?= htmlspecialchars($r['file_type'] ?? '-') ?></td>
                      <td class="border p-2 text-center whitespace-nowrap">
                        <?php if (!empty($r['file_path'])): ?>
                          <a href="<?= hr3_url() ?>/<?= htmlspecialchars($r['file_path']) ?>" download class="text-green-600 hover:underline">
                            Download
                          </a>
                        <?php else: ?>
                          <span class="text-gray-400 italic">Unavailable</span>
                        <?php endif; ?>
                      </td>
                    </tr>
                    <?php endwhile; ?>
                  <?php else: ?>
                    <tr>
                      <td colspan="5" class="text-center text-gray-500 py-4 italic">
                        No attachments found.
                      </td>
                    </tr>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>

         <div class="flex flex-col sm:flex-row sm:justify-end gap-2 mt-6">
    <a href="claims.php?reset=1" class="bg-gray-600 text-white px-4 py-2 rounded hover:bg-gray-700 w-full sm:w-auto text-center">
        Back
    </a>

    <form method="POST" class="flex flex-col sm:flex-row gap-2 w-full sm:w-auto">
        <input type="hidden" name="claim_id" value="<?= htmlspecialchars($claimId) ?>">

        <?php if ($roles === 'Admin'): ?>
            <!-- Approve button - only for Submitted or Initiated claims -->
            <?php if (in_array($claim['status'], ['Submitted', 'Initiated'])): ?>
            <button type="submit" name="approve_claim" class="bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700 w-full sm:w-auto text-center">
                Approve
            </button>
            <?php endif; ?>
            
            <!-- Reject button - only for Submitted or Initiated claims (NOT Approved) -->
            <?php if (in_array($claim['status'], ['Submitted', 'Initiated'])): ?>
            <button type="button" id="rejectBtn" class="bg-yellow-500 text-white px-4 py-2 rounded hover:bg-yellow-600 w-full sm:w-auto text-center">
                Reject
            </button>
            <?php endif; ?>
            
            <!-- Cancel button - only for Initiated or Submitted claims (NOT Approved) -->
            <?php if (in_array($claim['status'], ['Initiated', 'Submitted'])): ?>
            <button type="button" id="cancelBtn" class="bg-red-600 text-white px-4 py-2 rounded hover:bg-red-700 w-full sm:w-auto text-center">
                Cancel
            </button>
            <?php endif; ?>
            
        <?php else: ?>
            <!-- Employee actions -->
            <?php if ($claim['status'] === 'Initiated'): ?>
            <button type="submit" name="submit_claim" class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700 w-full sm:w-auto text-center">
                Submit
            </button>
            <?php endif; ?>
            
            <?php if ($claim['status'] === 'Initiated'): ?>
            <button type="button" id="cancelBtn" class="bg-red-600 text-white px-4 py-2 rounded hover:bg-red-700 w-full sm:w-auto text-center">
                Cancel
            </button>
            <?php endif; ?>
        <?php endif; ?>
    </form>
</div>

            <!-- Cancel Modal -->
            <div id="cancelModal" class="ui-modal fixed inset-0 bg-black/50 flex items-center justify-center hidden z-50" data-ui-modal="" role="dialog" aria-modal="true" aria-labelledby="claims-cancelModal-title">
                <div class="ui-modal-panel bg-white rounded-lg p-6 w-96">
                    <h3 class="ui-modal-title text-lg font-semibold mb-4" id="claims-cancelModal-title">Cancel Claim</h3>
                    <form method="POST">
                        <input type="hidden" name="claim_id" value="<?= htmlspecialchars($claimId) ?>">
                        <label class="block mb-2">Reason for cancel:</label>
                        <textarea name="cancel_reason" class="border rounded w-full p-2 mb-4" required></textarea>
                        <div class="ui-modal-footer flex justify-end gap-2">
                            <button type="button" id="closeCancelModal" class="ui-button ui-button-secondary bg-gray-400 text-white px-4 py-2 rounded hover:bg-gray-500" data-ui-modal-close="" aria-label="Close">Close</button>
                            <button type="submit" name="cancel_claim" class="ui-button ui-button-danger bg-red-600 text-white px-4 py-2 rounded hover:bg-red-700">Confirm Cancel</button>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Reject Modal -->
            <div id="rejectModal" class="ui-modal fixed inset-0 bg-black/50 flex items-center justify-center hidden z-50" data-ui-modal="" role="dialog" aria-modal="true" aria-labelledby="claims-rejectModal-title">
                <div class="ui-modal-panel bg-white rounded-lg p-6 w-96">
                    <h3 class="ui-modal-title text-lg font-semibold mb-4" id="claims-rejectModal-title">Reject Claim</h3>
                    <form method="POST">
                        <input type="hidden" name="claim_id" value="<?= htmlspecialchars($claimId) ?>">
                        <label class="block mb-2">Reason for rejection:</label>
                        <textarea name="reject_reason" class="border rounded w-full p-2 mb-4" required></textarea>
                        <div class="ui-modal-footer flex justify-end gap-2">
                            <button type="button" id="closeRejectModal" class="ui-button ui-button-secondary bg-gray-400 text-white px-4 py-2 rounded hover:bg-gray-500" data-ui-modal-close="" aria-label="Close">Close</button>
                            <button type="submit" name="reject_claim" class="ui-button ui-button-danger bg-yellow-600 text-white px-4 py-2 rounded hover:bg-yellow-700">Confirm Reject</button>
                        </div>
                    </form>
                </div>
            </div>

            <script>
                const cancelBtn = document.getElementById('cancelBtn');
                const cancelModal = document.getElementById('cancelModal');
                const closeCancelModal = document.getElementById('closeCancelModal');
                
                const rejectBtn = document.getElementById('rejectBtn');
                const rejectModal = document.getElementById('rejectModal');
                const closeRejectModal = document.getElementById('closeRejectModal');

                if (cancelBtn) {
                    cancelBtn.addEventListener('click', () => cancelModal.classList.remove('hidden'));
                }
                
                if (closeCancelModal) {
                    closeCancelModal.addEventListener('click', () => cancelModal.classList.add('hidden'));
                }
                
                if (rejectBtn) {
                    rejectBtn.addEventListener('click', () => rejectModal.classList.remove('hidden'));
                }
                
                if (closeRejectModal) {
                    closeRejectModal.addEventListener('click', () => rejectModal.classList.add('hidden'));
                }
                
                // Close modals when clicking outside
                window.addEventListener('click', function(event) {
                    if (event.target === cancelModal) {
                        cancelModal.classList.add('hidden');
                    }
                    if (event.target === rejectModal) {
                        rejectModal.classList.add('hidden');
                    }
                });
            </script>

            <?php endif; ?>
          </div>
        </main>
      </div>
    </div>
</div>

<?php if (!$show_content): ?>
<!-- Overlay for extra blur effect -->
<div class="verification-overlay"></div>
<?php endif; ?>

<?php
if (isset($_GET['reset'])) {
  unset($_SESSION['created_claim_id']);
  header("Location: claims.php");
  exit;
}
?>

<script>
// Method switching
function switchMethod(method) {
    const passwordMethod = document.getElementById('passwordMethod');
    const nfcMethod = document.getElementById('nfcMethod');
    const tabPassword = document.getElementById('tabPassword');
    const tabNfc = document.getElementById('tabNfc');
    const passwordSelected = method === 'password';
    tabPassword.setAttribute('aria-pressed', String(passwordSelected));
    tabNfc.setAttribute('aria-pressed', String(!passwordSelected));
    passwordMethod.setAttribute('aria-hidden', String(!passwordSelected));
    nfcMethod.setAttribute('aria-hidden', String(passwordSelected));
    
    if (method === 'password') {
        passwordMethod.classList.remove('hidden');
        nfcMethod.classList.add('hidden');
        tabPassword.classList.add('active');
        tabNfc.classList.remove('active');
        
        setTimeout(() => {
            document.getElementById('userPassword').focus();
        }, 100);
        
        if (window.nfcInterval) {
            clearInterval(window.nfcInterval);
            window.nfcInterval = null;
        }
    } else {
        passwordMethod.classList.add('hidden');
        nfcMethod.classList.remove('hidden');
        tabPassword.classList.remove('active');
        tabNfc.classList.add('active');
        
        startNfcChecking();
    }
    
    if (typeof lucide !== 'undefined' && lucide.createIcons) {
        lucide.createIcons();
    }
}

// Toggle password visibility for main verification
function togglePasswordVisibility() {
    const passwordInput = document.getElementById('userPassword');
    const eyeIcon = document.getElementById('passwordEye');
    
    if (passwordInput.type === 'password') {
        passwordInput.type = 'text';
        eyeIcon.setAttribute('data-lucide', 'eye-off');
    } else {
        passwordInput.type = 'password';
        eyeIcon.setAttribute('data-lucide', 'eye');
    }
    
    if (typeof lucide !== 'undefined' && lucide.createIcons) {
        lucide.createIcons();
    }
}

// Toggle money password visibility
function toggleMoneyPasswordVisibility() {
    const passwordInput = document.getElementById('moneyPassword');
    const eyeIcon = document.getElementById('moneyPasswordEye');
    
    if (passwordInput.type === 'password') {
        passwordInput.type = 'text';
        eyeIcon.setAttribute('data-lucide', 'eye-off');
    } else {
        passwordInput.type = 'password';
        eyeIcon.setAttribute('data-lucide', 'eye');
    }
    
    if (typeof lucide !== 'undefined' && lucide.createIcons) {
        lucide.createIcons();
    }
}

// NFC checking
let nfcRetryCount = 0;
const maxNfcRetries = 20;

function startNfcChecking() {
    if (window.nfcInterval) {
        clearInterval(window.nfcInterval);
    }
    
    nfcRetryCount = 0;
    
    window.nfcInterval = setInterval(() => {
        if (nfcRetryCount >= maxNfcRetries) {
            clearInterval(window.nfcInterval);
            document.getElementById('nfcRetryIndicator').innerHTML = 'Verification timeout - please try again';
            document.getElementById('nfcRetryIndicator').classList.add('text-red-600');
            return;
        }
        
        nfcRetryCount++;
        document.getElementById('nfcRetryIndicator').innerHTML = `Checking for NFC... (${nfcRetryCount}/${maxNfcRetries})`;
        
        fetch('<?= hr3_url() ?>/include/check_nfc_status.php?t=' + Date.now())
            .then(response => response.json())
            .then(data => {
                if (data.valid) {
                    clearInterval(window.nfcInterval);
                    document.getElementById('nfcRetryIndicator').innerHTML = 'NFC verified! Redirecting...';
                    document.getElementById('nfcRetryIndicator').classList.add('text-green-600');
                    setTimeout(() => window.location.reload(), 500);
                }
            })
            .catch(error => console.error('Error:', error));
    }, 3000);
}

// Money masking functionality
let currentAmountContext = null;
let moneyRevealTimeout = null;

// Show money verification modal for single amount
function showMoneyModal(amount, currency, element) {
    currentAmountContext = {
        amount: amount,
        currency: currency,
        element: element,
        mode: 'single'
    };
    
    document.getElementById('moneyModalTitle').textContent = 'Verify to View Amount';
    document.getElementById('moneyModalDescription').textContent = 'Enter your password to reveal this amount';
    document.getElementById('moneyPassword').value = '';
    document.getElementById('moneyErrorMsg').classList.add('hidden');
    
    document.getElementById('moneyVerifyModal').classList.add('show');
    document.body.classList.add('modal-open');
    
    setTimeout(() => {
        document.getElementById('moneyPassword').focus();
    }, 300);
}

// Show reveal all modal
function showRevealAllModal() {
    currentAmountContext = {
        mode: 'all'
    };
    
    document.getElementById('moneyModalTitle').textContent = 'Verify to Reveal All Amounts';
    document.getElementById('moneyModalDescription').textContent = 'Enter your password to reveal all claim amounts';
    document.getElementById('moneyPassword').value = '';
    document.getElementById('moneyErrorMsg').classList.add('hidden');
    
    document.getElementById('moneyVerifyModal').classList.add('show');
    document.body.classList.add('modal-open');
    
    setTimeout(() => {
        document.getElementById('moneyPassword').focus();
    }, 300);
}

// Hide money modal
function hideMoneyModal() {
    document.getElementById('moneyVerifyModal').classList.remove('show');
    document.body.classList.remove('modal-open');
    currentAmountContext = null;
    
    if (moneyRevealTimeout) {
        clearTimeout(moneyRevealTimeout);
    }
}

// Hide all amounts
async function hideAllAmounts() {
    try {
        const response = await fetch('hide_all_amounts.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            }
        });
        
        const data = await response.json();
        
        if (data.success) {
            // Reload the page to update all amounts
            window.location.reload();
        }
    } catch (error) {
        console.error('Error:', error);
    }
}

// Verify money password
async function verifyMoneyPassword() {
    const password = document.getElementById('moneyPassword').value;
    const errorMsg = document.getElementById('moneyErrorMsg');
    const verifyBtn = document.getElementById('verifyMoneyBtn');
    if (verifyBtn.disabled) return;
    
    if (!password) {
        errorMsg.textContent = 'Please enter your password';
        errorMsg.classList.remove('hidden');
        return;
    }
    
    if (!currentAmountContext) {
        hideMoneyModal();
        return;
    }
    
    // Disable button and show loading
    verifyBtn.disabled = true;
    verifyBtn.innerHTML = '<i data-lucide="loader" class="inline-block mr-2 h-4 w-4 animate-spin"></i> Verifying...';
    
    try {
        const response = await fetch('verify_money_password.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                password: password
            })
        });
        
        const data = await response.json();
        
        if (data.valid) {
            if (currentAmountContext.mode === 'all') {
                // Reveal all amounts
                const allResponse = await fetch('reveal_all_amounts.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    }
                });
                
                const allData = await allResponse.json();
                
                if (allData.success) {
                    // Reload the page to show all amounts revealed
                    window.location.reload();
                }
            } else {
                // Password correct - reveal single amount
                const wrapper = currentAmountContext.element;
                const amount = currentAmountContext.amount;
                const currency = currentAmountContext.currency;
                
                // Format amount
                const formattedAmount = new Intl.NumberFormat('en-US', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                }).format(amount);
                
                // Replace masked content with revealed amount
                if (wrapper.dataset.total === 'true') {
                    wrapper.innerHTML = `
                        <span class="revealed-amount">
                            <i data-lucide="eye" class="inline-block w-4 h-4 mr-1"></i>
                            ${formattedAmount} ${currency}
                        </span>
                    `;
                } else {
                    wrapper.innerHTML = `
                        <span class="revealed-amount">
                            <i data-lucide="eye" class="inline-block w-4 h-4"></i>
                            ${formattedAmount}
                        </span>
                    `;
                }
                
                // Auto-hide after 30 seconds
                if (moneyRevealTimeout) {
                    clearTimeout(moneyRevealTimeout);
                }
                
                moneyRevealTimeout = setTimeout(() => {
                    if (wrapper) {
                        if (wrapper.dataset.total === 'true') {
                            wrapper.innerHTML = `
                                <span class="masked-amount">
                                    <i data-lucide="eye-off" class="inline-block w-4 h-4"></i>
                                    ****
                                </span>
                            `;
                        } else {
                            wrapper.innerHTML = `
                                <span class="masked-amount">
                                    <i data-lucide="eye-off" class="inline-block w-4 h-4"></i>
                                    ****
                                </span>
                            `;
                        }
                        
                        if (typeof lucide !== 'undefined' && lucide.createIcons) {
                            lucide.createIcons();
                        }
                    }
                }, 30000); // 30 seconds
                
                hideMoneyModal();
            }
        } else {
            // Password incorrect
            errorMsg.textContent = 'Incorrect password. Please try again.';
            errorMsg.classList.remove('hidden');
            document.getElementById('moneyPassword').value = '';
            document.getElementById('moneyPassword').focus();
        }
    } catch (error) {
        console.error('Error:', error);
        errorMsg.textContent = 'An error occurred. Please try again.';
        errorMsg.classList.remove('hidden');
    } finally {
        // Re-enable button
        verifyBtn.disabled = false;
        verifyBtn.innerHTML = '<i data-lucide="unlock" class="inline-block mr-2 h-4 w-4"></i> Verify & Reveal Amount';
        
        if (typeof lucide !== 'undefined' && lucide.createIcons) {
            lucide.createIcons();
        }
    }
}

// Handle reveal all button in modal
document.getElementById('verifyAllMoneyBtn')?.addEventListener('click', function() {
    if (currentAmountContext) {
        currentAmountContext.mode = 'all';
        verifyMoneyPassword();
    }
});

// Caps Lock detection
document.getElementById('userPassword')?.addEventListener('keyup', function(e) {
    const capsWarning = document.getElementById('capsWarning');
    const isCapsOn = e.getModifierState && e.getModifierState('CapsLock');
    capsWarning.classList.toggle('hidden', !isCapsOn);
});

document.getElementById('moneyPassword')?.addEventListener('keyup', function(e) {
    const capsWarning = document.getElementById('moneyCapsWarning');
    const isCapsOn = e.getModifierState && e.getModifierState('CapsLock');
    capsWarning.classList.toggle('hidden', !isCapsOn);
});

// Attach click handlers to masked amount wrappers
document.addEventListener('DOMContentLoaded', function() {
    function attachMoneyClickHandlers() {
        document.querySelectorAll('.masked-amount-wrapper .masked-amount').forEach(element => {
            element.addEventListener('click', function(e) {
                e.stopPropagation();
                const wrapper = this.closest('.masked-amount-wrapper');
                const amount = wrapper.dataset.amount;
                const currency = wrapper.dataset.currency;
                showMoneyModal(amount, currency, wrapper);
            });
        });
    }
    
    attachMoneyClickHandlers();
    
    // Verify button click handler
    document.getElementById('moneyPasswordForm').addEventListener('submit', function(event) {
        event.preventDefault();
        verifyMoneyPassword();
    });
    
    // Close modal on backdrop click
    const backdrop = document.querySelector('.money-verify-modal .modal-backdrop');
    if (backdrop) {
        backdrop.addEventListener('click', hideMoneyModal);
    }
    
    if (typeof lucide !== 'undefined' && lucide.createIcons) {
        lucide.createIcons();
    }
});

// Prevent form double submission for main verification
document.getElementById('passwordForm')?.addEventListener('submit', function() {
    const btn = document.getElementById('verifyPasswordBtn');
    btn.disabled = true;
    btn.innerHTML = '<i data-lucide="loader" class="mr-2 h-4 w-4 animate-spin"></i> Verifying...';
    
    if (typeof lucide !== 'undefined' && lucide.createIcons) {
        lucide.createIcons();
    }
});

// Clean up on page unload
window.addEventListener('beforeunload', function() {
    if (window.nfcInterval) {
        clearInterval(window.nfcInterval);
    }
    if (moneyRevealTimeout) {
        clearTimeout(moneyRevealTimeout);
    }
});
</script>

</body>
</html>