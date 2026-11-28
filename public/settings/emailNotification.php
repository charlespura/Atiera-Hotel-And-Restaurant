<?php
// tools/cron/email_notifications.php includes this file on the command line: no login or page there.
if (PHP_SAPI !== 'cli') {
    require_once __DIR__ . '/../../bootstrap/app.php';
    // Email logs show recipient addresses and "send" emails everyone: HR administrators only.
    $emailPageAllowed = !empty($_SESSION['permissions']) ? hr_can('user.manage') : (($_SESSION['roles'] ?? '') === 'Admin');
    if (!$emailPageAllowed) {
        hr_forbidden('Only HR administrators can manage email notifications.');
    }
    // Form token, flash messages and the email delivery summary (the cron job does not need them).
    require_once HR3_ROOT . '/app/Support/system_status.php';
}

/**
 * emailNotification.php
 * Handles sending email notifications for all unprocessed notifications
 * Can be run via cron job or triggered manually
 */

error_reporting(E_ALL);

require __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../app/Support/env.php';        // hr3_app_origin(): BASE_URL for links in emails
require_once __DIR__ . '/../../app/Support/navigation.php'; // hr3_url(): the project folder

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use Dotenv\Dotenv;

// Database connections
include __DIR__ . '/../../config/database/main.php';
$Main = $conn;  // Main database (hr3_maindbhr3)

include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;  // Employee database (hr3_employeedbhr3)

// Load environment variables
$possiblePaths = [
    __DIR__,
    dirname(__DIR__),
    dirname(dirname(__DIR__)),
];

$envPath = null;
foreach ($possiblePaths as $path) {
    if (file_exists($path . '/.env')) {
        $envPath = $path;
        break;
    }
}

if (!$envPath) {
    die('❌ .env file not found. Please place it in project root.');
}

$dotenv = Dotenv::createImmutable($envPath);
$dotenv->load();

/**
 * Main function to process and send email notifications
 */
function processEmailNotifications($limit = 50) {
    global $Main, $empConn;
    
    $results = [
        'processed' => 0,
        'sent' => 0,
        'failed' => 0,
        'pending' => 0,
        'errors' => []
    ];
    
    try {
        // Get unprocessed notifications that are enabled
        $sql = "SELECT n.*, 
                el.log_id as already_logged
                FROM notifications n
                LEFT JOIN email_log el ON n.notification_id = el.notification_id 
                    AND el.status IN ('sent', 'pending')
                WHERE n.is_enabled = 1 
                AND n.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                AND el.log_id IS NULL
                ORDER BY n.created_at ASC
                LIMIT ?";
        
        $stmt = $Main->prepare($sql);
        if (!$stmt) {
            throw new Exception("Failed to prepare statement: " . $Main->error);
        }
        
        $stmt->bind_param("i", $limit);
        $stmt->execute();
        $result = $stmt->get_result();
        $notifications = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        
        foreach ($notifications as $notification) {
            $results['processed']++;
            
            // Get recipient emails
            $recipients = getNotificationRecipients($notification, $Main, $empConn);
            
            if (empty($recipients)) {
                // Log as pending if no recipients found
                logEmailAttempt($Main, $notification['notification_id'], null, 
                    'pending', 'No recipients found for this notification');
                $results['pending']++;
                continue;
            }
            
            // Send email to each recipient
            foreach ($recipients as $recipient) {
                $emailResult = sendEmailNotification($recipient, $notification, $Main);
                
                if ($emailResult['success']) {
                    $results['sent']++;
                } else {
                    $results['failed']++;
                    $results['errors'][] = $emailResult['error'];
                }
            }
            
            // Small delay to prevent overwhelming the mail server
            usleep(100000); // 0.1 seconds
        }
        
    } catch (Exception $e) {
        $results['errors'][] = 'Process error: ' . $e->getMessage();
        error_log("Email notification process error: " . $e->getMessage());
    }
    
    return $results;
}
/**
 * Get email recipients for a notification - WITH EMPLOYEE PREFERENCES CHECK
 *//**
 * Get email recipients for a notification - UPDATED for GLOBAL preferences
 */
