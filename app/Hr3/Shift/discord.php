<?php

/**
 * Linking an employee's Discord account (shift reminders and schedule messages by DM).
 *
 * The "Connect with Discord" link (Roster, Settings) carries a one-time token kept in the session, not the employee
 * id: hr3/shift/discord-callback.php links the Discord account to whoever is signed in, and only when the token matches,
 * so nobody can link someone else's profile or be tricked into linking theirs.
 *
 * DISCORD_CLIENT_ID comes from .env (app/Support/system/env.php), with the app's public client id as the fallback;
 * DISCORD_REDIRECT_URI, DISCORD_CLIENT_SECRET and DISCORD_BOT_TOKEN only from .env (the old default redirect
 * pointed at a domain that is no longer owned). The redirect must match one listed in the Discord developer portal.
 */
require_once dirname(__DIR__, 2) . '/Support/system/env.php';

function hr3_discord_setting(string $key): string
{
    $defaults = [
        'DISCORD_CLIENT_ID' => '1418948681310404670',
    ];
    $value = app_env($key);
    return (string) ($value !== null && $value !== '' ? $value : ($defaults[$key] ?? ''));
}

/** The "Connect with Discord" address for the signed-in employee; $back is where the callback returns (an app path). */
function hr3_discord_link(string $back): string
{
    $_SESSION['discord_oauth_state'] = bin2hex(random_bytes(16));
    $_SESSION['discord_oauth_back'] = $back;
    return 'https://discord.com/oauth2/authorize?' . http_build_query([
        'client_id' => hr3_discord_setting('DISCORD_CLIENT_ID'),
        'redirect_uri' => hr3_discord_setting('DISCORD_REDIRECT_URI'),
        'response_type' => 'code',
        'scope' => 'identify bot applications.commands',
        'permissions' => '2147592672', // send messages and embeds
        'state' => $_SESSION['discord_oauth_state'],
    ], '', '&', PHP_QUERY_RFC3986);
}

/** A Discord API call: ['status' => HTTP code, 'body' => decoded JSON or null]. */
function hr3_discord_request(string $method, string $url, array $headers, ?string $body = null): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $response = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['status' => $status, 'body' => is_string($response) ? json_decode($response, true) : null];
}

/**
 * Finish linking: check the one-time token, exchange the code, save the Discord account for $employeeId and send a
 * welcome DM. Returns ['ok' => bool, 'message' => string].
 */
function hr3_discord_complete(string $employeeId, string $state, string $code): array
{
    $expected = (string) ($_SESSION['discord_oauth_state'] ?? '');
    unset($_SESSION['discord_oauth_state']);
    if ($expected === '' || $state === '' || !hash_equals($expected, $state)) {
        return ['ok' => false, 'message' => 'This Discord link has expired. Open Connect with Discord again.'];
    }
    if ($code === '') {
        return ['ok' => false, 'message' => 'Discord did not finish the connection. Try again.'];
    }
    $token = hr3_discord_request('POST', 'https://discord.com/api/oauth2/token', ['Content-Type: application/x-www-form-urlencoded'], http_build_query([
        'client_id' => hr3_discord_setting('DISCORD_CLIENT_ID'),
        'client_secret' => hr3_discord_setting('DISCORD_CLIENT_SECRET'),
        'grant_type' => 'authorization_code',
        'code' => $code,
        'redirect_uri' => hr3_discord_setting('DISCORD_REDIRECT_URI'),
    ]));
    $accessToken = (string) ($token['body']['access_token'] ?? '');
    if ($accessToken === '') {
        error_log('Discord token exchange failed with HTTP ' . $token['status']);
        return ['ok' => false, 'message' => 'Discord did not accept the connection. Try again.'];
    }
    $user = hr3_discord_request('GET', 'https://discord.com/api/users/@me', ['Authorization: Bearer ' . $accessToken]);
    $discordId = (string) ($user['body']['id'] ?? '');
    if ($discordId === '') {
        return ['ok' => false, 'message' => 'Discord did not share your account. Try again.'];
    }
    $username = (string) ($user['body']['username'] ?? '');
    $discriminator = (string) ($user['body']['discriminator'] ?? '');
    $fullUsername = $discriminator !== '' && $discriminator !== '0' ? $username . '#' . $discriminator : $username;

    hr_exec(
        'INSERT INTO employee_discord (employee_id, discord_id, username) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE discord_id = VALUES(discord_id), username = VALUES(username), updated_at = NOW()',
        [$employeeId, $discordId, $fullUsername]
    );
    hr_audit('hr3.discord.link', ['employee_id' => $employeeId], null, ['description' => 'Linked a Discord account (' . $fullUsername . ')']);

    // Welcome DM from the bot; linking still counts if it fails.
    $botToken = hr3_discord_setting('DISCORD_BOT_TOKEN');
    if ($botToken !== '') {
        $bot = ['Authorization: Bot ' . $botToken, 'Content-Type: application/json'];
        $dm = hr3_discord_request('POST', 'https://discord.com/api/v10/users/@me/channels', $bot, json_encode(['recipient_id' => $discordId]));
        $channel = (string) ($dm['body']['id'] ?? '');
        if ($channel !== '') {
            hr3_discord_request('POST', 'https://discord.com/api/v10/channels/' . rawurlencode($channel) . '/messages', $bot, json_encode([
                'content' => "👋 Hello **$fullUsername**!\n\nYour Discord account has been successfully linked to your Atiera HR profile.\nWelcome aboard! 🎉",
            ]));
        }
    }
    return ['ok' => true, 'message' => 'Discord connected as ' . $fullUsername . '.'];
}
