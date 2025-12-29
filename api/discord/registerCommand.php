<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Load env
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
loadEnv(__DIR__ . '/../../.env');

// Config
$botToken = getenv('DISCORD_BOT_TOKEN');
$appId    = getenv('DISCORD_CLIENT_ID'); // Application ID
$guildId  = getenv('DISCORD_GUILD_ID');  // Your testing guild ID

$url = "https://discord.com/api/v10/applications/$appId/guilds/$guildId/commands";

// Command payload
$data = [
    "name" => "request_shift",
    "type" => 1, // Slash command
    "description" => "Request a shift for a specific date",
    "options" => [
        ["name"=>"date", "description"=>"Shift date (YYYY-MM-DD)", "type"=>3, "required"=>true],
        ["name"=>"type", "description"=>"Type of request", "type"=>3, "required"=>true],
        ["name"=>"shift", "description"=>"Shift code", "type"=>3, "required"=>false],
        ["name"=>"notes", "description"=>"Notes", "type"=>3, "required"=>false]
    ]
];

// Send POST to Discord API
$ch = curl_init($url);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "Authorization: Bot $botToken",
    "Content-Type: application/json"
]);
curl_setopt($ch, CURLOPT_POST, 1);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$response = curl_exec($ch);
curl_close($ch);

echo $response;
