<?php
session_start();
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");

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

$apiKey = getenv("GEMINI_API_KEY2"); // updated key name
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
// Helper: cURL JSON fetch
// ---------------------------
function fetchJsonCurl($url, $method = 'GET', $payload = null) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);

    if ($method === 'POST' && $payload) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    }

    $response = curl_exec($ch);
    if (curl_errno($ch)) {
        error_log("cURL error: " . curl_error($ch));
        curl_close($ch);
        return null;
    }
    curl_close($ch);

    $data = json_decode($response, true);
    if ($data === null) {
        error_log("Invalid JSON response: " . substr($response, 0, 200));
        return null;
    }
    return $data;
}

// ---------------------------
// Detect intent via Gemini (cURL) ---------------------------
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

$geminiUrl = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=" . urlencode($apiKey);

$payload = [
    "contents" => [[
        "role" => "user",
        "parts" => [
            ["text" => $systemPrompt],
            ["text" => "User: $userMessage"]
        ]
    ]],
    "generationConfig" => [
        "maxOutputTokens" => 200,
        "temperature" => 0
    ]
];

$responseData = fetchJsonCurl($geminiUrl, 'POST', $payload);

if (!$responseData) {
    echo json_encode(["error" => "Gemini API request failed"]);
    exit;
}

$rawIntent = $responseData["candidates"][0]["content"]["parts"][0]["text"] ?? "{}";
if (preg_match('/\{.*\}/s', $rawIntent, $matches)) {
    $intentData = json_decode($matches[0], true);
} else {
    $intentData = null;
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

// ---------------------------
// Normalize date for MySQL
// ---------------------------
$date = $intentData["date"] ?? date("Y-m-d");
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $date = date("Y-m-d");
}

// ---------------------------
// Save user message
// ---------------------------
saveChatHistory($chatConn, $employee, 'user', $userMessage, $intent, $date);

// ---------------------------
// Handle intents
// ---------------------------
$finalAnswer = "";

// Attendance
if ($intent === "get_attendance") {
    $attendanceData = fetchJsonCurl("https://hr3.atierahotelandrestaurant.com/api/TimeAndAttendance.php");
    if (!$attendanceData) $finalAnswer = "Could not fetch attendance data.";
    else {
        $filtered = array_filter($attendanceData, fn($row) => (!$employee || strcasecmp($row["employee_id"], $employee)===0) && $row["work_date"] === $date);
        if ($filtered) {
            $finalAnswer = implode("\n", array_map(fn($r) => "{$r['employee_name']} worked {$r['hours_worked']} on {$r['work_date']}. Clock-in: {$r['clock_in']}, Clock-out: {$r['clock_out']}", $filtered));
        } else $finalAnswer = "No attendance record found for " . ($employee ?? "the employee") . " on $date.";
    }
}

// Schedule Today
elseif ($intent === "get_schedule_today") {
    $today = date('Y-m-d');
    $scheduleData = fetchJsonCurl("https://hr3.atierahotelandrestaurant.com/api/scheduleApi.php");
    if (!$scheduleData) $finalAnswer = "Could not fetch schedule data.";
    else {
        $filtered = array_filter($scheduleData, fn($row) => (!$employee || strcasecmp($row['employee_id'] ?? '', $employee)===0) && $row["work_date"] === $today);
        if ($filtered) {
            $finalAnswer = implode("\n", array_map(fn($r) => ($r['employee_name'] ?? $r['employee_id']) . " has shift: " . ($r['shift_details']['shift_code'] ?? '') . " - " . ($r['shift_details']['shift_name'] ?? '') . " (" . ($r['shift_details']['start_time'] ?? '') . " - " . ($r['shift_details']['end_time'] ?? '') . ")", $filtered));
        } else $finalAnswer = "No schedule found for " . ($employee ?? "any employee") . " today.";
    }
}

// Leave Balance
elseif ($intent === "get_leave_balance") {
    $leaveData = fetchJsonCurl("https://hr3.atierahotelandrestaurant.com/api/leaveApi.php");
    if (!$leaveData) $finalAnswer = "Could not fetch leave balance.";
    else {
        $filtered = array_filter($leaveData, fn($row) => !$employee || strcasecmp($row['employee_id'] ?? '', $employee)===0);
        if ($filtered) {
            $lines = [];
            foreach ($filtered as $row) {
                $msg = ($row['employee_name'] ?? $row['employee_id']) . "'s Leave Balances:\n";
                foreach ($row['leave_balances'] ?? [] as $lb) {
                    $msg .= "{$lb['leave_name']} - Remaining: {$lb['remaining_days']}, Total: {$lb['total_days']}, Used: {$lb['used_days']}\n";
                }
                $lines[] = $msg;
            }
            $finalAnswer = implode("\n", $lines);
        } else $finalAnswer = "No leave balance found for " . ($employee ?? "any employee") . ".";
    }
}

// Fallback / Small Talk
else {
    $systemPromptFree = <<<EOT
You are a helpful assistant. Answer the user's question directly and clearly.
Respond in plain text.
EOT;
    $payloadFree = [
        "contents" => [[
            "role" => "user",
            "parts" => [
                ["text" => $systemPromptFree],
                ["text" => "User: $userMessage"]
            ]
        ]],
        "generationConfig" => ["maxOutputTokens" => 200, "temperature" => 0.7]
    ];
    $responseFree = fetchJsonCurl($geminiUrl, 'POST', $payloadFree);
    $finalAnswer = $responseFree["candidates"][0]["content"]["parts"][0]["text"] ?? "Sorry, I couldn't generate an answer.";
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
