<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

/* =========================
   LOAD ENV
========================= */

function loadEnv($path) {
    if (!file_exists($path)) return;

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);

        // Skip comments and empty lines
        if ($line === '' || str_starts_with($line, '#')) continue;

        // Split by first '=' only
        [$name, $value] = explode('=', $line, 2);

        // Remove surrounding quotes
        $value = trim($value, "\"'");

        // Set environment variable
        putenv("$name=$value");
        $_ENV[$name] = $value;
        $_SERVER[$name] = $value; // optional, sometimes useful
    }
}

// Automatically detect environment
if (isset($_SERVER['HTTP_HOST']) && str_contains($_SERVER['HTTP_HOST'], 'localhost')) {
    // Local environment
    $envPath = __DIR__ . '/../../.env';
} else {
    // Online / production
    $envPath = __DIR__ . '/../../../.env';
}

// Load .env file
loadEnv($envPath);
/* =========================
   CONFIG
========================= */

$botToken  = getenv('DISCORD_BOT_TOKEN');
$appId     = getenv('DISCORD_CLIENT_ID'); // Your bot's application ID
$guildId   = getenv('DISCORD_GUILD_ID');  // Your testing server (guild) ID

$url = "https://discord.com/api/v10/applications/$appId/guilds/$guildId/commands";

/* =========================
   SLASH COMMAND PAYLOAD
========================= */
$data = [
    "name" => "request_shift",
    "type" => 1, // 1 = Slash command
    "description" => "Request a shift for a specific date",
    "options" => [
        [
            "name" => "date",
            "description" => "Shift date (YYYY-MM-DD)",
            "type" => 3,
            "required" => true
        ],
        [
            "name" => "type",
            "description" => "Type of request (e.g., day_off, regular)",
            "type" => 3,
            "required" => true
        ],
        [
            "name" => "shift",
            "description" => "Shift code (optional)",
            "type" => 3,
            "required" => false
        ],
        [
            "name" => "notes",
            "description" => "Additional notes (optional)",
            "type" => 3,
            "required" => false
        ]
    ]
];

/* =========================
   SEND TO DISCORD
========================= */
$ch = curl_init($url);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "Authorization: Bot $botToken",
    "Content-Type: application/json"
]);
curl_setopt($ch, CURLOPT_POST, 1);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

$response = curl_exec($ch);
$httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

/* =========================
   OUTPUT RESULT
========================= */
echo "HTTP Status: $httpcode\n";
echo "Response: $response\n";
