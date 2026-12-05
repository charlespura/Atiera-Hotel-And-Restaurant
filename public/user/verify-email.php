<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
session_start();
require_once __DIR__ . '/../../app/Support/db.php';

$message = '';
$messageType = '';

if (isset($_GET['token'])) {
    $token = $_GET['token'];
    
    // Check if token exists and is not expired
    $user = hr_one("SELECT user_id, username, email FROM users WHERE verification_token = ? AND verification_expires > NOW() AND is_verified = 0", [hash('sha256', (string) $token)]); // the database keeps only the hash
    
    if ($user) {
        // Update user to verified
        try {
            hr_exec("UPDATE users SET is_verified = 1, verification_token = NULL, verification_expires = NULL WHERE user_id = ?", [(string) $user['user_id']]);
            $message = "✅ Your email has been successfully verified! You can now log in to your account.";
            $messageType = 'success';
            
            // You can automatically log the user in here if desired
            // $_SESSION['user_id'] = $user['user_id'];
            // $_SESSION['username'] = $user['username'];
        } catch (mysqli_sql_exception $e) {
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