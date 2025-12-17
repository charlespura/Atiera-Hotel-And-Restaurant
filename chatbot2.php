
<?php
// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);
// error_reporting(E_ALL);


// if (session_status() === PHP_SESSION_NONE) {
//     session_start();
// }

// /* ---------------------------------------
//    SESSION FROM LOGIN SYSTEM
// ---------------------------------------- */
// $employeeId = $_SESSION['employee_id'] ?? null;
// $userId     = $_SESSION['user_id'] ?? null;

// if (!$employeeId || !$userId) {
//     if ($_SERVER["REQUEST_METHOD"] === "POST") {
//         echo json_encode(["reply" => "You must be logged in to use the chatbot."]);
//         exit;
//     }
//     die("No employee is currently logged in.");
// }

// $CURRENT_EMPLOYEE = $employeeId;
// /* ---------------------------------------
//    DB CONNECTIONS
// ---------------------------------------- */
// include __DIR__ . '/dbconnection/dbEmployee.php';
// $empConn = $conn; // Employee database connection

// include __DIR__ . '/dbconnection/mainDb.php';
// $shiftConn = $conn; // Chat history database connection

// /* ---------------------------------------
//    SAVE CHAT HISTORY (Improved)
// ---------------------------------------- */
// function saveChatHistory($conn, $employee_id, $sender, $message, $intent = null, $date_used = null) {
//     if (!$date_used) $date_used = date("Y-m-d");

//     // Ensure $intent is string or null
//     if ($intent === null) $intent = null;

//     // Prepare statement
//     $stmt = $conn->prepare("
//         INSERT INTO chat_history (employee_id, sender, message, intent, date_used)
//         VALUES (?, ?, ?, ?, ?)
//     ");

//     if (!$stmt) {
//         // Log detailed error for debugging online
//         error_log("DB Prepare Failed: " . $conn->error);
//         return false;
//     }

//     // Bind parameters
//     if (!$stmt->bind_param("sssss", $employee_id, $sender, $message, $intent, $date_used)) {
//         error_log("DB Bind Failed: " . $stmt->error);
//         $stmt->close();
//         return false;
//     }

//     // Execute
//     if (!$stmt->execute()) {
//         error_log("DB Execute Failed: " . $stmt->error);
//         $stmt->close();
//         return false;
//     }

//     $stmt->close();
//     return true;
// }


// /* ---------------------------------------
//    LOAD .env (GEMINI KEY)
// ---------------------------------------- */
// if (!function_exists('loadEnv')) {
//     function loadEnv($path) {
//         if (!file_exists($path)) return;
//         foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
//             if (str_starts_with(trim($line), "#")) continue;
//             list($name, $value) = explode("=", $line, 2);
//             putenv("$name=$value");
//         }
//     }
// }

// // Automatically detect environment
// $envPath = (strpos($_SERVER['HTTP_HOST'], 'localhost') !== false)
//     ? __DIR__ . '/.env'        // local
//     : __DIR__ . '/../.env';    // online

// loadEnv($envPath);
// $apiKey = getenv("GEMINI_API_KEY2");


// /* ---------------------------------------
//    API ROUTES
// ---------------------------------------- */
// $API_SCHEDULE   = "https://hr3.atierahotelandrestaurant.com/api/scheduleApi.php";
// $API_ATTENDANCE = "https://hr3.atierahotelandrestaurant.com/api/TimeandAttendance.php";
// $API_LEAVE      = "https://hr3.atierahotelandrestaurant.com/api/leaveApi.php";
// $API_ANOMALIES  = "https://hr3.atierahotelandrestaurant.com/api/fullApi.php?table=attendance_anomalies";

// /* ---------------------------------------
//    FETCH HELPER
// ---------------------------------------- */
// function fetchAPI($url) {
//     $c = curl_init($url);
//     curl_setopt($c, CURLOPT_RETURNTRANSFER, true);
//     $r = curl_exec($c);
//     curl_close($c);
//     return json_decode($r, true);
// }

// /* ---------------------------------------
//    HANDLE CHAT MESSAGE
// ---------------------------------------- */
// if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["message"])) {

//     header("Content-Type: application/json");

