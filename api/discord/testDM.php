<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// --------------------
// Load .env (if you store the bot token there)
// --------------------
function loadEnv($path) {
    if (!file_exists($path)) return;
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if (!$line || strpos($line, '#') === 0) continue;

        if (strpos($line, '=') !== false) {
            list($name, $value) = explode('=', $line, 2);
            $value = trim($value);
            $value = preg_replace('/^["\'](.*)["\']$/', '$1', $value);
            putenv(trim($name) . "=" . $value);
            $_ENV[trim($name)] = $value;
        }
    }
}

// Adjust path to your .env file
loadEnv(__DIR__ . '/../../.env');

// --------------------
// Database connection
// --------------------
$host = 'localhost';
$user = 'root';
$pass = '';
$db   = 'hr3_maindbhr3';

$shiftConn = new mysqli($host, $user, $pass, $db);
if ($shiftConn->connect_error) {
    die("Connection failed: " . $shiftConn->connect_error);
}

// --------------------
// Discord DM function
// --------------------
function send_test_discord_dm($shiftConn, $employeeId, $message) {
    // Fetch Discord ID
    $stmt = $shiftConn->prepare("SELECT discord_id FROM employee_discord WHERE employee_id = ?");
    $stmt->bind_param("s", $employeeId);
    $stmt->execute();
    $data = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$data || empty($data["discord_id"])) {
        echo "Error: No Discord ID found for employee_id=$employeeId\n";
        return;
    }

    $discord_id = trim($data["discord_id"]);
    echo "Discord ID: $discord_id\n";

    // Get bot token
    $bot_token = getenv("DISCORD_BOT_TOKEN");
    if (!$bot_token) {
        echo "Error: DISCORD_BOT_TOKEN not set\n";
        return;
    }

    // Step 1: Create DM channel
    $url = "https://discord.com/api/v10/users/@me/channels";
    $payload = ["recipient_id" => $discord_id];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER => [
            "Authorization: Bot $bot_token",
            "Content-Type: application/json"
        ],
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_RETURNTRANSFER => true
    ]);

    $res = curl_exec($ch);
    if ($res === false) {
        echo "cURL error: " . curl_error($ch) . "\n";
        curl_close($ch);
        return;
    }
    curl_close($ch);

    $dmData = json_decode($res, true);
    if (!isset($dmData["id"])) {
        echo "Error creating DM channel: " . $res . "\n";
        return;
    }

    $channel_id = $dmData["id"];
    echo "DM channel created: $channel_id\n";

    // Step 2: Send the message
    $url = "https://discord.com/api/v10/channels/$channel_id/messages";
    $payload = ["content" => $message];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER => [
            "Authorization: Bot $bot_token",
            "Content-Type: application/json"
        ],
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_RETURNTRANSFER => true
    ]);

    $res = curl_exec($ch);
    if ($res === false) {
        echo "cURL error sending message: " . curl_error($ch) . "\n";
        curl_close($ch);
        return;
    }
    curl_close($ch);

    $msgResponse = json_decode($res, true);
    if (isset($msgResponse["id"])) {
        echo "Message sent successfully! message_id=" . $msgResponse["id"] . "\n";
    } else {
        echo "Failed to send message. Response: " . $res . "\n";
    }
}

// --------------------
// Run test
// --------------------
$employeeId = "68aa92346fc12"; // your employee ID
$message = "Hello! This is a test DM from the bot.";

send_test_discord_dm($shiftConn, $employeeId, $message);
?>
