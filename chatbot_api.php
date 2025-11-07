<?php
session_start();
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");

// ---------------------------
// Load .env
// ---------------------------
function loadEnv($path) {
    if (!file_exists($path)) return;
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) continue;
        list($name, $value) = explode("=", $line, 2);
        putenv(trim($name) . "=" . trim($value));
    }
}
loadEnv(__DIR__ . '/../.env');

$apiKey = getenv("GEMINI_API_KEY");
if (!$apiKey) {
    echo json_encode(["error" => "API Key missing"]); exit;
}

// ---------------------------
// DB Connections
// ---------------------------
include __DIR__ . '/dbconnection/dbEmployee.php';
$empConn = $conn;
include __DIR__ . '/dbconnection/mainDb.php';
$chatConn = $conn;

// ---------------------------
// Helper: cURL GET function
// ---------------------------
function getAPI($url) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $response = curl_exec($ch);
    curl_close($ch);
    return $response;
}

// ---------------------------
// Save Chat History
// ---------------------------
function saveChatHistory($conn, $employee_id, $sender, $message, $intent = null, $date_used = null) {
    $stmt = $conn->prepare("INSERT INTO chat_history (employee_id, sender, message, intent, date_used) VALUES (?, ?, ?, ?, ?)");
    if ($stmt) {
        $empIdParam = $employee_id ?: null;
        $stmt->bind_param("sssss", $empIdParam, $sender, $message, $intent, $date_used);
        $stmt->execute();
        $stmt->close();
    }
}

// ---------------------------
// Get user message
// ---------------------------
$input = json_decode(file_get_contents("php://input"), true);
$userMessage = $input["message"] ?? "Hello";

// Logged in employee
$employeeId = $_SESSION['employee_id'] ?? null;
$userId = $_SESSION['user_id'] ?? $employeeId ?? null;
if (!$userId) {
    echo json_encode(["error" => "User not logged in"]); exit;
}

// ---------------------------
// Detect Intent (Gemini)
// ---------------------------
$systemPrompt = <<<EOT
You are an HR chatbot.
Detect intent and return JSON only:

{
 "intent": "get_attendance" | "get_leave_balance" | "get_schedule_today" | "get_anomalies" | "get_timesheet" | "small_talk",
 "employee": "employee_id/name if mentioned else null",
 "date": "YYYY-MM-DD if mentioned otherwise today"
}
EOT;

$url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key=$apiKey";

$data = [
    "contents" => [
        ["parts" => [
            ["text" => $systemPrompt],
            ["text" => "User: $userMessage"]
        ]]
    ]
];

// ✅ cURL instead of file_get_contents
$ch = curl_init($url);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
$response = curl_exec($ch);
curl_close($ch);

$responseData = json_decode($response, true);
$rawIntent = $responseData["candidates"][0]["content"]["parts"][0]["text"] ?? "{}";
preg_match('/\{.*\}/s', $rawIntent, $m);
$intentData = isset($m[0]) ? json_decode($m[0], true) : null;

if (!$intentData) {
    echo json_encode(["answer" => "I couldn't understand your request."]); exit;
}

$intent = $intentData["intent"];
$employee = $employeeId ?: ($intentData["employee"] ?? null);
$date = $intentData["date"] ?? date("Y-m-d");

// Save user msg
saveChatHistory($chatConn, $employee, 'user', $userMessage, $intent, $date);

$finalAnswer = "";

// =====================================================
// ✅ Intent Handlers
// =====================================================

// ---------------------------
// 1. Attendance
// ---------------------------
if ($intent === "get_attendance") {

    $attendanceJson = getAPI("https://hr3.atierahotelandrestaurant.com/api/TimeAndAttendance.php");
    $attendanceData = json_decode($attendanceJson, true) ?: [];

    $filtered = array_filter($attendanceData, fn($r) =>
        ($r["work_date"] === $date) &&
        (!$employee || in_array($employee, [$r["username"], $r["employee_id"], $r["employee_name"]]))
    );

    if ($filtered) {
        $finalAnswer = implode("\n", array_map(fn($r) =>
            "{$r['employee_name']} worked {$r['hours_worked']} hrs on {$r['work_date']} (In: {$r['clock_in']}, Out: {$r['clock_out']})", $filtered));
    } else {
        $finalAnswer = "No attendance found for $employee on $date.";
    }
}

