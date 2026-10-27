<?php
require_once dirname(__DIR__, 3) . '/bootstrap/paths.php';
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$userId = $_SESSION['user_id'] ?? null;
$employeeId = $_SESSION['employee_id'] ?? null;
// Resolve the installation path independently of the hostname or HTTP port.
$chatbotRoot = realpath(HR3_ROOT);
$chatbotDocumentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
$chatbotBasePath = '/public_html';
if ($chatbotRoot && $chatbotDocumentRoot && (
    $chatbotRoot === $chatbotDocumentRoot ||
    strpos($chatbotRoot, rtrim($chatbotDocumentRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) === 0
)) {
    $chatbotBasePath = str_replace(DIRECTORY_SEPARATOR, '/', substr($chatbotRoot, strlen(rtrim($chatbotDocumentRoot, DIRECTORY_SEPARATOR))));
}
$helpPath = $chatbotBasePath . '/include/systemHelp.php';
$chatbotLogoUrl = $chatbotBasePath . '/picture/logo2.png';

if (!$userId || !$employeeId) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        header('Content-Type: application/json');
        echo json_encode(["reply" => "You must be logged in to use the chatbot."]);
        exit;
    }
    die("No employee is currently logged in.");
}
?>

<?php if (empty($chatbotPartial)): ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Chatbot</title>
<?php endif; ?>
<style>
/* ===== CHATBOT RESPONSIVE STYLES - BEST SOLUTION ===== */

/* Base styles - Mobile First */
#chatbotBox {
    /* Start with mobile full-screen */
    position: fixed;
    top: 0;
    left: 0;
    width: 100% !important;
    height: 100% !important;
    max-height: 100vh !important;
    height: 100dvh !important;
    max-height: 100dvh !important;
    background: #1f2937;
    z-index: 9999;
    border-radius: 0 !important;
    border: none !important;
    display: flex;
    flex-direction: column;
    opacity: 0;
    pointer-events: none;
    transform: translateY(20px);
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    padding-bottom: env(safe-area-inset-bottom, 0);
}

/* When open on mobile */
#chatbotBox.open {
    opacity: 1;
    pointer-events: auto;
    transform: translateY(0);
}

/* Desktop/Tablet override */
@media (min-width: 768px) {
    #chatbotBox {
        position: fixed;
        top: auto;
        left: auto;
        width: 420px !important;
        height: 600px !important;
        max-height: calc(100vh - 114px) !important;
        max-height: calc(100dvh - 114px) !important;
        right: 24px;
        bottom: 90px;
        border-radius: 16px !important;
        border: 1px solid #374151 !important;
        box-shadow: 0 20px 60px rgba(0,0,0,0.5);
        transform: scale(0.95) translateY(10px);
    }
    
    #chatbotBox.open {
        transform: scale(1) translateY(0);
    }
}

/* Mobile Optimizations */
@media (max-width: 767px) {
    /* Full screen header */
    #chatbotBox .p-4 {
        padding: 16px 20px;
        background: #111827;
        border-bottom: 1px solid #374151;
        flex-shrink: 0;
    }
    
    /* Scrollable content */
    #chatContent {
        flex: 1;
        overflow-y: auto;
        padding: 16px 20px;
        gap: 10px;
        -webkit-overflow-scrolling: touch;
    }
    
    /* Larger chat bubbles */
    .chat-bubble {
        max-width: 88%;
        padding: 12px 16px;
        font-size: 15px;
        line-height: 1.5;
        border-radius: 16px;
    }
    
    /* Touch-optimized input area */
    #chatbotBox .p-3 {
        padding: 12px 16px;
        background: #1f2937;
        border-top: 1px solid #374151;
        flex-shrink: 0;
        gap: 10px;
        padding-bottom: max(12px, env(safe-area-inset-bottom));
    }
    
    /* Input field - prevents iOS zoom */
    #userInput {
        padding: 12px 16px;
        font-size: 16px !important;
        min-height: 48px;
        border-radius: 12px;
        background: #374151;
        color: white;
        border: 1px solid #4b5563;
        flex: 1;
    }
    
    #userInput:focus {
        outline: none;
        border-color: #2563eb;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.3);
    }
    
    /* Large touch targets */
    #voiceBtn,
    #sendBtn {
        min-height: 48px;
        min-width: 48px;
        padding: 0 16px;
        font-size: 18px;
        border-radius: 1px;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    
    /* Close button for mobile */
    .mobile-close-btn {
        display: flex !important;
        min-height: 44px;
        min-width: 44px;
        padding: 8px;
        background: #374151;
        border-radius: 50%;
        color: white;
        align-items: center;
        justify-content: center;
        border: none;
        cursor: pointer;
    }
    
    .desktop-close-btn {
        display: none !important;
    }
    
    /* Shift form mobile */
    #shiftRequestForm {
        padding: 16px;
        gap: 12px;
        background: #111827;
        border-top: 1px solid #374151;
        flex-shrink: 0;
    }
    
    #shiftRequestForm input,
    #shiftRequestForm select {
        padding: 12px 14px;
        font-size: 16px;
        min-height: 48px;
        background: #374151;
        color: white;
        border: 1px solid #4b5563;
        border-radius: 8px;
        width: 100%;
    }
    
    #shiftRequestForm label {
        font-size: 13px;
        color: #e5e7eb;
        font-weight: 500;
    }
    
    /* Chat toggle button - adjusted for mobile */
    .chat-toggle-container {
        bottom: 80px !important;
        right: 20px !important;
    }
}

