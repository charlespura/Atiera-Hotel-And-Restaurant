<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
require_once __DIR__ . '/../../app/Support/page_access.php';
hr_enforce_page_access();
require_once __DIR__ . '/../../app/Support/db.php';
header('Content-Type: application/json');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Please sign in.']);
    exit;
}

$shifts = hr_all("SELECT shift_id, shift_code, name, start_time, end_time FROM shifts ORDER BY start_time ASC");

echo json_encode($shifts);
