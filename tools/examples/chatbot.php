<?php
require_once dirname(__DIR__, 2) . '/bootstrap/paths.php';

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
loadEnv(APP_ROOT . '/.env');

$apiKey = getenv('GEMINI_API_KEY');

// Your example employee ID
$employeeId = '68a01f412773c';

// Handle POST request for chatbot
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['message'])) {
    header('Content-Type: application/json');
    $message = trim($_POST['message']);
    if (!$message) {
        echo json_encode(['error' => ['message' => 'Message cannot be empty']]);
        exit;
    }

    // Check if the user asked about schedule
    if (stripos($message, 'schedule') !== false) {
        // Call the Time and Attendance API
        $apiUrl = "https://hr3.atierahotelandrestaurant.com/api/TimeAndAttendance.php?employeeId={$employeeId}";
        $ch = curl_init($apiUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        $response = curl_exec($ch);
        if (curl_errno($ch)) {
            echo json_encode(['error' => ['message' => curl_error($ch)]]);
            exit;
        }
        curl_close($ch);

        $scheduleData = json_decode($response, true);
        if (!$scheduleData || empty($scheduleData)) {
            echo json_encode(['candidates' => [['content' => ['parts' => [['text' => 'No schedule found for today.']]]]]]);
        } else {
            $scheduleText = "Your schedule today:\n";
            foreach ($scheduleData as $shift) {
                $scheduleText .= "- " . ($shift['time'] ?? 'N/A') . " at " . ($shift['location'] ?? 'Unknown') . "\n";
            }
            echo json_encode(['candidates' => [['content' => ['parts' => [['text' => $scheduleText]]]]]]);
        }
        exit;
    }

    // Otherwise, fallback to Gemini
    $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=" . urlencode($apiKey);
    $payload = [
        "contents" => [
            [
                "role" => "user",
                "parts" => [
                    ["text" => $message]
                ]
            ]
        ],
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
        echo json_encode(['error' => ['message' => curl_error($ch)]]);
        exit;
    }

    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $data = json_decode($response, true);

    if ($httpCode >= 400) {
        $errorMsg = $data['error']['message'] ?? 'Unknown API error';
        echo json_encode(['error' => ['message' => $errorMsg]]);
        exit;
    }

    echo json_encode($data);
    exit;
}
?>

<?php if (session_status() === PHP_SESSION_NONE) { session_start(); } ?>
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
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include APP_ROOT . '/resources/views/partials/assets.php'; ?>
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

    chatDiv.innerHTML += `<div class="message user"><b>You:</b> ${message}</div>`;
    messageInput.value = '';
    chatDiv.scrollTop = chatDiv.scrollHeight;

    try {
        const res = await fetch('', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'message=' + encodeURIComponent(message)
        });

        const data = await res.json();
        let botReply = '';

        if (data.candidates && data.candidates[0]?.content?.parts?.[0]?.text) {
            botReply = data.candidates[0].content.parts[0].text;
        } else if (data.error?.message) {
            botReply = 'Error: ' + data.error.message;
        } else {
            botReply = JSON.stringify(data);
        }

        chatDiv.innerHTML += `<div class="message bot"><b>Bot:</b> ${botReply}</div>`;
        chatDiv.scrollTop = chatDiv.scrollHeight;

    } catch (err) {
        chatDiv.innerHTML += `<div class="message bot"><b>Bot:</b> Fetch error: ${err.message}</div>`;
    }
}
</script>
</body>
</html>
