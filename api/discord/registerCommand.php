<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

/* =========================
   LOAD ENV FUNCTION
========================= */
function loadEnv($path) {
    if (!file_exists($path)) return;
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) continue;
        [$name, $value] = explode('=', $line, 2);
        $value = trim($value, "\"'");
        putenv("$name=$value");
        $_ENV[$name] = $value;
    }
}

/* =========================
   AUTO DETECT ENV
========================= */
$envPath = (isset($_SERVER['HTTP_HOST']) && str_contains($_SERVER['HTTP_HOST'], 'localhost')) 
           ? __DIR__ . '/../../.env' 
           : __DIR__ . '/../../../.env';
loadEnv($envPath);

/* =========================
   CONFIG
========================= */
$botToken  = getenv('DISCORD_BOT_TOKEN');
$appId     = getenv('DISCORD_CLIENT_ID');
$guildId   = getenv('DISCORD_GUILD_ID');

include __DIR__ . '/../../dbconnection/mainDb.php';
$employee_id = $employee_id ?? '68a01f412773c';

/* =========================
   CHECK IF EMPLOYEE IS LINKED
========================= */
$stmt = $conn->prepare("SELECT discord_id FROM employee_discord WHERE employee_id=?");
$stmt->bind_param("s", $employee_id);
$stmt->execute();
$result = $stmt->get_result();
$discord_data = $result->fetch_assoc();
$stmt->close();

$connected = !empty($discord_data['discord_id']); // true if linked

/* =========================
   BUILD DISCORD OAUTH2 LINK
========================= */
$client_id = $appId;
$redirect_uri = 'https://hr3.atierahotelandrestaurant.com/shift/discord_callback.php';
$permissions = '2147592672';
$scope = 'bot%20applications.commands';

$discord_link = "https://discord.com/oauth2/authorize?client_id=$client_id&redirect_uri=" . urlencode($redirect_uri) .
                "&response_type=code&scope=$scope&permissions=$permissions&state=" . urlencode($employee_id);

$bot_invite_link = "https://discord.com/oauth2/authorize?client_id=$client_id&scope=bot%20applications.commands&permissions=$permissions";

if (!$connected) {
    echo "<a href='$discord_link'>🔗 Connect your Discord account</a><br>";
} else {
    echo "✅ Your Discord account is already linked.<br>";
    echo "Discord ID: " . $discord_data['discord_id'] . "<br>";
}

/* =========================
   CHECK IF BOT IS IN GUILD
========================= */
$guildCheckUrl = "https://discord.com/api/v10/users/@me/guilds";
$ch = curl_init($guildCheckUrl);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "Authorization: Bot $botToken",
    "Content-Type: application/json"
]);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$guilds = json_decode(curl_exec($ch), true);
curl_close($ch);

$bot_in_guild = false;
if (is_array($guilds)) {
    foreach ($guilds as $g) {
        if (isset($g['id']) && $g['id'] == $guildId) {
            $bot_in_guild = true;
            break;
        }
    }
}

/* =========================
   SLASH COMMAND DATA
========================= */
$command_data = [
    "name" => "request_shift",
    "type" => 1,
    "description" => "Request a shift for a specific date",
    "options" => [
        ["name"=>"date","description"=>"Shift date (YYYY-MM-DD)","type"=>3,"required"=>true],
        ["name"=>"type","description"=>"Type of request (day_off, regular, etc.)","type"=>3,"required"=>true],
        ["name"=>"shift","description"=>"Shift code (optional)","type"=>3,"required"=>false],
        ["name"=>"notes","description"=>"Additional notes (optional)","type"=>3,"required"=>false]
    ]
];

/* =========================
   DEBUG OUTPUT - JSON PAYLOAD
========================= */
echo "<pre>DEBUG: JSON Payload being sent to Discord:\n";
echo json_encode($command_data, JSON_PRETTY_PRINT);
echo "</pre>";

/* =========================
   REGISTER OR UPDATE SLASH COMMAND
========================= */
if ($bot_in_guild) {
    $command_url = "https://discord.com/api/v10/applications/$appId/guilds/$guildId/commands";

    // Get all existing commands
    $ch = curl_init($command_url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bot $botToken",
        "Content-Type: application/json"
    ]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $existing_commands = json_decode(curl_exec($ch), true);
    curl_close($ch);

    // Check if "request_shift" exists
    $update_url = null;
    if (is_array($existing_commands)) {
        foreach ($existing_commands as $cmd) {
            if ($cmd['name'] === 'request_shift') {
                $update_url = $command_url . '/' . $cmd['id'];
                break;
            }
        }
    }

    // POST to create or PATCH to update
    $ch = curl_init($update_url ?? $command_url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bot $botToken",
        "Content-Type: application/json"
    ]);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $update_url ? 'PATCH' : 'POST');
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($command_data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $response = curl_exec($ch);
    $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    echo "<br>Slash Command Registration:<br>HTTP Status: $httpcode<br>Response: <pre>$response</pre><br>";
} else {
    echo "<br>❌ Bot is not in the guild or missing permissions. Add the bot using the invite link:<br>";
    echo "<a href='$bot_invite_link'>$bot_invite_link</a><br>";
}
?>
