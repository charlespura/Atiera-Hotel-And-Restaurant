<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
error_reporting(E_ALL);

require_once __DIR__ . '/../../config/database/connection.php';

require_once __DIR__ . '/../../app/Support/env.php';
// Discord settings from the project's .env through hr3_env() (the old copy-pasted loader read a .env outside the project).
foreach (['DISCORD_BOT_TOKEN', 'DISCORD_CLIENT_ID', 'DISCORD_CLIENT_SECRET', 'DISCORD_REDIRECT_URI'] as $hr3EnvKey) {
    $hr3EnvValue = hr3_env($hr3EnvKey);
    if ($hr3EnvValue !== null && getenv($hr3EnvKey) === false) {
        putenv($hr3EnvKey . '=' . $hr3EnvValue);
        $_ENV[$hr3EnvKey] = $hr3EnvValue;
    }
}

function sendDiscordDM($bot_token, $discord_id, $message) {
    // Create DM channel
    $url = "https://discord.com/api/v10/users/@me/channels";
    $data = ['recipient_id' => $discord_id];
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bot $bot_token",
        "Content-Type: application/json"
    ]);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $res = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode !== 200) {
        return false;
    }

    $res_data = json_decode($res, true);
    $channel_id = $res_data['id'] ?? null;

    if ($channel_id) {
        // Send message
        $url = "https://discord.com/api/v10/channels/$channel_id/messages";
        // allowed_mentions: text people typed (reasons, guest comments) can never ping @everyone, @here or a role.
        $data = ['content' => mb_substr($message, 0, 2000), 'allowed_mentions' => ['parse' => []]];
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Authorization: Bot $bot_token",
            "Content-Type: application/json"
        ]);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_exec($ch);
        $messageCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $messageCode === 200;
    }
    return false;
}

/**
 * Check if employee has Discord connected and notification enabled
 */
function checkEmployeeDiscordPreference($conn, $employee_id) {
    $sql = "
        SELECT 
            ed.discord_id,
            ed.username,
            np.is_discord_enabled
        FROM employee_discord ed
        LEFT JOIN notification_preferences np ON np.employee_id = ed.employee_id
        WHERE ed.employee_id = ?
    ";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $employee_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    
    return $data;
}
?>