//     $msg = strtolower(trim($_POST["message"]));
//     saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "user", $msg);

//     /* ------------------ SHIFT / SCHEDULE ------------------ */
//     if (str_contains($msg, "shift") || str_contains($msg, "schedule")) {

//         $data = fetchAPI($API_SCHEDULE);
//         $my = array_filter($data, fn($s) => $s["employee_id"] === $CURRENT_EMPLOYEE);

//         if (!$my) {
//             $reply = "You have no schedule.";
//             saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "bot", $reply);
//             echo json_encode(["reply" => $reply]);
//             exit;
//         }

//         $today = date("Y-m-d");
//         $todayShift = array_filter($my, fn($s) => $s["work_date"] === $today);

//         if ($todayShift) {
//             $s = array_values($todayShift)[0];
//             $reply = "Your shift today ({$s['work_date']}): {$s['shift_details']['shift_name']} ".
//                      "{$s['shift_details']['start_time']} - {$s['shift_details']['end_time']}";
//         } else {
//             $reply = "You have no shift today.";
//         }

//         saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "bot", $reply);
//         echo json_encode(["reply" => $reply]);
//         exit;
//     }

//     /* ------------------ ATTENDANCE ------------------ */
//     if (str_contains($msg, "attendance") || str_contains($msg, "clock")) {

//         $data = fetchAPI($API_ATTENDANCE);
//         $my = array_filter($data, fn($a) => $a["employee_id"] === $CURRENT_EMPLOYEE);

//         if (!$my) {
//             $reply = "No attendance found.";
//             saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "bot", $reply);
//             echo json_encode(["reply" => $reply]);
//             exit;
//         }

//         $reply = "Your attendance:\n";
//         foreach ($my as $a) {
//             $reply .= "- {$a['work_date']}: IN {$a['clock_in']} | OUT {$a['clock_out']} (Hours: {$a['hours_worked']})\n";
//         }

//         saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "bot", $reply);
//         echo json_encode(["reply" => $reply]);
//         exit;
//     }

//     /* ------------------ LEAVE BALANCE ------------------ */
//     if (str_contains($msg, "leave")) {

//         $data = fetchAPI($API_LEAVE);

//         foreach ($data as $emp) {
//             if ($emp["employee_id"] === $CURRENT_EMPLOYEE) {

//                 if (!$emp["leave_balances"]) {
//                     $reply = "You have no leave balances.";
//                     saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "bot", $reply);
//                     echo json_encode(["reply" => $reply]);
//                     exit;
//                 }

//                 $reply = "Your leave balance:\n";
//                 foreach ($emp["leave_balances"] as $l) {
//                     $reply .= "- {$l['leave_name']}: {$l['remaining_days']} remaining (Used {$l['used_days']})\n";
//                 }

//                 saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "bot", $reply);
//                 echo json_encode(["reply" => $reply]);
//                 exit;
//             }
//         }

//         $reply = "No leave record found.";
//         saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "bot", $reply);
//         echo json_encode(["reply" => $reply]);
//         exit;
//     }

//     /* ------------------ ANOMALIES ------------------ */
//     if (str_contains($msg, "anomal") || str_contains($msg, "violation")) {

//         $data = fetchAPI($API_ANOMALIES);
//         $my = array_filter($data, fn($a) => $a["employee_id"] === $CURRENT_EMPLOYEE);

//         if (!$my) {
//             $reply = "You have no anomalies.";
//             saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "bot", $reply);
//             echo json_encode(["reply" => $reply]);
//             exit;
//         }

//         $reply = "Your anomalies:\n";
//         foreach ($my as $a) {
//             $reply .= "- {$a['work_date']}: {$a['explanation']}\n";
//         }

//         saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "bot", $reply);
//         echo json_encode(["reply" => $reply]);
//         exit;
//     }

//     /* ------------------ GEMINI FALLBACK ------------------ */
//     $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=$apiKey";

//     $payload = [
//         "contents" => [
//             ["role" => "user", "parts" => [["text" => $_POST["message"]]]]
//         ]
//     ];

