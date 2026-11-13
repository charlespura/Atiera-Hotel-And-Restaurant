<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Not authenticated']);
    exit;
}

// Remove the session variable to hide all amounts
unset($_SESSION['amounts_revealed']);

echo json_encode(['success' => true]);
?>