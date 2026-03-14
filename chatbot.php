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

<?php include __DIR__ . '/include/theme-sync.php'; ?>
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

/* Wake word indicator - positioned above chat toggle */
.wake-word-indicator {
    position: fixed;
    bottom: 160px; /* Higher position above the chat toggle */
    right: 30px;
    background: #0e0918;
    color: white;
    padding: 10px 20px;
    border-radius: 50px;
    font-size: 14px;
    z-index: 10000;
    box-shadow: 0 4px 15px rgba(0,0,0,0.3);
    border: 1px solid #4f46e5;
    transform: translateY(20px);
    opacity: 0;
    transition: all 0.3s ease;
    pointer-events: none;
    white-space: nowrap;
}

/* Mobile adjustment */
@media (max-width: 768px) {
    .wake-word-indicator {
        bottom: 190px; /* Even higher on mobile to avoid chat toggle and settings */
        right: 20px;
        font-size: 12px;
        padding: 8px 16px;
        white-space: normal;
        max-width: 200px;
        text-align: center;
    }
}

.wake-word-indicator.show {
    transform: translateY(0);
    opacity: 1;
}
.wake-word-indicator.listening {
    background: #059669;
    animation: pulse-green 1.5s infinite;
}
.wake-word-indicator.error {
    background: #dc2626;
}
@keyframes pulse-green {
    0% { box-shadow: 0 0 0 0 rgba(5, 150, 105, 0.7); }
    70% { box-shadow: 0 0 0 10px rgba(5, 150, 105, 0); }
    100% { box-shadow: 0 0 0 0 rgba(5, 150, 105, 0); }
}