// ---------------------------
// 2. Schedule Today
// ---------------------------
elseif ($intent === "get_schedule_today") {

    $today = date("Y-m-d");
    $scheduleJson = getAPI("https://hr3.atierahotelandrestaurant.com/api/scheduleApi.php");
    $scheduleData = json_decode($scheduleJson, true) ?: [];

    $filtered = array_filter($scheduleData, fn($r) =>
        $r['work_date'] === $today &&
        (!$employee || $employee === $r['employee_id'] || strcasecmp($employee,$r['employee_name'])==0)
    );

    if ($filtered) {
        $finalAnswer = implode("\n", array_map(fn($r) =>
            "{$r['employee_name']} has shift {$r['shift_details']['shift_code']} ({$r['shift_details']['start_time']} - {$r['shift_details']['end_time']})", $filtered));
    } else {
        $finalAnswer = "No schedule found for today.";
    }
}

// ---------------------------
// 3. Leave Balance
// ---------------------------
elseif ($intent === "get_leave_balance") {

    $leaveJson = getAPI("https://hr3.atierahotelandrestaurant.com/api/leaveApi.php");
    $leaveData = json_decode($leaveJson, true) ?: [];

    $filtered = array_filter($leaveData, fn($r) =>
        !$employee || $employee === $r['employee_id'] || strcasecmp($employee,$r['employee_name'])==0
    );

    if ($filtered) {
        $out = "";
        foreach ($filtered as $row) {
            $out .= "{$row['employee_name']}'s Leave Balance:\n";
            foreach ($row['leave_balances'] as $lb) {
                $out .= "- {$lb['leave_name']}: {$lb['remaining_days']} remaining (Used: {$lb['used_days']})\n";
            }
            $out .= "\n";
        }
        $finalAnswer = $out;
    } else {
        $finalAnswer = "No leave balance records found.";
    }
}

// ---------------------------
// 4. Anomalies
// ---------------------------
elseif ($intent === "get_anomalies") {
    $anomalyJson = getAPI("https://hr3.atierahotelandrestaurant.com/api/fullApi.php?table=attendance_anomalies");
    $data = json_decode($anomalyJson, true) ?: [];

    $filtered = array_filter($data, fn($r) => !$employee || $r['employee_id']===$employee);

    if ($filtered) {
        $finalAnswer = implode("\n", array_map(function($r){
            $an = implode(", ", json_decode($r['anomalies'], true));
            return "Anomaly on {$r['work_date']}: $an ({$r['explanation']})";
        }, $filtered));
    } else $finalAnswer = "No anomalies found.";
}

// ---------------------------
// 5. Timesheet
// ---------------------------
elseif ($intent === "get_timesheet") {

    $timesheetJson = getAPI("https://hr3.atierahotelandrestaurant.com/api/fullApi.php?table=timesheet");
    $ts = json_decode($timesheetJson, true) ?: [];

    $mine = array_filter($ts, fn($r)=>$r['user_id']===$userId);

    if ($mine) {
        $answer = "Your Timesheet:\n\n";
        foreach ($mine as $t) {
            $answer .= "Period: {$t['period_start']} → {$t['period_end']}\nHours: {$t['total_hours']}, Overtime: {$t['overtime_hours']}\nStatus: {$t['status']}\n\n";
        }
        $finalAnswer = $answer;
    } else $finalAnswer = "No timesheet found.";
}

// ---------------------------
// Default
// ---------------------------
else $finalAnswer = "Hello 👋 How can I help you today?";

// Save bot reply
saveChatHistory($chatConn, $employee, 'bot', $finalAnswer, $intent, $date);

// Reply
echo json_encode([
    "answer"=>$finalAnswer,
    "intent"=>$intentData,
    "employee"=>$employee,
    "date"=>$date
]);
exit;
?>
