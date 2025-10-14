<?php
if (!function_exists('finalizeLogin')) {
    function finalizeLogin($user, $conn, $acceptTerms = false, $remember = false) {
        $_SESSION['user_id']      = $user['user_id'];
        $_SESSION['username']     = $user['username'];
        $_SESSION['roles']        = $user['role_name'] ?? 'Employee';
        $_SESSION['employee_id']  = $user['employee_id'];
        $_SESSION['user_name']    = $user['first_name'] . ' ' . $user['last_name'];

        // update last login & consent
        if ($acceptTerms) {
            $stmt = $conn->prepare("UPDATE users SET last_login = NOW(), consent_accepted_at = NOW() WHERE user_id = ?");
        } else {
            $stmt = $conn->prepare("UPDATE users SET last_login = NOW() WHERE user_id = ?");
        }
        $stmt->bind_param("s", $user['user_id']);
        $stmt->execute();

        // handle remember me
        if ($remember) {
            $token = bin2hex(random_bytes(32));
            setcookie('remember_me', $token, time() + (30 * 24 * 60 * 60), "/", "", true, true);
            $stmt = $conn->prepare("UPDATE users SET remember_token = ? WHERE user_id = ?");
            $stmt->bind_param("ss", $token, $user['user_id']);
            $stmt->execute();
        }

        header("Location: /public_html/timesheet/dashboard.php");
        exit;
    }
}