/* Voice wave animation for mic button */
.voice-active {
    animation: pulse-red 1.5s infinite;
    background-color: #dc2626 !important;
}
@keyframes pulse-red {
    0% { transform: scale(1); background-color: #dc2626; }
    50% { transform: scale(1.1); background-color: #ef4444; }
    100% { transform: scale(1); background-color: #dc2626; }
}

/* Wake word settings panel */
.wake-settings {
    position: absolute;
    bottom: 100%;
    right: 0;
    background: #1f2937;
    border: 1px solid #374151;
    border-radius: 8px;
    padding: 10px;
    margin-bottom: 10px;
    display: none;
    z-index: 10001; /* Higher than indicator */
    min-width: 200px;
}
.wake-settings.show {
    display: block;
}

/* Mobile adjustment for settings */
@media (max-width: 768px) {
    .wake-settings {
        right: -10px;
        min-width: 180px;
    }
}

/* Chat box base styles */
#chatbotBox {
    transition: opacity 0.3s, scale 0.3s;
}

/* Listening animation for input */
@keyframes listening-pulse {
    0% { box-shadow: 0 0 0 0 rgba(37, 99, 235, 0.7); }
    70% { box-shadow: 0 0 0 10px rgba(37, 99, 235, 0); }
    100% { box-shadow: 0 0 0 0 rgba(37, 99, 235, 0); }
}
.input-listening {
    animation: listening-pulse 1.5s infinite;
    border-color: #2563eb !important;
}

/* Chat toggle container */
.chat-toggle-container {
    position: fixed;
    bottom: 24px;
    right: 24px;
    z-index: 9999;
    display: flex;
    align-items: center;
}

@media (max-width: 768px) {
    .chat-toggle-container {
        bottom: 20px;
        right: 20px;
    }
}

/* Hover text */
.hover-text {
    opacity: 0;
    max-width: 0;
    overflow: hidden;
    white-space: nowrap;
    background: #0e0918;
    color: white;
    font-size: 1rem;
    border-radius: 9999px;
    padding: 0.625rem 0;
    margin-right: 0.75rem;
    box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
    transition: all 0.7s ease-in-out;
}

.group:hover .hover-text {
    max-width: 160px;
    padding: 0.625rem 1.25rem;
    opacity: 1;
}
</style>
</head>

<body class="bg-gray-100 min-h-screen">

<!-- Wake Word Indicator - Positioned above chat toggle -->
<div id="wakeWordIndicator" class="wake-word-indicator">
    🎤 Listening for "Hey Chatbot"...
</div>

<!-- Chat Toggle -->
<div class="fixed bottom-6 right-6 flex items-center z-[9999] group md:bottom-6 bottom-24">
  <span class="opacity-0 max-w-0 overflow-hidden whitespace-nowrap bg-[#0e0918] text-white text-base rounded-full 
        px-0 py-2.5 mr-3 shadow-lg transition-all duration-700 ease-in-out
        group-hover:max-w-[160px] group-hover:px-5 group-hover:opacity-100">Chat with us</span>
  <button id="chatbotToggle" class="bg-[#0e0918] rounded-full p-2.5 shadow-lg hover:bg-[#1a1230] transition-colors relative">
    <img src="/picture/logo2.png" alt="Chatbot" class="w-10 h-10 object-contain">
    
    <!-- Wake word settings button (gear icon) -->
    <button id="wakeSettingsBtn" class="absolute -top-1 -right-1 bg-gray-700 rounded-full w-5 h-5 flex items-center justify-center text-xs hover:bg-gray-600" title="Voice settings">⚙️</button>
  </button>
  
  <!-- Wake word settings panel -->
  <div id="wakeSettingsPanel" class="wake-settings">
    <div class="text-white text-sm mb-2">Voice Settings</div>
   <label class="flex items-center gap-2 text-white text-sm mb-2">
  <input type="checkbox" id="wakeWordEnabled" class="rounded">
  <span>Enable "Hey Chatbot"</span>
</label>
    <div class="text-xs text-gray-400 mb-2">Wake word: "Hey Chatbot"</div>
    <button id="testWakeWord" class="w-full bg-blue-600 text-white text-xs py-1 rounded hover:bg-blue-700 mb-1">
      Test Microphone
    </button>
    <div id="micTestResult" class="text-xs text-gray-400 mt-1"></div>
  </div>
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
    <input id="userInput" type="text" placeholder="Type a message or say 'Hey Chatbot'..." class="flex-1 rounded-lg px-3 py-2 text-white text-sm">
    <button id="voiceBtn" class="bg-green-600 px-3 py-2 text-white rounded-lg hover:bg-green-700 transition-colors relative" title="Click to talk">
        🎤
        <span class="absolute -top-1 -right-1 w-2 h-2 bg-green-400 rounded-full" id="voiceActiveDot"></span>
    </button>
    <button id="sendBtn" class="bg-blue-600 px-3 py-2 text-white rounded-lg">Send</button>

    <!-- Autocomplete Dropdown -->
    <ul id="commandList" class="absolute bottom-full left-0 mb-1 w-full bg-gray-800 text-white rounded-lg overflow-hidden hidden z-10"></ul>
</div>

</div>

<script>
// DOM Elements
const box = document.getElementById("chatbotBox");
const chatContent = document.getElementById("chatContent");
const shiftForm = document.getElementById("shiftRequestForm");
const userInput = document.getElementById("userInput");
const sendBtn = document.getElementById("sendBtn");
const voiceBtn = document.getElementById("voiceBtn");
const voiceActiveDot = document.getElementById("voiceActiveDot");
const wakeWordIndicator = document.getElementById("wakeWordIndicator");
const wakeSettingsBtn = document.getElementById("wakeSettingsBtn");
const wakeSettingsPanel = document.getElementById("wakeSettingsPanel");
const wakeWordEnabled = document.getElementById("wakeWordEnabled");
const testWakeWord = document.getElementById("testWakeWord");
const micTestResult = document.getElementById("micTestResult");
const toggleBtn = document.getElementById("chatbotToggle");
const closeBtnX = document.getElementById("closeBtn");

// User and API info
const userId = "<?php echo htmlspecialchars($userId, ENT_QUOTES); ?>";
const apiBase = window.location.hostname.includes("localhost")
    ? "/public_html/api/chatbotApi.php"
    : "/api/chatbotApi.php";
const apiUrl = `${apiBase}?user_id=${encodeURIComponent(userId)}`;

// Constants
const MIN_LOADING_TIME = 800;

// Voice recognition variables
let wakeWordRecognition = null;
let isWakeWordListening = false;
let wakeWordRestartTimeout = null;
let manualVoiceActive = false;
let manualRecognition = null;
let pauseWakeWord = false;

// ==================== PERSISTENCE ====================

// Load saved wake word setting
function loadWakeWordSetting() {
    const savedSetting = localStorage.getItem('wakeWordEnabled');
    if (savedSetting !== null) {
        wakeWordEnabled.checked = savedSetting === 'true';
    } else {
        // Default to disabled
        wakeWordEnabled.checked = false;
    }
}

// Save wake word setting
function saveWakeWordSetting() {
    localStorage.setItem('wakeWordEnabled', wakeWordEnabled.checked);
}

// ==================== WAKE WORD DETECTION ====================

// Initialize wake word detection
function initWakeWordDetection() {
    const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    
    if (!SpeechRecognition) {
        console.log("Speech recognition not supported");
        showWakeWordMessage("❌ Voice control not supported", 3000);
        return false;
    }
    
    try {
        wakeWordRecognition = new SpeechRecognition();
        wakeWordRecognition.lang = 'en-US';
        wakeWordRecognition.interimResults = true;
        wakeWordRecognition.continuous = true;
        wakeWordRecognition.maxAlternatives = 5;
        
        // Handle results
        wakeWordRecognition.addEventListener('result', handleWakeWordResult);
        wakeWordRecognition.addEventListener('end', handleWakeWordEnd);
        wakeWordRecognition.addEventListener('error', handleWakeWordError);
        wakeWordRecognition.addEventListener('speechstart', () => {
            console.log("Speech detected");
        });
        
        return true;
    } catch (e) {
        console.log("Error initializing wake word:", e);
        return false;
    }
}

// Handle wake word detection results
function handleWakeWordResult(e) {
    if (!wakeWordEnabled.checked || pauseWakeWord) return;
    
    // Get the transcript from all results
    let fullTranscript = '';
    for (let i = 0; i < e.results.length; i++) {
        if (e.results[i].isFinal) {
            fullTranscript += ' ' + e.results[i][0].transcript;
        }
    }
    
    if (!fullTranscript) return;
    
    const transcript = fullTranscript.toLowerCase().trim();
    console.log("Heard:", transcript);
    
    // Only show heard messages when chat is closed
    if (!isChatOpen() && Math.random() < 0.3) {
        wakeWordIndicator.innerHTML = `🎤 Heard: "${transcript.substring(0, 30)}..."`;
        wakeWordIndicator.classList.add("show");
    }
    
    // Wake word variations to detect
    const wakeWords = [
        'hey chatbot',
        'hey chat bot',
        'hey chatboat',
        'hey chat both',
        'chatbot',
        'chat bot',
        'hey atiera',
        'hey atera',
        'hey atira',
        'atie ra',
        'atiera'
    ];
    
    // Check if any wake word is in the transcript
    const foundWakeWord = wakeWords.some(word => transcript.includes(word));
    
    if (foundWakeWord && !isChatOpen()) {
        console.log("✅ WAKE WORD DETECTED!");
        
        // Force open chat
        forceOpenChat();
        
        // Show success message
        wakeWordIndicator.innerHTML = "✅ Chat opened! Listening...";
        wakeWordIndicator.classList.add("listening");
        wakeWordIndicator.classList.add("show");
        
        // Flash the chat button
        toggleBtn.style.transform = "scale(1.2)";
        setTimeout(() => toggleBtn.style.transform = "scale(1)", 300);
        
        // Pause wake word detection temporarily
        pauseWakeWordDetection();
        
        // IMPORTANT: Start voice input immediately after chat opens
        setTimeout(() => {
            if (isChatOpen()) {
                console.log("Starting voice input automatically...");
                startManualVoice();
            }
        }, 800);
        
        // Hide indicator after chat opens
        setTimeout(() => {
            updateWakeWordVisibility();
        }, 1000);
    }
}

// Handle wake word recognition end
function handleWakeWordEnd() {
    console.log("Wake word recognition ended");
    if (isWakeWordListening && wakeWordEnabled.checked && !pauseWakeWord) {
        clearTimeout(wakeWordRestartTimeout);
        wakeWordRestartTimeout = setTimeout(() => {
            if (isWakeWordListening && wakeWordEnabled.checked && !pauseWakeWord) {
                try {
                    wakeWordRecognition.start();
                    console.log("Wake word detection restarted");
                } catch (e) {
                    console.log("Error restarting:", e);
                }
            }
        }, 100);
    }
}

// Handle wake word errors
function handleWakeWordError(e) {
    console.log("Wake word error:", e.error);
    
    if (e.error === 'not-allowed') {
        showWakeWordMessage("❌ Microphone access denied", 3000);
        stopWakeWordDetection();
    } else if (e.error === 'no-speech') {
        // No speech - normal, keep waiting
        if (!pauseWakeWord && !isChatOpen() && wakeWordEnabled.checked) {
            wakeWordIndicator.innerHTML = '🎤 Waiting for "Hey Chatbot"...';
            wakeWordIndicator.classList.add("show");
        }
    } else if (e.error === 'aborted') {
        // Ignore aborted errors - this happens when manual voice starts
        console.log("Wake word aborted (normal when manual voice starts)");
    } else {
        showWakeWordMessage(`❌ Error: ${e.error}`, 3000);
    }
}

// Pause wake word detection temporarily
function pauseWakeWordDetection() {
    pauseWakeWord = true;
    
    // Stop wake word recognition
    if (wakeWordRecognition && isWakeWordListening) {
        try {
            wakeWordRecognition.stop();
        } catch (e) {}
    }
    
    // Resume after 5 seconds
    setTimeout(() => {
        pauseWakeWord = false;
        updateWakeWordVisibility();
        if (wakeWordEnabled.checked && !isChatOpen()) {
            startWakeWordDetection();
        }
    }, 5000);
}

// Start wake word detection
function startWakeWordDetection() {
    console.log("Starting wake word detection...");
    
    if (!wakeWordEnabled.checked) {
        console.log("Wake word is disabled, not starting");
        return false;
    }
    
    if (pauseWakeWord) {
        console.log("Wake word paused, skipping start");
        return false;
    }
    
    if (!wakeWordRecognition) {
        if (!initWakeWordDetection()) {
            console.log("Failed to initialize");
            return false;
        }
    }
    
    if (!isWakeWordListening) {
        try {
            wakeWordRecognition.start();
            isWakeWordListening = true;
            
            // Only show indicator when chat is closed AND settings panel is closed
            if (!isChatOpen() && !wakeSettingsPanel.classList.contains('show')) {
                wakeWordIndicator.innerHTML = '🎤 Listening for "Hey Chatbot"...';
                wakeWordIndicator.classList.add("show");
                wakeWordIndicator.classList.remove("listening", "error");
            }
            
            console.log("✅ Wake word detection started");
            return true;
        } catch (e) {
            console.log("Error starting:", e);
            if (e.message.includes('already started')) {
                isWakeWordListening = true;
                return true;
            }
            return false;
        }
    }
    return false;
}

// Stop wake word detection (improved version)
function stopWakeWordDetection() {
    console.log("Stopping wake word detection...");
    
    if (wakeWordRecognition) {
        try {
            // Remove event listeners temporarily to prevent auto-restart
            wakeWordRecognition.removeEventListener('end', handleWakeWordEnd);
            wakeWordRecognition.stop();
        } catch (e) {
            console.log("Error stopping:", e);
        }
    }
    
    isWakeWordListening = false;
    clearTimeout(wakeWordRestartTimeout);
    
    // Hide indicator
    wakeWordIndicator.classList.remove("show", "listening", "error");
    
    // Re-attach event listener for future use
    if (wakeWordRecognition) {
        setTimeout(() => {
            wakeWordRecognition.addEventListener('end', handleWakeWordEnd);
        }, 100);
    }
}

// Update wake word visibility based on chat state and settings panel
function updateWakeWordVisibility() {
    if (isChatOpen() || manualVoiceActive || wakeSettingsPanel.classList.contains('show')) {
        // Hide indicator when chat is open, manual voice is active, or settings panel is open
        wakeWordIndicator.classList.remove("show");
    } else {
        // Show indicator when chat is closed, wake word is enabled and listening, and settings panel is closed
        if (wakeWordEnabled.checked && isWakeWordListening && !pauseWakeWord && !wakeSettingsPanel.classList.contains('show')) {
            wakeWordIndicator.innerHTML = '🎤 Listening for "Hey Chatbot"...';
            wakeWordIndicator.classList.add("show");
            wakeWordIndicator.classList.remove("listening", "error");
        } else if (wakeWordEnabled.checked && !isWakeWordListening && !pauseWakeWord) {
            // If it should be listening but isn't, try to restart
            startWakeWordDetection();
        } else if (!wakeWordEnabled.checked) {
            // If disabled, make sure indicator is hidden
            wakeWordIndicator.classList.remove("show");
        }
    }
}

// ==================== MANUAL VOICE RECOGNITION ====================

// Initialize manual voice recognition
function initManualVoice() {
    const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    if (!SpeechRecognition) return false;
    
    manualRecognition = new SpeechRecognition();
    manualRecognition.lang = 'en-US';
    manualRecognition.interimResults = true;
    manualRecognition.continuous = false;
    manualRecognition.maxAlternatives = 3;
    
    manualRecognition.addEventListener('result', (e) => {
        let transcript = '';
        for (let i = 0; i < e.results.length; i++) {
            if (e.results[i].isFinal) {
                transcript += e.results[i][0].transcript;
            }
        }
        
        if (transcript) {
            userInput.value = transcript;
            userInput.classList.add('input-listening');
            
            // Auto-send after a short delay
            if (e.results[0].isFinal) {
                setTimeout(() => {
                    stopManualVoice();
                    sendMessage();
                }, 800);
            }
        }
    });
    
    manualRecognition.addEventListener('end', () => {
        stopManualVoice();
    });
    
    manualRecognition.addEventListener('error', (e) => {
        console.log("Manual voice error:", e);
        stopManualVoice();
    });
    
    return true;
}

// Start manual voice input
function startManualVoice() {
    if (!manualRecognition) {
        if (!initManualVoice()) {
            alert("Voice input not supported");
            return;
        }
    }
    
    try {
        // Stop wake word detection temporarily
        if (isWakeWordListening) {
            stopWakeWordDetection();
        }
        
        manualRecognition.start();
        manualVoiceActive = true;
        voiceBtn.classList.add('voice-active');
        voiceActiveDot.classList.add('bg-red-500', 'animate-pulse');
        voiceActiveDot.classList.remove('bg-green-400');
        userInput.placeholder = "Listening... Speak now";
        userInput.classList.add('input-listening');
        
        // Hide wake word indicator
        updateWakeWordVisibility();
        
        console.log("Manual voice started");
    } catch (e) {
        console.log("Error starting manual voice:", e);
        stopManualVoice();
    }
}

// Stop manual voice input
function stopManualVoice() {
    if (manualRecognition && manualVoiceActive) {
        try {
            manualRecognition.stop();
        } catch (e) {}
    }
    manualVoiceActive = false;
    voiceBtn.classList.remove('voice-active');
    voiceActiveDot.classList.remove('bg-red-500', 'animate-pulse');
    voiceActiveDot.classList.add('bg-green-400');
    userInput.placeholder = "Type a message or say 'Hey Chatbot'...";
    userInput.classList.remove('input-listening');
    
    // Update wake word visibility
    updateWakeWordVisibility();
    
    // Restart wake word detection if enabled and chat is closed
    if (wakeWordEnabled.checked && !isChatOpen() && !pauseWakeWord) {
        setTimeout(() => {
            startWakeWordDetection();
        }, 500);
    }
}

// ==================== CHAT FUNCTIONS ====================

// Check if chat is open
function isChatOpen() {
    return box.style.opacity === "1" || box.style.opacity === 1;
}

// Force open chat
function forceOpenChat() {
    console.log("Opening chat...");
    
    // Direct style manipulation
    box.style.opacity = "1";
    box.style.scale = "1";
    box.style.pointerEvents = "auto";
    box.style.visibility = "visible";
    box.style.display = "flex";
    
    // Hide wake word indicator
    updateWakeWordVisibility();
    
    // Load chat history
    loadChatHistory();
    
    // Focus input
    setTimeout(() => {
        userInput.focus();
    }, 300);
}

// Toggle chat
function toggleChat() {
    if (isChatOpen()) {
        closeChat();
    } else {
        forceOpenChat();
    }
}

// Close chat
function closeChat() {
    box.style.opacity = "0";
    box.style.scale = "0.95";
    box.style.pointerEvents = "none";
    stopManualVoice();
    
    // Show wake word indicator again after closing
    setTimeout(() => {
        updateWakeWordVisibility();
    }, 300);
    
    // Restart wake word detection
    if (wakeWordEnabled.checked && !pauseWakeWord) {
        setTimeout(() => {
            startWakeWordDetection();
        }, 500);
    }
}

// Open chat (alias for forceOpenChat)
function openChat() {
    forceOpenChat();
}

// ==================== UI HELPER FUNCTIONS ====================

// Show wake word message
function showWakeWordMessage(message, duration = null) {
    wakeWordIndicator.innerHTML = message;
    wakeWordIndicator.classList.add("show");
    
    if (duration) {
        setTimeout(() => {
            if (!wakeWordEnabled.checked) {
                wakeWordIndicator.classList.remove("show");
            }
        }, duration);
    }
}

// ==================== COMMAND AUTOCOMPLETE ====================

const input = document.getElementById('userInput');
const list = document.getElementById('commandList');
const haskCommands = ['/request_shift'];

input.addEventListener('input', () => {
    const value = input.value;
    
    if (value.startsWith('/')) {
        const filtered = haskCommands.filter(cmd => cmd.startsWith(value));
        
        list.innerHTML = '';
        
        if (filtered.length > 0) {
            filtered.forEach(cmd => {
                const li = document.createElement('li');
                li.textContent = cmd;
                li.className = 'px-3 py-2 cursor-pointer hover:bg-gray-700';
                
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

document.addEventListener('click', (e) => {
    if (!input.contains(e.target) && !list.contains(e.target)) {
        list.style.display = 'none';
    }
});

// ==================== EVENT LISTENERS ====================

// Toggle chat button
toggleBtn.addEventListener("click", (e) => {
    e.stopPropagation();
    toggleChat();
});

// Close button
closeBtnX.addEventListener("click", (e) => {
    e.stopPropagation();
    closeChat();
});

// ESC key
document.addEventListener("keydown", (e) => {
    if (e.key === "Escape" && isChatOpen()) {
        closeChat();
    }
});

// Click outside
document.addEventListener("click", (e) => {
    if (isChatOpen() && !box.contains(e.target) && !toggleBtn.contains(e.target) && !wakeSettingsBtn.contains(e.target) && !wakeSettingsPanel.contains(e.target)) {
        closeChat();
        updateWakeWordVisibility();
    }
});

// Zoom button
document.getElementById("zoomBtn").onclick = () => {
    box.classList.toggle("fullscreen");
    updateWakeWordVisibility();
};

// Voice button
voiceBtn.addEventListener('click', (e) => {
    e.stopPropagation();
    
    if (manualVoiceActive) {
        stopManualVoice();
    } else {
        if (!isChatOpen()) {
            openChat();
        }
        startManualVoice();
    }
});

// Settings panel
wakeSettingsBtn.addEventListener('click', (e) => {
    e.stopPropagation();
    wakeSettingsPanel.classList.toggle('show');
    // Hide wake word indicator when settings panel opens
    updateWakeWordVisibility();
});

document.addEventListener('click', (e) => {
    if (!wakeSettingsBtn.contains(e.target) && !wakeSettingsPanel.contains(e.target)) {
        wakeSettingsPanel.classList.remove('show');
        // Show wake word indicator again when settings panel closes
        updateWakeWordVisibility();
    }
});

// Enable/disable wake word
wakeWordEnabled.addEventListener('change', (e) => {
    saveWakeWordSetting(); // Save the setting
    
    if (e.target.checked) {
        // When enabling, request permission and start
        navigator.mediaDevices.getUserMedia({ audio: true })
            .then(stream => {
                stream.getTracks().forEach(track => track.stop());
                startWakeWordDetection();
                showWakeWordMessage("✅ Voice control enabled", 2000);
            })
            .catch(e => {
                wakeWordIndicator.innerHTML = "❌ Microphone access denied";
                wakeWordIndicator.classList.add("show");
                wakeWordEnabled.checked = false; // Uncheck if permission denied
                saveWakeWordSetting();
                
                setTimeout(() => {
                    wakeWordIndicator.classList.remove("show");
                }, 3000);
            });
    } else {
        // When disabling, completely stop everything
        stopWakeWordDetection();
        pauseWakeWord = false; // Reset pause state
        wakeWordIndicator.classList.remove('show', 'listening', 'error');
        wakeWordIndicator.innerHTML = "🎤 Voice control disabled";
        wakeWordIndicator.classList.add("show");
        
        // Hide after 2 seconds
        setTimeout(() => {
            if (!wakeWordEnabled.checked) {
                wakeWordIndicator.classList.remove("show");
            }
        }, 2000);
    }
});

// Test microphone
testWakeWord.addEventListener('click', async () => {
    micTestResult.textContent = "Requesting microphone...";
    try {
        const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
        micTestResult.textContent = "✅ Microphone working!";
        stream.getTracks().forEach(track => track.stop());
        
        // Only start if enabled
        if (wakeWordEnabled.checked && !isWakeWordListening) {
            startWakeWordDetection();
        } else if (!wakeWordEnabled.checked) {
            micTestResult.textContent = "✅ Microphone works! Enable voice control above to use it.";
        }
    } catch (e) {
        micTestResult.textContent = "❌ Microphone access denied";
    }
});

// Send message
sendBtn.onclick = sendMessage;
userInput.addEventListener("keypress", e => { if(e.key==="Enter") sendMessage(); });

// ==================== MESSAGE FUNCTIONS ====================

function showLoadingIndicator() {
    const loadingDiv = document.createElement("div");
    loadingDiv.id = "loadingIndicator";
    loadingDiv.className = "chat-bubble chat-bot loading-text";
    loadingDiv.innerHTML = '<span class="loading-spinner"></span> Thinking...';
    chatContent.appendChild(loadingDiv);
    chatContent.scrollTop = chatContent.scrollHeight;
    return Date.now();
}

async function removeLoadingIndicator(startTime) {
    const loadingIndicator = document.getElementById("loadingIndicator");
    if (!loadingIndicator) return;
    
    const elapsedTime = Date.now() - startTime;
    const remainingTime = MIN_LOADING_TIME - elapsedTime;
    
    if (remainingTime > 0) {
        await new Promise(resolve => setTimeout(resolve, remainingTime));
    }
    
    const currentIndicator = document.getElementById("loadingIndicator");
    if (currentIndicator) {
        currentIndicator.remove();
    }
}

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
    
    disableInputs(true);
    
    chatContent.innerHTML += `<div class="chat-bubble chat-user"></div>`;
    chatContent.lastElementChild.textContent = msg;
    chatContent.scrollTop = chatContent.scrollHeight;
    saveHistory("user", msg);
    
    if(msg.toLowerCase().startsWith("/request_shift")){
        shiftForm.classList.remove("hidden");
        await loadRequestTypes();
        await loadShifts();
    }
    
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
        
        await removeLoadingIndicator(loadingStartTime);
        
        const botDiv = document.createElement("div");
        botDiv.className = "chat-bubble chat-bot";
        botDiv.innerHTML = linkify(reply);
        chatContent.appendChild(botDiv);
        saveHistory("bot", reply);
    } catch (err) {
        await removeLoadingIndicator(loadingStartTime);
        
        const botDiv = document.createElement("div");
        botDiv.className = "chat-bubble chat-bot";
        botDiv.innerHTML = linkify(`Sorry, something went wrong: ${err.message}`);
        chatContent.appendChild(botDiv);
        saveHistory("bot", `Sorry, something went wrong: ${err.message}`);
    } finally {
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
    fetch("/save_chat_history.php", {
        method: "POST",
        headers: {"Content-Type": "application/x-www-form-urlencoded"},
        body: "sender=" + encodeURIComponent(sender) + "&message=" + encodeURIComponent(message),
        credentials: "same-origin"
    }).catch(() => {});
}

async function loadChatHistory() {
    try {
        const res = await fetch("/get_chat_history.php");
        const history = await res.json();
        chatContent.innerHTML = "";
        history.forEach(msg => {
            const div = document.createElement("div");
            div.className = msg.sender==="user"?"chat-bubble chat-user":"chat-bubble chat-bot";
            div.innerHTML = msg.sender==="user" ? msg.message : linkify(msg.message);
            chatContent.appendChild(div);
        });
        chatContent.scrollTop = chatContent.scrollHeight;
    } catch (e) {
        console.log("Error loading history:", e);
    }
}

function getBaseUrl() {
    if (location.hostname === "localhost") {
        return "http://localhost/public_html/shift";
    }
    return `${window.location.origin}/shift`;
}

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

const closeBtn = document.getElementById('closeShiftForm');
closeBtn.addEventListener('click', () => {
    shiftForm.classList.add('hidden');
});

document.getElementById("submitShiftRequest").addEventListener("click", async () => {
    const date = document.getElementById("requestDate").value;
    const type = document.getElementById("requestType").value;
    const shift = document.getElementById("shiftId").value;
    const notes = document.getElementById("shiftNotes").value;
    
    if (!date || !type) {
        alert("Please select date and request type.");
        return;
    }
    
    disableInputs(true);
    
    const message = `/request_shift ${date} ${type} ${shift} ${notes}`;
    
    chatContent.innerHTML += `<div class="chat-bubble chat-user"></div>`;
    chatContent.lastElementChild.textContent = message;
    chatContent.scrollTop = chatContent.scrollHeight;
    saveHistory("user", message);
    
    const loadingStartTime = showLoadingIndicator();
    
    const res = await fetch(apiUrl, {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: "message=" + encodeURIComponent(message) + "&action=chatbot",
        credentials: "same-origin"
    });
    
    const data = await res.json();
    
    await removeLoadingIndicator(loadingStartTime);
    
    const botDiv = document.createElement("div");
    botDiv.className = "chat-bubble chat-bot";
    const botReply = getReplyText(data);
    botDiv.textContent = botReply;
    chatContent.appendChild(botDiv);
    chatContent.scrollTop = chatContent.scrollHeight;
    saveHistory("bot", botReply);
    
    shiftForm.classList.add('hidden');
    disableInputs(false);
});

// ==================== INITIALIZATION ====================

// Initialize on page load
document.addEventListener('DOMContentLoaded', () => {
    console.log("Page loaded, initializing...");
    
    // Load saved setting - this already sets the checkbox
    loadWakeWordSetting();
    
    // Only request permission and start if enabled
    if (wakeWordEnabled.checked) {
        navigator.mediaDevices.getUserMedia({ audio: true })
            .then(stream => {
                stream.getTracks().forEach(track => track.stop());
                console.log("Microphone permission granted");
                startWakeWordDetection();
            })
            .catch(e => {
                console.log("Microphone permission needed");
                wakeWordIndicator.innerHTML = "🎤 Click the gear icon to enable voice";
                wakeWordIndicator.classList.add("show");
                
                // Auto-hide after 5 seconds
                setTimeout(() => {
                    if (!wakeWordEnabled.checked) {
                        wakeWordIndicator.classList.remove("show");
                    }
                }, 5000);
            });
    } else {
        // If disabled, show a brief message
        console.log("Wake word disabled by default");
        wakeWordIndicator.innerHTML = "🎤 Voice control disabled";
        wakeWordIndicator.classList.add("show");
        
        // Hide indicator after 3 seconds
        setTimeout(() => {
            if (!wakeWordEnabled.checked) {
                wakeWordIndicator.classList.remove("show");
            }
        }, 3000);
    }
});

// Periodic check for wake word detection and visibility
setInterval(() => {
    updateWakeWordVisibility();
    
    // Only restart if enabled AND not listening AND not paused AND not in manual mode AND chat is closed
    if (wakeWordEnabled.checked && !isWakeWordListening && !pauseWakeWord && !manualVoiceActive && !isChatOpen()) {
        console.log("Wake word not running but should be, restarting...");
        startWakeWordDetection();
    } else if (!wakeWordEnabled.checked && isWakeWordListening) {
        // If disabled but somehow still listening, force stop
        console.log("Wake word disabled but still listening, forcing stop...");
        stopWakeWordDetection();
    }
}, 5000);

// Clean up on page unload
window.addEventListener('beforeunload', () => {
    stopWakeWordDetection();
    stopManualVoice();
});
</script>

</body>
</html>