<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
require_once __DIR__ . '/../../app/Support/db.php';
header('Content-Type: application/json');

$shifts = hr_all("SELECT shift_id, shift_code, name, start_time, end_time FROM shifts ORDER BY start_time ASC");

echo json_encode($shifts);
?>
