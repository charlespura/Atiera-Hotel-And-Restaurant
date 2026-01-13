<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);


// Include your database connection
include __DIR__ . '/dbconnection/mainDb.php';


// Check if user is logged in
if (isset($_SESSION['user_id'])) {
    $user_id = $_SESSION['user_id'];

    // Query to check if the user exists and is active
    $stmt = $conn->prepare("SELECT is_active FROM users WHERE user_id = ? LIMIT 1");
    $stmt->bind_param("s", $user_id);
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows === 0) {
        // User no longer exists
        session_unset();
        session_destroy();
        header("Location: ../index.php"); // redirect to login page
        exit();
    } else {
        $stmt->bind_result($is_active);
        $stmt->fetch();

        if ($is_active == 0) {
            // User is deactivated
            session_unset();
            session_destroy();
            header("Location: ../index.php"); // redirect to login page
            exit();
        }
    }
    $stmt->close();
}
?>
