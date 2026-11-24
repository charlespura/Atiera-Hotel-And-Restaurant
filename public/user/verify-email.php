<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
session_start();
require_once __DIR__ . '/../../config/database/main.php';

$message = '';
$messageType = '';

if (isset($_GET['token'])) {
    $token = $_GET['token'];
    
    // Check if token exists and is not expired
    $stmt = $conn->prepare("SELECT user_id, username, email FROM users WHERE verification_token = ? AND verification_expires > NOW() AND is_verified = 0");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $user = $result->fetch_assoc();
        
        // Update user to verified
        $updateStmt = $conn->prepare("UPDATE users SET is_verified = 1, verification_token = NULL, verification_expires = NULL WHERE user_id = ?");
        $updateStmt->bind_param("s", $user['user_id']);
        
        if ($updateStmt->execute()) {
            $message = "✅ Your email has been successfully verified! You can now log in to your account.";
            $messageType = 'success';
            
            // You can automatically log the user in here if desired
            // $_SESSION['user_id'] = $user['user_id'];
            // $_SESSION['username'] = $user['username'];
            // $_SESSION['roles'] = 'Employee'; // or fetch from database
        } else {
            $message = "❌ Error verifying your email. Please try again.";
            $messageType = 'error';
        }
    } else {
        $message = "❌ Invalid or expired verification link. Please request a new verification email.";
        $messageType = 'error';
    }
} else {
    $message = "❌ No verification token provided.";
    $messageType = 'error';
}

// Store message in session
$_SESSION['message'] = $message;
$_SESSION['messageType'] = $messageType;

// Redirect to login page or show message
header("Location: ../index.php");
exit;
?>