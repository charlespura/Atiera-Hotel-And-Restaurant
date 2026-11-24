<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
include __DIR__ . '/../../config/database/main.php';

/**
 * Load .env file manually
 */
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
            putenv("$name=$value");
            $_ENV[$name] = $value;
        }
    }
}

// Load environment variables
loadEnv(__DIR__ . '/../../../.env');

// loadEnv(__DIR__ . '/../../../.env');


// Config from .env
$client_id     = getenv('DISCORD_CLIENT_ID');
$client_secret = getenv('DISCORD_CLIENT_SECRET');
$redirect_uri  = getenv('DISCORD_REDIRECT_URI');
$bot_token     = getenv('DISCORD_BOT_TOKEN');

$token_url = 'https://discord.com/api/oauth2/token';
$user_url  = 'https://discord.com/api/users/@me';

// 1️⃣ Get OAuth parameters
$employee_id = $_GET['state'] ?? null;
$code        = $_GET['code'] ?? null;

if (!$employee_id || !$code) {
    die("Error: Missing employee_id or OAuth code.");
}

// 2️⃣ Exchange code for access token
$data = [
    'client_id'     => $client_id,
    'client_secret' => $client_secret,
    'grant_type'    => 'authorization_code',
    'code'          => $code,
    'redirect_uri'  => $redirect_uri,
    'scope'         => 'identify'
];

$options = [
    'http' => [
        'header'  => "Content-Type: application/x-www-form-urlencoded\r\n",
        'method'  => 'POST',
        'content' => http_build_query($data),
    ],
];

$context = stream_context_create($options);
$response = file_get_contents($token_url, false, $context);
if ($response === FALSE) {
    die("Error fetching access token from Discord.");
}

$tokenData = json_decode($response, true);
$access_token = $tokenData['access_token'] ?? null;
if (!$access_token) {
    die("Error: Invalid access token response.");
}

// 3️⃣ Fetch Discord user info
$options = [
    'http' => [
        'header' => "Authorization: Bearer $access_token\r\n",
        'method' => 'GET'
    ]
];
$context = stream_context_create($options);
$userResponse = file_get_contents($user_url, false, $context);
if ($userResponse === FALSE) {
    die("Error fetching Discord user info.");
}

$userData = json_decode($userResponse, true);
$discord_id = $userData['id'] ?? null;
$username   = $userData['username'] ?? null;
$discriminator = $userData['discriminator'] ?? null;
$full_username = $username ? $username . '#' . $discriminator : null;

if (!$discord_id) {
    die("Error: Discord ID not found.");
}

// 4️⃣ Save to database
$stmt = $conn->prepare("
    INSERT INTO employee_discord (employee_id, discord_id, username)
    VALUES (?, ?, ?)
    ON DUPLICATE KEY UPDATE
        username = VALUES(username),
        updated_at = NOW()
");
$stmt->bind_param("sss", $employee_id, $discord_id, $full_username);
if (!$stmt->execute()) {
    die("DB Error: " . $stmt->error);
}
$stmt->close();

// 5️⃣ Send welcome message via your bot
$welcome_message = "👋 Hello **$full_username**!\n\nYour Discord account has been successfully linked to your Atiera HR profile.\nWelcome aboard! 🎉";

// Create DM channel
$dm_channel_url = "https://discord.com/api/v10/users/@me/channels";
$payload = json_encode(["recipient_id" => $discord_id]);

$ch = curl_init($dm_channel_url);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "Authorization: Bot $bot_token",
    "Content-Type: application/json"
]);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
$dm_response = curl_exec($ch);
curl_close($ch);

$dm_data = json_decode($dm_response, true);
$channel_id = $dm_data['id'] ?? null;

if ($channel_id) {
    // Send the message
    $message_url = "https://discord.com/api/v10/channels/$channel_id/messages";
    $message_payload = json_encode(["content" => $welcome_message]);

    $ch = curl_init($message_url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bot $bot_token",
        "Content-Type: application/json"
    ]);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $message_payload);
    curl_exec($ch);
    curl_close($ch);
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Success</title>
<style>
    body {
        display: flex;
        flex-direction: column;
        justify-content: center;
        align-items: center;
        height: 100vh;
        background: #f4f7fb;
        font-family: "Poppins", sans-serif;
        text-align: center;
    }
    .success-box {
        background: white;
        padding: 40px 60px;
        border-radius: 20px;
        box-shadow: 0 8px 30px rgba(0,0,0,0.1);
        animation: pop 0.5s ease;
    }
    @keyframes pop {
        from { transform: scale(0.8); opacity: 0; }
        to { transform: scale(1); opacity: 1; }
    }
    .checkmark {
        font-size: 60px;
        color: #28a745;
        margin-bottom: 20px;
    }
    h2 {
        margin: 0;
        color: #333;
    }
    p {
        color: #777;
    }
</style>
<script>
    // Auto redirect after 2 seconds
    setTimeout(() => {
        window.location.href = "https://hr3.atierahotelandrestaurant.com/shift/assignShift.php";
    }, 2000);
</script>
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body>
    <div class="success-box">
        <div class="checkmark">✅</div>
        <h2>Discord Linked Successfully!</h2>
        <p>Redirecting you back to the Leave Page...</p>
    </div>
</body>
</html>
