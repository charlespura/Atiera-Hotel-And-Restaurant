<?php

/**
 * Signs out a session whose user was deleted or deactivated. Leaves the shared database connection
 * (app/Support/system/db.php) in $conn, which bootstrap/app.php and older pages still use.
 */
require_once dirname(__DIR__, 2) . '/app/Support/system/navigation.php';
require_once dirname(__DIR__, 2) . '/app/Support/system/db.php';

$conn = hr_db();

if (isset($_SESSION['user_id'])) {
    $isActive = hr_val('SELECT is_active FROM users WHERE user_id = ? LIMIT 1', [(string) $_SESSION['user_id']]);
    if ($isActive === null || (int) $isActive === 0) {
        // The user no longer exists, or was deactivated
        session_unset();
        session_destroy();
        header('Location: ' . app_navigation_base_path($_SERVER, dirname(__DIR__, 2)) . '/index.php');
        exit();
    }
}
