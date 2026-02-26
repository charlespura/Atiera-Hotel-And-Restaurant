<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$userId = $_SESSION['user_id'] ?? null;
$employeeId = $_SESSION['employee_id'] ?? null;
$helpPath = (isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] === 'localhost')
    ? "/public_html/include/systemHelp.php"
    : "/include/systemHelp.php";

if (!$userId || !$employeeId) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        header('Content-Type: application/json');
        echo json_encode(["reply" => "You must be logged in to use the chatbot."]);
        exit;
    }
    die("No employee is currently logged in.");
}
?>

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
.typing{display:flex;gap:4px;align-items:center;padding:12px 16px;}
.dot{width:8px;height:8px;background:#9ca3af;border-radius:50%;animation:wave 1.1s infinite ease-in-out;}
.dot:nth-child(2){animation-delay:0.2s;}
.dot:nth-child(3){animation-delay:0.4s;}
@keyframes wave{0%,60%,100%{transform:initial;}30%{transform:translateY(-8px);background:#d1d5db;}}
.fullscreen{width:100vw!important;height:97vh!important;bottom:0!important;right:0!important;border-radius:0!important;
display:flex;flex-direction:column;z-index:9999;background:#1f2937;}

/* Custom loading spinner */
.loading-spinner {
    display: inline-block;
    width: 20px;
    height: 20px;
    border: 3px solid rgba(255,255,255,.3);
    border-radius: 50%;
    border-top-color: #fff;
    animation: spin 1s ease-in-out infinite;
    margin-right: 8px;
}
@keyframes spin {
    to { transform: rotate(360deg); }
}
.loading-text {
    display: flex;
    align-items: center;
    color: #9ca3af;
}

/* Disabled state for buttons */
button:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}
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
      <a href="<?php echo $helpPath; ?>" class="bg-gray-700 p-2 rounded-full" title="Help" target="_blank" rel="noopener noreferrer">?</a>
      <button id="zoomBtn" class="bg-gray-700 p-2 rounded-full">⛶</button>
      <button id="closeBtn" class="bg-gray-700 p-2 rounded-full">✖</button>
    </div>
  </div>

  <!-- Chat Content -->
  <div id="chatContent" class="p-4 text-white flex flex-col gap-2 overflow-y-auto flex-1"></div>
  
<!-- SHIFT REQUEST FORM (hidden by default) -->
<div id="shiftRequestForm" class="p-3 bg-gray-900 border-t border-gray-700 flex flex-col gap-2 hidden">
    <label class="text-white">Select Date:</label>
    <input type="text" id="requestDate" placeholder="mm/dd/yyyy" class="rounded px-2 py-1 text-white">

    <label class="text-white">Request Type:</label>
    <select id="requestType" class="rounded px-2 py-1 text-white">
        <option value="">Select Request Type</option>
    </select>

    <label class="text-white">Select Shift (optional):</label>
    <select id="shiftId" class="rounded px-2 py-1 text-white">
        <option value="">None</option>
    </select>

    <label class="text-white">Notes (optional):</label>
    <input type="text" id="shiftNotes" placeholder="Enter notes" class="rounded px-2 py-1 text-white">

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
    <input id="userInput" type="text" placeholder="Type a message..." class="flex-1 rounded-lg px-3 py-2 text-white text-sm">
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
const sendBtn = document.getElementById("sendBtn");
const voiceBtn = document.getElementById("voiceBtn");
const userId = "<?php echo htmlspecialchars($userId, ENT_QUOTES); ?>";
const apiBase = window.location.hostname.includes("localhost")
    ? "/public_html/api/chatbotApi.php"
    : "/api/chatbotApi.php";
const apiUrl = `${apiBase}?user_id=${encodeURIComponent(userId)}`;

// Minimum loading time in milliseconds (adjust this value to control how long the loading indicator shows)
const MIN_LOADING_TIME = 800; // 800ms = 0.8 seconds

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
sendBtn.onclick = sendMessage;
userInput.addEventListener("keypress", e => { if(e.key==="Enter") sendMessage(); });

// Function to show loading indicator
function showLoadingIndicator() {
    const loadingDiv = document.createElement("div");
    loadingDiv.id = "loadingIndicator";
    loadingDiv.className = "chat-bubble chat-bot loading-text";
    loadingDiv.innerHTML = '<span class="loading-spinner"></span> Thinking...';
    chatContent.appendChild(loadingDiv);
    chatContent.scrollTop = chatContent.scrollHeight;
    return Date.now(); // Return start time
}

// Function to remove loading indicator with minimum display time
async function removeLoadingIndicator(startTime) {
    const loadingIndicator = document.getElementById("loadingIndicator");
    if (!loadingIndicator) return;
    
    const elapsedTime = Date.now() - startTime;
    const remainingTime = MIN_LOADING_TIME - elapsedTime;
    
    // If minimum time hasn't passed yet, wait
    if (remainingTime > 0) {
        await new Promise(resolve => setTimeout(resolve, remainingTime));
    }
    
    // Check if loading indicator still exists (in case it was removed by another call)
    const currentIndicator = document.getElementById("loadingIndicator");
    if (currentIndicator) {
        currentIndicator.remove();
    }
}

// Function to disable inputs
function disableInputs(disabled = true) {
    userInput.disabled = disabled;
    sendBtn.disabled = disabled;
    voiceBtn.disabled = disabled;
    
    if (disabled) {
        userInput.classList.add('opacity-50');
        sendBtn.classList.add('opacity-50');
        voiceBtn.classList.add('opacity-50');
    } else {
        userInput.classList.remove('opacity-50');
        sendBtn.classList.remove('opacity-50');
        voiceBtn.classList.remove('opacity-50');
        userInput.focus();
    }
}

async function sendMessage() {
    const msg = userInput.value.trim();
    if(!msg) return;
    
    // Disable inputs while processing
    disableInputs(true);
    
    // Add user message
    chatContent.innerHTML += `<div class="chat-bubble chat-user"></div>`;
    chatContent.lastElementChild.textContent = msg;
    chatContent.scrollTop = chatContent.scrollHeight;
    saveHistory("user", msg);

    if(msg.toLowerCase().startsWith("/request_shift")){
        shiftForm.classList.remove("hidden");
        await loadRequestTypes();
        await loadShifts();
    }

    // Show loading indicator and get start time
    const loadingStartTime = showLoadingIndicator();

    try {
        const res = await fetch(apiUrl, {
            method:"POST",
            headers:{"Content-Type":"application/x-www-form-urlencoded"},
            body:"message="+encodeURIComponent(msg)+"&action=chatbot",
            credentials:"same-origin"
        });
        
        const data = await res.json();
        const reply = getReplyText(data);
        
        // Wait for minimum loading time before removing indicator and showing response
        await removeLoadingIndicator(loadingStartTime);
        
        const botDiv = document.createElement("div");
        botDiv.className = "chat-bubble chat-bot";
        botDiv.innerHTML = linkify(reply);
        chatContent.appendChild(botDiv);
        saveHistory("bot", reply);
    } catch (err) {
        // Wait for minimum loading time before removing indicator and showing error
        await removeLoadingIndicator(loadingStartTime);
        
        const botDiv = document.createElement("div");
        botDiv.className = "chat-bubble chat-bot";
        botDiv.innerHTML = linkify(`Sorry, something went wrong: ${err.message}`);
        chatContent.appendChild(botDiv);
        saveHistory("bot", `Sorry, something went wrong: ${err.message}`);
    } finally {
        // Re-enable inputs
        disableInputs(false);
    }

    chatContent.scrollTop = chatContent.scrollHeight;
    userInput.value = "";
}

function getReplyText(data) {
    if (!data) return "No response";
    if (data.reply) return data.reply;
    if (data.answer) return data.answer;
    if (data.message) return data.message;
    if (data.error) {
        if (typeof data.error === "string") return `Error: ${data.error}`;
        if (data.error.message) return `Error: ${data.error.message}`;
        return `Error: ${JSON.stringify(data.error)}`;
    }
    return JSON.stringify(data);
}

function linkify(text) {
    const escaped = text
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;");
    return escaped.replace(/(https?:\/\/[^\s]+)/g, '<a href="$1" target="_blank" rel="noopener noreferrer" class="underline text-blue-300">$1</a>');
}

function saveHistory(sender, message) {
    fetch("/public_html/save_chat_history.php", {
        method: "POST",
        headers: {"Content-Type": "application/x-www-form-urlencoded"},
        body: "sender=" + encodeURIComponent(sender) + "&message=" + encodeURIComponent(message),
        credentials: "same-origin"
    }).catch(() => {});
}

// Load chat history
async function loadChatHistory() {
    const res = await fetch("/public_html/get_chat_history.php");
    const history = await res.json();
    chatContent.innerHTML = "";
    history.forEach(msg => {
        const div = document.createElement("div");
        div.className = msg.sender==="user"?"chat-bubble chat-user":"chat-bubble chat-bot";
        div.innerHTML = msg.sender==="user" ? msg.message : linkify(msg.message);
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

    // Disable inputs while processing
    disableInputs(true);

    const message = `/request_shift ${date} ${type} ${shift} ${notes}`;

    // Append user message immediately
    chatContent.innerHTML += `<div class="chat-bubble chat-user"></div>`;
    chatContent.lastElementChild.textContent = message;
    chatContent.scrollTop = chatContent.scrollHeight;
    saveHistory("user", message);

    // Show loading indicator and get start time
    const loadingStartTime = showLoadingIndicator();

    // Send to backend
    const res = await fetch(apiUrl, {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: "message=" + encodeURIComponent(message) + "&action=chatbot",
        credentials: "same-origin"
    });

    const data = await res.json();

    // Wait for minimum loading time before removing indicator and showing response
    await removeLoadingIndicator(loadingStartTime);

    // Append bot reply immediately
    const botDiv = document.createElement("div");
    botDiv.className = "chat-bubble chat-bot";
    const botReply = getReplyText(data);
    botDiv.textContent = botReply;
    chatContent.appendChild(botDiv);
    chatContent.scrollTop = chatContent.scrollHeight;
    saveHistory("bot", botReply);

    // Hide the form after submission
    shiftForm.classList.add('hidden');
    
    // Re-enable inputs
    disableInputs(false);
});
</script>

</body>
</html>