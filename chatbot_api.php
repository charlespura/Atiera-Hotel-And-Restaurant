<?php
session_start();
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");

// DEBUG: Log script access
file_put_contents("chat_debug.log", "Chatbot accessed: " . date("Y-m-d H:i:s") . "\n", FILE_APPEND);

// --- Handle input ---
$input = json_decode(file_get_contents("php://input"), true);
$userMessage = $input["message"] ?? "Hello";

// --- Current logged in employee ---
$employeeId = $_SESSION['employee_id'] ?? null;

// ---------------------------
// Timesheet user ID
// ---------------------------
$userId = $_SESSION['user_id'] ?? ($employeeId ?? null);
if (!$userId) {
    echo json_encode(["error" => "User not logged in"]);
    exit;
}

// ==========================
// DB Connections
// ==========================
include __DIR__ . '/dbconnection/dbEmployee.php'; // employees table
$empConn = $conn;

include __DIR__ . '/dbconnection/mainDb.php'; // chat_history table
$chatConn = $conn;

// --- Load .env ---
function loadEnv($path) {
    if (!file_exists($path)) {
        file_put_contents("chat_debug.log", ".env NOT FOUND\n", FILE_APPEND);
        return;
    }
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
    file_put_contents("chat_debug.log", "GEMINI_API_KEY MISSING\n", FILE_APPEND);
    echo json_encode(["error" => "Gemini API key not loaded"]);
    exit;
}

// Check allow_url_fopen
if (!ini_get('allow_url_fopen')) {
    file_put_contents("chat_debug.log", "WARNING: allow_url_fopen is OFF on server\n", FILE_APPEND);
}

// --- Handle input ---
$input = json_decode(file_get_contents("php://input"), true);
$userMessage = $input["message"] ?? "Hello";

// --- Current logged in employee ---
$employeeId = $_SESSION['employee_id'] ?? null;

// ---------------------------
// Function: Save chat history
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

// --- Step 1: Detect intent via Gemini ---
$systemPrompt = <<<EOT
You are a company HR chatbot.
You help employees with attendance, schedules, leave balances, and anomalies.

Return ONLY valid JSON:
{
  "intent": "get_attendance" | "get_leave_balance" | "get_schedule_today" | "get_anomalies" | "get_timesheet" |"small_talk",
  "employee": "username, id or name if mentioned, otherwise null",
  "date": "YYYY-MM-DD if mentioned, otherwise today"
}
EOT;

// ---- Gemini API Request (NEW FORMAT + cURL) ----
$url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key=$apiKey";

$payload = [
    "contents" => [
        [
            "role" => "user",
            "parts" => [
                ["text" => $systemPrompt . "\nUser: $userMessage"]
            ]
        ]
    ]
];

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "Content-Type: application/json"
]);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

$response = curl_exec($ch);
$httpStatus = curl_getinfo($ch, CURLINFO_HTTP_CODE);

if (curl_errno($ch)) {
    file_put_contents("chat_debug.log", "CURL ERROR: " . curl_error($ch) . "\n", FILE_APPEND);
    echo json_encode(["error" => "Curl error: " . curl_error($ch)]);
    exit;
}

curl_close($ch);

$responseData = json_decode($response, true);

// Extract model text output
$rawIntent = $responseData["candidates"][0]["content"]["parts"][0]["text"] ?? "{}";
// Extract JSON from model text (handles extra text around it)
$raw = trim($rawIntent);