function getNotificationRecipients($notification, $Main, $empConn) {
    $recipients = [];
    
    try {
        switch ($notification['recipient_role']) {
            case 'admin':
                // Get all admin users
                $sql = "SELECT u.user_id, u.email, u.username as name 
                        FROM users u 
                        INNER JOIN user_roles ur ON u.user_id = ur.user_id
                        INNER JOIN roles r ON ur.role_id = r.role_id
                        WHERE LOWER(r.name) = 'admin' 
                        AND u.email IS NOT NULL 
                        AND u.email != ''";
                $result = $Main->query($sql);
                if ($result) {
                    while ($row = $result->fetch_assoc()) {
                        $recipients[] = [
                            'user_id' => $row['user_id'],
                            'email' => $row['email'],
                            'name' => $row['name'] ?: $row['username'],
                            'role' => 'admin'
                        ];
                    }
                }
                break;
                
            case 'manager':
                // Get all managers
                $sql = "SELECT u.user_id, u.email, u.username as name 
                        FROM users u 
                        INNER JOIN user_roles ur ON u.user_id = ur.user_id
                        INNER JOIN roles r ON ur.role_id = r.role_id
                        WHERE LOWER(r.name) = 'manager' 
                        AND u.email IS NOT NULL 
                        AND u.email != ''";
                
                $result = $Main->query($sql);
                if ($result) {
                    while ($row = $result->fetch_assoc()) {
                        $recipients[] = [
                            'user_id' => $row['user_id'],
                            'email' => $row['email'],
                            'name' => $row['name'] ?: $row['username'],
                            'role' => 'manager'
                        ];
                    }
                }
                break;
                
            case 'employee':
                if (!empty($notification['recipient_id'])) {
                    $recipientId = trim($notification['recipient_id']);
                    
                    error_log("=== EMPLOYEE EMAIL LOOKUP ===");
                    error_log("Notification ID: " . $notification['notification_id']);
                    error_log("Looking for employee with ID: '" . $recipientId . "'");
                    
                    // First, check if we can find this employee
                    $sql = "SELECT 
                            employee_id,
                            personal_email,
                            CONCAT(first_name, ' ', last_name) as full_name,
                            first_name,
                            last_name,
                            user_id
                            FROM employees 
                            WHERE employee_id = ? OR user_id = ?";
                    
                    $stmt = $empConn->prepare($sql);
                    if ($stmt) {
                        $stmt->bind_param("ss", $recipientId, $recipientId);
                        $stmt->execute();
                        $result = $stmt->get_result();
                        
                        if ($result->num_rows > 0) {
                            while ($row = $result->fetch_assoc()) {
                                $employeeId = $row['employee_id'];
                                $userEmail = $row['personal_email'];
                                $fullName = trim($row['full_name']);
                                $dbUserId = $row['user_id'];
                                
                                error_log("✓ Employee found:");
                                error_log("  - Name: " . $fullName);
                                error_log("  - Email in DB: '" . ($userEmail ?? 'NULL') . "'");
                                error_log("  - User ID: " . ($dbUserId ?? 'NULL'));
                                
                                // CHECK GLOBAL EMAIL PREFERENCE - Using user_id
                                $shouldSendEmail = true; // Default to ON
                                
                                // Determine which ID to use for preference lookup
                                $prefUserId = $dbUserId ?: ($employeeId ?: $recipientId);
                                
                                // Check global email preference (single row per user)
                                $prefSql = "SELECT is_email_enabled 
                                           FROM notification_preferences 
                                           WHERE user_id = ? 
                                           LIMIT 1";
                                $prefStmt = $Main->prepare($prefSql);
                                if ($prefStmt) {
                                    $prefStmt->bind_param("s", $prefUserId);
                                    $prefStmt->execute();
                                    $prefResult = $prefStmt->get_result();
                                    
                                    if ($prefRow = $prefResult->fetch_assoc()) {
                                        $shouldSendEmail = (bool)$prefRow['is_email_enabled'];
                                        error_log("  - Global email preference: " . 
                                                 ($shouldSendEmail ? 'ENABLED' : 'DISABLED'));
                                    }
                                    $prefStmt->close();
                                }
                                
                                // Determine which email to use
                                $emailToUse = null;
                                $emailSource = '';
                                
                                if (!empty($userEmail)) {
                                    $emailToUse = $userEmail;
                                    $emailSource = 'employee personal_email';
                                } elseif (!empty($dbUserId)) {
                                    // Try to get email from users table
                                    $userSql = "SELECT email FROM users WHERE user_id = ?";
                                    $userStmt = $Main->prepare($userSql);
                                    if ($userStmt) {
                                        $userStmt->bind_param("s", $dbUserId);
                                        $userStmt->execute();
                                        $userResult = $userStmt->get_result();
                                        if ($userRow = $userResult->fetch_assoc()) {
                                            if (!empty($userRow['email'])) {
                                                $emailToUse = $userRow['email'];
                                                $emailSource = 'users table';
                                            }
                                        }
                                        $userStmt->close();
                                    }
                                }
                                
                                // Check if email is valid and preferences allow sending
                                if ($shouldSendEmail) {
                                    if (!empty($emailToUse)) {
                                        if (filter_var($emailToUse, FILTER_VALIDATE_EMAIL)) {
                                            $recipients[] = [
                                                'user_id' => $employeeId,
                                                'email' => $emailToUse,
                                                'name' => $fullName,
                                                'role' => 'employee'
                                            ];
                                            error_log("  ✅ Added recipient with email (from {$emailSource}): " . $emailToUse);
                                        } else {
                                            error_log("  ❌ Email is invalid format: " . $emailToUse);
                                            logEmailAttempt(
                                                $Main, 
                                                $notification['notification_id'], 
                                                [
                                                    'user_id' => $employeeId,
                                                    'email' => null,
                                                    'role' => 'employee'
                                                ], 
                                                'pending', 
                                                "Employee has invalid email format: " . $emailToUse
                                            );
                                        }
                                    } else {
                                        error_log("  ❌ No email address found for employee");
                                        logEmailAttempt(
                                            $Main, 
                                            $notification['notification_id'], 
                                            [
                                                'user_id' => $employeeId,
                                                'email' => null,
                                                'role' => 'employee'
                                            ], 
                                            'pending', 
                                            'Employee found but no email address. Please update employee record.'
                                        );
                                    }
                                } else {
                                    error_log("  ⏸️ Email notifications are DISABLED globally for this user");
                                    logEmailAttempt(
                                        $Main, 
                                        $notification['notification_id'], 
                                        [
                                            'user_id' => $employeeId,
                                            'email' => $emailToUse,
                                            'role' => 'employee'
                                        ], 
                                        'pending', 
                                        'Email notifications disabled globally by user preference'
                                    );
                                }
                            }
                        } else {
                            error_log("❌ No employee found with ID: " . $recipientId);
                            
                            // Try as direct user lookup
                            $userSql = "SELECT user_id, email, username FROM users WHERE user_id = ?";
                            $userStmt = $Main->prepare($userSql);
                            if ($userStmt) {
                                $userStmt->bind_param("s", $recipientId);
                                $userStmt->execute();
                                $userResult = $userStmt->get_result();
                                
                                if ($userResult->num_rows > 0) {
                                    while ($userRow = $userResult->fetch_assoc()) {
                                        error_log("✓ Found user in main database with ID: " . $recipientId);
                                        
                                        // Check global email preference
                                        $shouldSendEmail = true;
                                        $prefSql = "SELECT is_email_enabled 
                                                   FROM notification_preferences 
                                                   WHERE user_id = ? 
                                                   LIMIT 1";
                                        $prefStmt = $Main->prepare($prefSql);
                                        if ($prefStmt) {
                                            $prefStmt->bind_param("s", $recipientId);
                                            $prefStmt->execute();
                                            $prefResult = $prefStmt->get_result();
                                            if ($prefRow = $prefResult->fetch_assoc()) {
                                                $shouldSendEmail = (bool)$prefRow['is_email_enabled'];
                                            }
                                            $prefStmt->close();
                                        }
                                        
                                        if ($shouldSendEmail && !empty($userRow['email'])) {
                                            $recipients[] = [
                                                'user_id' => $userRow['user_id'],
                                                'email' => $userRow['email'],
                                                'name' => $userRow['username'],
                                                'role' => 'employee'
                                            ];
                                            error_log("  ✅ Added recipient as user: " . $userRow['email']);
                                        } else {
                                            logEmailAttempt(
                                                $Main, 
                                                $notification['notification_id'], 
                                                [
                                                    'user_id' => $recipientId,
                                                    'email' => null,
                                                    'role' => 'employee'
                                                ], 
                                                'pending', 
                                                'User found but email disabled or no email address'
                                            );
                                        }
                                    }
                                } else {
                                    logEmailAttempt(
                                        $Main, 
                                        $notification['notification_id'], 
                                        [
                                            'user_id' => $recipientId,
                                            'email' => null,
                                            'role' => 'employee'
                                        ], 
                                        'pending', 
                                        'No employee or user found with ID: ' . $recipientId
                                    );
                                }
                                $userStmt->close();
                            }
                        }
                        $stmt->close();
                    }
                    
                    error_log("=== END EMPLOYEE EMAIL LOOKUP ===\n");
                    
                } else {
                    error_log("Notification has empty recipient_id for employee role");
                    logEmailAttempt(
                        $Main, 
                        $notification['notification_id'], 
                        null, 
                        'pending', 
                        'No recipient ID provided for employee notification'
                    );
                }
                break;
        }
    } catch (Exception $e) {
        error_log("Error getting recipients: " . $e->getMessage());
    }
    
    return $recipients;
}
/**
 * Send email notification
 */
