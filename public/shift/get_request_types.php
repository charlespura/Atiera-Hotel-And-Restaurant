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

// Active shift request types (signed-in people only).
echo json_encode(hr_all("SELECT type_id, type_name FROM request_types WHERE is_active = 1 ORDER BY type_name ASC"));
