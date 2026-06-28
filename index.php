<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
date_default_timezone_set('Asia/Manila');

// Detect if we're running on localhost
$host = $_SERVER['HTTP_HOST'] ?? '';
$isLocal = in_array($host, ['localhost', '127.0.0.1', '::1']) || 
           strpos($host, '.local') !== false || 
           strpos($host, '192.168.') !== false;

// Clear verification session if user is accessing the page directly
if ($_SERVER['REQUEST_METHOD'] === 'GET' && empty($_POST)) {
    if (!isset($_GET['resend'])) {
        unset(
            $_SESSION['verification_user_id'],
            $_SESSION['verification_device_name'],
            $_SESSION['verification_email'],
            $_SESSION['temp_user_login']
        );
    }
}

require __DIR__ . '/config/GoogleAuthenticator-master/PHPGangsta/GoogleAuthenticator.php';
include __DIR__ . '/dbconnection/mainDb.php';
$mainConn = $conn;

// Include employee DB connection
include __DIR__ . '/dbconnection/dbEmployee.php';
$empConn = $conn;

// Include mailer functions only if not localhost
if (!$isLocal) {
    require_once __DIR__ . '/Mailer/mailer_emailVerification.php';
}

$ga = new PHPGangsta_GoogleAuthenticator();
$errors = [];
$success_msg = '';
$recaptcha_secret = '6LcWessrAAAAAEldogR_ObH_We1gKnL3YHrnSG60';

// Lock settings
$LOCK_DURATION = 5; // minutes
$MAX_ATTEMPTS = 5;

/**
 * 🔹 Helper function to check if this attempt triggers a lock
 */
