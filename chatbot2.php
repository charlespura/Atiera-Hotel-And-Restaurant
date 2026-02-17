<?php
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
    $stmt->bind_param("sssss", $employee_id, $sender, $message, $intent, $date_used);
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

/*  
======================================================
 SINGLE POST HANDLER — FIXED CLEAN VERSION
======================================================
*/
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["message"])) {

    header("Content-Type: application/json");

    $msg = strtolower(trim($_POST["message"]));
    saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "user", $msg);

    /* ------------------ SLASH COMMANDS FIRST ------------------ */
    if (str_starts_with($msg, "/request_shift")) {

        $parts = explode(" ", $msg, 5);

        $request_date  = $parts[1] ?? null;
        $request_type  = $parts[2] ?? null;
        $shift_id      = $parts[3] ?? null;
        $notes         = $parts[4] ?? "";

        if (!$request_date || !$request_type) {
            $reply = "Usage:\n/request_shift YYYY-MM-DD request_type [shift_id] [notes]";
            saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "bot", $reply);
            echo json_encode(["reply" => $reply]);
            exit;
        }

        if ($request_type === "day_off") {
            $shift_id = null;
        }

        require_once __DIR__ . "/api/discord/process_shift_request.php";

        $result = process_shift_request(
            $shiftConn,
            $CURRENT_EMPLOYEE,
            $request_date,
            $request_type,
            $shift_id,
            $notes
        );

        saveChatHistory($shiftConn, $CURRENT_EMPLOYEE, "bot", $result["message"]);
        echo json_encode(["reply" => $result["message"]]);
        exit;
    }

    /* ------------------ SHIFT / SCHEDULE ------------------ */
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
                $reply = "Your shift today ({$s['work_date']}): {$s['shift_details']['shift_name']} {$s['shift_details']['start_time']} - {$s['shift_details']['end_time']}";
            } else {
                $reply = "You have no shift today.";
            }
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

    /* ------------------ LEAVE BALANCE ------------------ */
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

    /* ------------------ ANOMALIES ------------------ */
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

    /* ------------------ FALLBACK ------------------ */
    $reply = "I'm here to help! You can ask me about your shift, attendance, leave balance, anomalies, or use /request_shift.";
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
<link rel="stylesheet" href="/public_html/src/output.css">
<style>
.chat-bubble{max-width:75%;padding:8px 12px;border-radius:12px;font-size:14px;line-height:1.4;word-break:break-word;}
.chat-bot{background:#374151;align-self:flex-start;border-bottom-left-radius:.4rem;}
.chat-user{background:#2563eb;align-self:flex-end;border-bottom-right-radius:.4rem;}
.typing{display:flex;gap:4px;align-items:center;}
.dot{width:6px;height:6px;background:#fff;border-radius:50%;animation:blink 1.4s infinite;}
.dot:nth-child(2){animation-delay:.2s;} 
.dot:nth-child(3){animation-delay:.4s;}
@keyframes blink{0%,80%,100%{opacity:.2;}40%{opacity:1;}}
.fullscreen{width:100vw!important;height:97vh!important;bottom:0!important;right:0!important;border-radius:0!important;
display:flex;flex-direction:column;z-index:9999;background:#1f2937;}
</style>
</head>

<body class="bg-gray-100 min-h-screen">

<!-- Chat Toggle -->
<div class="fixed bottom-6 right-6 flex items-center z-[9999] group md:bottom-6 bottom-24">
  <span class="opacity-0 max-w-0 overflow-hidden whitespace-nowrap bg-[#0e0918] text-white text-base rounded-full 
        px-0 py-2.5 mr-3 shadow-lg transition-all duration-700 ease-in-out
        group-hover:max-w-[160px] group-hover:px-5 group-hover:opacity-100">Chat with us</span>
  <button id="chatbotToggle" class="bg-[#0e0918] rounded-full p-2.5 shadow-lg hover:bg-[#1a1230] transition-colors">
    <img src="/picture/logo2.png" alt="Chatbot" class="w-10 h-10 object-contain">
  </button>
</div>

<!-- Chat Window -->
<div id="chatbotBox" class="fixed bottom-20 right-6 w-96 h-[30rem] bg-gray-800 border border-gray-700 z-[9999]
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
<!-- SHIFT REQUEST FORM (hidden by default) -->
<div id="shiftRequestForm" class="p-3 bg-gray-900 border-t border-gray-700 flex flex-col gap-2 hidden">
    <label class="text-white">Select Date:</label>
    <input type="date" id="requestDate" class="rounded px-2 py-1 text-black">

    <label class="text-white">Request Type:</label>
    <select id="requestType" class="rounded px-2 py-1 text-black">
        <option value="">Loading...</option>
    </select>

    <label class="text-white">Select Shift (optional):</label>
    <select id="shiftId" class="rounded px-2 py-1 text-black">
        <option value="">None</option>
    </select>

    <label class="text-white">Notes (optional):</label>
    <input type="text" id="shiftNotes" placeholder="Enter notes" class="rounded px-2 py-1 text-black">

    <!-- Buttons row -->
    <div class="flex gap-2 mt-2">
        <button id="submitShiftRequest" class="flex-1 bg-green-600 hover:bg-green-700 px-3 py-2 text-white rounded-lg transition-colors">
            Submit Request
        </button>
        <button id="closeShiftForm" class="flex-1 bg-red-600 hover:bg-red-700 px-3 py-2 text-white rounded-lg transition-colors">
            Close Form
        </button>
    </div>
</div>
<!-- Chat Input -->
<div class="p-3 bg-gray-900 border-t border-gray-700 flex gap-2 items-center relative">
    <input id="userInput" type="text" placeholder="Type a message..." class="flex-1 rounded-lg px-3 py-2 text-black text-sm">
    <button id="voiceBtn" class="bg-green-600 px-3 py-2 text-white rounded-lg">🎤</button>
    <button id="sendBtn" class="bg-blue-600 px-3 py-2 text-white rounded-lg">Send</button>

    <!-- Autocomplete Dropdown -->
    <ul id="commandList" class="absolute bottom-full left-0 mb-1 w-full bg-gray-800 text-white rounded-lg overflow-hidden hidden z-10"></ul>
</div>

<script>
const input = document.getElementById('userInput');
const list = document.getElementById('commandList');

// List of Hask commands
const haskCommands = [
 
  '/request_shift'
];

input.addEventListener('input', () => {
    const value = input.value;

    // Only show dropdown if user types "/" 
    if (value.startsWith('/')) {
        // Filter commands that match the input
        const filtered = haskCommands.filter(cmd => cmd.startsWith(value));
        
        // Clear previous list
        list.innerHTML = '';
        
        // If matches exist, show them
        if (filtered.length > 0) {
            filtered.forEach(cmd => {
                const li = document.createElement('li');
                li.textContent = cmd;
                li.className = 'px-3 py-2 cursor-pointer hover:bg-gray-700';
                
                // Click to insert command into input
                li.addEventListener('click', () => {
                    input.value = cmd + ' ';
                    list.style.display = 'none';
                    input.focus();
                });

                list.appendChild(li);
            });
            list.style.display = 'block';
        } else {
            list.style.display = 'none';
        }
    } else {
        list.style.display = 'none';
    }
});

// Optional: hide list when clicking outside
document.addEventListener('click', (e) => {
    if (!input.contains(e.target) && !list.contains(e.target)) {
        list.style.display = 'none';
    }
});
</script>

</div>


<script>
const box = document.getElementById("chatbotBox");
const chatContent = document.getElementById("chatContent");
const shiftForm = document.getElementById("shiftRequestForm");
const userInput = document.getElementById("userInput");
const endpoint = window.location.hostname.includes("localhost")
    ? "/public_html/chatbot2.php"
    : "/chatbot2.php";

// Chat toggle + outside close
const toggleBtn = document.getElementById("chatbotToggle");
const closeBtnX = document.getElementById("closeBtn");

// open / close function
function toggleChat() {
    const isOpen = box.style.opacity == "1";

    if (isOpen) {
        box.style.opacity = 0;
        box.style.scale = 0.95;
        box.style.pointerEvents = "none";
    } else {
        box.style.opacity = 1;
        box.style.scale = 1;
        box.style.pointerEvents = "auto";
        loadChatHistory();
    }
}

// click chatbot button = toggle
toggleBtn.addEventListener("click", (e) => {
    e.stopPropagation();
    toggleChat();
});


// close button
closeBtnX.addEventListener("click", (e) => {
    e.stopPropagation();
    box.style.opacity = 0;
    box.style.scale = 0.95;
    box.style.pointerEvents = "none";
});
// Close chatbot with ESC key
document.addEventListener("keydown", (e) => {
    if (e.key === "Escape") {
        box.style.opacity = 0;
        box.style.scale = 0.95;
        box.style.pointerEvents = "none";
    }
});

// close when clicking outside
document.addEventListener("click", (e) => {
    const isOpen = box.style.opacity == "1";

    if (isOpen && !box.contains(e.target) && !toggleBtn.contains(e.target)) {
        box.style.opacity = 0;
        box.style.scale = 0.95;
        box.style.pointerEvents = "none";
    }
});

// zoom still works
document.getElementById("zoomBtn").onclick = () => box.classList.toggle("fullscreen");

// Voice recognition
const voiceBtn = document.getElementById("voiceBtn");
const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
if (SpeechRecognition) {
    const recognition = new SpeechRecognition();
    recognition.lang = 'en-US';
    recognition.interimResults = false;
    recognition.maxAlternatives = 1;
    voiceBtn.addEventListener("click", () => recognition.start());
    recognition.addEventListener("result", e => userInput.value = e.results[0][0].transcript);
}

// Send message
document.getElementById("sendBtn").onclick = sendMessage;
userInput.addEventListener("keypress", e => { if(e.key==="Enter") sendMessage(); });

async function sendMessage() {
    const msg = userInput.value.trim();
    if(!msg) return;
    chatContent.innerHTML += `<div class="chat-bubble chat-user">${msg}</div>`;
    chatContent.scrollTop = chatContent.scrollHeight;

    if(msg.toLowerCase().startsWith("/request_shift")){
        shiftForm.classList.remove("hidden");
        await loadRequestTypes();
        await loadShifts();
    }

    const typing = document.createElement("div");
    typing.className = "chat-bubble chat-bot typing";
    typing.innerHTML = `<div class="dot"></div><div class="dot"></div><div class="dot"></div>`;
    chatContent.appendChild(typing);

    const res = await fetch(endpoint, {
        method:"POST",
        headers:{"Content-Type":"application/x-www-form-urlencoded"},
        body:"message="+encodeURIComponent(msg),
        credentials:"same-origin"
    });
    const data = await res.json();
    typing.remove();
    chatContent.innerHTML += `<div class="chat-bubble chat-bot">${data.reply}</div>`;
    chatContent.scrollTop = chatContent.scrollHeight;
    userInput.value = "";
}

// Load chat history
async function loadChatHistory() {
    const res = await fetch("/public_html/get_chat_history.php");
    const history = await res.json();
    chatContent.innerHTML = "";
    history.forEach(msg => {
        const div = document.createElement("div");
        div.className = msg.sender==="user"?"chat-bubble chat-user":"chat-bubble chat-bot";
        div.textContent = msg.message;
        chatContent.appendChild(div);
    });
    chatContent.scrollTop = chatContent.scrollHeight;
}

// Base URL
function getBaseUrl() {
    if (location.hostname === "localhost") {
        return "http://localhost/public_html/shift";
    }
    return `${window.location.origin}/shift`;
}

// Load request types
async function loadRequestTypes() {
    const select = document.getElementById("requestType");
    try {
        const res = await fetch(`${getBaseUrl()}/get_request_types.php`, { credentials: "include" });
        if(!res.ok) throw new Error(`HTTP ${res.status}`);
        const types = await res.json();
        select.innerHTML = '<option value="">Select Request Type</option>';
        types.forEach(t => {
            const opt = document.createElement("option");
            opt.value = t.type_name;
            opt.textContent = t.type_name.replace("_"," ");
            select.appendChild(opt);
        });
    } catch {
        select.innerHTML = '<option value="">Failed to load</option>';
    }
}

// Load shifts
async function loadShifts() {
    const select = document.getElementById("shiftId");
    try {
        const res = await fetch(`${getBaseUrl()}/get_shifts.php`, { credentials: "include" });
        if(!res.ok) throw new Error(`HTTP ${res.status}`);
        const shifts = await res.json();
        select.innerHTML = '<option value="">None</option>';
        shifts.forEach(s => {
            const opt = document.createElement("option");
            opt.value = s.shift_id;
            opt.textContent = `${s.shift_code} - ${s.name} (${s.start_time} - ${s.end_time})`;
            select.appendChild(opt);
        });
    } catch {
        select.innerHTML = '<option value="">Failed to load</option>';
    }
}

// Close button always works
const closeBtn = document.getElementById('closeShiftForm');
closeBtn.addEventListener('click', () => {
    shiftForm.classList.add('hidden');
});

// Submit shift request — append messages immediately, then hide form
document.getElementById("submitShiftRequest").addEventListener("click", async () => {
    const date = document.getElementById("requestDate").value;
    const type = document.getElementById("requestType").value;
    const shift = document.getElementById("shiftId").value;
    const notes = document.getElementById("shiftNotes").value;

    if (!date || !type) {
        alert("Please select date and request type.");
        return;
    }

    const message = `/request_shift ${date} ${type} ${shift} ${notes}`;

    // Append user message immediately
    chatContent.innerHTML += `<div class="chat-bubble chat-user">${message}</div>`;
    chatContent.scrollTop = chatContent.scrollHeight;

    // Send to backend
    const res = await fetch(endpoint, {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: "message=" + encodeURIComponent(message),
        credentials: "same-origin"
    });

    const data = await res.json();

    // Append bot reply immediately
    chatContent.innerHTML += `<div class="chat-bubble chat-bot">${data.reply}</div>`;
    chatContent.scrollTop = chatContent.scrollHeight;

    // Hide the form after submission
    shiftForm.classList.add('hidden');
});
</script>



</body>
</html>
