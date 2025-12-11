<?php
session_start();
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// ---------------------------
// Load environment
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

$apiKey = getenv("GEMINI_API_KEY2"); 
if (!$apiKey) {
    echo json_encode(["error" => "API key not found"]);
    exit;
}

// ---------------------------
// Handle input
// ---------------------------
$input = json_decode(file_get_contents("php://input"), true);
$userMessage = $input["message"] ?? "Hello";

// ---------------------------
// Current logged in employee
// ---------------------------
$employeeId = $_SESSION['employee_id'] ?? null;
$userId = $_SESSION['user_id'] ?? ($employeeId ?? null);
if (!$userId) {
    echo json_encode(["error" => "User not logged in"]);
    exit;
}

// ---------------------------
// DB Connections
// ---------------------------
include __DIR__ . '/dbconnection/dbEmployee.php';
$empConn = $conn;

include __DIR__ . '/dbconnection/mainDb.php';
$chatConn = $conn;

// ---------------------------
// Save chat history function
// ---------------------------
function saveChatHistory($conn, $employee_id, $sender, $message, $intent = null, $date_used = null) {
    $stmt = $conn->prepare("INSERT INTO chat_history (employee_id, sender, message, intent, date_used) VALUES (?, ?, ?, ?, ?)");
    if ($stmt) {
        $empIdParam = $employee_id ?: null;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_used)) {
            $date_used = date("Y-m-d");
        }
        $stmt->bind_param("sssss", $empIdParam, $sender, $message, $intent, $date_used);
        $stmt->execute();
        $stmt->close();
    }
}

// ---------------------------
// Helper: fetch JSON safely via cURL
// ---------------------------
function fetchJsonCurl($url, $name = "API") {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true); // verify SSL
    $json = curl_exec($ch);
    if ($json === false) {
        error_log("$name fetch failed: " . curl_error($ch));
        curl_close($ch);
        return null;
    }
    curl_close($ch);
    $data = json_decode($json, true);
    if ($data === null) {
        error_log("$name returned invalid JSON: " . substr($json, 0, 200));
        return null;
    }
    return $data;
}

// ---------------------------
// Detect intent via Gemini
// ---------------------------
$systemPrompt = <<<EOT
You are a company HR chatbot.
You help employees with attendance, schedules, leave balances, and anomalies.

Return ONLY valid JSON:
{
  "intent": "get_attendance" | "get_leave_balance" | "get_schedule_today" | "get_anomalies" | "get_timesheet" | "small_talk",
  "employee": "username, id or name if mentioned, otherwise null",
  "date": "YYYY-MM-DD if mentioned, otherwise today"
}
EOT;

$url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=" . urlencode($apiKey);
$payload = [
    "contents" => [
        [
            "role" => "user",
            "parts" => [
                ["text" => $systemPrompt],
                ["text" => "User: $userMessage"]
            ]
        ]
    ],
    "generationConfig" => ["maxOutputTokens" => 200, "temperature" => 0]
];

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
$response = curl_exec($ch);
if ($response === false) {
    echo json_encode(["error" => "Gemini API request failed: " . curl_error($ch)]);
    curl_close($ch);
    exit;
}
curl_close($ch);

$responseData = json_decode($response, true);
$rawIntent = $responseData["candidates"][0]["content"]["parts"][0]["text"] ?? "{}";
$intentData = [];
if (preg_match('/\{.*\}/s', $rawIntent, $matches)) {
    $intentData = json_decode($matches[0], true) ?? [];
}

if (!$intentData || !isset($intentData["intent"])) {
    echo json_encode([
        "answer" => "Sorry, I couldn’t understand your request.",
        "debug_raw" => $rawIntent,
        "debug_response" => $responseData
    ]);
    exit;
}

$intent = $intentData["intent"];
$employee = $employeeId ?: ($intentData["employee"] ?? null);
$date = $intentData["date"] ?? date("Y-m-d");
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = date("Y-m-d");

// ---------------------------
// Save user message
// ---------------------------
saveChatHistory($chatConn, $employee, 'user', $userMessage, $intent, $date);

// ---------------------------
// Handle intents
// ---------------------------
$finalAnswer = "";

// 1. Attendance
if ($intent === "get_attendance") {
    $attendanceData = fetchJsonCurl("https://hr3.atierahotelandrestaurant.com/api/TimeAndAttendance.php", "Attendance");
    if ($attendanceData === null) {
        $finalAnswer = "Could not fetch attendance data at this time.";
    } else {
        $filtered = array_filter($attendanceData, fn($row) => (!$employee || strcasecmp($row['username'] ?? '', $employee) === 0 || strcasecmp($row['employee_name'] ?? '', $employee) === 0 || strcasecmp($row['employee_id'] ?? '', $employee) === 0) && $row["work_date"] === $date);
        if ($filtered) {
            $answers = array_map(fn($row) => "{$row['employee_name']} worked {$row['hours_worked']} on {$row['work_date']}. (Clock-in: {$row['clock_in']}, Clock-out: {$row['clock_out']})", $filtered);
            $finalAnswer = implode("\n", $answers);
        } else {
            $finalAnswer = "No attendance record found for " . ($employee ?? "the employee") . " on $date.";
        }
    }
}

