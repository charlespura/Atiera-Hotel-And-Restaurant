<?php

require_once dirname(__DIR__, 4) . '/bootstrap/paths.php';

session_start();
header("Content-Type: application/json");

require_once APP_ROOT . '/app/Support/system/db.php';
$empConn = $shiftConn = hr_db();

// Signed out from another browser, by "Wasn't me" or a password change: empties the session, so the check below refuses it.
require_once APP_ROOT . '/app/Support/system/login-security.php';
app_auth_session_still_valid();
$employeeId = $_SESSION['employee_id'] ?? null;
if (!$employeeId) {
    echo json_encode(["success" => false, "error" => "Not logged in"]);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    echo json_encode(["success" => false, "error" => "Invalid request"]);
    exit;
}

$sender = $_POST["sender"] ?? "";
$message = $_POST["message"] ?? "";
if ($sender === "" || $message === "") {
    echo json_encode(["success" => false, "error" => "Missing data"]);
    exit;
}
// Only the two kinds the widget saves, and a sane size (a saved answer with its links is well under 20,000 characters).
if (!in_array($sender, ["user", "bot"], true) || !is_string($message) || strlen($message) > 20000) {
    echo json_encode(["success" => false, "error" => "Invalid data"]);
    exit;
}

$stmt = $shiftConn->prepare("
    INSERT INTO chat_history (employee_id, sender, message, date_used)
    VALUES (?, ?, ?, ?)
");
if (!$stmt) {
    echo json_encode(["success" => false, "error" => "Prepare failed"]);
    exit;
}

$dateUsed = date("Y-m-d");
$stmt->bind_param("ssss", $employeeId, $sender, $message, $dateUsed);
$ok = $stmt->execute();
$stmt->close();

echo json_encode(["success" => $ok]);
exit;