function sendEmailNotification($recipient, $notification, $Main) {
    $result = [
        'success' => false,
        'error' => null
    ];
    
    // Skip if no email
    if (empty($recipient['email'])) {
        logEmailAttempt($Main, $notification['notification_id'], $recipient, 
            'pending', 'No email address provided');
        return $result;
    }
    
    try {
        // Initialize PHPMailer
        $mail = new PHPMailer(true);
        
        // Server settings
        $mail->isSMTP();
        $mail->Host       = $_ENV['MAIL_HOST'];
        $mail->SMTPAuth   = true;
        $mail->Username   = $_ENV['MAIL_USERNAME'];
        $mail->Password   = $_ENV['MAIL_PASSWORD'];
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = $_ENV['MAIL_PORT'];
        $mail->CharSet    = 'UTF-8';
        
        // Sender
        $mail->setFrom($_ENV['MAIL_USERNAME'], $_ENV['MAIL_FROM_NAME'] ?? 'HR System');
        
        // Recipient
        $mail->addAddress($recipient['email'], $recipient['name']);
        
        // Email subject and body
        $emailContent = prepareEmailContent($recipient, $notification);
        $mail->Subject = $emailContent['subject'];
        $mail->isHTML(true);
        $mail->Body = $emailContent['html_body'];
        $mail->AltBody = $emailContent['plain_body'];
        
        // Send email
        $mail->send();
        
        // Log successful send
        logEmailAttempt(
            $Main, 
            $notification['notification_id'], 
            $recipient, 
            'sent'
        );
        
        $result['success'] = true;
        error_log("✅ Email sent successfully to: " . $recipient['email']);
        
    } catch (Exception $e) {
        $errorMsg = $e->getMessage();
        
        // Log failed attempt
        logEmailAttempt(
            $Main, 
            $notification['notification_id'], 
            $recipient, 
            'failed', 
            $errorMsg
        );
        
        $result['error'] = $errorMsg;
        error_log("❌ Email send failed for {$recipient['email']}: " . $errorMsg);
    }
    
    return $result;
}

/** Link in an email that opens one notification (public/include/openNotification.php picks the page on click). */
function notification_email_open_url($notificationId): string
{
    return hr3_app_origin() . hr3_url('/include/openNotification.php?id=' . (int) $notificationId);
}

/**
 * Prepare email content based on notification type
 */