//     $c = curl_init($url);
//     curl_setopt_array($c, [
//         CURLOPT_RETURNTRANSFER => true,
//         CURLOPT_POST => true,
//         CURLOPT_HTTPHEADER => ["Content-Type: application/json"],
//         CURLOPT_POSTFIELDS => json_encode($payload)
//     ]);

//     $res = curl_exec($c);
//     curl_close($c);

//     $data = json_decode($res, true);
//     $reply = $data["candidates"][0]["content"]["parts"][0]["text"] ?? "No response.";

//     saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "bot", $reply);

//     echo json_encode(["reply" => $reply]);
//     exit;
// }

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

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

include __DIR__ . '/dbconnection/dbEmployee.php';
$empConn = $conn;

include __DIR__ . '/dbconnection/mainDb.php';
$shiftConn = $conn;

function saveChatHistory($conn, $employee_id, $sender, $message, $intent = null, $date_used = null) {
    if (!$date_used) $date_used = date("Y-m-d");
    $stmt = $conn->prepare("
        INSERT INTO chat_history (employee_id, sender, message, intent, date_used)
        VALUES (?, ?, ?, ?, ?)
    ");
    if (!$stmt) return false;
    if (!$stmt->bind_param("sssss", $employee_id, $sender, $message, $intent, $date_used)) return false;
    $stmt->execute();
    $stmt->close();
    return true;
}

$API_SCHEDULE   = "https://hr3.atierahotelandrestaurant.com/api/scheduleApi.php";
$API_ATTENDANCE = "https://hr3.atierahotelandrestaurant.com/api/TimeandAttendance.php";
$API_LEAVE      = "https://hr3.atierahotelandrestaurant.com/api/leaveApi.php";
$API_ANOMALIES  = "https://hr3.atierahotelandrestaurant.com/api/fullApi.php?table=attendance_anomalies";

function fetchAPI($url) {
    $c = curl_init($url);
    curl_setopt($c, CURLOPT_RETURNTRANSFER, true);
    $r = curl_exec($c);
    curl_close($c);
    return json_decode($r, true);
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["message"])) {
    header("Content-Type: application/json");

    $msg = strtolower(trim($_POST["message"]));
    saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "user", $msg);

    // SHIFT / SCHEDULE
    if (str_contains($msg, "shift") || str_contains($msg, "schedule")) {
        $data = fetchAPI($API_SCHEDULE);
        $my = array_filter($data, fn($s) => $s["employee_id"] === $CURRENT_EMPLOYEE);

        if (!$my) {
            $reply = "You have no schedule.";
        } else {
            $today = date("Y-m-d");
            $todayShift = array_filter($my, fn($s) => $s["work_date"] === $today);
            if ($todayShift) {
                $s = array_values($todayShift)[0];
                $reply = "Your shift today ({$s['work_date']}): {$s['shift_details']['shift_name']} ".
                         "{$s['shift_details']['start_time']} - {$s['shift_details']['end_time']}";
            } else {
                $reply = "You have no shift today.";
            }
        }
        saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "bot", $reply);
        echo json_encode(["reply" => $reply]);
        exit;
    }

    // ATTENDANCE
    if (str_contains($msg, "attendance") || str_contains($msg, "clock")) {
        $data = fetchAPI($API_ATTENDANCE);
        $my = array_filter($data, fn($a) => $a["employee_id"] === $CURRENT_EMPLOYEE);

        if (!$my) {
            $reply = "No attendance found.";
        } else {
            $reply = "Your attendance:\n";
            foreach ($my as $a) {
                $reply .= "- {$a['work_date']}: IN {$a['clock_in']} | OUT {$a['clock_out']} (Hours: {$a['hours_worked']})\n";
            }
        }
        saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "bot", $reply);
        echo json_encode(["reply" => $reply]);
        exit;
    }

    // LEAVE BALANCE
    if (str_contains($msg, "leave")) {
        $data = fetchAPI($API_LEAVE);
        $emp = array_filter($data, fn($e) => $e["employee_id"] === $CURRENT_EMPLOYEE);
        $emp = array_values($emp)[0] ?? null;

        if (!$emp || !$emp["leave_balances"]) {
            $reply = "You have no leave balances.";
        } else {
            $reply = "Your leave balance:\n";
            foreach ($emp["leave_balances"] as $l) {
                $reply .= "- {$l['leave_name']}: {$l['remaining_days']} remaining (Used {$l['used_days']})\n";
            }
        }
        saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "bot", $reply);
        echo json_encode(["reply" => $reply]);
        exit;
    }

    // ANOMALIES
    if (str_contains($msg, "anomal") || str_contains($msg, "violation")) {
        $data = fetchAPI($API_ANOMALIES);
        $my = array_filter($data, fn($a) => $a["employee_id"] === $CURRENT_EMPLOYEE);

        if (!$my) {
            $reply = "You have no anomalies.";
        } else {
            $reply = "Your anomalies:\n";
            foreach ($my as $a) {
                $reply .= "- {$a['work_date']}: {$a['explanation']}\n";
            }
        }
        saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "bot", $reply);
        echo json_encode(["reply" => $reply]);
        exit;
    }

    // FALLBACK HUMAN-LIKE RESPONSE
    $reply = "I'm here to help! You can ask me about your shift, attendance, leave balance, or anomalies.";
    saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "bot", $reply);
    echo json_encode(["reply" => $reply]);
    exit;
}
?>



