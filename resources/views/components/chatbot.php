<?php
require_once dirname(__DIR__, 3) . '/bootstrap/paths.php';
require_once APP_ROOT . '/app/Support/system/navigation.php';
require_once APP_ROOT . '/app/Services/Chatbot/ChatbotNavigation.php';
require_once APP_ROOT . '/app/Services/Chatbot/ChatbotIntents.php';
require_once APP_ROOT . '/app/Services/Chatbot/ChatbotAccess.php';
require_once APP_ROOT . '/app/Support/system/rbac.php';
// Error display follows APP_DEBUG (app_apply_error_settings() in app/Support/system/env.php); this widget must not turn it on.

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$userId = $_SESSION['user_id'] ?? null;
$employeeId = $_SESSION['employee_id'] ?? null;
if (empty($_SESSION['chatbot_csrf'])) {
    $_SESSION['chatbot_csrf'] = bin2hex(random_bytes(32));
}
$chatbotCsrfToken = $_SESSION['chatbot_csrf'];
// Use the same installation-aware route catalog as the chatbot backend.
$chatbotBasePath = app_navigation_base_path($_SERVER, APP_ROOT);
// Same RBAC as the sidebar and pages (refreshed by bootstrap/app.php on every page).
$chatbotAccess = ChatbotAccess::fromSession($_SESSION);
$chatbotScope = $chatbotAccess->overall();
$chatbotVerifiedLinks = (new ChatbotNavigation($chatbotBasePath))->links($chatbotScope);
$chatbotShortcuts = array_merge(ChatbotIntents::shortcuts($chatbotScope), ChatbotIntents::workflowShortcuts($chatbotScope, $chatbotAccess));
$helpPath = $chatbotBasePath . '/include/system-help.php';
$chatbotLogoUrl = $chatbotBasePath . '/picture/logo2.png';
$chatbotRoleLabel = $chatbotAccess->label(hr_display_role($chatbotAccess->roles() ?: ['Employee']));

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
#chatbotBox :is(.chatbot-header, .chatbot-composer) {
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
#chatbotBox #userInput {
    min-width: 0;
    background: var(--surface);
    color: var(--text);
    border: 1px solid var(--border);
}
#chatbotBox #userInput::placeholder { color: var(--muted); opacity: 1; }
#chatbotBox .chat-bot { background: var(--surface-muted); color: var(--text); }
#chatbotBox .chat-user { color: #fff; }
#chatbotBox .chat-bot a { color: var(--accent); }
#chatbotBox .chat-bubble { white-space: pre-wrap; overflow-wrap: anywhere; }
#chatbotBox .chatbot-sources { margin-top: 10px; padding-top: 8px; border-top: 1px solid var(--border); font-size: 0.85em; }
#chatbotBox :is(.loading-text, .dot) { color: var(--muted); }
#chatbotBox .dot { background: var(--muted); }
#chatbotBox .chatbot-quick-actions { display: flex; gap: 6px; padding: 8px 12px; flex-shrink: 0; overflow-x: auto; border-bottom: 1px solid var(--border); }
#chatbotBox .chatbot-quick-actions button, #chatbotBox #chatRetryBtn { flex-shrink: 0; border: 1px solid var(--border); border-radius: 16px; padding: 7px 10px; font-size: 12px; background: var(--surface-muted); color: var(--text); min-height: 36px; }
#chatbotBox .chatbot-action-controls { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
#chatbotBox .chatbot-action-controls button { padding: 8px 12px; border-radius: 10px; border: 1px solid var(--border); min-height: 40px; }
#chatbotBox .chatbot-action-controls .chatbot-action-confirm { background: var(--primary, #2563eb); color: white; }
#chatbotBox .chatbot-action-controls button:disabled { opacity: .55; cursor: default; }
#chatbotBox .chatbot-action-controls [role="status"] { flex-basis: 100%; font-size: 12px; }
#chatbotBox button:disabled { opacity: .55; cursor: wait; }
#chatbotBox .chatbot-status { padding: 5px 12px; font-size: 12px; color: var(--muted); flex-shrink: 0; }
#chatbotBox .chatbot-notice { padding: 10px 12px; font-size: 13px; border-top: 1px solid var(--border); background: var(--surface-muted); flex-shrink: 0; }
#chatbotBox .chatbot-notice[hidden] { display: none; }
#chatbotBox .chatbot-privacy { color: var(--muted); border-bottom: 1px solid var(--border); flex-shrink: 0; }
#chatbotBox .chatbot-privacy summary { cursor: pointer; }
#chatbotBox .chatbot-privacy p { margin-top: 6px; line-height: 1.4; }
#chatbotBox #chatRetryBtn { margin-top: 6px; }
#chatbotBox .chatbot-shortcuts { flex-shrink: 0; }
#chatbotBox .chatbot-more-actions { display: flex; gap: 6px; flex-wrap: wrap; max-height: 145px; overflow-y: auto; padding: 8px 12px; border-bottom: 1px solid var(--border); }
#chatbotBox .chatbot-more-actions[hidden] { display: none; }
#chatbotBox .chatbot-more-actions button { border: 1px solid var(--border); background: var(--surface-muted); color: var(--text); border-radius: 16px; min-height: 36px; padding: 6px 10px; font-size: 12px; }
#chatbotBox .chatbot-card { white-space: normal; }
#chatbotBox .chatbot-card h3 { font-size: 14px; font-weight: 600; margin: 0 0 4px; }
#chatbotBox .chatbot-card-summary { font-size: 12px; color: var(--muted); margin-bottom: 8px; }
#chatbotBox .chatbot-card-item { padding: 8px 0; border-top: 1px solid var(--border); }
#chatbotBox .chatbot-card-item dl { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 3px 10px; margin: 0; }
#chatbotBox .chatbot-card-item dt { color: var(--muted); font-size: 12px; }
#chatbotBox .chatbot-card-item dd { margin: 0; }
#chatbotBox .chatbot-answer-meta { margin-top: 10px; font-size: 11px; color: var(--muted); white-space: normal; }
#chatbotBox .chatbot-feedback { display: flex; align-items: center; flex-wrap: wrap; gap: 6px; margin-top: 8px; white-space: normal; font-size: 11px; }
#chatbotBox .chatbot-feedback button { padding: 5px 8px; border: 1px solid var(--border); border-radius: 12px; color: var(--text); background: var(--surface); min-height: 32px; }
#chatbotBox .chatbot-feedback button[aria-pressed="true"] { border-color: var(--accent); }
#chatbotBox .chatbot-feedback-detail { display: grid; gap: 6px; margin-top: 8px; padding: 8px; border: 1px solid var(--border); border-radius: 10px; background: var(--surface); white-space: normal; font-size: 12px; }
#chatbotBox .chatbot-feedback-detail[hidden] { display: none; }
#chatbotBox .chatbot-feedback-detail select, #chatbotBox .chatbot-feedback-detail textarea { width: 100%; padding: 6px 8px; border: 1px solid var(--border); border-radius: 8px; color: var(--text); background: var(--surface); font-size: 12px; }
#chatbotBox .chatbot-feedback-detail textarea { min-height: 54px; resize: vertical; }
#chatbotBox .chatbot-feedback-detail label.chatbot-share { display: flex; gap: 6px; align-items: flex-start; line-height: 1.4; color: var(--muted); }
#chatbotBox .chatbot-feedback-detail label.chatbot-share input { margin-top: 2px; flex-shrink: 0; }
#chatbotBox .chatbot-feedback-detail .chatbot-feedback-buttons { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; }
#chatbotBox .chatbot-feedback-detail button { padding: 5px 10px; border: 1px solid var(--border); border-radius: 12px; color: var(--text); background: var(--surface-muted); min-height: 32px; }
</style>
<?php if (empty($chatbotPartial)): ?>
<?php require_once APP_ROOT . '/resources/views/partials/assets.php'; ?>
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
    <button id="chatbotToggle" type="button" aria-label="Open ATIERAbot assistant" aria-controls="chatbotBox" aria-expanded="false" class="bg-[#0e0918] rounded-full p-2.5 shadow-lg hover:bg-[#1a1230] transition-colors relative">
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
<div id="chatbotBox" role="dialog" aria-label="ATIERAbot assistant" aria-hidden="true" inert class="overflow-hidden">

  <!-- Header -->
  <div class="chatbot-header flex items-center justify-between p-4 border-b flex-shrink-0">
    <div class="chatbot-title flex items-center gap-3">
      <img src="<?= htmlspecialchars($chatbotLogoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="" class="w-8 h-8 object-contain">
      <span class="text-sm font-medium">ATIERAbot</span>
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

  <div class="px-4 py-2 text-xs" style="color: var(--muted); border-bottom: 1px solid var(--border);" aria-label="Chatbot access scope"><?= htmlspecialchars($chatbotRoleLabel, ENT_QUOTES, 'UTF-8') ?></div>
  <details class="chatbot-privacy px-4 py-2 text-xs">
    <summary>AI assistant · how your data is used</summary>
    <p>Answers come from live system records (HR1, HR2, HR3, HR4 and Administrative) and guides, limited to what your role can see. Some answers are written by an AI service (Groq), which receives your question and only the records needed to answer it, never passwords, salary, claim amounts or contact details.</p>
    <p>AI can make mistakes: check important answers on the linked page. The assistant never decides or saves anything by itself; changes are applied only when you select Confirm. Do not type sensitive personal or medical details. Ask "how is my data used?" to learn more.</p>
  </details>
  <div class="chatbot-shortcuts">
    <div class="chatbot-quick-actions" aria-label="Common questions">
      <?php foreach (array_slice($chatbotShortcuts, 0, 3) as $shortcut): ?>
      <button type="button" data-chat-question="<?= htmlspecialchars($shortcut['question'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($shortcut['label'], ENT_QUOTES, 'UTF-8') ?></button>
      <?php endforeach; ?>
      <button id="chatMoreBtn" type="button" aria-controls="chatMoreQuestions" aria-expanded="false">More</button>
    </div>
    <div id="chatMoreQuestions" class="chatbot-more-actions" aria-label="More questions" hidden>
      <?php foreach (array_slice($chatbotShortcuts, 3) as $shortcut): ?>
      <button type="button" data-chat-question="<?= htmlspecialchars($shortcut['question'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($shortcut['label'], ENT_QUOTES, 'UTF-8') ?></button>
      <?php endforeach; ?>
    </div>
  </div>
  <div id="chatStatus" class="chatbot-status" role="status"><?= $chatbotScope === 'all' ? 'Ask about any module: hiring, training, attendance, payroll, facilities and more, across all departments.' : ($chatbotScope === 'department' ? 'Ask about your department or your own records in any module: attendance, leave, training, payslips, facilities and more.' : 'Ask about your shift, leave, payslips, training, benefits, facilities or any how-to.') ?></div>
  <!-- Chat Content -->
  <div id="chatContent" role="log" aria-label="Conversation" aria-live="polite" aria-relevant="additions" class="p-4 flex flex-col gap-2 overflow-y-auto flex-1"></div>
  <div id="chatNotice" class="chatbot-notice" hidden>
    <div id="chatNoticeText" role="status"></div>
    <button id="chatRetryBtn" type="button">Retry question</button>
  </div>
  
  <!-- Chat Input -->
  <div class="chatbot-composer p-3 border-t flex gap-2 items-center relative">
    <input id="userInput" type="text" aria-label="Your question" placeholder="Ask ATIERAbot…" class="flex-1 rounded-lg px-3 py-2 text-white text-sm">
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
const chatbotVerifiedLinks = <?= json_encode($chatbotVerifiedLinks, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const apiUrl = `${chatbotBasePath}/api/chatbot.php`;
const chatbotCsrfToken = <?= json_encode($chatbotCsrfToken, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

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
userInput.addEventListener("keydown", e => {
    if (e.key === 'Enter' && !e.isComposing) { e.preventDefault(); sendMessage(); }
});
box.querySelectorAll('[data-chat-question]').forEach(button => {
    button.addEventListener('click', () => {
        document.getElementById('chatMoreQuestions').hidden = true;
        document.getElementById('chatMoreBtn').setAttribute('aria-expanded', 'false');
        sendMessage(button.dataset.chatQuestion);
    });
});
document.getElementById('chatMoreBtn').addEventListener('click', () => {
    const panel = document.getElementById('chatMoreQuestions');
    panel.hidden = !panel.hidden;
    document.getElementById('chatMoreBtn').setAttribute('aria-expanded', String(!panel.hidden));
});
document.getElementById('chatRetryBtn').addEventListener('click', () => sendMessage(chatRequestState.failedMessage, true));

// ==================== MESSAGE FUNCTIONS ====================

const chatRequestState = { sending: false, failedMessage: '', retryAt: 0, retryTimer: null };

function showLoadingIndicator() {
    const loadingDiv = document.createElement("div");
    loadingDiv.id = "loadingIndicator";
    loadingDiv.className = "chat-bubble chat-bot loading-text";
    loadingDiv.innerHTML = '<span class="loading-spinner"></span> <span class="loading-label">Checking your question…</span>';
    chatContent.appendChild(loadingDiv);
    chatContent.scrollTop = chatContent.scrollHeight;
}

function removeLoadingIndicator() {
    const loadingIndicator = document.getElementById("loadingIndicator");
    if (!loadingIndicator) return;
    loadingIndicator.remove();
}

function disableInputs(disabled = true) {
    userInput.disabled = disabled;
    sendBtn.disabled = disabled;
    voiceBtn.disabled = disabled;
    box.querySelectorAll('[data-chat-question]').forEach(button => { button.disabled = disabled; });
    chatContent.setAttribute('aria-busy', String(disabled));
    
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

function clearChatNotice() {
    if (chatRequestState.retryTimer !== null) clearInterval(chatRequestState.retryTimer);
    chatRequestState.retryTimer = null;
    document.getElementById('chatNotice').hidden = true;
}

function updateChatRetry() {
    const remaining = Math.max(0, Math.ceil((chatRequestState.retryAt - Date.now()) / 1000));
    const button = document.getElementById('chatRetryBtn');
    button.disabled = remaining > 0 || chatRequestState.sending;
    button.textContent = remaining > 0 ? `Retry in ${remaining}s` : 'Retry question';
    // Keep the announcement stable; only the button carries the ticking timer.
    if (remaining === 0 && chatRequestState.retryTimer !== null) {
        clearInterval(chatRequestState.retryTimer);
        chatRequestState.retryTimer = null;
    }
}

function showChatFailure(message, question, retryAfter = 0) {
    clearChatNotice();
    chatRequestState.failedMessage = question;
    chatRequestState.retryAt = Date.now() + Math.min(86400, Math.max(0, Number(retryAfter) || 0)) * 1000;
    document.getElementById('chatNoticeText').textContent = message;
    document.getElementById('chatNotice').hidden = false;
    updateChatRetry();
    if (chatRequestState.retryAt > Date.now()) chatRequestState.retryTimer = setInterval(updateChatRetry, 1000);
}

// Show the server's fixed progress text (never model output) while an AI answer is prepared.
function showChatProgress(text) {
    if (typeof text !== 'string' || text === '') return;
    const label = text.slice(0, 80);
    const indicator = document.getElementById('loadingIndicator');
    const target = indicator && indicator.querySelector ? indicator.querySelector('.loading-label') : null;
    if (target) target.textContent = label;
    document.getElementById('chatStatus').textContent = label;
}

// Reads a streamed answer (progress lines, then one final line) or a plain JSON reply.
async function readChatResponse(res, onProgress) {
    const type = (res.headers && typeof res.headers.get === 'function' && res.headers.get('Content-Type')) || '';
    if (!String(type).includes('application/x-ndjson') || !res.body || typeof res.body.getReader !== 'function') {
        const retry = res.headers && typeof res.headers.get === 'function' ? res.headers.get('Retry-After') : null;
        return { status: res.status, data: await res.json(), retryAfter: retry };
    }
    const reader = res.body.getReader();
    const decoder = new TextDecoder();
    let buffer = '';
    let final = null;
    const handle = line => {
        if (line.trim() === '') return;
        const event = JSON.parse(line);
        if (event && event.type === 'progress') onProgress(event.text);
        else if (event && event.type === 'final') final = event;
    };
    for (;;) {
        const { value, done } = await reader.read();
        buffer += decoder.decode(value || new Uint8Array(), { stream: !done });
        let newline;
        while ((newline = buffer.indexOf('\n')) >= 0) {
            handle(buffer.slice(0, newline));
            buffer = buffer.slice(newline + 1);
        }
        if (done) break;
    }
    handle(buffer);
    if (!final || typeof final.body !== 'object' || final.body === null) throw new Error('The answer was interrupted.');
    return { status: Number(final.status) || 200, data: final.body, retryAfter: final.body.retry_after };
}

async function sendMessage(question = null, isRetry = false) {
    if (chatRequestState.sending) return;
    const msg = (typeof question === 'string' ? question : userInput.value).trim();
    if (!msg) return;
    chatRequestState.sending = true;
    clearChatNotice();
    disableInputs(true);
    document.getElementById('chatStatus').textContent = 'Checking current records or HR guidance…';
    if (!isRetry) {
        const userDiv = document.createElement('div');
        userDiv.className = 'chat-bubble chat-user';
        userDiv.textContent = msg;
        chatContent.appendChild(userDiv);
        chatContent.scrollTop = chatContent.scrollHeight;
        saveHistory("user", msg);
    }
    
    userInput.value = '';
    showLoadingIndicator();
    const abort = new AbortController();
    const timeout = setTimeout(() => abort.abort(), 110000);
    
    try {
        const res = await fetch(apiUrl, {
            method:"POST",
            headers:{"Content-Type":"application/x-www-form-urlencoded", "Accept":"application/x-ndjson, application/json", "X-CSRF-Token": chatbotCsrfToken},
            body:"message="+encodeURIComponent(msg)+"&action=chatbot",
            credentials:"same-origin",
            signal: abort.signal
        });
        
        const { status, data, retryAfter } = await readChatResponse(res, showChatProgress);
        if (status >= 400 || data.success === false) {
            const message = typeof data.error === 'string' ? data.error : 'The assistant could not complete this question. Please try again.';
            showChatFailure(message, msg, status === 429 ? (data.retry_after || retryAfter || 60) : 0);
            const limitStatuses = {
                provider: 'Groq is rate limiting AI responses. The quick actions above still read live system data.',
                budget: 'The chatbot is waiting for its local token budget. The quick actions above still read live system data.',
                queue: 'AI is busy. The quick actions above still read live system data.'
            };
            document.getElementById('chatStatus').textContent = status === 429 && limitStatuses[data.limit_source]
                ? limitStatuses[data.limit_source] : 'Question unsuccessful. Your question is available to retry.';
            return;
        }
        const reply = getReplyText(data);
        removeLoadingIndicator();
        
        const botDiv = document.createElement("div");
        botDiv.className = "chat-bubble chat-bot";
        renderChatAnswer(botDiv, data);
        chatContent.appendChild(botDiv);
        saveHistory("bot", chatHistoryPayload(data));
        document.getElementById('chatStatus').textContent = data.provider === 'system'
            ? 'Answered directly from the system · Asia/Manila' : 'AI answer · Review the supporting records and sources.';
    } catch (err) {
        showChatFailure(err.name === 'AbortError' ? 'The request took too long. Please retry your question.' : 'Could not reach the assistant. Check your connection and retry.', msg);
        document.getElementById('chatStatus').textContent = 'Question unsuccessful. Your question is available to retry.';
    } finally {
        clearTimeout(timeout);
        removeLoadingIndicator();
        chatRequestState.sending = false;
        disableInputs(false);
        updateChatRetry();
        chatContent.scrollTop = chatContent.scrollHeight;
    }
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

function escapeChatHtml(text) {
    return String(text)
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#39;");
}

// Model output and saved conversations cannot introduce new clickable routes.
function verifiedChatUrl(value) {
    if (typeof value !== 'string' || /[\\\u0000-\u0020\u007f<>"'%]/.test(value)) return '';
    let path = value;
    if (/^https?:\/\//.test(value)) {
        let parsed;
        try { parsed = new URL(value); } catch (_) { return ''; }
        if (parsed.origin !== window.location.origin || parsed.username || parsed.password) return '';
        const pathStart = value.indexOf('/', value.indexOf('://') + 3);
        if (pathStart < 0) return '';
        path = value.slice(pathStart);
        // Reject dot segments or other URL normalization instead of repairing them.
        if (path !== parsed.pathname + parsed.search + parsed.hash) return '';
    }
    if (!path.startsWith('/') || path.startsWith('//')) return '';
    const parts = path.match(/^([^?#]+)(\?[^#]*)?(#[A-Za-z][A-Za-z0-9_-]{0,79})?$/);
    if (!parts) return '';
    const page = Object.keys(chatbotVerifiedLinks).find(key => chatbotVerifiedLinks[key].url === parts[1]);
    if (!page) return '';
    if (parts[2]) {
        if (page !== 'no_shifts' || !/^\?(?:start_date=\d{4}-\d{2}-\d{2}&end_date=\d{4}-\d{2}-\d{2}|end_date=\d{4}-\d{2}-\d{2}&start_date=\d{4}-\d{2}-\d{2})$/.test(parts[2])) return '';
        const dates = new URLSearchParams(parts[2]);
        const start = dates.get('start_date');
        const end = dates.get('end_date');
        const validDate = date => {
            if (date.startsWith('0000-')) return false;
            const parsed = new Date(date + 'T00:00:00Z');
            return !Number.isNaN(parsed.getTime()) && parsed.toISOString().slice(0, 10) === date;
        };
        if (!validDate(start) || !validDate(end) || start > end) return '';
    }
    return path;
}

function linkify(text) {
    // Keep output readable when the model includes simple Markdown markers.
    const readable = String(text).replace(/\[([^\]\n]+)\]\(([^)\n]+)\)/g, '$1 ($2)')
        .replace(/\*\*([^*\n]+)\*\*/g, '$1');
    const tokens = /https?:\/\/[^\s<>"']+|\/[^\s<>"']+/g;
    let html = '';
    let end = 0;
    for (const match of readable.matchAll(tokens)) {
        html += escapeChatHtml(readable.slice(end, match.index));
        const candidate = match[0].replace(/[),.;!?]+$/, '');
        const url = verifiedChatUrl(candidate);
        html += url ? `<a href="${escapeChatHtml(url)}" target="_blank" rel="noopener noreferrer" class="underline text-blue-300">${escapeChatHtml(candidate)}</a>${escapeChatHtml(match[0].slice(candidate.length))}`
            : escapeChatHtml(match[0]);
        end = match.index + match[0].length;
    }
    return html + escapeChatHtml(readable.slice(end));
}

function appendChatLinks(container, links) {
    if (!Array.isArray(links)) return;
    const list = document.createElement('div');
    list.className = 'chatbot-sources';
    const seen = new Set();
    links.forEach(item => {
        if (!item || typeof item !== 'object') return;
        const url = verifiedChatUrl(item.url);
        if (!url || seen.has(url)) return;
        seen.add(url);
        const row = document.createElement('div');
        const link = document.createElement('a');
        link.href = url;
        link.textContent = typeof item.title === 'string' ? item.title : 'Open system page';
        link.className = 'underline text-blue-300';
        row.appendChild(link);
        list.appendChild(row);
    });
    if (list.childElementCount) container.appendChild(list);
}

function appendChatSources(container, sources) {
    if (!Array.isArray(sources) || !sources.length) return;
    const list = document.createElement('div');
    list.className = 'chatbot-sources';
    sources.forEach(source => {
        if (!source || typeof source !== 'object') return;
        const item = document.createElement('div');
        const title = `[${source.number}] ${source.title}`;
        const path = verifiedChatUrl(source.url);
        if (path) {
            const link = document.createElement('a');
            link.href = path;
            link.textContent = title;
            link.className = 'underline text-blue-300';
            item.appendChild(link);
        } else {
            item.textContent = title;
        }
        list.appendChild(item);
    });
    container.appendChild(list);
}

function chatReplyForHistory(reply, sources, links) {
    const details = [];
    const seen = new Set();
    if (Array.isArray(links)) links.forEach(link => {
        if (!link || typeof link !== 'object') return;
        const url = verifiedChatUrl(link.url);
        if (url && !seen.has(url)) {
            seen.add(url);
            details.push(`${typeof link.title === 'string' ? link.title : 'Open system page'}: ${url}`);
        }
    });
    if (Array.isArray(sources)) sources.forEach(source => {
        if (!source || typeof source !== 'object') return;
        const url = verifiedChatUrl(source.url);
        details.push(`[${source.number}] ${source.title}${url ? ' ' + url : ''}`);
    });
    return String(reply) + (details.length ? '\n\n' + details.join('\n') : '');
}

function renderChatAnswer(container, data, saved = false) {
    const card = data.card;
    if (card && typeof card.title === 'string' && Array.isArray(card.items) && card.items.length <= 25) {
        const section = document.createElement('section');
        section.className = 'chatbot-card';
        const title = document.createElement('h3');
        title.textContent = card.title;
        section.appendChild(title);
        const summary = document.createElement('div');
        summary.className = 'chatbot-card-summary';
        summary.textContent = [card.date, card.scope, card.summary].filter(value => typeof value === 'string' && value).join(' · ');
        section.appendChild(summary);
        card.items.forEach(item => {
            if (!item || !Array.isArray(item.fields)) return;
            const row = document.createElement('div');
            row.className = 'chatbot-card-item';
            if (typeof item.heading === 'string' && item.heading) {
                const heading = document.createElement('strong');
                heading.textContent = item.heading;
                row.appendChild(heading);
            }
            const fields = document.createElement('dl');
            item.fields.slice(0, 8).forEach(field => {
                if (!field || typeof field.label !== 'string' || typeof field.value !== 'string') return;
                const label = document.createElement('dt');
                const value = document.createElement('dd');
                label.textContent = field.label;
                value.textContent = field.value;
                fields.appendChild(label); fields.appendChild(value);
            });
            row.appendChild(fields); section.appendChild(row);
        });
        if (typeof card.note === 'string' && card.note) {
            const note = document.createElement('p');
            note.textContent = card.note;
            section.appendChild(note);
        }
        container.appendChild(section);
    } else container.innerHTML = linkify(getReplyText(data));
    appendChatLinks(container, data.links);
    appendChatSources(container, data.sources);
    appendChatAnswerMeta(container, data, saved);
    if (data.report && !saved) appendChatReport(container, data.report);
    if (data.pending_action && !saved) appendChatAction(container, data.pending_action);
    else if (saved && data.action_preview === true) {
        const note = document.createElement('p');
        note.textContent = 'Saved preview. Ask again to prepare a new change.';
        container.appendChild(note);
    }
    else appendChatFeedback(container, data.response_id);
}

function appendChatReport(container, report) {
    if (!report || typeof report.csv !== 'string' || typeof report.filename !== 'string' || !/^hr3-(attendance|schedules|leave|timesheets)-\d{4}-\d{2}-\d{2}-\d{4}-\d{2}-\d{2}\.csv$/.test(report.filename)) return;
    const button = document.createElement('button');
    button.type = 'button'; button.className = 'chatbot-action-confirm'; button.textContent = 'Download CSV';
    button.addEventListener('click', () => {
        const url = URL.createObjectURL(new Blob(['\uFEFF', report.csv], { type: 'text/csv;charset=utf-8' }));
        const link = document.createElement('a'); link.href = url; link.download = report.filename;
        document.body.appendChild(link); link.click(); link.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    });
    const controls = document.createElement('div'); controls.className = 'chatbot-action-controls';
    controls.appendChild(button); container.appendChild(controls);
}

function appendChatAction(container, action) {
    if (!action || typeof action.token !== 'string' || !/^[a-f0-9]{32}$/.test(action.token)) return;
    const row = document.createElement('div');
    row.className = 'chatbot-action-controls';
    const confirm = document.createElement('button');
    confirm.type = 'button'; confirm.className = 'chatbot-action-confirm'; confirm.textContent = 'Confirm change';
    const cancel = document.createElement('button');
    cancel.type = 'button'; cancel.textContent = 'Cancel';
    const status = document.createElement('span');
    status.setAttribute('role', 'status');
    status.textContent = 'Nothing has changed yet. This preview expires in 10 minutes.';
    let finished = false;
    let sending = false;
    let attempted = false;
    cancel.addEventListener('click', () => {
        if (sending || finished || attempted) return;
        finished = true; confirm.disabled = true; cancel.disabled = true;
        status.textContent = 'Cancelled. No changes were made.';
    });
    confirm.addEventListener('click', async () => {
        if (sending || finished) return;
        if (!Number.isFinite(action.expires_at) || action.expires_at * 1000 <= Date.now()) {
            finished = true; confirm.disabled = true; cancel.disabled = true;
            status.textContent = 'This preview expired. Ask for a new preview.';
            return;
        }
        sending = true; attempted = true; confirm.disabled = true; cancel.disabled = true;
        status.textContent = 'Applying your confirmed change…';
        const abort = new AbortController();
        const timeout = setTimeout(() => abort.abort(), 30000);
        try {
            const response = await fetch(apiUrl, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': chatbotCsrfToken },
                body: new URLSearchParams({ action: 'confirm_hr_action', action_token: action.token }).toString(),
                signal: abort.signal,
            });
            const result = await response.json();
            if (!response.ok || result.success !== true) {
                finished = [401, 403, 409, 422].includes(response.status);
                status.textContent = typeof result.error === 'string' ? result.error : 'Could not confirm the change. Try again.';
                return;
            }
            finished = true;
            status.textContent = 'Change saved. Refresh the related page to see the updated records.';
            const answer = document.createElement('div');
            answer.className = 'chat-bubble chat-bot';
            renderChatAnswer(answer, result);
            const target = typeof chatContent === 'undefined' ? container : chatContent;
            target.appendChild(answer);
            target.scrollTop = target.scrollHeight;
            saveHistory('bot', chatHistoryPayload(result));
        } catch (_) {
            status.textContent = 'Confirmation was interrupted. Retry this same button to check or finish it safely.';
        } finally {
            clearTimeout(timeout); sending = false;
            confirm.disabled = finished; cancel.disabled = finished || attempted;
        }
    });
    row.appendChild(confirm); row.appendChild(cancel); row.appendChild(status);
    container.appendChild(row);
}

function appendChatAnswerMeta(container, data, saved = false) {
    const value = data.checked_at;
    if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+]08:00$/.test(value)) return;
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return;
    const time = document.createElement('time');
    time.className = 'chatbot-answer-meta';
    time.dateTime = value;
    const formatted = new Intl.DateTimeFormat('en-PH', { timeZone: 'Asia/Manila', dateStyle: 'medium', timeStyle: 'short' }).format(date);
    const source = data.data_available === false ? 'Data unavailable' : (data.provider === 'system' ? 'System data' : 'AI answer');
    time.textContent = `${saved ? 'Saved answer · ' : ''}Checked at ${formatted} (Asia/Manila) · ${source}`;
    time.style.display = 'block';
    container.appendChild(time);
}

function appendChatFeedback(container, responseId) {
    if (typeof responseId !== 'string' || !/^[a-f0-9]{32}$/.test(responseId)) return;
    const row = document.createElement('div');
    row.className = 'chatbot-feedback';
    const status = document.createElement('span');
    status.setAttribute('role', 'status');
    status.textContent = 'Was this helpful?';
    row.appendChild(status);
    const buttons = [];
    for (const [rating, label] of [['helpful', 'Helpful'], ['incorrect', 'Incorrect']]) {
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = label;
        button.setAttribute('aria-pressed', 'false');
        button.addEventListener('click', async () => {
            buttons.forEach(item => { item.disabled = true; });
            status.textContent = 'Saving feedback…';
            const abort = new AbortController();
            const timeout = setTimeout(() => abort.abort(), 10000);
            try {
                const response = await fetch(apiUrl, {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': chatbotCsrfToken },
                    body: new URLSearchParams({ action: 'feedback', response_id: responseId, rating }).toString(),
                    signal: abort.signal,
                });
                const result = await response.json();
                if (!response.ok || result.success !== true) {
                    status.textContent = [401, 403].includes(response.status) ? 'Refresh the page or sign in again to leave feedback.'
                        : ([404, 409].includes(response.status) ? 'Feedback is already recorded or no longer available.' : 'Could not save feedback. Try again.');
                    if (![401, 403, 404, 409].includes(response.status)) buttons.forEach(item => { item.disabled = false; });
                    return;
                }
                button.setAttribute('aria-pressed', 'true');
                status.textContent = 'Thank you for your feedback.';
                if (rating === 'incorrect') appendChatFeedbackDetail(container, responseId);
            } catch (_) {
                status.textContent = 'Could not save feedback. Try again.';
                buttons.forEach(item => { item.disabled = false; });
            } finally { clearTimeout(timeout); }
        });
        buttons.push(button); row.appendChild(button);
    }
    container.appendChild(row);
}

// After Incorrect: why it was wrong and, only if the box is ticked, share this one question and answer for review
// (docs/chatbot.md, "Reviewing wrong answers"). The box starts unticked.
const chatFeedbackReasons = [
    ['wrong_data', 'Wrong or missing data'], ['misunderstood', 'Misunderstood my question'],
    ['missing_policy', 'Did not know the policy or answer'], ['wrong_action', 'Wrong action or link'], ['other', 'Something else'],
];

function appendChatFeedbackDetail(container, responseId) {
    const form = document.createElement('div');
    form.className = 'chatbot-feedback-detail';
    const heading = document.createElement('strong');
    heading.textContent = 'What went wrong?';
    form.appendChild(heading);
    const reason = document.createElement('select');
    reason.setAttribute('aria-label', 'What went wrong?');
    for (const [value, label] of [['', 'Choose a reason…'], ...chatFeedbackReasons]) {
        const option = document.createElement('option');
        option.value = value; option.textContent = label;
        reason.appendChild(option);
    }
    form.appendChild(reason);
    const note = document.createElement('textarea');
    note.maxLength = 500;
    note.placeholder = 'What should it have said? (optional, no passwords or ID numbers)';
    note.setAttribute('aria-label', 'What should the answer have said? (optional)');
    form.appendChild(note);
    const shareLabel = document.createElement('label');
    shareLabel.className = 'chatbot-share';
    const share = document.createElement('input');
    share.type = 'checkbox'; share.checked = false;
    const shareText = document.createElement('span');
    shareText.textContent = 'Share this question and answer with the system admins so they can fix it. Your name, emails, phone, ID numbers and peso amounts are hidden first, admins do not see who sent it, and it is deleted after 90 days. You can delete it any time in Settings (profile menu).';
    shareLabel.appendChild(share); shareLabel.appendChild(shareText);
    form.appendChild(shareLabel);
    const buttons = document.createElement('div');
    buttons.className = 'chatbot-feedback-buttons';
    const send = document.createElement('button');
    send.type = 'button'; send.textContent = 'Send';
    const skip = document.createElement('button');
    skip.type = 'button'; skip.textContent = 'Skip';
    const status = document.createElement('span');
    status.setAttribute('role', 'status');
    buttons.appendChild(send); buttons.appendChild(skip); buttons.appendChild(status);
    form.appendChild(buttons);
    const controls = [reason, note, share, send, skip];
    let finished = false;
    skip.addEventListener('click', () => { if (!finished) { finished = true; form.hidden = true; } });
    send.addEventListener('click', async () => {
        if (finished) return;
        if (!chatFeedbackReasons.some(([value]) => value === reason.value)) { status.textContent = 'Choose a reason first.'; return; }
        controls.forEach(item => { item.disabled = true; });
        status.textContent = 'Sending…';
        const abort = new AbortController();
        const timeout = setTimeout(() => abort.abort(), 15000);
        try {
            const response = await fetch(apiUrl, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': chatbotCsrfToken },
                body: new URLSearchParams({ action: 'feedback_detail', response_id: responseId, reason: reason.value, note: String(note.value || '').slice(0, 500), share: share.checked ? '1' : '0' }).toString(),
                signal: abort.signal,
            });
            const result = await response.json();
            if (!response.ok || result.success !== true) {
                status.textContent = typeof result.error === 'string' ? result.error : 'Could not send. Try again.';
                if (response.status === 410) share.checked = false; // too old to share: it can still be sent without
                finished = [401, 403, 404, 409].includes(response.status);
                return;
            }
            finished = true;
            status.textContent = share.checked ? 'Thank you. Shared for review.' : 'Thank you. Your reason was saved (the answer was not shared).';
        } catch (_) {
            status.textContent = 'Could not send. Try again.';
        } finally {
            clearTimeout(timeout);
            controls.forEach(item => { item.disabled = finished; });
        }
    });
    container.appendChild(form);
}

function chatHistoryPayload(data) {
    const stored = { hr3_chat: 2, reply: getReplyText(data), card: data.card, checked_at: data.checked_at, provider: data.provider, response_id: data.response_id, data_available: data.data_available, action_preview: data.intent === 'action_preview',
        links: Array.isArray(data.links) ? data.links.filter(link => link && verifiedChatUrl(link.url)) : [], sources: data.sources };
    const json = JSON.stringify(stored);
    return new TextEncoder().encode(json).length < 60000 ? json : chatReplyForHistory(stored.reply, stored.sources, stored.links);
}

function parseChatHistory(message) {
    if (typeof message !== 'string') return null;
    try {
        const data = JSON.parse(message);
        return data && data.hr3_chat === 2 && typeof data.reply === 'string' ? data : null;
    } catch (_) { return null; }
}

function saveHistory(sender, message) {
    fetch(`${chatbotBasePath}/save-chat-history.php`, {
        method: "POST",
        headers: {"Content-Type": "application/x-www-form-urlencoded"},
        body: "sender=" + encodeURIComponent(sender) + "&message=" + encodeURIComponent(message),
        credentials: "same-origin"
    }).catch(() => {});
}

async function loadChatHistory() {
    const initialCount = chatContent.children.length;
    try {
        const res = await fetch(`${chatbotBasePath}/get-chat-history.php`);
        const history = await res.json();
        // A fast shortcut click while history loads must keep its new message.
        if (chatRequestState.sending || chatContent.children.length !== initialCount) return;
        if (!Array.isArray(history)) return;
        chatContent.innerHTML = "";
        history.forEach(msg => {
            const div = document.createElement("div");
            div.className = msg.sender==="user"?"chat-bubble chat-user":"chat-bubble chat-bot";
            if (msg.sender === "user") div.textContent = msg.message;
            else {
                const saved = parseChatHistory(msg.message);
                if (saved) renderChatAnswer(div, saved, true);
                else div.innerHTML = linkify(msg.message);
            }
            chatContent.appendChild(div);
        });
        chatContent.scrollTop = chatContent.scrollHeight;
    } catch (e) {
        console.log("Error loading history:", e);
    }
}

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
