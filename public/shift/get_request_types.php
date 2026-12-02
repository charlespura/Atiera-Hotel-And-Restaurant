<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
// get_request_types.php
header('Content-Type: application/json');

require_once __DIR__ . '/../../app/Support/db.php';

// Fetch all active request types
$sql = "SELECT type_id, type_name FROM request_types WHERE is_active = 1 ORDER BY type_name ASC";
$types = hr_all($sql);

echo json_encode($types);
?>
