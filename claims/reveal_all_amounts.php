<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Not authenticated']);
    exit;
}

// Set session variable to indicate all amounts are revealed
$_SESSION['amounts_revealed'] = true;

echo json_encode(['success' => true]);
?>