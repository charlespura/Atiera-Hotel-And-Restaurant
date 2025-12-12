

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
      <span>ATIERAbot</span>
    </div>

    <div class="flex gap-2">
      <button id="zoomBtn" class="bg-gray-700 p-2 rounded-full">⛶</button>
      <button id="closeBtn" class="bg-gray-700 p-2 rounded-full">✖</button>
    </div>
  </div>

  <!-- Chat Content -->
  <div id="chatContent" class="p-4 text-white flex flex-col gap-2 overflow-y-auto flex-1"></div>

  <!-- Input -->
  <div class="p-3 bg-gray-900 border-t border-gray-700 flex gap-2">
    <input id="userInput" type="text" placeholder="Type a message..."
           class="flex-1 rounded-lg px-3 py-2 text-black text-sm">
    <button id="sendBtn" class="bg-blue-600 px-3 py-2 text-white rounded-lg">Send</button>
  </div>
</div>
<script>
const box = document.getElementById("chatbotBox");
const chatContent = document.getElementById("chatContent");
const toggleBtn = document.getElementById("chatbotToggle");
const closeBtn = document.getElementById("closeBtn");
const zoomBtn = document.getElementById("zoomBtn");
const sendBtn = document.getElementById("sendBtn");
const userInput = document.getElementById("userInput");

/* ------------------------------
   Restore chatbot state from localStorage
------------------------------- */
function restoreChatbotState() {
    const state = localStorage.getItem("chatbotOpen");
    if (state === "true") {
        openChatbot();
    }
}

/* ------------------------------
   Open/Close functions
------------------------------- */
function openChatbot() {
    box.style.opacity = 1;
    box.style.scale = 1;
    box.style.pointerEvents = "auto";
    localStorage.setItem("chatbotOpen", "true");
    loadChatHistory();
}

function closeChatbot() {
    box.style.opacity = 0;
    box.style.scale = 0.95;
    box.style.pointerEvents = "none";
    localStorage.setItem("chatbotOpen", "false");
}

/* ------------------------------
   Event listeners
------------------------------- */
toggleBtn.addEventListener("click", openChatbot);
closeBtn.addEventListener("click", closeChatbot);
zoomBtn.addEventListener("click", () => box.classList.toggle("fullscreen"));

sendBtn.addEventListener("click", sendMessage);
userInput.addEventListener("keypress", e => {
    if(e.key === "Enter") sendMessage();
});

/* ------------------------------
   Chat history loader
------------------------------- */
async function loadChatHistory() {
    try {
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
    } catch(err) {
        console.error("Failed to load chat history:", err);
    }
}

/* ------------------------------
   Send message
------------------------------- */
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
        const res = await fetch("/public_html/chatbot_api2.php", {
            method: "POST",
            headers: { "Content-Type": "application/x-www-form-urlencoded" },
            body: "message=" + encodeURIComponent(msg)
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

/* ------------------------------
   Initialize
------------------------------- */
restoreChatbotState();
</script>


</body>
</html>