if (preg_match('/\{(?:[^{}]|(?R))*\}/', $raw, $m)) {
    $jsonText = $m[0];
    $intentData = json_decode($jsonText, true);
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
$date = $intentData["date"] ?? date("Y-m-d");

// ---------------------------
// Save user message
// ---------------------------
saveChatHistory($chatConn, $employee, 'user', $userMessage, $intent, $date);

// ---------------------------
// Handle intents
// ---------------------------
$finalAnswer = "";

// ---------------------------
// 1. Attendance
// ---------------------------
if ($intent === "get_attendance") {
    $attendanceJson = @file_get_contents("https://hr3.atierahotelandrestaurant.com/api/TimeAndAttendance.php");
    $attendanceData = json_decode($attendanceJson, true) ?: [];

    $filtered = array_filter($attendanceData, function($row) use ($employee, $date) {
        $matchDate = ($row["work_date"] === $date);
        if (!$employee) return $matchDate;
        return (
            strcasecmp($row["username"], $employee) === 0 ||
            strcasecmp($row["employee_name"], $employee) === 0 ||
            strcasecmp($row["employee_id"], $employee) === 0
        ) && $matchDate;
    });

    if (!empty($filtered)) {
        $answers = array_map(fn($row) => "{$row['employee_name']} worked {$row['hours_worked']} on {$row['work_date']}. (Clock-in: {$row['clock_in']}, Clock-out: {$row['clock_out']})", $filtered);
        $finalAnswer = implode("\n", $answers);
    } else {
        $displayName = $employee;
        if ($employee) {
            $found = array_filter($attendanceData, fn($row) => $row['employee_id'] === $employee);
            if (!empty($found)) {
                $firstMatch = reset($found);
                $displayName = $firstMatch['employee_name'] ?? $employee;
            }
        }
        $finalAnswer = "No attendance record found for {$displayName} on $date.";
    }
}

// ---------------------------
// 2. Schedule Today
// ---------------------------
elseif ($intent === "get_schedule_today") {
    $today = date('Y-m-d');

    $scheduleJson = @file_get_contents("https://hr3.atierahotelandrestaurant.com/api/scheduleApi.php");
    $scheduleData = json_decode($scheduleJson, true) ?: [];

    $filtered = array_filter($scheduleData, function($row) use ($employee, $today) {
        $matchDate = ($row["work_date"] === $today);
        if (!$employee) return $matchDate;
        return $matchDate && ($row['employee_id'] === $employee || strcasecmp($row['employee_name'] ?? '', $employee) === 0);
    });

    if (!empty($filtered)) {
        $answers = array_map(function($row) {
            $empName = $row['employee_name'] ?? $row['employee_id'];
            $shift = is_array($row['shift_details'] ?? null) ? $row['shift_details'] : [];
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

// ---------------------------
// 3. Leave Balance
// ---------------------------
elseif ($intent === "get_leave_balance") {
    $leaveJson = @file_get_contents("https://hr3.atierahotelandrestaurant.com/api/leaveApi.php");
    $leaveData = json_decode($leaveJson, true) ?: [];

    $filtered = array_filter($leaveData, function($row) use ($employee) {
        if (!$employee) return true;
        return strcasecmp($row['employee_name'], $employee) === 0 || $row['employee_id'] === $employee;
    });

    if (!empty($filtered)) {
        $answers = [];
        foreach ($filtered as $row) {
            $empName = $row['employee_name'] ?? $row['employee_id'];
            $msg = "$empName's Leave Balances:\n\n";
            if (!empty($row['leave_balances']) && is_array($row['leave_balances'])) {
                foreach ($row['leave_balances'] as $lb) {
                    $msg .= "{$lb['leave_name']} - Remaining: {$lb['remaining_days']}, Total: {$lb['total_days']}, Used: {$lb['used_days']}\n";
                }
            } else {
                $msg .= "No leave balance records available.\n";
            }
            $answers[] = $msg;
        }
        $finalAnswer = implode("\n", $answers);
    } else {
        $finalAnswer = "No leave balance found for " . ($employee ?? "any employee") . ".";
    }
}

// ---------------------------
// 4. Anomalies
// ---------------------------
elseif ($intent === "get_anomalies") {
    $anomalyJson = @file_get_contents("https://hr3.atierahotelandrestaurant.com/api/fullApi.php?table=attendance_anomalies");
    $anomalyData = json_decode($anomalyJson, true) ?: [];

    // Filter by employee only, ignore date
    $filtered = array_filter($anomalyData, function($row) use ($employee) {
        if (!$employee) return true;
        return $row['employee_id'] === $employee;
    });

    if (!empty($filtered)) {
        $answers = [];
        foreach ($filtered as $row) {
            $anomaliesList = json_decode($row['anomalies'], true) ?: [];
            $answers[] = "Anomaly #{$row['id']} on {$row['work_date']}: " 
                . implode(", ", $anomaliesList) 
                . " - {$row['explanation']}";
        }
        $finalAnswer = implode("\n", $answers);
    } else {
        $finalAnswer = "No anomalies found for " . ($employee ?? "the employee") . ".";
    }
}

// ---------------------------
// 5. Timesheet
// ---------------------------
elseif ($intent === "get_timesheet") {
    // Ensure the user is logged in
    $userId = $_SESSION['user_id'] ?? null;
    $userName = $_SESSION['user_name'] ?? 'You';

    if (!$userId) {
        $finalAnswer = "You need to be logged in to view your timesheets.";
    } else {
        // Fetch all timesheet records
        $timesheetJson = @file_get_contents("https://hr3.atierahotelandrestaurant.com/api/fullApi.php?table=timesheet");
        $timesheetData = json_decode($timesheetJson, true) ?: [];

        // Filter for the logged-in user
        $userTimesheets = array_filter($timesheetData, function($row) use ($userId) {
            return $row['user_id'] === $userId;
        });

        if (!empty($userTimesheets)) {
            $lines = [];
            foreach ($userTimesheets as $ts) {
                $period = "{$ts['period_start']} to {$ts['period_end']}";
                $line = "🗓️ Period: $period\n"

                      . "⏱️ Total Hours: {$ts['total_hours']} | Break: {$ts['break_hours']} | Overtime: {$ts['overtime_hours']}\n"
                      . "⚠️ Undertime: {$ts['undertime_hours']} | Late Minutes: {$ts['late_minutes']} | Break Violations: {$ts['break_violation']}\n"
                      . "📄 Status: {$ts['status']}";
                if (!empty($ts['remarks'])) {
                    $line .= " | Remarks: {$ts['remarks']}";
                }
                $lines[] = $line;
            }
            $finalAnswer = "Hello $userName! Here is your timesheet history:\n\n" . implode("\n\n", $lines);
        } else {
            $finalAnswer = "Hi $userName, it looks like you dont have any timesheet records yet.";
        }
    }
}

// ---------------------------
// 5. Small Talk / Default
// ---------------------------
else {
    $finalAnswer = "Hello 👋 How can I help you today?";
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
?>
