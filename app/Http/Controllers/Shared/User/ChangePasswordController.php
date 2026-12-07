<?php

/**
 * Change password: the signed-in person changes their own password; every other session is signed out and
 * this one signs out after 5 seconds. (/shared/user/change-password.php through public/router.php, which signs the user in first.)
 * The rules are in app/Shared/User/PasswordService.php; the page is resources/views/shared/user/change-password.php.
 */

use Atiera\Shared\User\PasswordService;

require_once APP_ROOT . '/app/Support/system/hr.php'; // page shell (hr_head, hr_shell_open)

error_reporting(E_ALL);
?>

<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: ' . app_url('/index.php'));
    exit;
}

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$message, $messageType] = (new PasswordService())->change(
        (string) $_SESSION['user_id'],
        (string) ($_POST['current_password'] ?? ''),
        (string) ($_POST['new_password'] ?? ''),
        (string) ($_POST['confirm_password'] ?? '')
    );
    if ($messageType === 'success') {
        // Sign out after 5 seconds: a POST with the form token (assets/js/csrf.js, app/Support/system/csrf-guard.php).
        $logoutRedirect = json_encode(app_url('logout.php'));
        echo "<script>
                    setTimeout(function() {
                        if (window.HR3Csrf) window.HR3Csrf.post({$logoutRedirect}, {});
                        else window.location.href = {$logoutRedirect};
                    }, 5000);
                </script>";
    }
}

require APP_ROOT . '/resources/views/shared/user/change-password.php';