<!-- Frontend HTML / JS stays unchanged except we now load history -->

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Chatbot</title>
<script src="https://cdn.tailwindcss.com"></script>

<style>
.chat-bubble{max-width:75%;padding:8px 12px;border-radius:12px;font-size:14px;line-height:1.4;word-break:break-word;}
.chat-bot{background:#374151;align-self:flex-start;border-bottom-left-radius:.4rem;}
.chat-user{background:#2563eb;align-self:flex-end;border-bottom-right-radius:.4rem;}
.typing{display:flex;gap:4px;align-items:center;}
.dot{width:6px;height:6px;background:#fff;border-radius:50%;animation:blink 1.4s infinite;}
.dot:nth-child(2){animation-delay:.2s;} .dot:nth-child(3){animation-delay:.4s;}
@keyframes blink{0%,80%,100%{opacity:.2;}40%{opacity:1;}}
.fullscreen{width:100vw!important;height:97vh!important;bottom:0!important;right:0!important;border-radius:0!important;
display:flex;flex-direction:column;z-index:9999;background:#1f2937;}
</style>
</head>

<body class="bg-gray-100 min-h-screen">

<!-- Chat Toggle -->
<div class="fixed bottom-6 right-6 flex items-center z-[9999] group">
  <span class="opacity-0 max-w-0 overflow-hidden whitespace-nowrap bg-[#0e0918] text-white text-base rounded-full 
        px-0 py-2.5 mr-3 shadow-lg transition-all duration-700 ease-in-out
        group-hover:max-w-[160px] group-hover:px-5 group-hover:opacity-100">Chat with us</span>

  <button id="chatbotToggle" class="bg-[#0e0918] rounded-full p-2.5 shadow-lg">
  <img src="/picture/logo2.png" alt="Chatbot" class="w-10 h-10 object-contain">
  </button>
</div>

<!-- Chat Window -->
<div id="chatbotBox" class="fixed bottom-20 right-6 w-96 h-[30rem] bg-gray-800 border border-gray-700  z-[9999]
  rounded-xl shadow-lg scale-95 opacity-0 pointer-events-none transition-all duration-300 overflow-hidden flex flex-col">

  <!-- Header -->
  <div class="flex items-center justify-between p-4 bg-gray-900 border-b border-gray-700 text-white">
    <div class="flex items-center gap-3">
      <img src="/picture/logo2.png" class="w-8 h-8 rounded-full">
      <span>ATIERAbot | HR3</span>
    </div>

    <div class="flex gap-2">
      <button id="zoomBtn" class="bg-gray-700 p-2 rounded-full">⛶</button>
      <button id="closeBtn" class="bg-gray-700 p-2 rounded-full">✖</button>
    </div>
  </div>

  <!-- Chat Content -->
  <div id="chatContent" class="p-4 text-white flex flex-col gap-2 overflow-y-auto flex-1"></div>

 <!-- Input -->
<div class="p-3 bg-gray-900 border-t border-gray-700 flex gap-2 items-center">
    <input id="userInput" type="text" placeholder="Type a message..."
           class="flex-1 rounded-lg px-3 py-2 text-black text-sm">
    
    <!-- Voice button -->
    <button id="voiceBtn" class="bg-green-600 px-3 py-2 text-white rounded-lg">🎤</button>

    <button id="sendBtn" class="bg-blue-600 px-3 py-2 text-white rounded-lg">Send</button>
</div>

<script>
const voiceBtn = document.getElementById("voiceBtn");
const userInput = document.getElementById("userInput");

// Check if browser supports Web Speech API
const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;

if (SpeechRecognition) {
    const recognition = new SpeechRecognition();
    recognition.lang = 'en-US';
    recognition.interimResults = false;
    recognition.maxAlternatives = 1;

    voiceBtn.addEventListener("click", () => {
        recognition.start();
        voiceBtn.textContent = "🎙️ Listening...";
    });

    recognition.addEventListener("result", (event) => {
        const transcript = event.results[0][0].transcript;
        userInput.value = transcript;
        voiceBtn.textContent = "🎤";
    });

    recognition.addEventListener("speechend", () => {
        recognition.stop();
        voiceBtn.textContent = "🎤";
    });

    recognition.addEventListener("error", (event) => {
        console.error("Speech recognition error:", event.error);
        voiceBtn.textContent = "🎤";
    });
} else {
    voiceBtn.disabled = true;
    voiceBtn.textContent = "❌ Not supported";
}
</script>

</div>

<script>
const box = document.getElementById("chatbotBox");
const chatContent = document.getElementById("chatContent");

document.getElementById("chatbotToggle").onclick = () => {
    box.style.opacity = 1;
    box.style.scale = 1;
    box.style.pointerEvents = "auto";
    loadChatHistory();
};

document.getElementById("closeBtn").onclick = () => {
    box.style.opacity = 0;
    box.style.scale = .95;
    box.style.pointerEvents = "none";
};

document.getElementById("zoomBtn").onclick = () => box.classList.toggle("fullscreen");
document.getElementById("sendBtn").onclick = sendMessage;
document.getElementById("userInput").addEventListener("keypress",e=>{
    if(e.key==="Enter") sendMessage();
});

/* ---------------------------------------
   SEND MESSAGE
---------------------------------------- */

async function loadChatHistory() {
    const res = await fetch("/public_html/get_chat_history.php");
    const history = await res.json();

    chatContent.innerHTML = "";
    history.forEach(msg => {
        const div = document.createElement("div");
        div.className = msg.sender === "user"
            ? "chat-bubble chat-user"
            : "chat-bubble chat-bot";
        div.textContent = msg.message;
        chatContent.appendChild(div);
    });
    chatContent.scrollTop = chatContent.scrollHeight;
}

/* ------------------------------
   Send message
------------------------------- */

const endpoint = window.location.hostname.includes("localhost")
    ? "/public_html/chatbot2.php"
    : "/chatbot2.php";

async function sendMessage() {
    const msg = userInput.value.trim();
    if (!msg) return;

    userInput.value = "";
    chatContent.innerHTML += `<div class="chat-bubble chat-user">${msg}</div>`;
    chatContent.scrollTop = chatContent.scrollHeight;

    const typing = document.createElement("div");
    typing.className = "chat-bubble chat-bot typing";
    typing.innerHTML = `<div class="dot"></div><div class="dot"></div><div class="dot"></div>`;
    chatContent.appendChild(typing);

    try {
        const res = await fetch(endpoint, {
            method: "POST",
            headers: { "Content-Type": "application/x-www-form-urlencoded" },
            body: "message=" + encodeURIComponent(msg),
            credentials: "same-origin" // important for sessions
        });
        const data = await res.json();
        typing.remove();
        chatContent.innerHTML += `<div class="chat-bubble chat-bot">${data.reply}</div>`;
        chatContent.scrollTop = chatContent.scrollHeight;
    } catch(err) {
        console.error("Failed to send message:", err);
        typing.remove();
        chatContent.innerHTML += `<div class="chat-bubble chat-bot">Error sending message.</div>`;
    }
}

</script>

</body>
</html>