function thisAttemptTriggersLock($mainConn, $userId = null, $username = null, $ipAddress = null) {
    global $MAX_ATTEMPTS, $LOCK_DURATION;
    
    // Count recent failed attempts
    if ($userId) {
        $stmt = $mainConn->prepare("
            SELECT COUNT(*) as count 
            FROM login_attempts 
            WHERE user_id = ? 
            AND attempt_status = 'FAILED'
            AND attempt_time > DATE_SUB(NOW(), INTERVAL ? MINUTE)
        ");
        $stmt->bind_param("si", $userId, $LOCK_DURATION);
    } elseif ($username) {
        $stmt = $mainConn->prepare("
            SELECT COUNT(*) as count 
            FROM login_attempts 
            WHERE username_attempted = ? 
            AND attempt_status = 'FAILED'
            AND attempt_time > DATE_SUB(NOW(), INTERVAL ? MINUTE)
        ");
        $stmt->bind_param("si", $username, $LOCK_DURATION);
    } elseif ($ipAddress) {
        $stmt = $mainConn->prepare("
            SELECT COUNT(*) as count 
            FROM login_attempts 
            WHERE ip_address = ? 
            AND attempt_status = 'FAILED'
            AND attempt_time > DATE_SUB(NOW(), INTERVAL ? MINUTE)
        ");
        $stmt->bind_param("si", $ipAddress, $LOCK_DURATION);
    } else {
        return false;
    }
    
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    
    // This attempt will make it reach the limit (current count + 1 >= MAX_ATTEMPTS)
    return ($result['count'] + 1) >= $MAX_ATTEMPTS;
}

/**
 * 🔹 Get device information
 */
function getDeviceInfo() {
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown Device';
    
    if (strpos($userAgent, 'Firefox') !== false) $browser = 'Firefox';
    elseif (strpos($userAgent, 'Chrome') !== false) $browser = 'Chrome';
    elseif (strpos($userAgent, 'Safari') !== false) $browser = 'Safari';
    elseif (strpos($userAgent, 'Edge') !== false) $browser = 'Edge';
    else $browser = 'Browser';
    
    if (strpos($userAgent, 'Windows') !== false) $os = 'Windows';
    elseif (strpos($userAgent, 'Mac') !== false) $os = 'Mac';
    elseif (strpos($userAgent, 'Linux') !== false) $os = 'Linux';
    elseif (strpos($userAgent, 'Android') !== false) $os = 'Android';
    elseif (strpos($userAgent, 'iPhone') !== false || strpos($userAgent, 'iPad') !== false) $os = 'iOS';
    else $os = 'Unknown OS';
    
    if (strpos($userAgent, 'Mobile') !== false) $device = 'Mobile';
    elseif (strpos($userAgent, 'Tablet') !== false) $device = 'Tablet';
    else $device = 'Desktop';
    
    return "$device ($os) - $browser";
}

/**
 * 🔹 Check if account is locked due to too many failed attempts
 * Returns array with status and time remaining if locked
 */
function isAccountLocked($mainConn, $userId = null, $username = null, $ipAddress = null) {
    global $LOCK_DURATION, $MAX_ATTEMPTS;
    
    // First check if there's an active lock with expiration
    if ($userId) {
        $stmt = $mainConn->prepare("
            SELECT lock_expires_at 
            FROM login_attempts 
            WHERE user_id = ? 
            AND attempt_status = 'LOCKED'
            AND lock_expires_at > NOW()
            ORDER BY attempt_time DESC 
            LIMIT 1
        ");
        $stmt->bind_param("s", $userId);
    } elseif ($username) {
        $stmt = $mainConn->prepare("
            SELECT lock_expires_at 
            FROM login_attempts 
            WHERE username_attempted = ? 
            AND attempt_status = 'LOCKED'
            AND lock_expires_at > NOW()
            ORDER BY attempt_time DESC 
            LIMIT 1
        ");
        $stmt->bind_param("s", $username);
    } elseif ($ipAddress) {
        $stmt = $mainConn->prepare("
            SELECT lock_expires_at 
            FROM login_attempts 
            WHERE ip_address = ? 
            AND attempt_status = 'LOCKED'
            AND lock_expires_at > NOW()
            ORDER BY attempt_time DESC 
            LIMIT 1
        ");
        $stmt->bind_param("s", $ipAddress);
    } else {
        return ['locked' => false];
    }
    
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    
    if ($result && !empty($result['lock_expires_at'])) {
        $lockUntil = strtotime($result['lock_expires_at']);
        $timeRemaining = $lockUntil - time();
        
        if ($timeRemaining > 0) {
            return [
                'locked' => true,
                'time_remaining' => $timeRemaining,
                'minutes_remaining' => ceil($timeRemaining / 60),
                'unlock_time' => $result['lock_expires_at']
            ];
        }
    }
    
    // If no active lock, check based on failed attempts count
    if ($userId) {
        $stmt = $mainConn->prepare("
            SELECT COUNT(*) as attempt_count, MAX(attempt_time) as last_attempt
            FROM login_attempts 
            WHERE user_id = ? 
            AND attempt_status = 'FAILED'
            AND attempt_time > DATE_SUB(NOW(), INTERVAL ? MINUTE)
        ");
        $stmt->bind_param("si", $userId, $LOCK_DURATION);
    } elseif ($username) {
        $stmt = $mainConn->prepare("
            SELECT COUNT(*) as attempt_count, MAX(attempt_time) as last_attempt
            FROM login_attempts 
            WHERE username_attempted = ? 
            AND attempt_status = 'FAILED'
            AND attempt_time > DATE_SUB(NOW(), INTERVAL ? MINUTE)
        ");
        $stmt->bind_param("si", $username, $LOCK_DURATION);
    } elseif ($ipAddress) {
        $stmt = $mainConn->prepare("
            SELECT COUNT(*) as attempt_count, MAX(attempt_time) as last_attempt
            FROM login_attempts 
            WHERE ip_address = ? 
            AND attempt_status = 'FAILED'
            AND attempt_time > DATE_SUB(NOW(), INTERVAL ? MINUTE)
        ");
        $stmt->bind_param("si", $ipAddress, $LOCK_DURATION);
    } else {
        return ['locked' => false];
    }
    
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    
    if ($result && $result['attempt_count'] >= $MAX_ATTEMPTS) {
        $lastAttempt = strtotime($result['last_attempt']);
        $lockUntil = $lastAttempt + ($LOCK_DURATION * 60);
        $timeRemaining = $lockUntil - time();
        
        if ($timeRemaining > 0) {
            return [
                'locked' => true,
                'attempts' => $result['attempt_count'],
                'time_remaining' => $timeRemaining,
                'minutes_remaining' => ceil($timeRemaining / 60),
                'unlock_time' => date('Y-m-d H:i:s', $lockUntil)
            ];
        }
    }
    
    return ['locked' => false];
}

/**
 * 🔹 Record login attempt in the login_attempts table
 */
function recordLoginAttempt($mainConn, $userId, $username, $status, $lockExpiresAt = null) {
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
    
    // If this is a LOCKED status or we're at the lock threshold, calculate expiration
    if ($status === 'LOCKED') {
        $lockExpiresAt = date('Y-m-d H:i:s', strtotime('+5 minutes'));
    } elseif ($status === 'FAILED') {
        // Check if this failed attempt triggers a lock
        if (thisAttemptTriggersLock($mainConn, $userId, $username, $ipAddress)) {
            $lockExpiresAt = date('Y-m-d H:i:s', strtotime('+5 minutes'));
        }
    }
    
    $stmt = $mainConn->prepare("
        INSERT INTO login_attempts 
        (user_id, username_attempted, ip_address, user_agent, attempt_time, attempt_status, lock_expires_at)
        VALUES (?, ?, ?, ?, NOW(), ?, ?)
    ");
    $stmt->bind_param("ssssss", $userId, $username, $ipAddress, $userAgent, $status, $lockExpiresAt);
    return $stmt->execute();
}

/**
 * 🔹 Check if device is already trusted
 */
function isDeviceTrusted($mainConn, $userId, $deviceToken = null) {
    global $isLocal;
    
    // On localhost, automatically trust devices for easier development
    if ($isLocal) {
        return true;
    }
    
    if (!$deviceToken && isset($_SESSION['device_token'])) {
        $deviceToken = $_SESSION['device_token'];
    }
    
    if (!$deviceToken) return false;
    
    $stmt = $mainConn->prepare("
        SELECT device_token, device_expires_at 
        FROM users 
        WHERE user_id = ? AND device_token = ? AND device_expires_at > NOW()
    ");
    $stmt->bind_param("ss", $userId, $deviceToken);
    $stmt->execute();
    $result = $stmt->get_result();
    
    return $result->num_rows > 0;
}

/**
 * 🔹 Generate and send verification code - HASHED VERSION
 */
function sendDeviceVerification($mainConn, $userId, $email) {
    global $isLocal;
    
    // Generate 6-digit code
    $verificationCode = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    
    // Hash the verification code before storing it
    $hashedCode = password_hash($verificationCode, PASSWORD_DEFAULT);
    
    // Set expiry to 10 minutes from now using PHP's time
    $expiryTime = date('Y-m-d H:i:s', time() + (10 * 60));
    
    error_log("DEBUG: Setting expiry time to: $expiryTime");
    error_log("DEBUG: Generated code: $verificationCode");
    error_log("DEBUG: Hashed code stored: $hashedCode");
    
    // Store HASHED code
    $stmt = $mainConn->prepare("
        UPDATE users 
        SET login_verification_code = ?, login_verification_expires_at = ?
        WHERE user_id = ?
    ");
    $stmt->bind_param("sss", $hashedCode, $expiryTime, $userId);
    $stmt->execute();
    
    // Get device info
    $deviceName = getDeviceInfo();
    
    // If localhost, just log the code and auto-verify for easier testing
    if ($isLocal) {
        error_log("LOCALHOST DEV MODE: Verification code for $email: $verificationCode");
        $_SESSION['verification_user_id'] = $userId;
        $_SESSION['verification_device_name'] = $deviceName;
        $_SESSION['verification_session_time'] = time();
        $_SESSION['debug_verification_code'] = $verificationCode;
        $_SESSION['debug_expiry_time'] = $expiryTime;
        
        // Auto-verify on localhost (skip email sending)
        $_SESSION['local_auto_verify'] = $verificationCode;
        
        error_log("LOCALHOST: Auto-verifying device for $email with code: $verificationCode");
        return true;
    }
    
    // PRODUCTION: Send actual email
    $sent = sendDeviceVerificationCode($email, $verificationCode, $deviceName, 10);
    
    if ($sent) {
        $_SESSION['verification_user_id'] = $userId;
        $_SESSION['verification_device_name'] = $deviceName;
        $_SESSION['verification_session_time'] = time();
        $_SESSION['debug_verification_code'] = $verificationCode;
        $_SESSION['debug_expiry_time'] = $expiryTime;
        
        error_log("DEBUG: Generated code: $verificationCode for user: $userId");
        error_log("DEBUG: Expiry time stored: $expiryTime");
        
        return true;
    }
    
    return false;
}

/**
 * 🔹 Verify device code - HASHED VERSION
 */
function verifyDeviceCode($mainConn, $userId, $code) {
    global $isLocal;
    
    error_log("DEBUG: Verifying code for user $userId");
    error_log("DEBUG: Code entered: $code");
    
    // On localhost, check if we have auto-verification enabled
    if ($isLocal && isset($_SESSION['local_auto_verify'])) {
        $autoCode = $_SESSION['local_auto_verify'];
        $enteredCode = preg_replace('/[^0-9]/', '', $code);
        $enteredCode = str_pad($enteredCode, 6, '0', STR_PAD_LEFT);
        
        if ($enteredCode === $autoCode) {
            error_log("LOCALHOST: Auto-verification successful!");
            
            // Generate device token (trust for 10 days)
            $deviceToken = bin2hex(random_bytes(32));
            $expiresAt = date('Y-m-d H:i:s', strtotime('+10 days'));
            
            // Store device token and clear verification code
            $stmt = $mainConn->prepare("
                UPDATE users 
                SET device_token = ?, device_expires_at = ?,
                    login_verification_code = NULL, login_verification_expires_at = NULL,
                    failed_login_attempts = 0, last_failed_login = NULL
                WHERE user_id = ?
            ");
            $stmt->bind_param("sss", $deviceToken, $expiresAt, $userId);
            
            if ($stmt->execute()) {
                $_SESSION['device_token'] = $deviceToken;
                
                // Clear localhost auto-verify session
                unset($_SESSION['local_auto_verify']);
                
                return ['success' => true, 'device_token' => $deviceToken, 'expires_at' => $expiresAt];
            }
        }
    }
    
    // Normal verification for production or when auto-verify fails
    $enteredCode = preg_replace('/[^0-9]/', '', $code);
    $enteredCode = str_pad($enteredCode, 6, '0', STR_PAD_LEFT);
    
    error_log("DEBUG: Cleaned entered code: $enteredCode");
    
    $currentTime = date('Y-m-d H:i:s');
    error_log("DEBUG: Current PHP time: $currentTime");
    
    // Get the hashed code and expiry time
    $stmt = $mainConn->prepare("
        SELECT login_verification_code, login_verification_expires_at 
        FROM users 
        WHERE user_id = ?
    ");
    $stmt->bind_param("s", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    
    if (!$user) {
        error_log("DEBUG: User not found");
        return ['success' => false, 'message' => 'User not found'];
    }
    
    error_log("DEBUG: Stored expiration time: " . ($user['login_verification_expires_at'] ?? 'NULL'));
    
    if (empty($user['login_verification_expires_at'])) {
        error_log("DEBUG: No expiration time found");
        return ['success' => false, 'message' => 'Verification code expired or not found'];
    }
    
    // Check if code is expired
    $expiryTime = strtotime($user['login_verification_expires_at']);
    $currentTimestamp = time();
    
    error_log("DEBUG: Expiry timestamp: $expiryTime");
    error_log("DEBUG: Current timestamp: $currentTimestamp");
    error_log("DEBUG: Time difference: " . ($expiryTime - $currentTimestamp) . " seconds");
    
    if ($expiryTime < $currentTimestamp) {
        error_log("DEBUG: Code expired");
        
        // Clear the expired code
        $stmtClear = $mainConn->prepare("
            UPDATE users 
            SET login_verification_code = NULL, login_verification_expires_at = NULL
            WHERE user_id = ?
        ");
        $stmtClear->bind_param("s", $userId);
        $stmtClear->execute();
        
        return ['success' => false, 'message' => 'Verification code has expired. Please request a new code.'];
    }
    
    // Check if hashed code exists
    if (empty($user['login_verification_code'])) {
        error_log("DEBUG: No verification code found in database");
        return ['success' => false, 'message' => 'No verification code found. Please request a new code.'];
    }
    
    // Verify the entered code against the hashed code
    error_log("DEBUG: Verifying entered code against hashed code");
    error_log("DEBUG: Entered code to verify: '$enteredCode'");
    error_log("DEBUG: Hashed code in DB: " . substr($user['login_verification_code'], 0, 20) . "...");
    
    // Use password_verify() to check the code
    if (password_verify($enteredCode, $user['login_verification_code'])) {
        error_log("DEBUG: Code verified successfully!");
        
        // Generate device token (trust for 10 days)
        $deviceToken = bin2hex(random_bytes(32));
        $expiresAt = date('Y-m-d H:i:s', strtotime('+10 days'));
        
        // Store device token and clear verification code
        $stmt = $mainConn->prepare("
            UPDATE users 
            SET device_token = ?, device_expires_at = ?,
                login_verification_code = NULL, login_verification_expires_at = NULL,
                failed_login_attempts = 0, last_failed_login = NULL
            WHERE user_id = ?
        ");
        $stmt->bind_param("sss", $deviceToken, $expiresAt, $userId);
        
        if ($stmt->execute()) {
            $_SESSION['device_token'] = $deviceToken;
            
            // Only send email notification if not localhost
            if (!$isLocal) {
                // Get user email for notification
                $stmtEmail = $mainConn->prepare("SELECT email FROM users WHERE user_id = ?");
                $stmtEmail->bind_param("s", $userId);
                $stmtEmail->execute();
                $emailResult = $stmtEmail->get_result()->fetch_assoc();
                
                // Send success notification
                if ($emailResult) {
                    $deviceName = $_SESSION['verification_device_name'] ?? getDeviceInfo();
                    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
                    sendLoginSuccessNotification($emailResult['email'], $deviceName, $ipAddress);
                }
            }
            
            // Clear verification session
            unset(
                $_SESSION['verification_user_id'],
                $_SESSION['verification_device_name'],
                $_SESSION['verification_session_time'],
                $_SESSION['debug_verification_code'],
                $_SESSION['temp_user_login']
            );
            
            return ['success' => true, 'device_token' => $deviceToken, 'expires_at' => $expiresAt];
        }
        
        return ['success' => false, 'message' => 'Database error'];
    } else {
        error_log("DEBUG: Code verification failed");
        error_log("DEBUG: Password verify returned false");
        return ['success' => false, 'message' => 'Invalid verification code'];
    }
}

/**
 * 🔹 Log user login attempts - Updated to handle LOCKED status
 */
function logUserLogin($mainConn, $user_id, $login_status) {
    $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
    
    // Map LOCKED to FAILED if the column doesn't accept LOCKED
    $valid_statuses = ['SUCCESS', 'FAILED', 'NOT_VERIFIED'];
    if (!in_array($login_status, $valid_statuses)) {
        $login_status = 'FAILED'; // Default to FAILED for unknown statuses
    }
    
    $stmt = $mainConn->prepare("
        INSERT INTO user_logins (user_id, login_time, ip_address, user_agent, login_status)
        VALUES (?, NOW(), ?, ?, ?)
    ");
    $stmt->bind_param("ssss", $user_id, $ip_address, $user_agent, $login_status);
    
    if (!$stmt->execute()) {
        error_log("Failed to log user login: " . $stmt->error);
    }
}

/**
 * 🔹 Finalize login after all verifications
 */
function finalizeLogin($user, $mainConn, $acceptTerms = false, $remember = false, $trustDevice = false) {
    // Log successful login
    logUserLogin($mainConn, $user['user_id'], 'SUCCESS');
    
    // Start session variables
    $_SESSION['user_id']      = $user['user_id'];
    $_SESSION['username']     = $user['username'];
    $_SESSION['roles']        = $user['role_name'] ?? 'Employee';
    $_SESSION['employee_id']  = $user['employee_id'];
    $_SESSION['user_name']    = $user['first_name'] . ' ' . $user['last_name'];
    
    global $empConn;
    
    // Fetch department info
    $stmtDept = $empConn->prepare("
        SELECT d.department_id, d.name 
        FROM employees e
        INNER JOIN departments d ON e.department_id = d.department_id
        WHERE e.employee_id = ? 
        LIMIT 1
    ");
    $stmtDept->bind_param("s", $user['employee_id']);
    $stmtDept->execute();
    $deptResult = $stmtDept->get_result()->fetch_assoc();
    
    $_SESSION['department_id']   = $deptResult['department_id'] ?? '';
    $_SESSION['department_name'] = $deptResult['name'] ?? '';
    
    // Update last login & consent
    if ($acceptTerms) {
        $stmt = $mainConn->prepare("UPDATE users SET last_login = NOW(), consent_accepted_at = NOW() WHERE user_id = ?");
    } else {
        $stmt = $mainConn->prepare("UPDATE users SET last_login = NOW() WHERE user_id = ?");
    }
    $stmt->bind_param("s", $user['user_id']);
    $stmt->execute();
    
    // Handle "Remember Me" cookie
    if ($remember) {
        $token = bin2hex(random_bytes(32));
        setcookie('remember_me', $token, time() + (30*24*60*60), "/", "", true, true);
        $stmt = $mainConn->prepare("UPDATE users SET remember_token = ? WHERE user_id = ?");
        $stmt->bind_param("ss", $token, $user['user_id']);
        $stmt->execute();
    }
    
    // Redirect to dashboard
    header("Location: timesheet/dashboard.php");
    exit;
}

/**
 * 🔹 Handle device verification submission
 */
if (isset($_POST['action']) && $_POST['action'] === 'verify_device') {
    $code = trim($_POST['verification_code'] ?? '');
    $userId = $_SESSION['verification_user_id'] ?? null;
    
    if (!$userId || !$code) {
        $errors[] = "Invalid verification request";
    } else {
        $result = verifyDeviceCode($mainConn, $userId, $code);
        
        if ($result['success']) {
            // Get user data
            $stmt = $mainConn->prepare("
                SELECT u.user_id, u.username, r.name AS role_name,
                       e.employee_id, e.first_name, e.last_name
                FROM users u
                LEFT JOIN user_roles ur ON u.user_id = ur.user_id
                LEFT JOIN roles r ON ur.role_id = r.role_id
                LEFT JOIN hr3_employeedbhr3.employees e ON e.user_id = u.user_id
                WHERE u.user_id = ?
                LIMIT 1
            ");
            $stmt->bind_param("s", $userId);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            
            if ($user) {
                $acceptTerms = $_SESSION['accept_terms'] ?? false;
                $remember    = $_SESSION['remember_me'] ?? false;
                
                unset($_SESSION['accept_terms'], $_SESSION['remember_me']);
                finalizeLogin($user, $mainConn, $acceptTerms, $remember, true);
            } else {
                $errors[] = "User not found. Please login again.";
            }
        } else {
            $errors[] = $result['message'];
        }
    }
}

/**
 * 🔹 Handle 2FA Verification - SKIP ON LOCALHOST
 */
if (isset($_POST['action']) && $_POST['action'] === 'verify_2fa') {
    global $isLocal;
    
    $code         = trim($_POST['2fa_code'] ?? '');
    $recoveryCode = trim($_POST['recovery_code'] ?? '');
    $secret       = $_SESSION['2fa_secret'] ?? null;
    $userId       = $_SESSION['temp_user_id'] ?? null;
    
    $isValid = false;
    
    // On localhost, auto-accept any non-empty code or bypass completely
    if ($isLocal) {
        if ($userId && (!empty($code) || !empty($recoveryCode))) {
            $isValid = true;
            error_log("LOCALHOST: Bypassing 2FA validation for user $userId");
        }
    } 
    // PRODUCTION: Normal 2FA verification
    else {
        // Check Google Authenticator TOTP
        if ($secret && $userId && !empty($code) && $ga->verifyCode($secret, $code, 2)) {
            $isValid = true;
        }
        // Check Recovery Code
        elseif ($userId && !empty($recoveryCode)) {
            $stmt = $mainConn->prepare("SELECT id, code_hash FROM user_recovery_codes WHERE user_id = ? AND used = 0");
            $stmt->bind_param("s", $userId);
            $stmt->execute();
            $result = $stmt->get_result();
            
            while ($row = $result->fetch_assoc()) {
                if (password_verify($recoveryCode, $row['code_hash'])) {
                    $upd = $mainConn->prepare("UPDATE user_recovery_codes SET used = 1 WHERE id = ?");
                    $upd->bind_param("s", $row['id']);
                    $upd->execute();
                    $isValid = true;
                    break;
                }
            }
        }
    }
    
    if ($isValid) {
        $stmt = $mainConn->prepare("
            SELECT u.user_id, u.username, r.name AS role_name,
                   e.employee_id, e.first_name, e.last_name
            FROM users u
            LEFT JOIN user_roles ur ON u.user_id = ur.user_id
            LEFT JOIN roles r ON ur.role_id = r.role_id
            LEFT JOIN hr3_employeedbhr3.employees e ON e.user_id = u.user_id
            WHERE u.user_id = ?
            LIMIT 1
        ");
        $stmt->bind_param("s", $userId);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        
        if ($user) {
            $acceptTerms = $_SESSION['accept_terms'] ?? false;
            $remember    = $_SESSION['remember_me'] ?? false;
            
            unset($_SESSION['temp_user_id'], $_SESSION['2fa_secret'], $_SESSION['accept_terms'], $_SESSION['remember_me']);
            
            // Check if device needs verification (on localhost, devices are automatically trusted)
            if (isDeviceTrusted($mainConn, $user['user_id'])) {
                finalizeLogin($user, $mainConn, $acceptTerms, $remember);
            } else {
                // Send device verification code
                $stmtEmail = $mainConn->prepare("SELECT email FROM users WHERE user_id = ?");
                $stmtEmail->bind_param("s", $userId);
                $stmtEmail->execute();
                $emailResult = $stmtEmail->get_result()->fetch_assoc();
                
                if ($emailResult && sendDeviceVerification($mainConn, $userId, $emailResult['email'])) {
                    $success_msg = "Verification code sent to your email. Please check your inbox.";
                    if ($isLocal) {
                        $success_msg = "LOCAL DEV MODE: Use code: " . ($_SESSION['debug_verification_code'] ?? 'Check logs') . " or check PHP error logs";
                    }
                    echo "<script>console.log('Device verification needed, showing modal');</script>";
                } else {
                    $errors[] = "Failed to send verification code. Please try again.";
                }
            }
        } else {
            $errors[] = "User not found. Please login again.";
        }
    } else {
        $errors[] = "Invalid code. Please try again.";
    }
}

/**
 * 🔹 Auto-login via Remember Me cookie
 */
if (!isset($_SESSION['user_id']) && isset($_COOKIE['remember_me'])) {
    $token = $_COOKIE['remember_me'];
    $stmt = $mainConn->prepare("
        SELECT u.user_id, u.username, u.email, r.name AS role_name,
               e.employee_id, e.first_name, e.last_name, u.device_token
        FROM users u
        LEFT JOIN user_roles ur ON u.user_id = ur.user_id
        LEFT JOIN roles r ON ur.role_id = r.role_id
        LEFT JOIN hr3_employeedbhr3.employees e ON e.user_id = u.user_id
        WHERE u.remember_token = ? LIMIT 1
    ");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    
    if ($user) {
        // Check if device is trusted (on localhost, always trusted)
        if (isDeviceTrusted($mainConn, $user['user_id'], $user['device_token'])) {
            finalizeLogin($user, $mainConn, false, false);
        } else {
            // Device not trusted, send verification code
            if (sendDeviceVerification($mainConn, $user['user_id'], $user['email'])) {
                $_SESSION['verification_user_id'] = $user['user_id'];
                $success_msg = "Device verification required. Code sent to your email.";
                if ($isLocal) {
                    $success_msg = "LOCAL DEV MODE: Use code: " . ($_SESSION['debug_verification_code'] ?? 'Check logs') . " or check PHP error logs";
                }
                echo "<script>console.log('Remember me requires device verification');</script>";
            }
        }
    } else {
        setcookie('remember_me', '', time() - 3600, "/", "", true, true);
    }
}

/**
 * 🔹 Handle Login Submission
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && 
    (!isset($_POST['action']) || ($_POST['action'] !== 'verify_2fa' && $_POST['action'] !== 'verify_device'))) {
    
    $username = trim($_POST['username'] ?? '');
    $consentRequired = true;
    
    // Check consent requirement
    if (!empty($username)) {
        $stmt = $mainConn->prepare("SELECT consent_accepted_at, is_verified FROM users WHERE username = ? OR email = ? LIMIT 1");
        $stmt->bind_param("ss", $username, $username);
        $stmt->execute();
        $userConsent = $stmt->get_result()->fetch_assoc();
        if ($userConsent && !empty($userConsent['consent_accepted_at'])) {
            $consentRequired = false;
        }
    }
    
    if ($consentRequired && !isset($_POST['terms'])) {
        $errors[] = "You must agree to the Privacy Policy and Terms & Conditions before continuing.";
    }
    
    // Check recaptcha only if not localhost
    if (!$isLocal) {
        if (!isset($_POST['g-recaptcha-response']) || empty($_POST['g-recaptcha-response'])) {
            $errors[] = "Please complete the reCAPTCHA before logging in.";
        } else {
            $recaptcha_response = $_POST['g-recaptcha-response'];
            $verify_url = "https://www.google.com/recaptcha/api/siteverify";
            $data = [
                'secret'   => $recaptcha_secret,
                'response' => $recaptcha_response,
                'remoteip' => $_SERVER['REMOTE_ADDR'] ?? ''
            ];
            
            $ch = curl_init($verify_url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            
            $recaptcha_verify = curl_exec($ch);
            if ($recaptcha_verify === false) {
                error_log("reCAPTCHA cURL error: " . curl_error($ch));
            }
            curl_close($ch);
            
            $recaptcha_result = json_decode($recaptcha_verify, true);
            
            if (empty($recaptcha_result['success'])) {
                $errors[] = "reCAPTCHA verification failed. Please try again.";
            }
        }
    } else {
        error_log("LOCALHOST: reCAPTCHA skipped because running on localhost");
    }
    
    $password = $_POST['password'] ?? '';
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
    
    if ($username && $password && empty($errors)) {
        
        // First, check if this username/IP is locked (rate limiting)
        $lockCheck = isAccountLocked($mainConn, null, $username, $ipAddress);
        
        if ($lockCheck['locked']) {
            $minutes = $lockCheck['minutes_remaining'];
            $errors[] = "Too many failed login attempts. Please try again after {$minutes} minute(s).";
            
            // Record this attempt as locked with expiration
            $lockExpiresAt = date('Y-m-d H:i:s', strtotime('+5 minutes'));
            recordLoginAttempt($mainConn, null, $username, 'LOCKED', $lockExpiresAt);
            logUserLogin($mainConn, null, 'LOCKED');
            
            // Don't proceed with login
        } else {
            // Proceed with user lookup
            $stmt = $mainConn->prepare("
                SELECT u.user_id, u.username, u.email, u.password_hash, u.is_active, u.is_verified,
                       u.failed_login_attempts, u.verification_token,
                       r.name AS role_name,
                       e.employee_id, e.first_name, e.last_name
                FROM users u
                LEFT JOIN user_roles ur ON u.user_id = ur.user_id
                LEFT JOIN roles r ON ur.role_id = r.role_id
                LEFT JOIN hr3_employeedbhr3.employees e ON e.user_id = u.user_id
                WHERE (u.username = ? OR u.email = ?) AND r.name IS NOT NULL
                LIMIT 1
            ");
            $stmt->bind_param("ss", $username, $username);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            
            if (!$user) {
                // Record failed attempt for non-existent user
                recordLoginAttempt($mainConn, null, $username, 'FAILED');
                $errors[] = "Invalid username or password.";
                logUserLogin($mainConn, null, 'FAILED');
            } else {
                // Check account status
                if (!$user['is_active']) {
                    recordLoginAttempt($mainConn, $user['user_id'], $username, 'FAILED');
                    $errors[] = "Account is inactive.";
                    logUserLogin($mainConn, $user['user_id'], 'FAILED');
                }
                elseif (!$user['is_verified'] && !$isLocal) {
                    recordLoginAttempt($mainConn, $user['user_id'], $username, 'FAILED');
                    $errors[] = "Your email is not verified. A new verification link has been sent to your email.";
                    logUserLogin($mainConn, $user['user_id'], 'NOT_VERIFIED');
                    
                    // Send verification email
                    sendVerificationReminder($mainConn, $user['user_id'], $user['email'], $user['username']);
                }
                else {
                    // On localhost, bypass email verification requirement
                    if ($isLocal && !$user['is_verified']) {
                        error_log("LOCALHOST: Bypassing email verification for $username");
                    }
                    
                    // Verify password
                    $passwordVerified = password_verify($password, $user['password_hash']);
                    
                    if (!$passwordVerified) {
                        // Record failed attempt (this will automatically set lock_expires_at if needed)
                        recordLoginAttempt($mainConn, $user['user_id'], $username, 'FAILED');
                        
                        // Check if this attempt triggers a lock
                        $newLockCheck = isAccountLocked($mainConn, $user['user_id']);
                        if ($newLockCheck['locked']) {
                            $minutes = $newLockCheck['minutes_remaining'];
                            $errors[] = "Too many failed attempts. Account locked for {$minutes} minute(s).";
                        } else {
                            $errors[] = "Invalid username or password.";
                        }
                        
                        logUserLogin($mainConn, $user['user_id'], 'FAILED');
                        
                        // Update failed_login_attempts in users table for backward compatibility
                        $stmtInc = $mainConn->prepare("
                            UPDATE users 
                            SET failed_login_attempts = failed_login_attempts + 1, last_failed_login = NOW()
                            WHERE user_id = ?
                        ");
                        $stmtInc->bind_param("s", $user['user_id']);
                        $stmtInc->execute();
                    } else {
                        // Record successful login
                        recordLoginAttempt($mainConn, $user['user_id'], $username, 'SUCCESS');
                        
                        // Reset failed login attempts
                        $stmtReset = $mainConn->prepare("
                            UPDATE users 
                            SET failed_login_attempts = 0, last_failed_login = NULL
                            WHERE user_id = ?
                        ");
                        $stmtReset->bind_param("s", $user['user_id']);
                        $stmtReset->execute();
                        
                        logUserLogin($mainConn, $user['user_id'], 'SUCCESS');
                        
                        $acceptTerms = isset($_POST['terms']);
                        $remember    = isset($_POST['remember']);
                        
                        // Check if device is already trusted (on localhost, always trusted)
                        if (isDeviceTrusted($mainConn, $user['user_id'])) {
                            // Skip device verification
                            // Check 2FA - ON LOCALHOST, SKIP 2FA ENTIRELY
                            if (!$isLocal) {
                                $stmt2FA = $mainConn->prepare("SELECT two_factor_enabled, two_factor_secret FROM users WHERE user_id = ?");
                                $stmt2FA->bind_param("s", $user['user_id']);
                                $stmt2FA->execute();
                                $twoFA = $stmt2FA->get_result()->fetch_assoc();
                                
                                if ($twoFA['two_factor_enabled']) {
                                    $_SESSION['temp_user_id'] = $user['user_id'];
                                    $_SESSION['2fa_secret']   = $twoFA['two_factor_secret'];
                                    $_SESSION['accept_terms'] = $acceptTerms;
                                    $_SESSION['remember_me']  = $remember;
                                    
                                    echo "<script>console.log('2FA required, showing 2FA modal'); document.getElementById('twoFAModal').classList.remove('hidden');</script>";
                                    // Don't proceed to finalizeLogin, wait for 2FA verification
                                } else {
                                    finalizeLogin($user, $mainConn, $acceptTerms, $remember);
                                }
                            } else {
                                // Localhost: Skip 2FA entirely
                                error_log("LOCALHOST: Skipping 2FA for user $username");
                                finalizeLogin($user, $mainConn, $acceptTerms, $remember);
                            }
                        } else {
                            // Device not trusted - send verification code
                            $_SESSION['temp_user_login'] = [
                                'user_id' => $user['user_id'],
                                'accept_terms' => $acceptTerms,
                                'remember' => $remember
                            ];
                            
                            if (sendDeviceVerification($mainConn, $user['user_id'], $user['email'])) {
                                $success_msg = "Verification code sent to your email. Please check your inbox.";
                                if ($isLocal) {
                                    $success_msg = "LOCAL DEV MODE: Use code: " . ($_SESSION['debug_verification_code'] ?? 'Check logs') . " or check PHP error logs";
                                }
                                echo "<script>console.log('Device verification required, showing modal');</script>";
                            } else {
                                $errors[] = "Failed to send verification code. Please try again.";
                            }
                        }
                    }
                }
            }
        }
    } else {
        if (empty($errors) && (empty($username) || empty($password))) {
            $errors[] = "Email and password are required.";
        }
    }
}

/**
 * 🔹 Send email verification reminder - SKIP ON LOCALHOST
 */
function sendVerificationReminder($mainConn, $userId, $email, $username) {
    global $isLocal;
    
    // On localhost, skip email sending
    if ($isLocal) {
        error_log("LOCALHOST: Skipping email verification reminder for $email");
        return true; // Return true to avoid error messages
    }
    
    // PRODUCTION: Send actual email
    // Check if user already has a valid token
    $stmt = $mainConn->prepare("
        SELECT verification_token, verification_expires 
        FROM users 
        WHERE user_id = ? AND verification_expires > NOW()
    ");
    $stmt->bind_param("s", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    
    $token = '';
    
    if ($user && !empty($user['verification_token'])) {
        // Use existing valid token
        $token = $user['verification_token'];
    } else {
        // Generate new verification token
        $token = bin2hex(random_bytes(32));
        $expires = date('Y-m-d H:i:s', strtotime('+24 hours'));
        
        // Update user record
        $stmt = $mainConn->prepare("
            UPDATE users 
            SET verification_token = ?, verification_expires = ?
            WHERE user_id = ?
        ");
        $stmt->bind_param("sss", $token, $expires, $userId);
        $stmt->execute();
    }
    
    // Generate verification link
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || $_SERVER['SERVER_PORT'] == 443) ? "https://" : "http://";
    $host = $_SERVER['HTTP_HOST'];
    
    // Check if we're in production or localhost
    if (strpos($host, 'localhost') !== false || strpos($host, '127.0.0.1') !== false) {
        $verification_link = $protocol . $host . "/user/verify-email.php?token=" . $token;
    } else {
        $verification_link = "https://hr3.atierahotelandrestaurant.com/user/verify-email.php?token=" . $token;
    }
    
    // Send verification email using your existing mailer
    require_once __DIR__ . '/Mailer/mailer_emailCreateVerify.php';
    return sendVerificationEmail($email, $username, $verification_link);
}

// Handle resend verification code
if (isset($_GET['resend']) && $_GET['resend'] === '1' && isset($_SESSION['verification_user_id'])) {
    $userId = $_SESSION['verification_user_id'];
    $stmt = $mainConn->prepare("SELECT email FROM users WHERE user_id = ?");
    $stmt->bind_param("s", $userId);
    $stmt->execute();
    $emailResult = $stmt->get_result()->fetch_assoc();
    
    if ($emailResult && sendDeviceVerification($mainConn, $userId, $emailResult['email'])) {
        $success_msg = "New verification code sent to your email.";
        if ($isLocal) {
            $success_msg = "LOCAL DEV MODE: New code generated: " . ($_SESSION['debug_verification_code'] ?? 'Check logs');
        }
    } else {
        $errors[] = "Failed to resend verification code.";
    }
}
?>

<!-- 

*** © 2026 ATIERA BSIT 4101 CLUSTER 1  ***

    ________________.________________________    _____   
  /  _  \__    ___/|   \_   _____/\______   \  /  _  \  
 /  /_\  \|    |   |   ||    __)_  |       _/ /  /_\  \ 
/    |    \    |   |   ||        \ |    |   \/    |    \
\____|__  /____|   |___/_______  / |____|_  /\____|__  /
        \/                     \/         \/         \/ 
                                                        
                                                        
                                                        
                                                        
                                                        
                                                        
   ___ ___ ______________________________.____          
  /   |   \\_____  \__    ___/\_   _____/|    |         
 /    ~    \/   |   \|    |    |    __)_ |    |         
 \    Y    /    |    \    |    |        \|    |___      
  \___|_  /\_______  /____|   /_______  /|_______ \     
        \/         \/                 \/         \/     
                                                        
                                                        
                                                        
                                                        
                                                        
                                                        
  ____                                                  
 /  _ \                                                 
 >  _ </\                                               
/  <_\ \/                                               
\_____\ \                                               
       \/                                               
                                                        
                                                        
                                                        
                                                        
                                                        
                                                        
 _____________________ _________                        
 \______   \_   _____//   _____/                        
  |       _/|    __)_ \_____  \                         
  |    |   \|        \/        \                        
  |____|_  /_______  /_______  /                        
         \/        \/        \/                         
________________   ____ ___                             
\__    ___/  _  \ |    |   \                            
  |    | /  /_\  \|    |   /                            
  |    |/    |    \    |  /                             
  |____|\____|__  /______/                              
                \/                                      
__________    _____    __________________               
\______   \  /  _  \   \      \__    ___/               
 |       _/ /  /_\  \  /   |   \|    |                  
 |    |   \/    |    \/    |    \    |                  
 |____|_  /\____|__  /\____|__  /____|                  
        \/         \/         \/                        
                                                        
                                                        
                                                        
                                                        
                                                        
                                                        
  ___ _____________________                             
 /   |   \______   \_____  \                            
/    ~    \       _/ _(__  <                            
\    Y    /    |   \/       \                           
 \___|_  /|____|_  /______  /                           
       \/        \/       \/                            
                                                            




Welcome to ATIERA HOTEL & RESTAURANT HR3! -->


<!DOCTYPE html>

<html lang="en" class="scroll-smooth antialiased ">
    <!-- Add this after your existing meta tags in downloadApp.php -->
<script>
// Theme synchronization - MUST run before page render to prevent flash
(function() {
    // Check for saved theme in localStorage
    const savedTheme = localStorage.getItem('theme');
    
    // Check for system preference if no saved theme
    if (!savedTheme) {
        const systemPrefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
        if (systemPrefersDark) {
            document.documentElement.classList.add('dark');
            localStorage.setItem('theme', 'dark');
        }
    } else if (savedTheme === 'dark') {
        document.documentElement.classList.add('dark');
    }
    
    // Also check cookie as backup
    const cookieTheme = document.cookie.replace(/(?:(?:^|.*;\s*)theme\s*\=\s*([^;]*).*$)|^.*$/, "$1");
    if (cookieTheme === 'dark' && savedTheme !== 'dark') {
        document.documentElement.classList.add('dark');
        localStorage.setItem('theme', 'dark');
    }
})();
</script>
<head>
<script>
  // If the login page ever loads inside an iframe (e.g., after a timeout),
  // break out to the top window so the sidebar/shell is removed.
  if (window.top !== window.self) {
    window.top.location = window.location.href;
  }
</script>
  
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1"/>
<title>ATIERA — Secure Login</title>
<link rel="icon" href="picture/logo2.png">
<script src="https://cdn.tailwindcss.com"></script>

<link rel="stylesheet" href="src/output.css">
<style>
  :root{
    --blue-600:#1b2f73; --blue-700:#15265e; --blue-800:#0f1c49; --blue-a:#2342a6;
    --gold:#d4af37; --ink:#0f172a; --muted:#64748b;
    --ring:0 0 0 3px rgba(35,66,166,.28);
    --card-bg: rgba(255,255,255,.95); --card-border: rgba(255, 255, 255, 0.9);
    --wm-opa-light:.35; --wm-opa-dark:.55;
  }
  @media (prefers-color-scheme: dark){ :root{ --ink:#e5e7eb; --muted:#9ca3af; } }

  /* ===== Background ===== */
  body{
    min-height:100svh; margin:0; color:var(--ink);
    background:
      radial-gradient(70% 60% at 8% 10%, rgba(255,255,255,.18) 0, transparent 60%),
      radial-gradient(40% 40% at 100% 0%, rgba(212,175,55,.08) 0, transparent 40%),
      linear-gradient(140deg, rgba(15,28,73,1) 50%, rgba(255,255,255,1) 50%);
  }
  html.dark body{
    background:
      radial-gradient(70% 60% at 8% 10%, rgba(212,175,55,.08) 0, transparent 60%),
      radial-gradient(40% 40% at 100% 0%, rgba(212,175,55,.12) 0, transparent 40%),
      linear-gradient(140deg, rgba(7,12,38,1) 50%, rgba(11,21,56,1) 50%);
    color:#e5e7eb;
  }

  /* ===== Watermark ===== */
  .bg-watermark{ position:fixed; inset:0; z-index:-1; display:grid; place-items:center; pointer-events:none; }
  .bg-watermark img{
    width:min(820px,70vw); max-height:68vh; object-fit:contain; opacity:var(--wm-opa-light);
    filter: drop-shadow(0 0 26px rgba(255,255,255,.40)) drop-shadow(0 14px 34px rgba(0,0,0,.25));
    transition:opacity .25s ease, filter .25s ease, transform .6s ease;
  }
  html.dark .bg-watermark img{
    opacity:var(--wm-opa-dark);
    filter: drop-shadow(0 0 34px rgba(255,255,255,.55)) drop-shadow(0 16px 40px rgba(0,0,0,.30));
  }

  .reveal { opacity:0; transform:translateY(8px); animation:reveal .45s .05s both; }
  @keyframes reveal { to { opacity:1; transform:none; } }

  /* ===== Card ===== */
  .card{
    background:var(--card-bg); -webkit-backdrop-filter: blur(12px); backdrop-filter: blur(12px);
    border:1px solid var(--card-border); border-radius:18px; box-shadow:0 16px 48px rgba(2,6,23,.18);
  }
  html.dark .card{ background:rgba(17,24,39,.92); border-color:rgba(71,85,105,.55); box-shadow:0 16px 48px rgba(0,0,0,.5); }
html.dark input:-webkit-autofill,
html.dark input:-webkit-autofill:hover,
html.dark input:-webkit-autofill:focus,
html.dark input:-webkit-autofill:active {
  -webkit-box-shadow: 0 0 0 1000px #0b1220 inset !important;
  -webkit-text-fill-color: #e5e7eb !important;
  caret-color: #e5e7eb;
  transition: background-color 9999s ease-in-out 0s;
}

        /* Add styles for modals */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
        }
        .modal.hidden {
            display: none !important;
        }
        .modal.active {
            display: flex !important;
            align-items: center;
            justify-content: center;
        }
        .modal-content {
            background: white;
            padding: 30px;
            border-radius: 10px;
            max-width: 400px;
            width: 90%;
        }
        .code-inputs {
            display: flex;
            gap: 10px;
            margin: 20px 0;
            justify-content: center;
        }
      .code-input {
    width: 52px;
    height: 64px;
    text-align: center;
    font-size: 28px;
    font-weight: 600;
    border: 2px solid #d1d5db;
    border-radius: 12px;
    background: #ffffff;
    color: #111827 !important;  /* Force black text in light theme */
    transition: all 0.2s ease;
    outline: none;
}

/* Ensure text remains visible in dark mode */
html.dark .code-input {
    background: #1f2937;
    border-color: #4b5563;
    color: #f3f4f6 !important;  /* Light text in dark theme */
}

/* Also fix the input when focused or filled */
.code-input:focus,
.code-input.filled {
    color: #111827 !important;  /* Keep black text when filled in light theme */
}

html.dark .code-input:focus,
html.dark .code-input.filled {
    color: #f3f4f6 !important;  /* Light text in dark theme when filled */
}
        .code-input:focus {
            border-color: #007bff;
            outline: none;
        }
        .error { color: red; margin: 10px 0; }
        .success { color: green; margin: 10px 0; }


  /* ===== Inputs ===== */
  .field{ position:relative; }
  .input{
    width:100%; border:1px solid #e5e7eb; border-radius:12px; background:#fff;
    padding:1rem 2.6rem 1rem .95rem; outline:none; color:#0f172a; transition:border-color .15s, box-shadow .15s, background .15s;
  }
  .input:focus{ border-color:var(--blue-a); box-shadow:var(--ring) }
  html.dark .input{ background:#0b1220; border-color:#243041; color:#e5e7eb; }

  
  .float-label{
    position:absolute; left:.9rem; top:50%; transform:translateY(-50%); padding:0 .25rem; color:#94a3b8;
    pointer-events:none; background:transparent; transition:all .15s ease;
  }
  .input:focus + .float-label,
  .input:not(:placeholder-shown) + .float-label{
    top:0; transform:translateY(-50%) scale(.92); color:var(--blue-a); background:#fff;
  }
  html.dark .input:focus + .float-label,
  html.dark .input:not(:placeholder-shown) + .float-label{ background:#0b1220; }
  .icon-right{ position:absolute; right:.6rem; top:50%; transform:translateY(-50%); color:#64748b; }
  html.dark .icon-right{ color:#94a3b8; }

  /* ===== Buttons ===== */
/* ===== Buttons ===== */
.btn{
  width:100%;
  display:inline-flex;
  align-items:center;
  justify-content:center;
  gap:.6rem;
  background:linear-gradient(180deg, var(--blue-600), var(--blue-800));
  color:#fff;
  font-weight:800;
  border-radius:14px;
  padding:.95rem 1rem;
  border:1px solid rgba(255,255,255,.06);
  transition:transform .08s ease, filter .15s ease, box-shadow .2s ease;
  box-shadow:0 8px 18px rgba(2,6,23,.18);
}

.btn:hover:not(:disabled){
  filter:saturate(1.08);
  box-shadow:0 12px 26px rgba(2,6,23,.26);
}

.btn:active:not(:disabled){
  transform:translateY(1px) scale(.99);
}

.btn:disabled{
  opacity:.7;
  cursor:not-allowed;
  filter:grayscale(.2);
}

/* Loading spinner */
.btn.loading::after{
  content:"";
  width:18px;
  height:18px;
  border:3px solid rgba(255,255,255,.4);
  border-top-color:#fff;
  border-radius:50%;
  animation:spin .8s linear infinite;
}

@keyframes spin{
  to{ transform:rotate(360deg); }
}


  /* ===== Alerts (inline attempts/info) ===== */
  .alert{ border-radius:12px; padding:.65rem .8rem; font-size:.9rem }
  .alert-error{ border:1px solid #fecaca; background:#fef2f2; color:#b91c1c }
  .alert-info{ border:1px solid #c7d2fe; background:#eef2ff; color:#3730a3 }
  html.dark .alert-error{ background:#3f1b1b; border-color:#7f1d1d; color:#fecaca }
  html.dark .alert-info{ background:#1e1b4b; border-color:#3730a3; color:#c7d2fe }

  /* ===== Popup animations (slow) ===== */
  @keyframes popSpring { 0%{transform:scale(.92);opacity:0} 60%{transform:scale(1.04);opacity:1} 85%{transform:scale(.98)} 100%{transform:scale(1)} }
  @keyframes fadeBackdrop { from{opacity:0} to{opacity:1} }
  @keyframes ripple { 0%{transform:scale(.6);opacity:.35} 70%{transform:scale(1.4);opacity:.18} 100%{transform:scale(1.8);opacity:0} }
  @keyframes slideUp { from { transform: translateY(6px) } to { transform: translateY(0) } }
  @keyframes shakeX { 0%,100%{transform:translateX(0)} 20%{transform:translateX(-8px)} 40%{transform:translateX(6px)} 60%{transform:translateX(-4px)} 80%{transform:translateX(2px)} }
  @media (prefers-reduced-motion: reduce){
    #popupCard, #popupBackdrop, #popupTitle, #popupMsg { animation: none !important }
  }
  .popup-success #popupIconWrap{ background:linear-gradient(180deg,#16a34a,#15803d) }
  .popup-info    #popupIconWrap{ background:linear-gradient(180deg,#2563eb,#1d4ed8) }
  .popup-error   #popupIconWrap{ background:linear-gradient(180deg,#ef4444,#b91c1c) }
  .popup-goodbye #popupIconWrap{ background:linear-gradient(180deg,var(--blue-600),var(--blue-800)) }

  .typing::after{ content:'|'; margin-left:2px; opacity:.6; animation: blink 1s steps(1) infinite; }
  @keyframes blink { 50%{opacity:0} }

  .card { color: inherit; }

</style>
</head>

<body class="grid md:grid-cols-2 gap-0 place-items-center p-6 md:p-10">
<?php include_once __DIR__ . '/include/accessibilityMenu.php'; ?>
<?php include_once __DIR__ . '/include/cookiesNotice.php'; ?>

  <!-- Watermark -->
  <div class="bg-watermark" aria-hidden="true">
    <img src="picture/logo.png" alt="ATIERA watermark" id="wm">
  </div>

  <!-- Left panel -->
  <section class="hidden md:flex w-full h-full items-center justify-center">
    <div class="max-w-lg text-white px-6 reveal">
      <img src="picture/logo.png" alt="ATIERA" class="w-56 mb-6 drop-shadow-xl select-none" draggable="false">
      <h1 class="text-4xl font-extrabold leading-tight tracking-tight">
        ATIERA <span style="color:var(--gold)">HOTEL & RESTAURANT</span> HR3 <br>
      
      </h1>
      <p class="mt-4 text-white/90 text-lg">Secure • Fast • Intuitive</p>
    </div>
  </section>

  <!-- Right: Login -->
  <main class="w-full max-w-md md:ml-auto">
    <div id="card" class="card p-6 sm:p-8 reveal">
      <div class="flex items-center justify-between mb-4">
        <div class="md:hidden flex items-center gap-3">
          <img src="picture/logo.png" alt="ATIERA" class="h-10 w-auto">
          <div>
            <div class="text-sm font-semibold leading-4">ATIERA Hr3</div>
            <!-- <div class="text-[10px] text-[color:var(--muted)]">Blue • White • <span class="font-medium" style="color:var(--gold)">Gold</span></div> -->
          </div>
        </div>
        <button id="modeBtn" class="px-3 py-2 rounded-lg border border-slate-200 text-sm hover:bg-white/60 dark:hover:bg-slate-800" aria-pressed="false" title="Toggle dark mode">🌓</button>
      </div>

 
  <h3 class="text-xl font-bold  text-slate-500 dark:text-slate-400 mb-4">Login </h3>


      <p class="text-sm text-slate-500 dark:text-slate-400 mb-4">Use your administrator credentials to continue.</p>


  
      <!-- Inline attempt + info banners -->
      <div id="alert" class="alert alert-error hidden mb-2" role="alert"></div>
      <div id="info"  class="alert alert-info  hidden mb-4" role="status"></div>
<!-- Include the reCAPTCHA v2 script in the head or before </body> -->


<script src="https://www.google.com/recaptcha/api.js" async defer></script>


<form id="loginForm" class="space-y-2" novalidate action="index.php" method="POST">

  <?php if (!empty($errors)): ?>
  <div class="mb-4 p-3 rounded bg-red-100 border border-red-400 text-red-700">
    <?php foreach ($errors as $error): ?>
      <p><?php echo htmlspecialchars($error); ?></p>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <!-- Username -->
  <div class="field">
    <input id="username" name="username" type="text" autocomplete="username"
      class="input peer" placeholder=" " required aria-describedby="userHelp">
    <label for="username" class="float-label">Email</label>
    <span class="icon-right pr-2" aria-hidden="true">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
        <path d="M12 12a5 5 0 1 0-5-5 5 5 0 0 0 5 5Zm0 2c-5.33 0-8 2.67-8 5v1h16v-1c0-2.33-2.67-5-8-5Z" fill="currentColor"/>
      </svg>
    </span>
  </div>
  <p id="userHelp" class="mt-1 text-xs text-slate-500 dark:text-slate-400">
    e.g., <span class="font-mono">admin</span> or <span class="font-mono">admin@example.com</span>
  </p>

  <!-- Password -->
  <div>
    <div class="flex items-center justify-between mb-1">
      <label for="password" class="block text-sm font-medium text-slate-700 dark:text-slate-300"></label>
      <span id="capsNote" class="hidden text-xs px-2 py-0.5 rounded bg-amber-50 border border-amber-300 text-amber-800 dark:bg-amber-900/30 dark:border-amber-700 dark:text-amber-200">Caps Lock is ON</span>
    </div>
    <div class="field">
      <input id="password" name="password" type="password" autocomplete="current-password"
        class="input pr-12 peer" placeholder=" " required>
      <label for="password" class="float-label">Password</label>
      <div class="icon-right flex items-center gap-1">
        <button type="button" id="togglePw" class="w-9 h-9 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center" aria-label="Show password" aria-pressed="false" title="Show/Hide password">
          <svg id="eyeOn" width="18" height="18" viewBox="0 0 24 24" fill="none">
            <path d="M12 5C7 5 2.73 8.11 1 12c1.73 3.89 6 7 11 7s9.27-3.11 11-7c-1.73-3.89-6-7-11-7Zm0 11a4 4 0 1 1 4-4 4 4 0 0 1-4 4Z" fill="currentColor"/>
          </svg>
          <svg id="eyeOff" class="hidden" width="18" height="18" viewBox="0 0 24 24" fill="none">
            <path d="M3 4.27 4.28 3 21 19.72 19.73 21l-2.2-2.2A11.73 11.73 0 0 1 12 19c-5 0-9.27-3.11-11-7a12.71 12.71 0 0 1 4.1-4.73L3 4.27ZM12 7a5 5 0 0 1 5 5 5 5 0 0 1-.46 2.11L14.6 12.17A2.5 2.5 0 0 0 11.83 9.4L9.9 7.46A4.84 4.84 0 0 1 12 7Z" fill="currentColor"/>
          </svg>
        </button>
      </div>
    </div>
    <div class="w-full flex justify-end">
  <a href="/public_html/user/forgotPassword.php" 
     class="text-sm text-blue-600 hover:underline transition-colors duration-200">
    Forgot Password?
  </a>
</div>

  </div>

  <!-- reCAPTCHA v2 Checkbox -->
  <div class="g-recaptcha" data-sitekey="6LcWessrAAAAANsdwWOfPKg2Td6CSu2j9dDbbjth"></div>
<!-- Terms & Conditions -->
<div class="mt-4">
  <input type="checkbox" id="terms" name="terms" required checked>
  <label for="terms" class="text-sm text-slate-600 dark:text-slate-400">
    By Logging in you agree to the 
    <a href="/public_html/user/privacyPolicy.php" target="_blank" class="text-blue-600 underline">Privacy Policy</a> 
    and 
    <a href="/public_html/user/terms.php" target="_blank" class="text-blue-600 underline">Terms & Conditions</a>.
  </label>
</div>

<!-- Remember Me -->
<div class="mt-2">
  <input type="checkbox" id="remember" name="remember">
  <label for="remember" class="text-sm text-slate-600 dark:text-slate-400">
    Remember me
  </label>
</div>

  <!-- Submit -->
<button id="submitBtn" type="submit" class="btn" aria-live="polite">
  <span id="btnText">Sign In</span>
</button>


<div class="text-center text-gray-500 my-2">Or</div>
<script>
document.querySelector("form").addEventListener("submit", function () {
  const btn = document.getElementById("submitBtn");
  const text = document.getElementById("btnText");

  // Prevent multiple clicks
  btn.disabled = true;
  btn.classList.add("loading");
  text.textContent = "Signing in...";
});
</script>

<style>


  /* Roblox-style outline variant */
  .btn-outline {
    background: transparent;
    color: var(--blue-600);
    border: 2px solid var(--blue-600);
    box-shadow: none;
  }
  .btn-outline:hover {
    background: var(--blue-600);
    color: #fff;
  }
  .btn-outline:active {
    background: var(--blue-700);
    border-color: var(--blue-700);
  }
</style>

<!-- Quick Sign-In Button -->
<button id="quickSignInBtn" type="button" class="btn btn-outline">
  Quick Sign In
</button>

<!-- QR Sign-In Button -->
<button id="qrSignInBtn" type="button" class="btn btn-outline mt-2">
  QR Sign In
</button>

<p class="text-xs text-center text-slate-500 dark:text-slate-400">
    © 2026 ATIERA BSIT 4101 CLUSTER 1 |
    <a href="/public_html/include/downloadApp.php" class="hover:underline">Download App </a>  <br>
    <a href="/public_html/timeCheck/clockin.php" class="hover:underline">Face Recognition</a>
</p>

</form>







    </div>
  </main>

  <!-- Device Verification Modal -->
<div id="deviceVerificationModal" class="modal hidden">
    <div class="modal-content">
        <div class="modal-header">
              <h3 class="text-xl font-bold  text-slate-500 dark:text-slate-400 mb-4"> Device Verification</h3>

          
            <button type="button" class="modal-close" onclick="closeDeviceModal()" aria-label="Close modal">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M18 6L6 18M6 6l12 12"/>
                </svg>
            </button>
        </div>

        <div class="modal-body">
            <?php if ($success_msg): ?>
                <div class="alert alert-success">
                    <?php echo htmlspecialchars($success_msg); ?>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($errors)): ?>
                <div class="alert alert-error">
                    <?php foreach ($errors as $error): ?>
                        <?php echo htmlspecialchars($error); ?><br>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            
            <p class="modal-description">
                A verification code has been sent to your email address.
                Enter the 6-digit code below to authorize this device for 
                <strong class="highlight">10 days</strong>.
            </p>
            
            <form method="POST" id="deviceVerificationForm">
                <input type="hidden" name="action" value="verify_device">
                
                <div class="code-inputs">
                    <?php for($i = 1; $i <= 6; $i++): ?>
                        <input type="text" 
                               class="code-input" 
                               maxlength="1" 
                               data-index="<?php echo $i; ?>" 
                               oninput="moveToNext(this, <?php echo $i; ?>)" 
                               onkeydown="handleBackspace(this, <?php echo $i; ?>);"
                               onpaste="handlePaste(event)"
                               autocomplete="off"
                               inputmode="numeric"
                               pattern="[0-9]*"
                               aria-label="Digit <?php echo $i; ?> of verification code">
                    <?php endfor; ?>
                </div>
                <input type="hidden" name="verification_code" id="fullCode">
                
                <button type="submit" id="verifyBtn" class="btn btn-primary btn-full">
                    <span id="btnVerifyText">Verify Device</span>
                </button>
                
                <div id="verificationStatus" class="status-message"></div>
            </form>
            
            <div class="modal-footer">
                <p class="resend-text">
                    Didn't receive the code? 
                    <a href="?resend=1" id="resendLink" class="resend-link">
                        Resend Code
                    </a>
                    <span id="resendTimer" class="resend-timer hidden">
                        (Wait <span id="waitTime">60</span>s)
                    </span>
                </p>
                
                <div id="countdown" class="countdown-timer">
                    <span class="countdown-label">Code expires in:</span>
                    <span id="timer" class="countdown-time">10:00</span>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
/* Modal Styles */
.modal {
    display: none;
    position: fixed;
    z-index: 10000;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(0, 0, 0, 0.5);
    backdrop-filter: blur(4px);
    align-items: center;
    justify-content: center;
    animation: fadeIn 0.3s ease-out;
    padding: 16px;
    box-sizing: border-box;
}

.modal.active {
    display: flex !important;
}

.modal-content {
    background: var(--card-bg, white);
    border-radius: 16px;
    width: 100%;
    max-width: 440px;
    max-height: 90vh;
    overflow-y: auto;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
    border: 1px solid var(--card-border, #e5e7eb);
    animation: slideUp 0.3s ease-out;
}

/* Dark mode support */
html.dark .modal-content {
    background: rgba(17, 24, 39, 0.95);
    border-color: rgba(71, 85, 105, 0.5);
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 24px 24px 0;
}

.modal-title {
    margin: 0;
    color: var(--ink, #000000);
    font-size: 24px;
    font-weight: 700;
}

html.dark .modal-title {
    color: #f3f4f6;
}

.modal-close {
    background: none;
    border: none;
    cursor: pointer;
    color: #6b7280;
    padding: 8px;
    border-radius: 8px;
    transition: background-color 0.2s;
}

.modal-close:hover {
    background-color: rgba(0, 0, 0, 0.05);
}

html.dark .modal-close:hover {
    background-color: rgba(255, 255, 255, 0.1);
}

.modal-body {
    padding: 24px;
}

.modal-description {
    color: var(--muted, #6b7280);
    font-size: 15px;
    line-height: 1.5;
    margin: 16px 0 24px;
}

.highlight {
    color: var(--blue-a, #007bff);
}

.code-inputs {
    display: flex;
    gap: 12px;
    margin: 24px 0;
    justify-content: center;
}

.code-input {
    width: 52px;
    height: 64px;
    text-align: center;
    font-size: 28px;
    font-weight: 600;
    border: 2px solid var(--border-color, #d1d5db);
    border-radius: 12px;
    background: var(--input-bg, white);
    color: var(--ink, #111827);
    transition: all 0.2s ease;
    outline: none;
}

html.dark .code-input {
    background: rgba(11, 18, 32, 0.8);
    border-color: #374151;
    color: #f3f4f6;
}

.code-input:focus {
    border-color: var(--blue-a, #007bff);
    box-shadow: 0 0 0 3px rgba(35, 66, 166, 0.15);
    transform: translateY(-2px);
}

.code-input.filled {
    border-color: var(--success-color, #10b981);
    background-color: rgba(16, 185, 129, 0.05);
}

.code-input.error {
    border-color: var(--error-color, #ef4444);
    background-color: rgba(239, 68, 68, 0.05);
    animation: shake 0.5s;
}

.btn-full {
    width: 100%;
    padding: 16px;
    margin-top: 8px;
}

.status-message {
    margin-top: 12px;
    text-align: center;
    min-height: 20px;
    font-size: 14px;
}

.modal-footer {
    margin-top: 32px;
    text-align: center;
}

.resend-text {
    color: var(--muted, #6b7280);
    font-size: 14px;
    margin-bottom: 16px;
}

.resend-link {
    color: var(--blue-a, #007bff);
    text-decoration: none;
    font-weight: 500;
    transition: color 0.2s;
}

.resend-link:hover:not(.disabled) {
    color: var(--blue-700, #0056b3);
    text-decoration: underline;
}

.resend-link.disabled {
    color: var(--muted, #9ca3af);
    cursor: not-allowed;
    pointer-events: none;
}

.resend-timer {
    color: var(--muted, #9ca3af);
    font-size: 13px;
    margin-left: 4px;
}

.countdown-timer {
    padding: 12px;
    background: var(--bg-secondary, #f9fafb);
    border-radius: 12px;
    color: var(--muted, #6b7280);
}

html.dark .countdown-timer {
    background: rgba(31, 41, 55, 0.5);
}

.countdown-label {
    font-size: 14px;
}

.countdown-time {
    font-weight: 700;
    color: var(--blue-a, #007bff);
    font-size: 16px;
    margin-left: 6px;
}

/* Alert styles */
.alert {
    border-radius: 12px;
    padding: 14px 16px;
    margin: 0 0 20px;
    font-size: 14px;
    line-height: 1.5;
    animation: fadeIn 0.5s;
}

.alert-success {
    background: rgba(16, 185, 129, 0.1);
    border: 1px solid rgba(16, 185, 129, 0.3);
    color: #065f46;
}

html.dark .alert-success {
    background: rgba(16, 185, 129, 0.15);
    border-color: rgba(16, 185, 129, 0.4);
    color: #a7f3d0;
}

.alert-error {
    background: rgba(239, 68, 68, 0.1);
    border: 1px solid rgba(239, 68, 68, 0.3);
    color: #7f1d1d;
}

html.dark .alert-error {
    background: rgba(239, 68, 68, 0.15);
    border-color: rgba(239, 68, 68, 0.4);
    color: #fca5a5;
}

/* Animations */
@keyframes fadeIn {
    from { opacity: 0; }
    to { opacity: 1; }
}

@keyframes slideUp {
    from {
        opacity: 0;
        transform: translateY(30px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@keyframes shake {
    0%, 100% { transform: translateX(0); }
    10%, 30%, 50%, 70%, 90% { transform: translateX(-4px); }
    20%, 40%, 60%, 80% { transform: translateX(4px); }
}

@keyframes spin {
    to { transform: rotate(360deg); }
}

/* Responsive */
@media (max-width: 480px) {
    .modal-content {
        border-radius: 12px;
        max-height: 95vh;
    }
    
    .modal-header {
        padding: 20px 20px 0;
    }
    
    .modal-body {
        padding: 20px;
    }
    
    .code-input {
        width: 44px;
        height: 56px;
        font-size: 24px;
    }
    
    .code-inputs {
        gap: 8px;
    }
    
    .modal-title {
        font-size: 20px;
    }
}

@media (max-width: 360px) {
    .code-input {
        width: 40px;
        height: 52px;
        font-size: 22px;
    }
    
    .code-inputs {
        gap: 6px;
    }
}
</style>

<script>
// Global functions for device verification modal
function moveToNext(input, index) {
    // Only allow numbers
    input.value = input.value.replace(/[^0-9]/g, '');
    
    // Remove error class if present
    input.classList.remove('error');
    
    // Add filled class if value exists
    if (input.value) {
        input.classList.add('filled');
    } else {
        input.classList.remove('filled');
    }
    
    // Auto-focus next input if value entered
    if (input.value.length === 1 && index < 6) {
        const nextInput = document.querySelector(`.code-input[data-index="${index + 1}"]`);
        if (nextInput) {
            nextInput.focus();
            nextInput.select();
        }
    }
    
    // Update hidden input
    updateFullCode();
}

function handleBackspace(input, index) {
    if (event.key === 'Backspace' && !input.value && index > 1) {
        event.preventDefault();
        const prevInput = document.querySelector(`.code-input[data-index="${index - 1}"]`);
        if (prevInput) {
            prevInput.focus();
            prevInput.value = '';
            prevInput.select();
            updateFullCode();
        }
    }
}

function handlePaste(event) {
    event.preventDefault();
    const pasteData = event.clipboardData.getData('text').replace(/[^0-9]/g, '');
    
    if (pasteData.length >= 6) {
        const inputs = document.querySelectorAll('.code-input');
        const code = pasteData.substring(0, 6);
        
        code.split('').forEach((digit, index) => {
            if (inputs[index]) {
                inputs[index].value = digit;
                inputs[index].classList.add('filled');
                inputs[index].classList.remove('error');
            }
        });
        
        // Focus last input
        if (inputs[5]) {
            inputs[5].focus();
            inputs[5].select();
        }
        
        updateFullCode();
    }
}

function updateFullCode() {
    let fullCode = '';
    const inputs = document.querySelectorAll('.code-input');
    
    inputs.forEach(input => {
        fullCode += input.value || '';
    });
    
    document.getElementById('fullCode').value = fullCode;
    
    // Enable/disable verify button based on code completion
    const verifyBtn = document.getElementById('verifyBtn');
    if (fullCode.length === 6) {
        verifyBtn.disabled = false;
        verifyBtn.classList.remove('disabled');
    } else {
        verifyBtn.disabled = true;
        verifyBtn.classList.add('disabled');
    }
}

function closeDeviceModal() {
    const modal = document.getElementById('deviceVerificationModal');
    modal.classList.remove('active');
    document.body.style.overflow = 'auto';
    
    // Clear all inputs
    const inputs = document.querySelectorAll('.code-input');
    inputs.forEach(input => {
        input.value = '';
        input.classList.remove('filled', 'error');
    });
    document.getElementById('fullCode').value = '';
}

// Initialize modal on page load
document.addEventListener('DOMContentLoaded', function() {
    const modal = document.getElementById('deviceVerificationModal');
    
    // Show modal if needed
    <?php if (isset($_SESSION['verification_user_id'])): ?>
        modal.classList.add('active');
        document.body.style.overflow = 'hidden';
        
        // Start timer
        startCountdown();
        
        // Focus first input
        setTimeout(() => {
            const firstInput = document.querySelector('.code-input[data-index="1"]');
            if (firstInput) {
                firstInput.focus();
            }
        }, 300);
    <?php endif; ?>
});

function startCountdown() {
    let timeLeft = 600; // 10 minutes in seconds
    const timerElement = document.getElementById('timer');
    const countdownElement = document.getElementById('countdown');
    
    function updateTimer() {
        const minutes = Math.floor(timeLeft / 60);
        const seconds = timeLeft % 60;
        
        if (timerElement) {
            timerElement.textContent = 
                `${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
            
            // Update colors based on time
            if (timeLeft <= 60) {
                timerElement.style.color = '#ef4444'; // Red
            } else if (timeLeft <= 180) {
                timerElement.style.color = '#f59e0b'; // Yellow
            } else {
                timerElement.style.color = ''; // Reset to default
            }
        }
        
        if (timeLeft > 0) {
            timeLeft--;
            setTimeout(updateTimer, 1000);
        } else {
            // Code expired
            if (countdownElement) {
                countdownElement.innerHTML = 
                    '<span class="text-red-600 font-semibold">Code expired. Please request a new one.</span>';
            }
            
            // Disable form
            const inputs = document.querySelectorAll('.code-input');
            const verifyBtn = document.getElementById('verifyBtn');
            
            inputs.forEach(input => input.disabled = true);
            verifyBtn.disabled = true;
            verifyBtn.textContent = 'Code Expired';
            verifyBtn.classList.add('disabled');
        }
    }
    
    updateTimer();
}
</script>

<!-- Quick Sign-In Modal -->
<div id="quickSignModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
  <!-- Animated white box -->
  <div id="quickSignModalContent"
       class="bg-white dark:bg-slate-800 p-6 rounded-2xl shadow-lg w-96 text-center relative 
              transform transition-all duration-300 scale-95 opacity-0">
    <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-2">
      Quick Sign-In Code
    </h2>

    <!-- Generated Code -->
    <p id="generatedCode" class="text-2xl font-mono font-bold tracking-widest text-indigo-600 dark:text-indigo-400 mb-3">
      ABC123
    </p>

    <p class="text-sm text-gray-500 dark:text-gray-400 mb-2">
      Share this code with an approved device to login.
    </p>

    <!-- Fixed Countdown - changed ID to avoid conflict -->
    <p id="quickSignCountdown" class="text-sm font-medium text-gray-700 dark:text-gray-300 mb-4">--s</p>

    <!-- Close Button -->
    <div class="flex justify-center pt-2">
      <button id="closeModalBtn"
              class="px-4 py-2 rounded-xl bg-red-600 hover:bg-red-700 text-white font-medium shadow transition">
        Close
      </button>
    </div>
  </div>
</div>
<script>
const btn = document.getElementById('quickSignInBtn');
const modal = document.getElementById('quickSignModal');
const modalContent = document.getElementById('quickSignModalContent');
const codeEl = document.getElementById('generatedCode');
const countdownEl = document.getElementById('quickSignCountdown'); // Fixed: changed ID
const closeBtn = document.getElementById('closeModalBtn');

let pollTimer, countdownTimer;

// --- OPEN MODAL ---
function openModal() {
    modal.classList.remove('hidden');
    modal.classList.add('flex');

    // animate in
    setTimeout(() => {
        modalContent.classList.remove('scale-95', 'opacity-0');
        modalContent.classList.add('scale-100', 'opacity-100');
    }, 10);
}

// --- CLOSE MODAL ---
function closeModal() {
    // animate out
    modalContent.classList.remove('scale-100', 'opacity-100');
    modalContent.classList.add('scale-95', 'opacity-0');

    // wait until animation ends
    setTimeout(() => {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }, 300);

    clearInterval(pollTimer);
    clearInterval(countdownTimer);
}

// --- BUTTON CLICK (generate code) ---
btn.addEventListener('click', async () => {
    try {
        const res = await fetch('user/generate_quick_code.php', { method: 'POST' });
        const data = await res.json();

        if (!data.success) {
            alert('❌ Could not generate code: ' + data.message);
            return;
        }

        const codeId = data.id;
        codeEl.textContent = data.code;
        openModal();

        // Countdown timer - Fixed to show actual seconds
        let expiresAt = new Date(data.expires_at).getTime();
        
        // Clear any existing timer
        if (countdownTimer) clearInterval(countdownTimer);
        
        countdownTimer = setInterval(() => {
            let now = Date.now();
            let remaining = Math.floor((expiresAt - now) / 1000);
            
            if (remaining <= 0) {
                countdownEl.textContent = "Expired";
                clearInterval(countdownTimer);
                clearInterval(pollTimer);
            } else {
                countdownEl.textContent = `${remaining}s`; // Shows like "60s", "30s", etc.
            }
        }, 1000);

        // Poll server every 3 seconds
        if (pollTimer) clearInterval(pollTimer);
        
        pollTimer = setInterval(async () => {
            const check = await fetch(`user/check_code_status.php?id=${codeId}`);
            const status = await check.json();

            if (status.approved) {
                clearInterval(countdownTimer);
                clearInterval(pollTimer);

                if (status.token) {
                    window.location.href = `/public_html/user/quick_login_redirect.php?token=${status.token}`;
                } else {
                    window.location.href = status.redirect.startsWith('/')
                        ? window.location.origin + status.redirect
                        : status.redirect;
                }
            }
        }, 3000);

    } catch (err) {
        console.error(err);
        alert('❌ Error generating Quick Sign-In code.');
    }
});

// --- CLOSE BUTTON ---
closeBtn.addEventListener('click', closeModal);

// Close modal when clicking outside
modal.addEventListener('click', (e) => {
    if (e.target === modal) {
        closeModal();
    }
});
</script>

<!-- QR Sign-In Modal -->
<div id="qrSignModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
  <div id="qrSignModalContent"
       class="bg-white dark:bg-slate-800 p-6 rounded-2xl shadow-lg w-96 text-center relative
              transform transition-all duration-300 scale-95 opacity-0">
    <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-2">
      QR Sign-In
    </h2>

    <div class="flex items-center justify-center">
      <div id="qrCodeBox" class="bg-white rounded-xl p-3 shadow-inner border border-slate-200"></div>
    </div>

    <p class="text-sm text-gray-500 dark:text-gray-400 mt-3">
      Open <span class="font-medium">Profile → Quick Sign In</span> on your trusted device, then scan this QR.
    </p>

    <p id="qrSignCountdown" class="text-sm font-medium text-gray-700 dark:text-gray-300 mt-2">--s</p>

    <div class="flex justify-center pt-4">
      <button id="closeQrModalBtn"
              class="px-4 py-2 rounded-xl bg-red-600 hover:bg-red-700 text-white font-medium shadow transition">
        Close
      </button>
    </div>
  </div>
</div>

<script>
const qrBtn = document.getElementById('qrSignInBtn');
const qrModal = document.getElementById('qrSignModal');
const qrModalContent = document.getElementById('qrSignModalContent');
const qrCountdownEl = document.getElementById('qrSignCountdown');
const qrCloseBtn = document.getElementById('closeQrModalBtn');
const qrBox = document.getElementById('qrCodeBox');

let qrPollTimer = null;
let qrCountdownTimer = null;

function openQrModal() {
  qrModal.classList.remove('hidden');
  qrModal.classList.add('flex');
  setTimeout(() => {
    qrModalContent.classList.remove('scale-95', 'opacity-0');
    qrModalContent.classList.add('scale-100', 'opacity-100');
  }, 10);
}

function closeQrModal() {
  qrModalContent.classList.remove('scale-100', 'opacity-100');
  qrModalContent.classList.add('scale-95', 'opacity-0');

  setTimeout(() => {
    qrModal.classList.add('hidden');
    qrModal.classList.remove('flex');
  }, 300);

  if (qrPollTimer) clearInterval(qrPollTimer);
  if (qrCountdownTimer) clearInterval(qrCountdownTimer);
  qrPollTimer = null;
  qrCountdownTimer = null;
}

function renderQr(payload) {
  qrBox.innerHTML = '';
  const img = document.createElement('img');
  img.alt = 'QR Code';
  img.width = 220;
  img.height = 220;
  // Use remote image QR generator to avoid JS library issues
  img.src = `https://api.qrserver.com/v1/create-qr-code/?size=220x220&data=${encodeURIComponent(payload)}`;
  qrBox.appendChild(img);
}

qrBtn.addEventListener('click', async () => {
  try {
    const res = await fetch('user/generate_qr_login.php', { method: 'POST' });
    const text = await res.text();
    let data = null;
    try { data = JSON.parse(text); } catch { data = { success: false, message: text || 'Invalid server response' }; }

    if (!data.success) {
      alert('❌ Could not generate QR: ' + (data.message || 'Unknown error'));
      return;
    }

    renderQr(data.payload);
    openQrModal();

    // Countdown
    const expiresAt = new Date(data.expires_at).getTime();
    if (qrCountdownTimer) clearInterval(qrCountdownTimer);
    qrCountdownTimer = setInterval(() => {
      const remaining = Math.floor((expiresAt - Date.now()) / 1000);
      if (remaining <= 0) {
        qrCountdownEl.textContent = "Expired";
        clearInterval(qrCountdownTimer);
        if (qrPollTimer) clearInterval(qrPollTimer);
      } else {
        qrCountdownEl.textContent = `${remaining}s`;
      }
    }, 1000);

    // Poll approval
    if (qrPollTimer) clearInterval(qrPollTimer);
    qrPollTimer = setInterval(async () => {
      const check = await fetch(`user/check_qr_login_status.php?id=${encodeURIComponent(data.id)}`);
      const status = await check.json();
      if (status && status.approved && status.token) {
        clearInterval(qrCountdownTimer);
        clearInterval(qrPollTimer);
        window.location.href = `/public_html/user/qr_login_redirect.php?token=${encodeURIComponent(status.token)}`;
      }
    }, 2000);

  } catch (err) {
    console.error(err);
    alert('❌ Error generating QR Sign-In token.');
  }
});

qrCloseBtn.addEventListener('click', closeQrModal);
qrModal.addEventListener('click', (e) => {
  if (e.target === qrModal) closeQrModal();
});
</script>

  <?php
// Pass server time and TOTP step (Google Auth default is 30s)
$currentUnixTime = time();
$step = 30; // If you really want 60s, change this
$remaining = $step - ($currentUnixTime % $step);
?>

<!-- 2FA Modal -->
<div id="twoFAModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
  <div class="bg-white dark:bg-slate-800 p-6 rounded-2xl shadow-lg w-96">
    <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-2 text-center">
      Two-Factor Authentication
    </h2>

    <form method="POST" action="" id="twoFAForm" class="space-y-4">
      <input type="hidden" name="action" value="verify_2fa">
      <input type="hidden" name="2fa_code" id="final2FACode">
      <input type="hidden" name="mode" id="authMode" value="otp">

      <!-- OTP Input Boxes -->
      <div id="otpWrapper" class="flex justify-between gap-2">
        <input type="text" maxlength="1" class="otp-box" />
        <input type="text" maxlength="1" class="otp-box" />
        <input type="text" maxlength="1" class="otp-box" />
        <input type="text" maxlength="1" class="otp-box" />
        <input type="text" maxlength="1" class="otp-box" />
        <input type="text" maxlength="1" class="otp-box" />
      </div>

      <!-- Recovery Input -->
      <div id="recoveryWrapper" class="hidden">
        <input type="text" name="recovery_code" id="recoveryCode"
               class="w-full px-3 py-2 border rounded-lg dark:bg-slate-700 dark:text-white"
               placeholder="Enter your recovery code" />
      </div>

      <!-- Countdown with circle -->
      <div id="timerWrapper" class="flex flex-col items-center mt-4">
        <svg class="w-14 h-14 transform -rotate-90">
          <circle cx="28" cy="28" r="26" stroke="currentColor" stroke-width="5"
                  class="text-gray-300 dark:text-gray-700 fill-transparent"/>
          <circle id="progressCircle" cx="28" cy="28" r="26" stroke="currentColor" stroke-width="5"
                  stroke-dasharray="163" stroke-dashoffset="0"
                  class="text-green-500 fill-transparent transition-all"/>
        </svg>
        <span id="timer" class="mt-1 text-sm font-medium">--s</span>
      </div>

      <!-- Toggle Links -->
      <p class="text-xs text-gray-500 text-center mt-2">
        <span id="switchToRecovery">
          Lost access to your authenticator app?
          <button type="button" onclick="toggleRecovery(true)" class="text-indigo-600 hover:underline">
            Use a recovery code instead
          </button>
        </span>
        <span id="switchToOTP" class="hidden">
          Have access to your authenticator app?
          <button type="button" onclick="toggleRecovery(false)" class="text-indigo-600 hover:underline">
            Use the 6-digit code instead
          </button>
        </span>
      </p>

      <!-- Buttons -->
      <div class="flex justify-end gap-2 pt-4">
        <button type="button" onclick="document.getElementById('twoFAModal').classList.add('hidden')" class="px-4 py-2 rounded-xl bg-gray-200 hover:bg-gray-300 text-gray-800 dark:bg-slate-700 dark:hover:bg-slate-600 dark:text-gray-200 transition">
          Cancel
        </button>
        <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-medium shadow transition">
          Verify
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Styles (same as before) -->
<style>
 .otp-box { width: 3rem; height: 3rem; text-align: center; font-size: 1.25rem; font-family: monospace;
   border: 1px solid #cbd5e1; border-radius: 0.5rem; color: #1e293b; background-color: #ffffff; outline: none; transition: all 0.2s ease; }
 .otp-box:focus { border-color: #4f46e5; box-shadow: 0 0 0 2px rgba(79, 70, 229, 0.5); }
 .dark .otp-box { background-color: #1e293b; border-color: #334155; color: #f8fafc; }
 .error { border-color: #ef4444 !important; box-shadow: 0 0 0 2px rgba(239, 68, 68, 0.5) !important; }
 @keyframes shake { 0%,100%{transform:translateX(0);} 20%,60%{transform:translateX(-6px);} 40%,80%{transform:translateX(6px);} }
 .shake { animation: shake 0.4s ease; }
</style>

<!-- Script -->
<script>
(function() {
  const modal = document.getElementById('twoFAModal');
  if (!modal) return;

  const inputs = modal.querySelectorAll('.otp-box');
  const finalInput = modal.querySelector('#final2FACode');
  const form = modal.querySelector('#twoFAForm');
  const otpWrapper = modal.querySelector('#otpWrapper');
  const timerEl = modal.querySelector('#timer');
  const circle = modal.querySelector('#progressCircle');
  const authMode = modal.querySelector('#authMode');

  const step = <?php echo $step; ?>;
  let timeLeft = <?php echo $remaining; ?>;
  const circumference = 2 * Math.PI * 26;
  circle.setAttribute("stroke-dasharray", circumference);

  // OTP Input Handling
  inputs.forEach((input, i) => {
    input.addEventListener('input', () => {
      if (input.value.length === 1 && i < inputs.length - 1) inputs[i + 1].focus();
      input.classList.remove('error');
      updateFinalCode();
    });
    input.addEventListener('keydown', (e) => {
      if (e.key === 'Backspace' && !input.value && i > 0) inputs[i - 1].focus();
    });
    input.addEventListener('paste', (e) => {
      e.preventDefault();
      let pasteData = (e.clipboardData || window.clipboardData).getData('text').replace(/\D/g, '');
      if (/^\d{6}$/.test(pasteData)) {
        pasteData.split('').forEach((digit, idx) => { if (inputs[idx]) inputs[idx].value = digit; });
        inputs[5].focus();
        updateFinalCode();
      }
    });
  });

  function updateFinalCode() {
    finalInput.value = Array.from(inputs).map(input => input.value).join('');
  }

  form.addEventListener('submit', (e) => {
    if (authMode.value === "otp") {
      updateFinalCode();
      if (finalInput.value.length !== 6) {
        e.preventDefault();
        inputs.forEach(input => { if (!input.value) input.classList.add('error'); });
        otpWrapper.classList.remove('shake'); void otpWrapper.offsetWidth;
        otpWrapper.classList.add('shake');
      }
    } else {
      // Recovery code mode: just ensure not empty
      const recoveryCode = document.getElementById('recoveryCode').value.trim();
      if (!recoveryCode) {
        e.preventDefault();
        document.getElementById('recoveryCode').classList.add('error');
      }
    }
  });

  function updateTimer() {
    timerEl.textContent = timeLeft + "s";
    const progress = (timeLeft / step) * circumference;
    circle.setAttribute("stroke-dashoffset", circumference - progress);

    if (timeLeft > step * 0.5) {
      circle.setAttribute("class", "text-green-500 fill-transparent transition-all");
      timerEl.className = "mt-1 text-sm font-medium text-green-600";
    } else if (timeLeft > step * 0.2) {
      circle.setAttribute("class", "text-amber-500 fill-transparent transition-all");
      timerEl.className = "mt-1 text-sm font-medium text-amber-500";
    } else {
      circle.setAttribute("class", "text-red-500 fill-transparent transition-all");
      timerEl.className = "mt-1 text-sm font-medium text-red-600";
    }

    timeLeft--; if (timeLeft < 0) timeLeft = step;
  }

  updateTimer();
  setInterval(updateTimer, 1000);

  // Toggle Recovery Mode
  window.toggleRecovery = function(useRecovery) {
    const recoveryWrapper = document.getElementById('recoveryWrapper');
    const timerWrapper = document.getElementById('timerWrapper');
    const switchToRecovery = document.getElementById('switchToRecovery');
    const switchToOTP = document.getElementById('switchToOTP');

    if (useRecovery) {
      otpWrapper.classList.add('hidden');
      recoveryWrapper.classList.remove('hidden');
      timerWrapper.classList.add('hidden');
      switchToRecovery.classList.add('hidden');
      switchToOTP.classList.remove('hidden');
      authMode.value = "recovery";
    } else {
      otpWrapper.classList.remove('hidden');
      recoveryWrapper.classList.add('hidden');
      timerWrapper.classList.remove('hidden');
      switchToRecovery.classList.remove('hidden');
      switchToOTP.classList.add('hidden');
      authMode.value = "otp";
    }
  }
})();
</script>



  <!-- ===== Center Popup (success/goodbye only; slow animations) ===== -->
  <div id="popupBackdrop" class="hidden fixed inset-0 z-[60] bg-black/40 backdrop-blur-[2px] will-change-[opacity]"></div>
  <div id="popupRoot" class="hidden fixed inset-0 z-[61] grid place-items-center pointer-events-none">
    <div id="popupCard" class="pointer-events-auto w-[92%] max-w-sm rounded-2xl p-6 card shadow-2xl opacity-0 scale-95"
         role="alertdialog" aria-modal="true" aria-labelledby="popupTitle" aria-describedby="popupMsg">
      <div id="popupIconWrap" class="mx-auto mb-3 w-14 h-14 rounded-full flex items-center justify-center text-white relative overflow-visible"
           style="background:linear-gradient(180deg,var(--blue-600),var(--blue-800)); box-shadow:0 10px 18px rgba(2,6,23,.18)">
        <svg id="popupIcon" width="26" height="26" viewBox="0 0 24 24" fill="none">
          <path d="M9.5 16.2 5.8 12.5l-1.3 1.3 5 5 10-10-1.3-1.3-8.7 8.7Z" fill="currentColor"/>
        </svg>
        <span id="iconRipple" class="absolute inset-0 rounded-full border border-white/60 opacity-0"></span>
      </div>
      <h4 id="popupTitle" class="text-xl font-extrabold text-center" style="color:var(--gold)">Hello, Admin 👋</h4>
      <p id="popupMsg" class="mt-1 text-sm text-center text-slate-600 dark:text-slate-400 typing"></p>
      <div class="mt-4 flex justify-center">
        <button id="popupOkBtn" class="btn !w-auto px-4 py-2 text-sm">OK</button>
      </div>
    </div>
  </div>

<script>
  const $ = (s, r=document)=>r.querySelector(s);

  // Elements
  const form      = $('#loginForm');
  const userEl    = $('#username');
  const pwEl      = $('#password');
  const toggle    = $('#togglePw');
  const eyeOn     = $('#eyeOn');
  const eyeOff    = $('#eyeOff');
  const alertBox  = $('#alert');
  const infoBox   = $('#info');
  const submitBtn = $('#submitBtn');
  const btnText   = $('#btnText');
  const capsNote  = $('#capsNote');
  const pwBar     = $('#pwBar');
  const pwLabel   = $('#pwLabel');
  const modeBtn   = $('#modeBtn');
  const wmImg     = $('#wm');

  /* ---------- Dark mode toggle ---------- */
  
// Replace your existing modeBtn event listener with this enhanced version
modeBtn.addEventListener('click', () => {
    const root = document.documentElement;
    const isDark = root.classList.toggle('dark');
    const theme = isDark ? 'dark' : 'light';
    
    // Save to localStorage
    localStorage.setItem('theme', theme);
    
    // Save to cookie (for cross-domain if needed)
    document.cookie = `theme=${theme}; path=/; max-age=31536000`; // 1 year
    
    // Update button state
    modeBtn.setAttribute('aria-pressed', String(isDark));
    
    // Visual feedback
    if (wmImg) {
        wmImg.style.transform = 'scale(1.01)';
        setTimeout(() => wmImg.style.transform = '', 220);
    }
    
    // Dispatch custom event for cross-tab sync
    window.dispatchEvent(new CustomEvent('themeChanged', { detail: { theme } }));
});

  /* ---------- Alerts helpers ---------- */
  const showError = (msg)=>{ alertBox.textContent = msg; alertBox.classList.remove('hidden'); };
  const hideError = ()=> alertBox.classList.add('hidden');
  const showInfo  = (msg)=>{ infoBox.textContent = msg; infoBox.classList.remove('hidden'); };
  const hideInfo  = ()=> infoBox.classList.add('hidden');

  /* ---------- Caps Lock chip ---------- */
  function caps(e){
    const on = e.getModifierState && e.getModifierState('CapsLock');
    if (capsNote) capsNote.classList.toggle('hidden', !on);
  }
  pwEl.addEventListener('keyup', caps);
  pwEl.addEventListener('keydown', caps);

  /* ---------- Password meter ---------- */
  pwEl.addEventListener('input', () => {
    const v = pwEl.value;
    let score = 0;
    if (v.length >= 6) score++;
    if (/[A-Z]/.test(v)) score++;
    if (/[0-9]/.test(v)) score++;
    if (/[^A-Za-z0-9]/.test(v)) score++;
    const widths = ['12%','38%','64%','88%','100%'];
    const labels = ['weak','fair','okay','good','strong'];
    pwBar.style.width = widths[score];
    pwLabel.textContent = labels[score];
  });

  /* ---------- Show/Hide password ---------- */
  toggle.addEventListener('click', () => {
    const show = pwEl.type === 'password';
    pwEl.type = show ? 'text' : 'password';
    toggle.setAttribute('aria-pressed', String(show));
    toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    eyeOn.classList.toggle('hidden', show);
    eyeOff.classList.toggle('hidden', !show);
    pwEl.focus();
  });

  /* ---------- Popup (success & goodbye only, slow animation) ---------- */
  (() => {
    const backdrop  = $('#popupBackdrop');
    const root      = $('#popupRoot');
    const card      = $('#popupCard');
    const titleEl   = $('#popupTitle');
    const msgEl     = $('#popupMsg');
    const okBtn     = $('#popupOkBtn');
    const icon      = $('#popupIcon');
    const ripple    = $('#iconRipple');

    let autoTimer = null;
    let closeResolver = null;
    let typingTimer = null;

    const ICONS = {
      success: `<path d="M9.5 16.2 5.8 12.5l-1.3 1.3 5 5 10-10-1.3-1.3-8.7 8.7Z" fill="currentColor"/>`,
      goodbye: `<path d="M12 2a5 5 0 0 0-5 5v3H5a2 2 0 0 0-2 2v7h18v-7a2 2 0 0 0-2-2h-2V7a5 5 0 0 0-5-5Z" fill="currentColor"/>`
    };

    function setIcon(variant){ icon.innerHTML = ICONS[variant] || ICONS.success; }
    function pulseRipple(){ ripple.style.animation = 'none'; void ripple.offsetWidth; ripple.style.animation = 'ripple .6s ease-out'; }

    function typeMessage(text, speed=30){
      clearInterval(typingTimer);
      msgEl.classList.add('typing');
      msgEl.textContent = '';
      let i = 0;
      typingTimer = setInterval(()=>{
        msgEl.textContent += text.charAt(i++);
        if (i >= text.length) { clearInterval(typingTimer); msgEl.classList.remove('typing'); }
      }, speed);
    }

    function animateIn(variant, title, message){
      root.classList.remove('hidden'); backdrop.classList.remove('hidden');
      backdrop.style.animation = 'fadeBackdrop 3s both';
      card.style.animation     = 'popSpring 3s both';
      titleEl.style.animation  = 'slideUp 3s ease-out both';
      msgEl.style.animation    = 'slideUp 3s ease-out both';
      root.classList.remove('popup-success','popup-goodbye');
      root.classList.add(`popup-${variant}`);
      setIcon(variant);
      titleEl.textContent = title || 'Notice';
      pulseRipple();
      typeMessage(message || '');
      okBtn?.focus({ preventScroll:true });
    }

    function animateOut(){
      backdrop.style.animation = 'fadeBackdrop 2s reverse both';
      card.style.animation     = 'popSpring 2s reverse both';
      setTimeout(() => {
        root.classList.add('hidden'); backdrop.classList.add('hidden');
      }, 160);
    }

    window.showPopup = function({ title='Notice', message='', variant='success', autocloseMs=0, onClose=null } = {}){
      clearTimeout(autoTimer);
      animateIn(variant, title, message);
      if (onClose) closeResolver = onClose;
      if (autocloseMs > 0){ autoTimer = setTimeout(() => { window.hidePopup(); }, autocloseMs); }
    };

    window.hidePopup = function(){
      animateOut();
      if (typeof closeResolver === 'function'){ try { closeResolver(); } catch{} }
      closeResolver = null;
    };

    backdrop.addEventListener('click', () => window.hidePopup());
    okBtn.addEventListener('click', () => window.hidePopup());
    document.addEventListener('keydown', (e)=>{ if (e.key === 'Escape') window.hidePopup(); });
  })();

  /* ---------- Logout popup ---------- */
  (function handleLogout(){
    const q = new URLSearchParams(location.search);
    if (q.get('logout') === '1') {
      sessionStorage.removeItem('atiera_logged_in');
      showPopup({
        title: 'Goodbye, ADMIN 👋',
        message: 'Thank you ADMIN — See you next time!',
        variant: 'goodbye',
        autocloseMs: 4200
      });
    }
  })();

  /* ---------- Auth + lockout ---------- */
  const MAX_TRIES = 5, LOCK_MS = 60_000;
  const triesKey = 'atiera_login_tries';
  const lockKey  = 'atiera_login_lock';
  let   lockTimer = null;

  const num = key => Number(localStorage.getItem(key) || '0');
  const setNum = (key,val) => localStorage.setItem(key, String(val));

  function mmss(ms){
    const s = Math.max(0, Math.ceil(ms/1000));
    const m = Math.floor(s/60);
    const r = s % 60;
    return (m? `${m}:${String(r).padStart(2,'0')}` : `${r}s`);
  }

  function startLockCountdown(until){
    clearInterval(lockTimer);
    submitBtn.disabled = true;
    const tick = () => {
      const left = until - Date.now();
      if (left <= 0){
        clearInterval(lockTimer);
        localStorage.removeItem(lockKey);
        setNum(triesKey, 0);
        submitBtn.disabled = false;
        btnText.textContent = 'Sign In';
        hideError(); hideInfo();
        return;
      }
      btnText.textContent = `Locked ${mmss(left)}`;
      showError(`Too many attempts. Try again in ${mmss(left)}.`);
    };
    tick();
    lockTimer = setInterval(tick, 250);
  }

  function checkLock(){
    const until = Number(localStorage.getItem(lockKey) || '0');
    if (until > Date.now()) { startLockCountdown(until); return true; }
    return false;
  }

  function startLoading(){ submitBtn.disabled = true; btnText.textContent = 'Checking…'; }
  function stopLoading(ok=false){
    if (ok){ btnText.textContent = 'Success'; }
    else { btnText.textContent = 'Sign In'; submitBtn.disabled = false; }
  }

  function shakeCard(){
    const card = document.getElementById('card');
    card.style.animation = 'shakeX .35s ease-in-out';
    setTimeout(()=> card.style.animation = '', 360);
  }


  // Resume countdown if locked
  checkLock();
</script>
<script>
// Clear previous chat history on new login
localStorage.removeItem('chatHistory');
</script>
<script>
  console.clear();
  console.log(
    "%cSTOP!",
    "color: red; font-size: 40px; font-weight: bold;"
  );
  console.log(
    "%cThis console is intended for developers.\n" +
    "Do not paste or run code here unless you fully understand what it does.\n" +
    "Running unknown code may compromise your system or account.",
    "font-size: 16px; color: black;"
  );
</script>



</body>
</html>
