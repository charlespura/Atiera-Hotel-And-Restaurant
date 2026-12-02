<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
include __DIR__ . '/../../config/database/connection.php';
header('Content-Type: application/json');

$res = $conn->query("SELECT shift_id, shift_code, name, start_time, end_time FROM shifts ORDER BY start_time ASC");
$shifts = $res->fetch_all(MYSQLI_ASSOC);

echo json_encode($shifts);
?>
