<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* ---------------------------------------
   SESSION FROM LOGIN SYSTEM
---------------------------------------- */
$employeeId = $_SESSION['employee_id'] ?? null;
$userId     = $_SESSION['user_id'] ?? null;

if (!$employeeId || !$userId) {
    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        echo json_encode(["reply" => "You must be logged in to use the chatbot."]);
        exit;
    }
    die("No employee is currently logged in.");
}

$CURRENT_EMPLOYEE = $employeeId;

/* ---------------------------------------
   DB CONNECTIONS
---------------------------------------- */
include __DIR__ . '/dbconnection/dbEmployee.php';
$empConn = $conn; // Employee database connection

include __DIR__ . '/dbconnection/mainDb.php';
$shiftConn = $conn; // Chat history database connection

/* ---------------------------------------
   SAVE CHAT HISTORY
---------------------------------------- */
function saveChatHistory($conn, $employee_id, $sender, $message, $intent = null, $date_used = null) {
    if (!$date_used) $date_used = date("Y-m-d");

    $stmt = $conn->prepare("
        INSERT INTO chat_history (employee_id, sender, message, intent, date_used)
        VALUES (?, ?, ?, ?, ?)
    ");

    if ($stmt) {
        $stmt->bind_param("sssss", $employee_id, $sender, $message, $intent, $date_used);
        $stmt->execute();
        $stmt->close();
    }
}

/* ---------------------------------------
   LOAD .env (GEMINI KEY)
---------------------------------------- */
function loadEnv($path) {
    if (!file_exists($path)) return;
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), "#")) continue;
        list($name, $value) = explode("=", $line, 2);
        putenv("$name=$value");
    }
}
loadEnv(__DIR__ . '/.env');
$apiKey = getenv("GEMINI_API_KEY2");

/* ---------------------------------------
   API ROUTES
---------------------------------------- */
$API_SCHEDULE   = "https://hr3.atierahotelandrestaurant.com/api/scheduleApi.php";
$API_ATTENDANCE = "https://hr3.atierahotelandrestaurant.com/api/TimeandAttendance.php";
$API_LEAVE      = "https://hr3.atierahotelandrestaurant.com/api/leaveApi.php";
$API_ANOMALIES  = "https://hr3.atierahotelandrestaurant.com/api/fullApi.php?table=attendance_anomalies";

/* ---------------------------------------
   FETCH HELPER
---------------------------------------- */
function fetchAPI($url) {
    $c = curl_init($url);
    curl_setopt($c, CURLOPT_RETURNTRANSFER, true);
    $r = curl_exec($c);
    curl_close($c);
    return json_decode($r, true);
}

/* ---------------------------------------
   HANDLE CHAT MESSAGE
---------------------------------------- */
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["message"])) {

    header("Content-Type: application/json");

    $msg = strtolower(trim($_POST["message"]));
    saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "user", $msg);

    /* ------------------ SHIFT / SCHEDULE ------------------ */
    if (str_contains($msg, "shift") || str_contains($msg, "schedule")) {

        $data = fetchAPI($API_SCHEDULE);
        $my = array_filter($data, fn($s) => $s["employee_id"] === $CURRENT_EMPLOYEE);

        if (!$my) {
            $reply = "You have no schedule.";
            saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "bot", $reply);
            echo json_encode(["reply" => $reply]);
            exit;
        }

        $today = date("Y-m-d");
        $todayShift = array_filter($my, fn($s) => $s["work_date"] === $today);

        if ($todayShift) {
            $s = array_values($todayShift)[0];
            $reply = "Your shift today ({$s['work_date']}): {$s['shift_details']['shift_name']} ".
                     "{$s['shift_details']['start_time']} - {$s['shift_details']['end_time']}";
        } else {
            $reply = "You have no shift today.";
        }

        saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "bot", $reply);
        echo json_encode(["reply" => $reply]);
        exit;
    }

    /* ------------------ ATTENDANCE ------------------ */
    if (str_contains($msg, "attendance") || str_contains($msg, "clock")) {

        $data = fetchAPI($API_ATTENDANCE);
        $my = array_filter($data, fn($a) => $a["employee_id"] === $CURRENT_EMPLOYEE);

        if (!$my) {
            $reply = "No attendance found.";
            saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "bot", $reply);
            echo json_encode(["reply" => $reply]);
            exit;
        }

        $reply = "Your attendance:\n";
        foreach ($my as $a) {
            $reply .= "- {$a['work_date']}: IN {$a['clock_in']} | OUT {$a['clock_out']} (Hours: {$a['hours_worked']})\n";
        }

        saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "bot", $reply);
        echo json_encode(["reply" => $reply]);
        exit;
    }

    /* ------------------ LEAVE BALANCE ------------------ */
    if (str_contains($msg, "leave")) {

        $data = fetchAPI($API_LEAVE);

        foreach ($data as $emp) {
            if ($emp["employee_id"] === $CURRENT_EMPLOYEE) {

                if (!$emp["leave_balances"]) {
                    $reply = "You have no leave balances.";
                    saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "bot", $reply);
                    echo json_encode(["reply" => $reply]);
                    exit;
                }

                $reply = "Your leave balance:\n";
                foreach ($emp["leave_balances"] as $l) {
                    $reply .= "- {$l['leave_name']}: {$l['remaining_days']} remaining (Used {$l['used_days']})\n";
                }

                saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "bot", $reply);
                echo json_encode(["reply" => $reply]);
                exit;
            }
        }

        $reply = "No leave record found.";
        saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "bot", $reply);
        echo json_encode(["reply" => $reply]);
        exit;
    }

    /* ------------------ ANOMALIES ------------------ */
    if (str_contains($msg, "anomal") || str_contains($msg, "violation")) {

        $data = fetchAPI($API_ANOMALIES);
        $my = array_filter($data, fn($a) => $a["employee_id"] === $CURRENT_EMPLOYEE);

        if (!$my) {
            $reply = "You have no anomalies.";
            saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "bot", $reply);
            echo json_encode(["reply" => $reply]);
            exit;
        }

        $reply = "Your anomalies:\n";
        foreach ($my as $a) {
            $reply .= "- {$a['work_date']}: {$a['explanation']}\n";
        }

        saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "bot", $reply);
        echo json_encode(["reply" => $reply]);
        exit;
    }

    /* ------------------ GEMINI FALLBACK ------------------ */
    $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=$apiKey";

    $payload = [
        "contents" => [
            ["role" => "user", "parts" => [["text" => $_POST["message"]]]]
        ]
    ];

    $c = curl_init($url);
    curl_setopt_array($c, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ["Content-Type: application/json"],
        CURLOPT_POSTFIELDS => json_encode($payload)
    ]);

    $res = curl_exec($c);
    curl_close($c);

    $data = json_decode($res, true);
    $reply = $data["candidates"][0]["content"]["parts"][0]["text"] ?? "No response.";

    saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "bot", $reply);

    echo json_encode(["reply" => $reply]);
    exit;
}
?>
