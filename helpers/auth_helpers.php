<?php
if (!function_exists('finalizeLogin')) {
    /**
     * Finalizes user login by setting session info, updating last login,
     * optionally recording consent, handling "remember me" tokens,
     * and logging the login attempt.
     *
     * @param array $user User info from DB.
     * @param mysqli $mainConn Main DB connection (users table).
     * @param bool $acceptTerms Whether to mark consent as accepted.
     * @param bool $remember Whether to set a "remember me" cookie.
     */
    function finalizeLogin($user, $mainConn, $acceptTerms = false, $remember = false) {
        session_start();

        // 🔹 Log successful login
        $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
        $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
        $stmtLog = $mainConn->prepare("
            INSERT INTO user_logins (user_id, login_time, ip_address, user_agent, login_status)
            VALUES (?, NOW(), ?, ?, 'SUCCESS')
        ");
        $stmtLog->bind_param("sss", $user['user_id'], $ip_address, $user_agent);
        if (!$stmtLog->execute()) {
            error_log("Failed to log login for user {$user['user_id']}: " . $stmtLog->error);
        }

        // Basic session info
        $_SESSION['user_id']      = $user['user_id'];
        $_SESSION['username']     = $user['username'];
        $_SESSION['roles']        = $user['role_name'] ?? 'Employee';
        $_SESSION['employee_id']  = $user['employee_id'];
        $_SESSION['user_name']    = $user['first_name'] . ' ' . $user['last_name'];

        // Use employee DB connection
        global $empConn;

        // Fetch department info safely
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

        // Update last login & consent
        if ($acceptTerms) {
            $stmt = $mainConn->prepare("UPDATE users SET last_login = NOW(), consent_accepted_at = NOW() WHERE user_id = ?");
        } else {
            $stmt = $mainConn->prepare("UPDATE users SET last_login = NOW() WHERE user_id = ?");
        }
        $stmt->bind_param("s", $user['user_id']);
        $stmt->execute();

        // Handle remember me
        if ($remember) {
            $token = bin2hex(random_bytes(32));
            setcookie('remember_me', $token, time() + (30*24*60*60), "/", "", true, true);
            $stmt = $mainConn->prepare("UPDATE users SET remember_token = ? WHERE user_id = ?");
            $stmt->bind_param("ss", $token, $user['user_id']);
            $stmt->execute();
        }

        // Redirect to dashboard
        header("Location: /public_html/timesheet/dashboard.php");
        exit;
    }
}
?>
