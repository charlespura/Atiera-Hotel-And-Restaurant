<?php
require_once dirname(__DIR__, 4) . '/bootstrap/paths.php';

error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
date_default_timezone_set('Asia/Manila');

// Local development mode comes from .env (APP_ENV=local), never from the request:
// the Host header is chosen by the visitor, so it must not switch off login checks.
require_once HR3_ROOT . '/app/Support/env.php';
require_once HR3_ROOT . '/app/Support/audit.php';
$isLocal = hr3_is_local_env();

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

require HR3_ROOT . '/lib/google-authenticator/PHPGangsta/GoogleAuthenticator.php';
include HR3_ROOT . '/config/database/main.php';
$mainConn = $conn;

// Include employee DB connection
include HR3_ROOT . '/config/database/employee.php';
$empConn = $conn;

// Include mailer functions only if not localhost
if (!$isLocal) {
    require_once HR3_ROOT . '/app/Services/Mail/device-verification.php';
}

$ga = new PHPGangsta_GoogleAuthenticator();
$errors = [];
$success_msg = '';
$recaptcha_secret = hr3_env('RECAPTCHA_SECRET_KEY', '');
if ($recaptcha_secret === '' && !$isLocal) {
    error_log('RECAPTCHA_SECRET_KEY is missing from .env: every login will fail the reCAPTCHA check.');
}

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
    $saved = $stmt->execute();

    // Audit trail: failed and blocked sign-ins (successful ones are logged in finalizeLogin()).
    if ($status !== 'SUCCESS') {
        $attempted = mb_substr((string) $username, 0, 64);
        hr3_audit($status === 'LOCKED' ? 'auth.login.locked' : 'auth.login.failed', [
            'module' => 'auth',
            'status' => 'failed',
            'description' => ($status === 'LOCKED' ? 'Sign-in blocked (account locked) for "' : 'Failed sign-in for "') . $attempted . '"'
                . ($lockExpiresAt ? ' · locked until ' . $lockExpiresAt : ''),
            'target_user_id' => $userId,
            'details' => ['username' => $attempted, 'account_found' => $userId !== null, 'lock_expires_at' => $lockExpiresAt],
            'actor' => ['user_id' => null, 'type' => 'guest', 'name' => $attempted !== '' ? $attempted : 'Unknown', 'role' => null],
        ]);
    }
    return $saved;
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
    
    // Audit trail: successful sign-in and how it was completed.
    $page = hr3_audit_page();
    $via = $page === 'user/quick_login_redirect.php' ? 'quick sign-in code'
        : ($page === 'user/qr_login_redirect.php' ? 'QR code'
        : ($trustDevice ? 'device verification code'
        : (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' ? 'remember me' : (($_POST['action'] ?? '') === 'verify_2fa' ? 'two-factor code' : 'password'))));
    hr3_audit('auth.login', [
        'module' => 'auth',
        'description' => 'Signed in with ' . $via . ($remember ? ' (remember me on)' : ''),
        'target_user_id' => $user['user_id'],
        'details' => ['username' => $user['username'], 'via' => $via, 'remember_me' => (bool) $remember, 'trusted_device' => (bool) $trustDevice],
    ]);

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
 * 🔹 Handle 2FA Verification (a real code is always required, also in local mode)
 */
if (isset($_POST['action']) && $_POST['action'] === 'verify_2fa') {
    $code         = trim($_POST['2fa_code'] ?? '');
    $recoveryCode = trim($_POST['recovery_code'] ?? '');
    $secret       = $_SESSION['2fa_secret'] ?? null;
    $userId       = $_SESSION['temp_user_id'] ?? null;

    $isValid = false;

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
    require_once HR3_ROOT . '/app/Services/Mail/account-verification.php';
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
<?php
require HR3_ROOT . '/resources/views/auth/login.php';
