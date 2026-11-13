<?php
require_once dirname(__DIR__, 2) . '/lib/google-authenticator/PHPGangsta/GoogleAuthenticator.php';

global $ga;
$ga = new PHPGangsta_GoogleAuthenticator();

if (!function_exists('finalizeLogin')) {
    /**
     * Finalizes user login by:
     * - Handling 2FA verification (TOTP or recovery code)
     * - Setting session info
     * - Updating last login and optionally consent
     * - Handling "remember me" token
     * - Logging login attempts
     *
     * @param array $user User info from DB
     * @param mysqli $mainConn Main DB connection
     * @param bool $acceptTerms Whether to mark consent accepted
     * @param bool $remember Whether to set "remember me" cookie
     * @param string|null $twoFACode Optional TOTP code from user
     * @param string|null $recoveryCode Optional recovery code
     * @return bool Returns true if login successful, false if 2FA failed
     */
    function finalizeLogin($user, $mainConn, $acceptTerms = false, $remember = false, $twoFACode = null, $recoveryCode = null) {
        global $empConn, $ga;

        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        // 🔹 Check if 2FA is enabled for this user
        $stmt2FA = $mainConn->prepare("SELECT two_factor_enabled, two_factor_secret FROM users WHERE user_id = ?");
        $stmt2FA->bind_param("s", $user['user_id']);
        $stmt2FA->execute();
        $twoFAData = $stmt2FA->get_result()->fetch_assoc();

        if ($twoFAData['two_factor_enabled']) {
            $isValid2FA = false;

            // ✅ TOTP verification
            if ($twoFAData['two_factor_secret'] && $twoFACode) {
                if ($ga->verifyCode($twoFAData['two_factor_secret'], $twoFACode, 2)) {
                    $isValid2FA = true;
                }
            }

            // ✅ Recovery code verification
            if (!$isValid2FA && $recoveryCode) {
                $stmt = $mainConn->prepare("SELECT id, code_hash FROM user_recovery_codes WHERE user_id = ? AND used = 0");
                $stmt->bind_param("s", $user['user_id']);
                $stmt->execute();
                $result = $stmt->get_result();
                while ($row = $result->fetch_assoc()) {
                    if (password_verify($recoveryCode, $row['code_hash'])) {
                        $upd = $mainConn->prepare("UPDATE user_recovery_codes SET used = 1 WHERE id = ?");
                        $upd->bind_param("s", $row['id']);
                        $upd->execute();
                        $isValid2FA = true;
                        break;
                    }
                }
            }

            if (!$isValid2FA) {
                // Log failed 2FA attempt
                logUserLogin($mainConn, $user['user_id'], '2FA_FAILED');
                return false; // Stop login, 2FA failed
            }
        }

        // 🔹 Log successful login
        $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
        $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
        $stmtLog = $mainConn->prepare("
            INSERT INTO user_logins (user_id, login_time, ip_address, user_agent, login_status)
            VALUES (?, NOW(), ?, ?, 'SUCCESS')
        ");
        $stmtLog->bind_param("sss", $user['user_id'], $ip_address, $user_agent);
        $stmtLog->execute();

        // 🔹 Set session variables
        $_SESSION['user_id']      = $user['user_id'];
        $_SESSION['username']     = $user['username'];
        $_SESSION['roles']        = $user['role_name'] ?? 'Employee';
        $_SESSION['employee_id']  = $user['employee_id'];
        $_SESSION['user_name']    = $user['first_name'] . ' ' . $user['last_name'];

        // 🔹 Fetch department info
        if (!empty($user['employee_id'])) {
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
        }

        // 🔹 Update last login and optionally consent
        if ($acceptTerms) {
            $stmt = $mainConn->prepare("UPDATE users SET last_login = NOW(), consent_accepted_at = NOW() WHERE user_id = ?");
        } else {
            $stmt = $mainConn->prepare("UPDATE users SET last_login = NOW() WHERE user_id = ?");
        }
        $stmt->bind_param("s", $user['user_id']);
        $stmt->execute();

        // 🔹 Handle "Remember Me" token
        if ($remember) {
            $token = bin2hex(random_bytes(32));
            setcookie('remember_me', $token, time() + (30*24*60*60), "/", "", true, true);
            $stmt = $mainConn->prepare("UPDATE users SET remember_token = ? WHERE user_id = ?");
            $stmt->bind_param("ss", $token, $user['user_id']);
            $stmt->execute();
        }

        // 🔹 Redirect to dashboard
        require_once __DIR__ . '/navigation.php';
        header('Location: ' . hr3_url('timesheet/dashboard.php'));
        exit;
    }
}

/**
 * 🔹 Helper to log user login attempts
 */
if (!function_exists('logUserLogin')) {
    function logUserLogin($mainConn, $user_id, $status = 'SUCCESS') {
        $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
        $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
        $stmt = $mainConn->prepare("
            INSERT INTO user_logins (user_id, login_time, ip_address, user_agent, login_status)
            VALUES (?, NOW(), ?, ?, ?)
        ");
        $stmt->bind_param("ssss", $user_id, $ip_address, $user_agent, $status);
        $stmt->execute();
    }
}
?>
