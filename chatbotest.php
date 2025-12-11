<?php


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
loadEnv(__DIR__ . '/.env');

$apiKey = getenv('GEMINI_API_KEY2');

if (isset($_POST['message'])) {
    $message = $_POST['message'];

    // Correct REST endpoint for text generation
    $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=" . urlencode($apiKey);

    // Correct request body
    $payload = [
        "contents" => [
            [
                "role" => "user",
                "parts" => [
                    ["text" => $message]
                ]
            ]
        ],
        // Optional generation config (safe defaults)
        "generationConfig" => [
            "maxOutputTokens" => 150,
            "temperature" => 0.7
        ]
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));

    $response = curl_exec($ch);
    if (curl_errno($ch)) {
        echo json_encode(["error" => curl_error($ch)]);
        exit;
    }
    curl_close($ch);

    echo $response;
    exit;
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Gemini Chatbot</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 40px; }
        #chat { border: 1px solid #ccc; padding: 10px; height: 300px; overflow-y: scroll; margin-bottom: 10px; }
        #message { width: 80%; padding: 5px; }
        button { padding: 5px 10px; }
        .user { color: blue; }
        .bot { color: green; }
        .message { margin: 5px 0; }
    </style>
</head>
<body>
    <h1>Gemini Chatbot</h1>
    <div id="chat"></div>
    <input type="text" id="message" placeholder="Type your message..." />
    <button onclick="sendMessage()">Send</button>

<script>
async function sendMessage() {
    const messageInput = document.getElementById('message');
    const chatDiv = document.getElementById('chat');
    const message = messageInput.value.trim();
    if (!message) return;

    chatDiv.innerHTML += '<div class="message user"><b>You:</b> ' + message + '</div>';
    messageInput.value = '';
    chatDiv.scrollTop = chatDiv.scrollHeight;

    const res = await fetch('', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'message=' + encodeURIComponent(message)
    });
    const data = await res.json();

    let botReply = '';
    if (data.candidates && data.candidates[0] && data.candidates[0].content &&
        data.candidates[0].content.parts && data.candidates[0].content.parts[0]) {
        botReply = data.candidates[0].content.parts[0].text;
    } else if (data.error) {
        botReply = 'Error: ' + data.error.message;
    } else {
        botReply = JSON.stringify(data);
    }

    chatDiv.innerHTML += '<div class="message bot"><b>Bot:</b> ' + botReply + '</div>';
    chatDiv.scrollTop = chatDiv.scrollHeight;
}
</script>
</body>
</html>