// 2. Schedule Today
elseif ($intent === "get_schedule_today") {
    $today = date('Y-m-d');
    $scheduleData = fetchJsonCurl("https://hr3.atierahotelandrestaurant.com/api/scheduleApi.php", "Schedule");
    if ($scheduleData === null) {
        $finalAnswer = "Could not fetch schedule data at this time.";
    } else {
        $filtered = array_filter($scheduleData, fn($row) => (!$employee || strcasecmp($row['employee_name'] ?? '', $employee) === 0 || $row['employee_id'] === $employee) && $row["work_date"] === $today);
        if ($filtered) {
            $answers = array_map(function($row) {
                $empName = $row['employee_name'] ?? $row['employee_id'];
                $shift = $row['shift_details'] ?? [];
                $shiftName = ($shift['shift_code'] ?? '') . ' - ' . ($shift['shift_name'] ?? '');
                $timeRange = ($shift['start_time'] ?? '') . ' - ' . ($shift['end_time'] ?? '');
                $notes = $row['notes'] ?: 'No notes';
                return "$empName has shift $shiftName ($timeRange) today. Status: {$row['status']}. Notes: $notes";
            }, $filtered);
            $finalAnswer = implode("\n", $answers);
        } else {
            $finalAnswer = "No schedule found for " . ($employee ?? "any employee") . " today.";
        }
    }
}

// 3. Leave Balance
elseif ($intent === "get_leave_balance") {
    $leaveData = fetchJsonCurl("https://hr3.atierahotelandrestaurant.com/api/leaveApi.php", "Leave Balance");
    if ($leaveData === null) $finalAnswer = "Could not fetch leave balance at this time.";
    else {
        $filtered = array_filter($leaveData, fn($row) => !$employee || strcasecmp($row['employee_name'] ?? '', $employee) === 0 || $row['employee_id'] === $employee);
        if ($filtered) {
            $answers = [];
            foreach ($filtered as $row) {
                $empName = $row['employee_name'] ?? $row['employee_id'];
                $msg = "$empName's Leave Balances:\n\n";
                foreach ($row['leave_balances'] ?? [] as $lb) {
                    $msg .= "{$lb['leave_name']} - Remaining: {$lb['remaining_days']}, Total: {$lb['total_days']}, Used: {$lb['used_days']}\n";
                }
                $answers[] = $msg;
            }
            $finalAnswer = implode("\n", $answers);
        } else $finalAnswer = "No leave balance found for " . ($employee ?? "any employee") . ".";
    }
}

// 4. Anomalies
elseif ($intent === "get_anomalies") {
    $anomalyData = fetchJsonCurl("https://hr3.atierahotelandrestaurant.com/api/fullApi.php?table=attendance_anomalies", "Anomalies");
    if ($anomalyData === null) $finalAnswer = "Could not fetch anomaly data at this time.";
    else {
        $filtered = array_filter($anomalyData, fn($row) => !$employee || $row['employee_id'] === $employee);
        if ($filtered) {
            $answers = [];
            foreach ($filtered as $row) {
                $anomaliesList = json_decode($row['anomalies'], true) ?: [];
                $answers[] = "Anomaly #{$row['id']} on {$row['work_date']}: " . implode(", ", $anomaliesList) . " - {$row['explanation']}";
            }
            $finalAnswer = implode("\n", $answers);
        } else $finalAnswer = "No anomalies found for " . ($employee ?? "the employee") . ".";
    }
}

// 5. Timesheet
elseif ($intent === "get_timesheet") {
    $userName = $_SESSION['user_name'] ?? 'You';
    $timesheetData = fetchJsonCurl("https://hr3.atierahotelandrestaurant.com/api/fullApi.php?table=timesheet", "Timesheet") ?: [];
    $userTimesheets = array_filter($timesheetData, fn($row) => $row['user_id'] === $userId);
    if ($userTimesheets) {
        $lines = [];
        foreach ($userTimesheets as $ts) {
            $lines[] = "🗓️ Period: {$ts['period_start']} to {$ts['period_end']}\n⏱️ Total Hours: {$ts['total_hours']} | Break: {$ts['break_hours']} | Overtime: {$ts['overtime_hours']}\n⚠️ Undertime: {$ts['undertime_hours']} | Late Minutes: {$ts['late_minutes']} | Break Violations: {$ts['break_violation']}\n📄 Status: {$ts['status']}" . (!empty($ts['remarks']) ? " | Remarks: {$ts['remarks']}" : '');
        }
        $finalAnswer = "Hello $userName! Here is your timesheet history:\n\n" . implode("\n\n", $lines);
    } else $finalAnswer = "Hi $userName, it looks like you don't have any timesheet records yet.";
}

// 6. Small Talk / Fallback
else {
    $payloadFree = [
        "contents" => [
            [
                "role" => "user",
                "parts" => [
                    ["text" => "You are a helpful assistant. Answer the user's question directly and clearly. Respond in plain text."],
                    ["text" => "User: $userMessage"]
                ]
            ]
        ],
        "generationConfig" => ["maxOutputTokens" => 200, "temperature" => 0.7]
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payloadFree));
    $responseFree = curl_exec($ch);
    if ($responseFree === false) $finalAnswer = "Sorry, I couldn't connect to the AI service.";
    else {
        $respFreeData = json_decode($responseFree, true);
        $finalAnswer = $respFreeData["candidates"][0]["content"]["parts"][0]["text"] ?? "Sorry, I couldn't generate an answer.";
    }
    curl_close($ch);
}

// ---------------------------
// Save bot response
// ---------------------------
saveChatHistory($chatConn, $employee, 'bot', $finalAnswer, $intent, $date);

// ---------------------------
// Return JSON response
// ---------------------------
echo json_encode([
    "answer" => $finalAnswer,
    "intent" => $intentData,
    "employee_used" => $employee,
    "date_used" => $date
]);
exit;
