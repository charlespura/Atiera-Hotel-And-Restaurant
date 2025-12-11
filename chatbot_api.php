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

$apiKey = getenv("GEMINI_API_KEY2");
if (!$apiKey) {
    echo json_encode(["error" => "API key not found"]);
    exit;
}

// ---------------------------
// Input message
// ---------------------------
$input = json_decode(file_get_contents("php://input"), true);
$userMessage = $input["message"] ?? "Hello";
$forcedIntent = null;

// Simple keyword detection
if (stripos($userMessage, 'schedule') !== false) {
    $forcedIntent = "get_schedule_today";
} elseif (stripos($userMessage, 'timesheet') !== false || stripos($userMessage, 'my hours') !== false) {
    $forcedIntent = "get_timesheet";
} elseif (stripos($userMessage, 'anomalies') !== false || stripos($userMessage, 'issue') !== false) {
    $forcedIntent = "get_anomalies";
}

// Use forced intent if detected
if ($forcedIntent) {
    $intent = $forcedIntent;
    $date = date("Y-m-d"); // default to today
}

// ---------------------------
// Logged-in employee
// ---------------------------
$employeeId = $_SESSION['employee_id'] ?? null;
if (!$employeeId) {
    echo json_encode(["error" => "User not logged in"]);
    exit;
}

// ---------------------------
// DB connections (if needed)
// ---------------------------
include __DIR__ . '/dbconnection/dbEmployee.php';
$empConn = $conn;

include __DIR__ . '/dbconnection/mainDb.php';
$chatConn = $conn;

// ---------------------------
// Save chat history
// ---------------------------
function saveChatHistory($conn, $employee_id, $sender, $message, $intent = null, $date_used = null) {
    $stmt = $conn->prepare("INSERT INTO chat_history (employee_id, sender, message, intent, date_used) VALUES (?, ?, ?, ?, ?)");
    if ($stmt) {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_used)) $date_used = date("Y-m-d");
        $stmt->bind_param("sssss", $employee_id, $sender, $message, $intent, $date_used);
        $stmt->execute();
        $stmt->close();
    }
}

// ---------------------------
// Detect intent via Gemini
// ---------------------------
$systemPrompt = <<<EOT
You are a company HR chatbot.
You help employees with attendance, schedules, leave balances, timesheets, and anomalies.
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
    "generationConfig" => [
        "maxOutputTokens" => 200,
        "temperature" => 0
    ]
];

$options = ["http" => ["header" => "Content-Type: application/json\r\n", "method" => "POST", "content" => json_encode($payload)]];
$context = stream_context_create($options);
$response = @file_get_contents($url, false, $context);

if ($response === FALSE) {
    echo json_encode(["error" => "API request failed"]);
    exit;
}

$responseData = json_decode($response, true);
$rawIntent = $responseData["candidates"][0]["content"]["parts"][0]["text"] ?? "{}";
if (preg_match('/\{.*\}/s', $rawIntent, $matches)) {
    $intentData = json_decode($matches[0], true);
} else {
    $intentData = null;
}

$intent = $intentData["intent"] ?? "small_talk";
$date = $intentData["date"] ?? date("Y-m-d");
$employee = $employeeId;

// ---------------------------
// Save user message
// ---------------------------
saveChatHistory($chatConn, $employee, 'user', $userMessage, $intent, $date);

// ---------------------------
// Fetch JSON helper
// ---------------------------
function fetchJson($url) {
    $json = @file_get_contents($url);
    return $json ? json_decode($json, true) : null;
}

// ---------------------------
// Handle intents for logged-in user
// ---------------------------
$finalAnswer = "";

switch ($intent) {

    case "get_schedule_today":
        $scheduleData = fetchJson("https://hr3.atierahotelandrestaurant.com/api/TimeAndAttendance.php?employeeId={$employee}");
        if (!empty($scheduleData)) {
            $finalAnswer = "Your schedule today:\n";
            foreach ($scheduleData as $shift) {
                $finalAnswer .= "- " . ($shift['time'] ?? 'N/A') . " at " . ($shift['location'] ?? 'Unknown') . "\n";
            }
        } else {
            $finalAnswer = "No schedule found for today.";
        }
        break;

    case "get_timesheet":
        $timesheetData = fetchJson("https://hr3.atierahotelandrestaurant.com/api/fullApi.php?table=timesheet") ?: [];
        $userTimesheets = array_filter($timesheetData, fn($row) => $row['user_id'] === $employee);
        if (!empty($userTimesheets)) {
            $lines = [];
            foreach ($userTimesheets as $ts) {
                $lines[] = "Period: {$ts['period_start']} - {$ts['period_end']}, Total Hours: {$ts['total_hours']}, Overtime: {$ts['overtime_hours']}, Status: {$ts['status']}";
            }
            $finalAnswer = "Your timesheet history:\n" . implode("\n", $lines);
        } else {
            $finalAnswer = "No timesheet records found.";
        }
        break;

    case "get_anomalies":
        $anomalyData = fetchJson("https://hr3.atierahotelandrestaurant.com/api/fullApi.php?table=attendance_anomalies") ?: [];
        $userAnomalies = array_filter($anomalyData, fn($row) => $row['employee_id'] === $employee);
        if (!empty($userAnomalies)) {
            $lines = [];
            foreach ($userAnomalies as $row) {
                $anomaliesList = json_decode($row['anomalies'], true) ?: [];
                $lines[] = "Anomaly #{$row['id']} on {$row['work_date']}: " . implode(", ", $anomaliesList) . " - {$row['explanation']}";
            }
            $finalAnswer = implode("\n", $lines);
        } else {
            $finalAnswer = "No anomalies found for you.";
        }
        break;

    default:
        // Small talk fallback using Gemini
        $systemPromptFree = "You are a helpful assistant. Respond in plain text.";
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
        $optionsFree = ["http" => ["header" => "Content-Type: application/json\r\n", "method" => "POST", "content" => json_encode($payloadFree)]];
        $contextFree = stream_context_create($optionsFree);
        $responseFree = @file_get_contents($url, false, $contextFree);
        $responseDataFree = $responseFree ? json_decode($responseFree, true) : null;
        $finalAnswer = $responseDataFree["candidates"][0]["content"]["parts"][0]["text"] ?? "Sorry, I couldn't generate an answer.";
        break;
}

// ---------------------------
// Save bot response
// ---------------------------
saveChatHistory($chatConn, $employee, 'bot', $finalAnswer, $intent, $date);

// ---------------------------
// Return JSON
// ---------------------------
echo json_encode([
    "answer" => $finalAnswer,
    "intent" => $intent,
    "employee_used" => $employee,
    "date_used" => $date
]);
exit;
?>
