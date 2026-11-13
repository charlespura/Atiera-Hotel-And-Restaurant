<?php
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Origin: *");

include __DIR__ . '/../../config/database/main.php';
$main = $conn;

$table = $_GET['table'] ?? null;
$id    = $_GET['id'] ?? null;

// Whitelist of view-only tables
$allowedTables = [
    "anomaly_explanations",
    "attendance",
    "attendance_anomalies",
    "chat_history",
    "employee_discord",
    "employee_leave_balance",
    "employee_schedules",
    "employee_shift_requests",
    "leave_requests",
    "leave_types",
    "password_resets",
    "permissions",
    "request_statuses",
    "request_types",
    "shifts",
    "timesheet",
    "users"
];

if (!$table || !in_array($table, $allowedTables)) {
    echo json_encode(["error" => "Invalid or missing table"]);
    exit;
}

// Build query
if ($id) {
    // try to use primary key column name conventions
    $idColumn = "id";
    switch ($table) {
        case "attendance": $idColumn = "attendance_id"; break;
        case "attendance_anomalies": $idColumn = "id"; break;
        case "chat_history": $idColumn = "id"; break;
        case "employee_discord": $idColumn = "employee_discord_id"; break;
        case "employee_leave_balance": $idColumn = "id"; break;
        case "employee_schedules": $idColumn = "schedule_id"; break;
        case "employee_shift_requests": $idColumn = "request_id"; break;
        case "leave_requests": $idColumn = "leave_request_id"; break;
        case "leave_types": $idColumn = "leave_type_id"; break;
        case "password_resets": $idColumn = "id"; break;
        case "permissions": $idColumn = "permission_id"; break;
        case "request_statuses": $idColumn = "status_id"; break;
        case "request_types": $idColumn = "type_id"; break;
        case "shifts": $idColumn = "shift_id"; break;
        case "timesheet": $idColumn = "timesheet_id"; break;
        case "users": $idColumn = "user_id"; break;
    }

    $stmt = $main->prepare("SELECT * FROM `$table` WHERE `$idColumn` = ?");
    $stmt->bind_param("s", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    echo json_encode($result->fetch_assoc() ?: []);
} else {
    $result = $main->query("SELECT * FROM `$table` LIMIT 100"); // limit to avoid overload
    $rows = [];
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    echo json_encode($rows);
}
