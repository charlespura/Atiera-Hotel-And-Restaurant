<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
// get_request_types.php
header('Content-Type: application/json');

include __DIR__ . '/../../config/database/connection.php'; // your DB connection

// Fetch all active request types
$sql = "SELECT type_id, type_name FROM request_types WHERE is_active = 1 ORDER BY type_name ASC";
$result = $conn->query($sql);

$types = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $types[] = $row;
    }
}

echo json_encode($types);
?>