/* Tablet adjustments */
@media (min-width: 768px) and (max-width: 1024px) {
    #chatbotBox {
        width: 380px !important;
        height: 550px !important;
        right: 24px;
        bottom: 90px;
    }
    
    .mobile-close-btn {
        display: none !important;
    }
    
    .desktop-close-btn {
        display: flex !important;
    }
}

/* Desktop shows both close buttons */
@media (min-width: 1025px) {
    .mobile-close-btn {
        display: none !important;
    }
    
    .desktop-close-btn {
        display: flex !important;
    }
}

/* Safe area support for notched phones */
@supports (padding: max(0px)) {
    #chatbotBox {
        padding-left: env(safe-area-inset-left);
        padding-right: env(safe-area-inset-right);
        padding-bottom: env(safe-area-inset-bottom);
    }
}

/* Prevent body scroll when chat is open on mobile */
body.chat-open {
    overflow: hidden;
}

/* Chat bubble styles */
.chat-bubble {
    max-width: 75%;
    padding: 8px 12px;
    border-radius: 12px;
    font-size: 14px;
    line-height: 1.4;
    word-break: break-word;
}
.chat-bot {
    background: #374151;
    align-self: flex-start;
    border-bottom-left-radius: .4rem;
}
.chat-user {
    background: #2563eb;
    align-self: flex-end;
    border-bottom-right-radius: .4rem;
}
.typing {
    display: flex;
    gap: 4px;
    align-items: center;
    padding: 12px 16px;
}
.dot {
    width: 8px;
    height: 8px;
    background: #9ca3af;
    border-radius: 50%;
    animation: wave 1.1s infinite ease-in-out;
}
.dot:nth-child(2) {
    animation-delay: 0.2s;
}
.dot:nth-child(3) {
    animation-delay: 0.4s;
}
@keyframes wave {
    0%,60%,100% {
        transform: initial;
    }
    30% {
        transform: translateY(-8px);
        background: #d1d5db;
    }
}
#chatbotBox.chatbot-expanded {
    width: 100vw !important;
    height: 100vh !important;
    height: 100dvh !important;
    max-width: none !important;
    max-height: 100vh !important;
    max-height: 100dvh !important;
    top: 0 !important;
    left: 0 !important;
    bottom: 0 !important;
    right: 0 !important;
    border-radius: 0 !important;
    border: none !important;
    transform: none !important;
    z-index: 99999 !important;
}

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
    to {
        transform: rotate(360deg);
    }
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

