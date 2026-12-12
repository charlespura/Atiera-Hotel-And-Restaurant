<?php

namespace App\Hr3\Shift;

use App\Support\Audit\AuditTrail;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

final class DiscordLinkService
{
    public function __construct(private AuditTrail $audit) {}

    /**
     * The "Connect with Discord" address: stores a one-time state and the page to come back to ($back, a path the
     * callback accepts) in the legacy session, which DiscordCallbackController reads (legacy hr3_discord_link()).
     *
     * @param  array<string, mixed>  $legacy  the request's atiera.legacy_session
     */
    public function start(array $legacy, string $back): string
    {
        $clientId = (string) config('services.discord.client_id', '');
        $redirectUri = (string) config('services.discord.redirect_uri', '');
        abort_if($clientId === '' || $redirectUri === '', 503, 'Discord OAuth is not configured.');
        $state = bin2hex(random_bytes(16));
        $this->writeLegacySession($legacy, ['discord_oauth_state' => $state, 'discord_oauth_back' => $back]);

        return 'https://discord.com/oauth2/authorize?'.http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'identify bot applications.commands',
            'permissions' => '2147592672', // send messages and embeds
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** @param array<string, mixed> $legacy @param array<string, mixed> $values */
    private function writeLegacySession(array $legacy, array $values): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        if (session_id() !== $legacy['session_id']) {
            session_id((string) $legacy['session_id']);
        }
        if (! @session_start(['cache_limiter' => ''])) {
            abort(500, 'Could not update the legacy session.');
        }
        if ((string) ($_SESSION['user_id'] ?? '') === (string) $legacy['user_id']) {
            foreach ($values as $key => $value) {
                $_SESSION[$key] = $value;
            }
        }
        session_write_close();
    }

    /** @return array{ok: bool, message: string} */
    public function complete(string $employeeId, string $expectedState, string $state, string $code): array
    {
        if ($expectedState === '' || $state === '' || ! hash_equals($expectedState, $state)) {
            return ['ok' => false, 'message' => 'This Discord link has expired. Open Connect with Discord again.'];
        }
        if ($code === '') {
            return ['ok' => false, 'message' => 'Discord did not finish the connection. Try again.'];
        }

        $clientId = (string) config('services.discord.client_id', '');
        $clientSecret = (string) config('services.discord.client_secret', '');
        $redirectUri = (string) config('services.discord.redirect_uri', '');
        if ($clientId === '' || $clientSecret === '' || $redirectUri === '') {
            Log::error('Discord OAuth is not fully configured.');

            return ['ok' => false, 'message' => 'Discord is not configured. Contact your administrator.'];
        }

        try {
            $tokenResponse = Http::asForm()->acceptJson()->timeout(15)->post('https://discord.com/api/oauth2/token', [
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $redirectUri,
            ]);
        } catch (ConnectionException $exception) {
            Log::warning('Discord OAuth token exchange could not connect.', ['exception' => $exception]);

            return ['ok' => false, 'message' => 'Discord could not be reached. Try again.'];
        }

        $accessToken = $tokenResponse->json('access_token');
        if (! $tokenResponse->successful() || ! is_string($accessToken) || $accessToken === '') {
            Log::warning('Discord OAuth token exchange failed.', ['status' => $tokenResponse->status()]);

            return ['ok' => false, 'message' => 'Discord did not accept the connection. Try again.'];
        }

        try {
            $userResponse = Http::withToken($accessToken)->acceptJson()->timeout(15)->get('https://discord.com/api/users/@me');
        } catch (ConnectionException $exception) {
            Log::warning('Discord account lookup could not connect.', ['exception' => $exception]);

            return ['ok' => false, 'message' => 'Discord could not share your account. Try again.'];
        }

        $discordId = $userResponse->json('id');
        if (! $userResponse->successful() || ! is_string($discordId) || $discordId === '') {
            Log::warning('Discord account lookup failed.', ['status' => $userResponse->status()]);

            return ['ok' => false, 'message' => 'Discord did not share your account. Try again.'];
        }

        $username = $userResponse->json('username');
        $discriminator = $userResponse->json('discriminator');
        $username = is_string($username) ? $username : '';
        $discriminator = is_string($discriminator) ? $discriminator : '';
        $fullUsername = $discriminator !== '' && $discriminator !== '0'
            ? $username.'#'.$discriminator
            : $username;

        try {
            DB::table('employee_discord')->upsert([[
                'employee_discord_id' => (string) Str::uuid(),
                'employee_id' => $employeeId,
                'discord_id' => $discordId,
                'username' => $fullUsername,
                'created_at' => now(),
                'updated_at' => now(),
            ]], ['employee_id'], ['discord_id', 'username', 'updated_at']);
        } catch (QueryException $exception) {
            Log::warning('Discord account could not be linked to the employee.', [
                'employee_id' => $employeeId,
                'exception' => $exception,
            ]);

            return ['ok' => false, 'message' => 'This Discord account could not be linked. It may already be connected to another employee.'];
        }

        $this->audit->log('hr3.discord.link', ['employee_id' => $employeeId], [
            'description' => 'Linked a Discord account ('.$fullUsername.')',
        ]);
        $this->sendWelcomeMessage($discordId, $fullUsername);

        return ['ok' => true, 'message' => 'Discord connected as '.$fullUsername.'.'];
    }

    private function sendWelcomeMessage(string $discordId, string $username): void
    {
        $botToken = (string) config('services.discord.bot_token', '');
        if ($botToken === '') {
            return;
        }

        try {
            $bot = Http::withToken($botToken, 'Bot')->acceptJson()->timeout(15);
            $channelResponse = $bot->post('https://discord.com/api/v10/users/@me/channels', [
                'recipient_id' => $discordId,
            ]);
            $channelId = $channelResponse->json('id');
            if (! $channelResponse->successful() || ! is_string($channelId) || $channelId === '') {
                Log::notice('Discord account linked, but the welcome DM channel could not be opened.', [
                    'status' => $channelResponse->status(),
                ]);

                return;
            }

            $messageResponse = $bot->post('https://discord.com/api/v10/channels/'.rawurlencode($channelId).'/messages', [
                'content' => "👋 Hello **{$username}**!\n\nYour Discord account has been successfully linked to your Atiera HR profile.\nWelcome aboard! 🎉",
            ]);
            if (! $messageResponse->successful()) {
                Log::notice('Discord account linked, but the welcome DM could not be sent.', [
                    'status' => $messageResponse->status(),
                ]);
            }
        } catch (ConnectionException $exception) {
            Log::notice('Discord account linked, but the welcome DM could not be delivered.', [
                'exception' => $exception,
            ]);
        }
    }
}
