<?php
session_start();

// --- Load .env ---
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

$apiKey = getenv('GEMINI_API_KEY2');

// GET EMPLOYEE ID FROM LOGIN SESSION
$employeeId = $_SESSION['employee_id'] ?? null;

if (!$employeeId) {
    die("No employee logged in.");
}

// Shortcut: API URLs
$API_SCHEDULE   = "https://hr3.atierahotelandrestaurant.com/api/scheduleApi.php";
$API_ATTENDANCE = "https://hr3.atierahotelandrestaurant.com/api/TimeandAttendance.php";
$API_LEAVE      = "https://hr3.atierahotelandrestaurant.com/api/leaveApi.php";
$API_ANOMALIES  = "https://hr3.atierahotelandrestaurant.com/api/fullApi.php?table=attendance_anomalies";

// Fetch helper
function fetchAPI($url) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $res = curl_exec($ch);
    curl_close($ch);
    return json_decode($res, true);
}

// Handle Chat POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['message'])) {
    header("Content-Type: application/json");
    $msg = strtolower(trim($_POST['message']));

    // -----------------------------------------
    // 1. CHECK SCHEDULE QUESTIONS
    // -----------------------------------------
    if (str_contains($msg, "shift") || str_contains($msg, "schedule") || str_contains($msg, "work")) {
        $data = fetchAPI($API_SCHEDULE);
        $mySchedule = array_filter($data, fn($s) => $s['employee_id'] === $employeeId);

        if (empty($mySchedule)) {
            echo json_encode(["reply" => "You have no scheduled work."]);
            exit;
        }

        $today = date("Y-m-d");
        $todayShift = array_filter($mySchedule, fn($s) => $s['work_date'] === $today);

        if ($todayShift) {
            $shift = array_values($todayShift)[0];
            $reply = "Your shift today ({$shift['work_date']}):\n" .
                     $shift['shift_details']['shift_name'] . " " .
                     $shift['shift_details']['start_time'] . " - " .
                     $shift['shift_details']['end_time'];
        } else {
            $reply = "You have no shift today.";
        }

        echo json_encode(["reply" => $reply]);
        exit;
    }

    // --------------------------------------------------
    // 2. ATTENDANCE QUESTIONS ("my attendance", "date")
    // --------------------------------------------------
    if (str_contains($msg, "attendance") || str_contains($msg, "clock")) {
        $data = fetchAPI($API_ATTENDANCE);
        $myAttendance = array_filter($data, fn($a) => $a['employee_id'] === $employeeId);

        if (empty($myAttendance)) {
            echo json_encode(["reply" => "No attendance records found."]);
            exit;
        }

        $reply = "Your attendance records:\n";
        foreach ($myAttendance as $a) {
            $reply .= "- {$a['work_date']}: IN {$a['clock_in']} | OUT {$a['clock_out']} | Hours: {$a['hours_worked']}\n";
        }

        echo json_encode(["reply" => $reply]);
        exit;
    }

    // --------------------------------------------------
    // 3. LEAVE BALANCE QUESTIONS
    // --------------------------------------------------
    if (str_contains($msg, "leave")) {
        $data = fetchAPI($API_LEAVE);
        foreach ($data as $emp) {
            if ($emp['employee_id'] === $employeeId) {
                if (empty($emp['leave_balances'])) {
                    echo json_encode(["reply" => "You have no leave records."]);
                    exit;
                }

                $reply = "Your leave balances:\n";
                foreach ($emp['leave_balances'] as $l) {
                    $reply .= "- {$l['leave_name']}: {$l['remaining_days']} remaining (used {$l['used_days']})\n";
                }

                echo json_encode(["reply" => $reply]);
                exit;
            }
        }
    }

    // --------------------------------------------------
    // 4. ANOMALIES QUESTIONS
    // --------------------------------------------------
    if (str_contains($msg, "anomal") || str_contains($msg, "violation")) {
        $data = fetchAPI($API_ANOMALIES);
        $myAnoms = array_filter($data, fn($a) => $a['employee_id'] === $employeeId);

        if (empty($myAnoms)) {
            echo json_encode(["reply" => "You have no attendance anomalies."]);
            exit;
        }

        $reply = "Your attendance anomalies:\n";
        foreach ($myAnoms as $an) {
            $reply .= "- {$an['work_date']}: {$an['explanation']}";
        }

        echo json_encode(["reply" => $reply]);
        exit;
    }

    // --------------------------------------------------
    // 5. OTHERWISE → Send to GEMINI AI
    // --------------------------------------------------
    $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=" . $apiKey;

    $payload = [
        "contents" => [
            [
                "role" => "user",
                "parts" => [["text" => $_POST['message']]]
            ]
        ]
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));

    $response = curl_exec($ch);
    curl_close($ch);

    $data = json_decode($response, true);
    $ai = $data['candidates'][0]['content']['parts'][0]['text'] ?? "No response";

    echo json_encode(["reply" => $ai]);
    exit;
}
?>

<!DOCTYPE html>
<html>
<head>
<title>HR Chatbot</title>
<style>
body { font-family: Arial; padding:20px; }
#chat { height:300px; border:1px solid #999; overflow-y:auto; padding:10px; margin-bottom:10px; }
.user { color:blue; }
.bot { color:green; }
</style>
</head>
<body>

<h2>HR AI Chatbot</h2>
<div id="chat"></div>

<input id="msg" type="text" style="width:80%" placeholder="Ask something..." />
<button onclick="send()">Send</button>

<script>
async function send(){
    let m=document.getElementById("msg").value;
    if(!m) return;

    let chat=document.getElementById("chat");
    chat.innerHTML+=`<div class='user'><b>You:</b> ${m}</div>`;
    document.getElementById("msg").value="";

    let res=await fetch("",{
        method:"POST",
        headers:{"Content-Type":"application/x-www-form-urlencoded"},
        body:"message="+encodeURIComponent(m)
    });

    let data=await res.json();
    chat.innerHTML+=`<div class='bot'><b>Bot:</b> ${data.reply}</div>`;
    chat.scrollTop=chat.scrollHeight;
}
</script>

</body>
</html>