/* Wake word indicator - responsive */
.wake-word-indicator {
    position: fixed;
    bottom: 160px;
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

@media (max-width: 768px) {
    .wake-word-indicator {
        bottom: 190px;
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
    0% {
        box-shadow: 0 0 0 0 rgba(5, 150, 105, 0.7);
    }
    70% {
        box-shadow: 0 0 0 10px rgba(5, 150, 105, 0);
    }
    100% {
        box-shadow: 0 0 0 0 rgba(5, 150, 105, 0);
    }
}

/* Voice wave animation for mic button */
.voice-active {
    animation: pulse-red 1.5s infinite;
    background-color: #dc2626 !important;
}
@keyframes pulse-red {
    0% {
        transform: scale(1);
        background-color: #dc2626;
    }
    50% {
        transform: scale(1.1);
        background-color: #ef4444;
    }
    100% {
        transform: scale(1);
        background-color: #dc2626;
    }
}

/* Wake word settings panel - Mobile friendly */
.wake-settings {
    position: absolute;
    bottom: 100%;
    right: 0;
    background: #1f2937;
    border: 1px solid #374151;
    border-radius: 8px;
    padding: 12px;
    margin-bottom: 10px;
    display: none;
    z-index: 10001;
    min-width: 200px;
}

@media (max-width: 767px) {
    .wake-settings {
        right: -10px;
        min-width: 180px;
        padding: 10px;
    }
}

.wake-settings.show {
    display: block;
}

/* Chat box base styles */
#chatbotBox {
    transition:
        opacity 0.28s cubic-bezier(0.22, 1, 0.36, 1),
        transform 0.28s cubic-bezier(0.22, 1, 0.36, 1);
    will-change: opacity, transform;
    backface-visibility: hidden;
    -webkit-backface-visibility: hidden;
}

/* Listening animation for input */
@keyframes listening-pulse {
    0% {
        box-shadow: 0 0 0 0 rgba(37, 99, 235, 0.7);
    }
    70% {
        box-shadow: 0 0 0 10px rgba(37, 99, 235, 0);
    }
    100% {
        box-shadow: 0 0 0 0 rgba(37, 99, 235, 0);
    }
}
.input-listening {
    animation: listening-pulse 1.5s infinite;
    border-color: #2563eb !important;
}

/* Chat toggle container - Responsive */
.chat-toggle-container {
    position: fixed;
    bottom: 24px;
    right: 24px;
    z-index: 9999;
    display: flex;
    align-items: center;
}

@media (max-width: 767px) {
    .chat-toggle-container {
        bottom: 80px !important;
        right: 20px !important;
    }
    
    /* Hide hover text on mobile */
    .hover-text {
        display: none !important;
    }
}

@media (min-width: 768px) {
    .chat-toggle-container {
        bottom: 24px;
        right: 24px;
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

/* Keep the assistant consistent with the surrounding workspace in both themes. */
#chatbotBox {
    background: var(--surface);
    color: var(--text);
    border-color: var(--border) !important;
}
#chatbotBox :is(.chatbot-header, .chatbot-composer, #shiftRequestForm) {
    background: var(--surface-muted);
    color: var(--text);
    border-color: var(--border);
}
#chatbotBox #chatContent { min-height: 0; background: var(--surface); color: var(--text); }
#chatbotBox .chatbot-header { gap: 12px; }
#chatbotBox .chatbot-title { min-width: 0; }
#chatbotBox .chatbot-title span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
#chatbotBox .chatbot-title img, #chatbotBox .chatbot-controls { flex-shrink: 0; }
#chatbotBox #chatContent { flex: 1 1 0; overflow-y: auto; overscroll-behavior: contain; }
#chatbotBox .chatbot-composer { flex: 0 0 auto; }
#chatbotBox .chatbot-composer button { flex-shrink: 0; }
#chatbotBox #shiftRequestForm { max-height: 50%; overflow-y: auto; flex-shrink: 0; }
#chatbotBox .chatbot-tool {
    background: var(--surface-hover);
    color: var(--text);
    min-width: 36px;
    min-height: 36px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
#chatbotBox .chatbot-tool:hover { background: var(--border); }
#chatbotBox :is(#userInput, #shiftRequestForm input, #shiftRequestForm select) {
    min-width: 0;
    background: var(--surface);
    color: var(--text);
    border: 1px solid var(--border);
}
#chatbotBox #userInput::placeholder { color: var(--muted); opacity: 1; }
#chatbotBox #shiftRequestForm label { color: var(--text); }
#chatbotBox .chat-bot { background: var(--surface-muted); color: var(--text); }
#chatbotBox .chat-user { color: #fff; }
#chatbotBox .chat-bot a { color: var(--accent); }
#chatbotBox :is(.loading-text, .dot) { color: var(--muted); }
#chatbotBox .dot { background: var(--muted); }
</style>
<?php if (empty($chatbotPartial)): ?>
<?php require_once HR3_ROOT . '/resources/views/partials/assets.php'; ?>
</head>

<body class="bg-gray-100 min-h-screen">
<?php endif; ?>

<!-- Wake Word Indicator - Positioned above chat toggle -->
<div id="wakeWordIndicator" class="wake-word-indicator">
    🎤 Listening for "Hey Chatbot"...
</div>