function prepareEmailContent($recipient, $notification) {
    $appName = $_ENV['APP_NAME'] ?? 'HR Management System';
    // Site address from BASE_URL in .env (never the request); see hr3_app_origin() in app/Support/env.php.
    $openUrl = notification_email_open_url($notification['notification_id'] ?? 0);
    $allUrl = hr3_app_origin() . hr3_url('/settings/viewNotification.php');

    // Get notification type from source_table
    $type = $notification['source_table'] ?? 'notification';
    $title = $notification['title'] ?? 'Notification';
    $message = $notification['message'] ?? 'You have a new notification.';

    // One button for every type: openNotification.php picks the page when the person clicks, from their own
    // permissions, the same way the bell does (approvers land on the work page, everyone else on their own page).
    $buttonLabel = [
        'leave_requests' => 'View leave request',
        'employee_shift_requests' => 'View shift request',
        'employee_schedules' => 'View schedule',
        'claims' => 'View claim',
        'timesheet' => 'View timesheet',
        'overtime_requests' => 'View overtime request',
        'ob_requests' => 'View official business request',
    ][$type] ?? 'Open notification';
    $actionLinks = '<p><a href="' . htmlspecialchars($openUrl) . '" style="background-color: #4F46E5; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; display: inline-block;">'
        . htmlspecialchars($buttonLabel) . '</a></p>';
    
    // HTML Email Template
    $htmlBody = '
<!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; margin: 0; padding: 0; }
            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
            .header { background-color: #4F46E5; color: white; padding: 20px; text-align: center; border-radius: 8px 8px 0 0; }
            .content { padding: 30px 20px; background-color: #f9fafb; }
            .footer { text-align: center; padding: 20px; font-size: 12px; color: #666; background-color: #f3f4f6; border-radius: 0 0 8px 8px; }
            .button { display: inline-block; padding: 10px 20px; background-color: #4F46E5; 
                     color: white; text-decoration: none; border-radius: 5px; margin-top: 15px; }
            .info-box { background-color: white; padding: 20px; border-radius: 8px; 
                       margin: 20px 0; border: 1px solid #e5e7eb; }
            .info-box h4 { color: #4F46E5; margin-top: 0; margin-bottom: 15px; }
            .details-table { width: 100%; border-collapse: collapse; margin: 15px 0; }
            .details-table td { padding: 10px; border-bottom: 1px solid #e5e7eb; }
            .details-table td:first-child { font-weight: bold; width: 30%; background-color: #f3f4f6; }
            .badge { display: inline-block; padding: 4px 8px; border-radius: 4px; font-size: 12px; font-weight: bold; }
            .badge-info { background-color: #e0f2fe; color: #0369a1; }
        </style>
    </head>
    <body>
        <div class="container">
            <div class="header">
                <h2 style="margin:0;">' . htmlspecialchars($appName) . '</h2>
            </div>
            <div class="content">
                <h3 style="margin-top:0;">Hello ' . htmlspecialchars($recipient['name']) . ',</h3>
                
                <div class="info-box">
                    <h4>' . htmlspecialchars($title) . '</h4>
                    <p>' . nl2br(htmlspecialchars($message)) . '</p>
                    
                    <table class="details-table">
                        <tr>
                            <td>Type:</td>
                            <td><span class="badge badge-info">' . ucwords(str_replace('_', ' ', $type)) . '</span></td>
                        </tr>
                        <tr>
                            <td>Date:</td>
                            <td>' . date('F j, Y g:i A', strtotime($notification['created_at'])) . '</td>
                        </tr>
                        <tr>
                            <td>Role:</td>
                            <td>' . ucfirst($recipient['role']) . '</td>
                        </tr>
                    </table>
                    
                    ' . $actionLinks . '
                </div>
                
                <p style="margin-top: 30px;">
                    <a href="' . htmlspecialchars($allUrl) . '" style="color: #4F46E5;">View all notifications in dashboard</a>
                </p>
            </div>
            <div class="footer">
                <p style="margin:0;">This is an automated message from ' . htmlspecialchars($appName) . '. Please do not reply to this email.</p>
                <p style="margin:10px 0 0 0;">&copy; ' . date('Y') . ' ' . htmlspecialchars($appName) . '. All rights reserved.</p>
            </div>
        </div>
    </body>
    </html>';
    
    // Plain text version
    $plainBody = "Hello {$recipient['name']},\n\n";
    $plainBody .= "$title\n\n";
    $plainBody .= "$message\n\n";
    $plainBody .= "Details:\n";
    $plainBody .= "- Type: " . ucwords(str_replace('_', ' ', $type)) . "\n";
    $plainBody .= "- Date: " . date('F j, Y g:i A', strtotime($notification['created_at'])) . "\n";
    $plainBody .= "- Role: {$recipient['role']}\n\n";
    $plainBody .= "View this notification: $openUrl\n";
    $plainBody .= "All notifications: $allUrl\n\n";
    $plainBody .= "--\n";
    $plainBody .= "This is an automated message. Please do not reply.\n";
    
    return [
        'subject' => "[$appName] $title",
        'html_body' => $htmlBody,
        'plain_body' => $plainBody
    ];
}

/**
 * Log email attempt to database
 */
function logEmailAttempt($Main, $notificationId, $recipient, $status, $errorMsg = null) {
    try {
        // Only allow statuses that exist in the ENUM
        $allowedStatuses = ['sent', 'failed', 'pending'];
        
        // If status is not in allowed list, default to 'pending'
        if (!in_array($status, $allowedStatuses)) {
            error_log("Invalid status '$status' provided, defaulting to 'pending'");
            $status = 'pending';
        }
        
        // Prepare data
        $subject = 'Notification';
        $sentAt = ($status === 'sent') ? date('Y-m-d H:i:s') : null;
        
        // Handle case when recipient is null
        $recipientEmail = null;
        $recipientId = null;
        $recipientRole = null;
        
        if ($recipient && is_array($recipient)) {
            $recipientEmail = $recipient['email'] ?? null;
            $recipientId = $recipient['user_id'] ?? null;
            $recipientRole = $recipient['role'] ?? null;
        }
        
        $sql = "INSERT INTO email_log 
                (notification_id, recipient_email, recipient_id, recipient_role, 
                 subject, status, error_message, sent_at, created_at) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())";
        
        $stmt = $Main->prepare($sql);
        if (!$stmt) {
            error_log("Failed to prepare email log statement: " . $Main->error);
            return false;
        }
        
        $stmt->bind_param(
            "isssssss",
            $notificationId,
            $recipientEmail,
            $recipientId,
            $recipientRole,
            $subject,
            $status,
            $errorMsg,
            $sentAt
        );
        
        $success = $stmt->execute();
        if (!$success) {
            error_log("Failed to execute email log insert: " . $stmt->error);
        }
        
        $stmt->close();
        return $success;
        
    } catch (Exception $e) {
        error_log("Exception in logEmailAttempt: " . $e->getMessage());
        return false;
    }
}

/**
 * Get email log statistics
 */
function getEmailLogStats($Main, $days = 7) {
    $stats = [
        'total' => 0,
        'sent' => 0,
        'failed' => 0,
        'pending' => 0,
        'recent_logs' => []
    ];
    
    try {
        // Get counts
        $sql = "SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as sent,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending
                FROM email_log 
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)";
        
        $stmt = $Main->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("i", $days);
            $stmt->execute();
            $result = $stmt->get_result();
            $counts = $result->fetch_assoc();
            
            $stats['total'] = $counts['total'] ?? 0;
            $stats['sent'] = $counts['sent'] ?? 0;
            $stats['failed'] = $counts['failed'] ?? 0;
            $stats['pending'] = $counts['pending'] ?? 0;
            $stmt->close();
        }
        
        // Get recent logs
        $sql = "SELECT el.*, n.title as notification_title, n.source_table 
                FROM email_log el
                LEFT JOIN notifications n ON el.notification_id = n.notification_id
                ORDER BY el.created_at DESC
                LIMIT 50";
        
        $result = $Main->query($sql);
        if ($result) {
            $stats['recent_logs'] = $result->fetch_all(MYSQLI_ASSOC);
        }
        
    } catch (Exception $e) {
        error_log("Failed to get email stats: " . $e->getMessage());
    }
    
    return $stats;
}

/**
 * Diagnostic function
 *//**
 * Diagnostic function
 */
if (isset($_GET['diagnose'])) {
    global $Main, $empConn;
    header('Content-Type: text/html');
    echo '<p><a href="emailNotification.php">&larr; Back to Email Settings</a> &middot; <a href="?stats=1" target="_blank" rel="noopener">Raw statistics (JSON)</a></p>';
    echo "<h2>🔍 Email Notification System - Diagnostic</h2>";
    echo "<style>
        body { font-family: Arial, sans-serif; margin: 20px; background: #f5f5f5; }
        .container { max-width: 1200px; margin: 0 auto; }
        table { border-collapse: collapse; width: 100%; margin-bottom: 20px; background: white; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #4F46E5; color: white; }
        tr:nth-child(even) { background-color: #f9f9f9; }
        .success { color: green; font-weight: bold; }
        .error { color: red; font-weight: bold; }
        .warning { color: orange; font-weight: bold; }
        .section { background: white; padding: 20px; margin: 20px 0; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .employee-id { font-family: monospace; background: #f0f0f0; padding: 2px 4px; border-radius: 3px; }
    </style>";
    
    echo "<div class='container'>";
    
    // Section 1: Check the specific employee from your notification
    echo "<div class='section'>";
    echo "<h3>🔎 Check Specific Employee ID: 68b291ad33a3d</h3>";
    
    $testId = '68b291ad33a3d';
    
    // Check in employees table (using employee database connection)
    echo "<h4>Checking employees table (hr3_employeedbhr3):</h4>";
    $sql = "SELECT * FROM employees WHERE employee_id = ?";
    $stmt = $empConn->prepare($sql);  // Using $empConn
    if ($stmt) {
        $stmt->bind_param("s", $testId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            echo "<p class='success'>✓ Employee found in employees table!</p>";
            echo "<table>";
            echo "<tr><th>Field</th><th>Value</th></tr>";
            while ($row = $result->fetch_assoc()) {
                foreach ($row as $key => $value) {
                    if ($key == 'personal_email') {
                        $status = !empty($value) ? '✅ Has email' : '❌ No email';
                        echo "<tr><td>" . $key . "</td><td>" . ($value ?: 'NULL') . " - " . $status . "</td></tr>";
                    } else {
                        echo "<tr><td>" . $key . "</td><td>" . ($value ?: 'NULL') . "</td></tr>";
                    }
                }
            }
            echo "</table>";
        } else {
            echo "<p class='error'>✗ Employee NOT found in employees table!</p>";
        }
        $stmt->close();
    } else {
        echo "<p class='error'>Error preparing query: " . $empConn->error . "</p>";
    }
    
    // Check in users table (using main database connection)
    echo "<h4>Checking users table (hr3_maindbhr3):</h4>";
    $sql = "SELECT * FROM users WHERE user_id = ?";
    $stmt = $Main->prepare($sql);  // Using $Main
    if ($stmt) {
        $stmt->bind_param("s", $testId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            echo "<p class='success'>✓ User found in users table!</p>";
            echo "<table>";
            echo "<tr><th>Field</th><th>Value</th></tr>";
            while ($row = $result->fetch_assoc()) {
                foreach ($row as $key => $value) {
                    if ($key == 'email') {
                        $status = !empty($value) ? '✅ Has email' : '❌ No email';
                        echo "<tr><td>" . $key . "</td><td>" . ($value ?: 'NULL') . " - " . $status . "</td></tr>";
                    } else {
                        echo "<tr><td>" . $key . "</td><td>" . ($value ?: 'NULL') . "</td></tr>";
                    }
                }
            }
            echo "</table>";
        } else {
            echo "<p class='error'>✗ User NOT found in users table!</p>";
        }
        $stmt->close();
    } else {
        echo "<p class='error'>Error preparing query: " . $Main->error . "</p>";
    }
    echo "</div>";
    
    // Section 2: Check all employees with emails
    echo "<div class='section'>";
    echo "<h3>📧 All Employees with Email Addresses (hr3_employeedbhr3)</h3>";
    $sql = "SELECT 
            employee_id,
            CONCAT(first_name, ' ', last_name) as full_name,
            personal_email,
            user_id
            FROM employees 
            WHERE personal_email IS NOT NULL 
            AND personal_email != ''
            ORDER BY first_name";
    
    $result = $empConn->query($sql);
    if ($result) {
        echo "<table>";
        echo "<tr><th>Employee ID</th><th>Name</th><th>Email</th><th>User ID</th><th>Valid?</th></tr>";
        $emailCount = 0;
        while ($row = $result->fetch_assoc()) {
            $emailCount++;
            $isValid = filter_var($row['personal_email'], FILTER_VALIDATE_EMAIL) ? '✅ Valid' : '❌ Invalid';
            echo "<tr>";
            echo "<td class='employee-id'>" . htmlspecialchars($row['employee_id']) . "</td>";
            echo "<td>" . htmlspecialchars($row['full_name']) . "</td>";
            echo "<td>" . htmlspecialchars($row['personal_email']) . "</td>";
            echo "<td>" . ($row['user_id'] ?: 'NULL') . "</td>";
            echo "<td>" . $isValid . "</td>";
            echo "</tr>";
        }
        echo "</table>";
        echo "<p>Total employees with emails: <strong>" . $emailCount . "</strong></p>";
    } else {
        echo "<p class='error'>Error: " . $empConn->error . "</p>";
    }
    echo "</div>";
    
    // Section 3: Pending Notifications
    echo "<div class='section'>";
    echo "<h3>⏳ Pending Notifications</h3>";
    $sql = "SELECT n.*, 
            DATE_FORMAT(n.created_at, '%Y-%m-%d %H:%i:%s') as created
            FROM notifications n
            LEFT JOIN email_log el ON n.notification_id = el.notification_id
            WHERE el.log_id IS NULL
            AND n.is_enabled = 1
            ORDER BY n.created_at DESC
            LIMIT 10";
    
    $result = $Main->query($sql);
    if ($result && $result->num_rows > 0) {
        echo "<table>";
        echo "<tr><th>ID</th><th>Role</th><th>Recipient ID</th><th>Title</th><th>Created</th><th>Status</th></tr>";
        while ($row = $result->fetch_assoc()) {
            $status = '';
            if ($row['recipient_role'] === 'employee' && !empty($row['recipient_id'])) {
                // Check if employee exists in employee database
                $checkSql = "SELECT personal_email FROM employees WHERE employee_id = ?";
                $checkStmt = $empConn->prepare($checkSql);
                if ($checkStmt) {
                    $checkStmt->bind_param("s", $row['recipient_id']);
                    $checkStmt->execute();
                    $checkResult = $checkStmt->get_result();
                    if ($checkResult->num_rows > 0) {
                        $empData = $checkResult->fetch_assoc();
                        if (!empty($empData['personal_email'])) {
                            $status = "<span class='success'>✅ Employee found with email</span>";
                        } else {
                            $status = "<span class='warning'>⚠️ Employee found but no email</span>";
                        }
                    } else {
                        $status = "<span class='error'>❌ Employee not found</span>";
                    }
                    $checkStmt->close();
                }
            }
            
            echo "<tr>";
            echo "<td>" . $row['notification_id'] . "</td>";
            echo "<td>" . $row['recipient_role'] . "</td>";
            echo "<td class='employee-id'>" . ($row['recipient_id'] ?? 'NULL') . "</td>";
            echo "<td>" . htmlspecialchars($row['title']) . "</td>";
            echo "<td>" . $row['created'] . "</td>";
            echo "<td>" . $status . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<p>No pending notifications</p>";
    }
    echo "</div>";
    
    // Section 4: Recent Email Logs
    echo "<div class='section'>";
    echo "<h3>📋 Recent Email Logs</h3>";
    $sql = "SELECT el.*, n.title 
            FROM email_log el
            LEFT JOIN notifications n ON el.notification_id = n.notification_id
            ORDER BY el.created_at DESC
            LIMIT 20";
    
    $result = $Main->query($sql);
    if ($result && $result->num_rows > 0) {
        echo "<table>";
        echo "<tr><th>ID</th><th>Date</th><th>Notification ID</th><th>Recipient</th><th>Recipient ID</th><th>Role</th><th>Status</th><th>Error</th></tr>";
        while ($row = $result->fetch_assoc()) {
            $statusClass = $row['status'] === 'sent' ? 'success' : ($row['status'] === 'failed' ? 'error' : 'warning');
            echo "<tr>";
            echo "<td>" . $row['log_id'] . "</td>";
            echo "<td>" . date('M d, H:i:s', strtotime($row['created_at'])) . "</td>";
            echo "<td>" . $row['notification_id'] . "</td>";
            echo "<td>" . htmlspecialchars($row['recipient_email'] ?? 'N/A') . "</td>";
            echo "<td class='employee-id'>" . htmlspecialchars($row['recipient_id'] ?? 'N/A') . "</td>";
            echo "<td>" . htmlspecialchars($row['recipient_role'] ?? 'N/A') . "</td>";
            echo "<td class='$statusClass'>" . $row['status'] . "</td>";
            echo "<td>" . htmlspecialchars($row['error_message'] ?? '') . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<p>No email logs found</p>";
    }
    echo "</div>";
    
    echo "</div>";
    exit;
}

/**
 * "Send now" on the Email Settings page: a POST with the form token (it used to be a plain GET link,
 * so any page could make an administrator's browser send every waiting email). The result comes back
 * as a message on the page instead of raw JSON.
 */
if (PHP_SAPI !== 'cli' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'send_pending') {
    hr_csrf_check();
    $results = processEmailNotifications(100);
    $summary = sprintf('Checked %d notification%s: %d email%s sent, %d failed.', $results['processed'], $results['processed'] === 1 ? '' : 's',
        $results['sent'], $results['sent'] === 1 ? '' : 's', $results['failed']);
    hr_flash($results['failed'] || $results['errors'] ? 'warning' : 'success',
        $summary . ($results['failed'] || $results['errors'] ? ' Open the email logs for the error messages.' : ''));
    hr_redirect('emailNotification.php');
}

/**
 * Stats endpoint
 */
if (isset($_GET['stats'])) {
    header('Content-Type: application/json');
    
    $days = isset($_GET['days']) ? (int)$_GET['days'] : 7;
    $stats = getEmailLogStats($Main, $days);
    
    echo json_encode([
        'success' => true,
        'stats' => $stats,
        'timestamp' => date('Y-m-d H:i:s')
    ], JSON_PRETTY_PRINT);
    exit;
}

/**
 * Web interface (browser only; the cron wrapper continues after this include)
 */
if (PHP_SAPI === 'cli') {
    return;
}
?>
<?php if (session_status() === PHP_SESSION_NONE) { session_start(); } ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Settings | Email Notification</title>
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
<link rel="icon" type="image/png" href="../picture/logo2.png" />
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
<link rel="stylesheet" href="<?= hr3_url() ?>/assets/css/hr-modules.css">
<style>@media (max-width: 1100px) { .email-tiles { grid-template-columns: repeat(2, minmax(0, 1fr)); } } @media (max-width: 640px) { .email-tiles { grid-template-columns: 1fr; } }</style>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
  <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>
  <div class="flex-1 flex flex-col overflow-y-auto">
    <main class="p-6 space-y-4">
      <div class="flex items-center justify-between border-b">
        <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Settings | Email Notification</h2>
        <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
      </div>
      <?php include __DIR__ . '/../user/settingNavbar.php'; ?>
    </main>

    <div class="page-panel bg-white shadow-md rounded-2xl p-6 w-full mx-auto">
      <div class="flex flex-wrap items-start justify-between gap-4 mb-6">
        <div>
          <h3 class="text-lg font-semibold text-gray-800">Email notification system</h3>
          <p class="text-sm text-gray-500 mt-1">Sends in-app notifications by email and keeps a delivery log.</p>
        </div>
        <?php if (isset($_GET['view'])): ?>
          <a href="emailNotification.php" class="ui-button ui-button-secondary"><i data-lucide="arrow-left"></i>Back to email settings</a>
        <?php endif; ?>
      </div>
      <?php if (!empty($_SESSION['hr_flash'])): ?><div class="mb-6 grid gap-2"><?php hr_render_flashes(); ?></div><?php endif; ?>

      <?php if (isset($_GET['view'])):
          $stats = getEmailLogStats($Main, 30); ?>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-6">
          <?php foreach ([['Total (30 days)', $stats['total'], 'text-gray-800', 'mail'], ['Sent', $stats['sent'], 'text-green-600', 'check-circle'],
                          ['Failed', $stats['failed'], 'text-red-600', 'x-circle'], ['Pending', $stats['pending'], 'text-yellow-600', 'clock']] as [$label, $value, $tone, $icon]): ?>
            <div class="stat-card bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
              <div>
                <h3 class="text-gray-500 text-xs uppercase tracking-wider"><?= $label ?></h3>
                <p class="text-2xl font-bold <?= $tone ?> mt-1"><?= (int) $value ?></p>
              </div>
              <i data-lucide="<?= $icon ?>" class="w-8 h-8 <?= $tone ?>"></i>
            </div>
          <?php endforeach; ?>
        </div>

        <div class="ui-table-scroll">
          <table id="logsTable" class="ui-table">
            <thead>
              <tr><th>ID</th><th>Date</th><th>Notification</th><th>Recipient</th><th>Role</th><th>Status</th><th>Error</th></tr>
            </thead>
            <tbody>
              <?php foreach ($stats['recent_logs'] as $log): ?>
              <tr>
                <td><?= (int) $log['log_id'] ?></td>
                <td data-order="<?= htmlspecialchars($log['created_at']) ?>"><?= date('M d, H:i', strtotime($log['created_at'])) ?></td>
                <td>
                  <div><?= htmlspecialchars(substr($log['notification_title'] ?? 'N/A', 0, 40)) ?></div>
                  <div class="text-xs text-gray-500"><?= htmlspecialchars($log['source_table'] ?? '') ?></div>
                </td>
                <td><?= htmlspecialchars($log['recipient_email'] ?? 'N/A') ?></td>
                <td><?= htmlspecialchars($log['recipient_role'] ?? 'N/A') ?></td>
                <td>
                  <span class="px-2 py-1 text-xs rounded-full <?= ['sent' => 'bg-green-100 text-green-800', 'failed' => 'bg-red-100 text-red-800', 'pending' => 'bg-yellow-100 text-yellow-800'][$log['status']] ?? 'bg-gray-100 text-gray-800' ?>">
                    <?= htmlspecialchars($log['status']) ?>
                  </span>
                </td>
                <td><?php if ($log['error_message']): ?><span class="text-xs text-red-600 cursor-help" title="<?= htmlspecialchars($log['error_message']) ?>">Error</span><?php endif; ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <script>
        $(function () {
          $('#logsTable').DataTable({ pageLength: 25, order: [[1, 'desc']], columnDefs: [{ orderable: false, targets: [6] }] });
        });
        </script>
      <?php else:
          // Same numbers as Settings → System status (app/Support/system_status.php), worked out by MySQL.
          $delivery = hr3_system_email_status($Main); ?>
        <div class="hr-grid hr-grid-4 email-tiles mb-6">
          <div class="hr-stat">
            <div class="hr-stat-label">Mail settings</div>
            <div class="hr-stat-value" style="font-size:22px"><span class="hr-badge hr-badge-<?= $delivery['missing'] ? 'neutral' : 'success' ?>" style="font-size:14px;padding:4px 12px"><?= $delivery['missing'] ? 'Not set up' : 'Set up' ?></span></div>
            <div class="hr-stat-note"><?= $delivery['missing'] ? 'Missing in .env: ' . htmlspecialchars(implode(', ', $delivery['missing'])) : 'MAIL_* settings found in .env.' ?></div>
          </div>
          <div class="hr-stat">
            <div class="hr-stat-label">Waiting to send</div>
            <div class="hr-stat-value"><?= (int) $delivery['waiting'] ?></div>
            <div class="hr-stat-note"><?= $delivery['waiting'] ? 'Oldest: ' . htmlspecialchars(hr3_status_ago($delivery['oldest_waiting'])) : 'Nothing waiting.' ?></div>
          </div>
          <div class="hr-stat">
            <div class="hr-stat-label">Sent this week</div>
            <div class="hr-stat-value"><?= (int) $delivery['sent'] ?></div>
            <div class="hr-stat-note">Last email: <?= htmlspecialchars(hr3_status_ago($delivery['last_attempt'])) ?></div>
          </div>
          <div class="hr-stat">
            <div class="hr-stat-label">Failed this week</div>
            <div class="hr-stat-value" style="<?= $delivery['failed'] ? 'color:var(--danger-text)' : '' ?>"><?= (int) $delivery['failed'] ?></div>
            <div class="hr-stat-note"><?= $delivery['failed'] ? 'See the email logs for the errors.' : 'No failures.' ?></div>
          </div>
        </div>
        <?php if ($delivery['stuck'] && !$delivery['missing']): ?>
          <div class="hr-alert hr-alert-warning mb-6"><?= (int) $delivery['waiting'] ?> notification<?= $delivery['waiting'] === 1 ? ' has' : 's have' ?> waited
            <?= htmlspecialchars(str_replace(' ago', '', hr3_status_ago($delivery['oldest_waiting']))) ?> for email, so the scheduled job
            <code>tools/cron/email_notifications.php</code> is probably not running. You can send them now below.</div>
        <?php endif; ?>

        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-6">
          <?php foreach ([['list', 'Email logs', 'Every email from the last 30 days, with failures and their error messages.', '?view=1', 'Open logs'],
                          ['send', 'Send pending emails', 'Send the notifications that are waiting now, instead of waiting for the scheduled job.', null, 'Send now'],
                          ['stethoscope', 'Diagnose', 'Check the mail settings, the queue and recent errors when emails do not arrive. Includes the raw JSON statistics.', '?diagnose=1', 'Run diagnosis'],
                          ['layout-dashboard', 'Email dashboard', 'Today\'s and this week\'s totals with the success rate, and the latest emails sent.', 'email_dashboard.php', 'Open dashboard']] as [$icon, $title, $text, $href, $button]): ?>
            <div class="rounded-2xl border p-6 flex flex-col gap-3">
              <i data-lucide="<?= $icon ?>" class="w-8 h-8 text-blue-500"></i>
              <h4 class="font-semibold text-gray-800"><?= $title ?></h4>
              <p class="text-sm text-gray-500 flex-1"><?= $text ?></p>
              <?php if ($href === null): ?>
                <form method="post" class="self-start">
                  <?= hr_csrf_field() ?>
                  <input type="hidden" name="action" value="send_pending">
                  <button type="submit" class="ui-button <?= $delivery['waiting'] ? 'ui-button-primary' : 'ui-button-secondary' ?>"
                          data-ui-confirm="Send <?= (int) $delivery['waiting'] ?> waiting email<?= $delivery['waiting'] === 1 ? '' : 's' ?> now?"
                          data-ui-confirm-message="Up to 100 waiting notifications are emailed to their recipients now. The result shows on this page."
                          data-ui-confirm-accept="Send now" data-ui-confirm-tone="primary"><?= $button ?></button>
                </form>
              <?php else: ?>
                <a href="<?= $href ?>" class="ui-button ui-button-secondary self-start" data-native-navigation><?= $button ?></a>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>
<script>if (window.lucide) { lucide.createIcons(); }</script>
</body>
</html>