<!-- Chat Toggle -->
<div class="chat-toggle-container">
  <span class="hover-text hidden md:inline-block">Chat with us</span>
  <div class="relative">
    <button id="chatbotToggle" type="button" aria-label="Open HR assistant" aria-controls="chatbotBox" aria-expanded="false" class="bg-[#0e0918] rounded-full p-2.5 shadow-lg hover:bg-[#1a1230] transition-colors relative">
      <img src="<?= htmlspecialchars($chatbotLogoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="" class="w-10 h-10 object-contain">
    </button>
    <!-- Keep the settings control separate so both buttons work with a keyboard. -->
    <button id="wakeSettingsBtn" type="button" class="absolute -top-1 -right-1 bg-gray-700 rounded-full w-5 h-5 flex items-center justify-center text-xs hover:bg-gray-600" title="Voice settings" aria-label="Voice settings">⚙️</button>
  </div>
  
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
<div id="chatbotBox" role="dialog" aria-label="HR assistant" aria-hidden="true" inert class="overflow-hidden">

  <!-- Header -->
  <div class="chatbot-header flex items-center justify-between p-4 border-b flex-shrink-0">
    <div class="chatbot-title flex items-center gap-3">
      <img src="<?= htmlspecialchars($chatbotLogoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="" class="w-8 h-8 object-contain">
      <span class="text-sm font-medium">ATIERAbot | HR3</span>
    </div>
    <div class="chatbot-controls flex gap-2">
      <a href="<?= htmlspecialchars($helpPath, ENT_QUOTES, 'UTF-8') ?>" class="chatbot-tool p-2 rounded-full transition-colors" title="Help" target="_blank" rel="noopener noreferrer">
        <span class="text-sm">?</span>
      </a>
      <button id="zoomBtn" type="button" aria-label="Expand assistant" title="Expand assistant" aria-controls="chatbotBox" aria-pressed="false" class="chatbot-tool p-2 rounded-full transition-colors">
        <span class="text-sm">⛶</span>
      </button>
      <!-- Mobile close button (visible on mobile) -->
      <button id="closeBtnMobile" type="button" aria-label="Close assistant" class="chatbot-tool mobile-close-btn rounded-full transition-colors">
        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
        </svg>
      </button>
      <!-- Desktop close button -->
      <button id="closeBtn" type="button" aria-label="Close assistant" class="chatbot-tool desktop-close-btn p-2 rounded-full transition-colors">
        <span class="text-sm">✖</span>
      </button>
    </div>
  </div>

  <!-- Chat Content -->
  <div id="chatContent" class="p-4 flex flex-col gap-2 overflow-y-auto flex-1"></div>
  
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
  <div class="chatbot-composer p-3 border-t flex gap-2 items-center relative">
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
(function () {
'use strict';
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
const closeBtnMobile = document.getElementById("closeBtnMobile");
const zoomBtn = document.getElementById("zoomBtn");

// User and API info
const userId = "<?php echo htmlspecialchars($userId, ENT_QUOTES); ?>";
const chatbotBasePath = <?= json_encode($chatbotBasePath, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const apiBase = `${chatbotBasePath}/api/chatbotApi.php`;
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

// ===== IMPROVED CHAT TOGGLE FUNCTIONS =====

function syncChatLayout() {
    const modal = isChatOpen() && (window.innerWidth < 768 || box.classList.contains('chatbot-expanded'));
    document.body.classList.toggle('chat-open', modal);
    if (modal) box.setAttribute('aria-modal', 'true');
    else box.removeAttribute('aria-modal');
}

function setChatExpanded(expanded) {
    box.classList.toggle('chatbot-expanded', expanded);
    zoomBtn.setAttribute('aria-pressed', String(expanded));
    zoomBtn.setAttribute('aria-label', expanded ? 'Restore assistant size' : 'Expand assistant');
    zoomBtn.title = expanded ? 'Restore assistant size' : 'Expand assistant';
    syncChatLayout();
}

// Open chat with animation
function openChat() {
    box.inert = false;
    box.setAttribute('aria-hidden', 'false');
    toggleBtn.setAttribute('aria-expanded', 'true');
    box.classList.add('open');
    syncChatLayout();
    loadChatHistory();
    
    setTimeout(() => {
        if (isChatOpen()) userInput.focus({ preventScroll: true });
    }, 300);
    
    // Hide wake word indicator
    updateWakeWordVisibility();
}

// Close chat with animation
function closeChat() {
    if (box.contains(document.activeElement)) toggleBtn.focus();
    box.inert = true;
    box.setAttribute('aria-hidden', 'true');
    toggleBtn.setAttribute('aria-expanded', 'false');
    box.classList.remove('open');
    setChatExpanded(false);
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

// Toggle chat
function toggleChat() {
    if (box.classList.contains('open')) {
        closeChat();
    } else {
        openChat();
    }
}

// Check if chat is open
function isChatOpen() {
    return box.classList.contains('open');
}

// Force open chat (alias)
function forceOpenChat() {
    openChat();
}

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
    if (isWakeWordListening && wakeWordEnabled.checked && !pauseWakeWord) {
        clearTimeout(wakeWordRestartTimeout);
        wakeWordRestartTimeout = setTimeout(() => {
            if (isWakeWordListening && wakeWordEnabled.checked && !pauseWakeWord) {
                try {
                    wakeWordRecognition.start();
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
    
    if (!wakeWordEnabled.checked) {
        return false;
    }
    
    if (pauseWakeWord) {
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

// Desktop close button
closeBtnX.addEventListener("click", (e) => {
    e.stopPropagation();
    closeChat();
});

// Mobile close button
if (closeBtnMobile) {
    closeBtnMobile.addEventListener("click", (e) => {
        e.stopPropagation();
        closeChat();
    });
}

// ESC key
document.addEventListener("keydown", (e) => {
    if (e.key === "Escape" && isChatOpen()) {
        closeChat();
    }
    if (e.key === 'Tab' && box.getAttribute('aria-modal') === 'true') {
        const controls = Array.from(box.querySelectorAll('a[href], button, input, select, textarea, [tabindex]'))
            .filter(control => !control.disabled && control.tabIndex >= 0 && control.getClientRects().length > 0);
        const first = controls[0];
        const last = controls[controls.length - 1];
        if (first && e.shiftKey && (document.activeElement === first || !box.contains(document.activeElement))) {
            e.preventDefault();
            last.focus();
        } else if (first && !e.shiftKey && (document.activeElement === last || !box.contains(document.activeElement))) {
            e.preventDefault();
            first.focus();
        }
    }
});

// Click outside (desktop only)
document.addEventListener("click", (e) => {
    if (window.innerWidth >= 768 && isChatOpen() && 
        !box.contains(e.target) && !toggleBtn.contains(e.target) && 
        !wakeSettingsBtn.contains(e.target) && !wakeSettingsPanel.contains(e.target)) {
        closeChat();
        updateWakeWordVisibility();
    }
});

// Zoom button
zoomBtn.onclick = () => {
    setChatExpanded(!box.classList.contains('chatbot-expanded'));
    updateWakeWordVisibility();
};
window.addEventListener('resize', syncChatLayout);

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
    fetch(`${chatbotBasePath}/save_chat_history.php`, {
        method: "POST",
        headers: {"Content-Type": "application/x-www-form-urlencoded"},
        body: "sender=" + encodeURIComponent(sender) + "&message=" + encodeURIComponent(message),
        credentials: "same-origin"
    }).catch(() => {});
}

async function loadChatHistory() {
    try {
        const res = await fetch(`${chatbotBasePath}/get_chat_history.php`);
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
    return `${chatbotBasePath}/shift`;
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
    // Load saved setting - this already sets the checkbox
    loadWakeWordSetting();
    
    // Only request permission and start if enabled
    if (wakeWordEnabled.checked) {
        navigator.mediaDevices.getUserMedia({ audio: true })
            .then(stream => {
                stream.getTracks().forEach(track => track.stop());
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
        // The saved default needs no toast on every native page navigation.
        wakeWordIndicator.classList.remove('show', 'listening', 'error');
    }
});

// Periodic check for wake word detection and visibility
setInterval(() => {
    updateWakeWordVisibility();
    
    // Only restart if enabled AND not listening AND not paused AND not in manual mode AND chat is closed
    if (wakeWordEnabled.checked && !isWakeWordListening && !pauseWakeWord && !manualVoiceActive && !isChatOpen()) {
        startWakeWordDetection();
    } else if (!wakeWordEnabled.checked && isWakeWordListening) {
        // If disabled but somehow still listening, force stop
        stopWakeWordDetection();
    }
}, 5000);

// Clean up on page unload
window.addEventListener('beforeunload', () => {
    stopWakeWordDetection();
    stopManualVoice();
});
})();
</script>

<?php if (empty($chatbotPartial)): ?>
</body>
</html>
<?php endif; ?>
