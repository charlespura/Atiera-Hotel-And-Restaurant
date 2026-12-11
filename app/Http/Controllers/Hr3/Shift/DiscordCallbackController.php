<?php

namespace App\Http\Controllers\Hr3\Shift;

use App\Hr3\Shift\DiscordLinkService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class DiscordCallbackController
{
    private const DEFAULT_BACK = '/hr3/shift/assign-shift';

    public function __invoke(Request $request, Access $access, DiscordLinkService $discord): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $legacy = $request->attributes->get('atiera.legacy_session');
        $employeeId = (string) ($access->for($user)['employee_id'] ?? '');
        abort_unless(
            is_array($legacy)
                && ($legacy['user_id'] ?? null) === $user->user_id
                && ($legacy['employee_id'] ?? null) === $employeeId
                && $employeeId !== ''
                && is_string($legacy['session_id'] ?? null)
                && $legacy['session_id'] !== '',
            403,
            'Sign in again before connecting Discord.',
        );

        $validated = $request->validate([
            'state' => ['nullable', 'string', 'max:256'],
            'code' => ['nullable', 'string', 'max:2048'],
            'error' => ['nullable', 'string', 'max:128'],
        ]);
        [$expectedState, $back] = $this->consumeOAuthState(
            $legacy['session_id'],
            $legacy['user_id'],
            $employeeId,
        );

        if ((string) ($validated['error'] ?? '') !== '') {
            return redirect($back)->with('info', 'Discord was not connected.');
        }

        $result = $discord->complete(
            $employeeId,
            $expectedState,
            (string) ($validated['state'] ?? ''),
            (string) ($validated['code'] ?? ''),
        );

        return redirect($back)->with($result['ok'] ? 'success' : 'danger', $result['message']);
    }

    /** @return array{0: string, 1: string} */
    private function consumeOAuthState(string $sessionId, string $userId, string $employeeId): array
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        if (session_id() !== $sessionId) {
            session_id($sessionId);
        }
        if (! @session_start(['cache_limiter' => ''])) {
            abort(500, 'Could not read the Discord connection session.');
        }

        $sessionMatches = (string) ($_SESSION['user_id'] ?? '') === $userId
            && (string) ($_SESSION['employee_id'] ?? '') === $employeeId;
        $state = $sessionMatches ? (string) ($_SESSION['discord_oauth_state'] ?? '') : '';
        $back = $sessionMatches ? (string) ($_SESSION['discord_oauth_back'] ?? '') : '';
        unset($_SESSION['discord_oauth_state'], $_SESSION['discord_oauth_back']);
        session_write_close();

        if ($back !== self::DEFAULT_BACK && preg_match('#^/[A-Za-z0-9_/-]+\.php$#D', $back) !== 1) {
            $back = self::DEFAULT_BACK;
        }

        return [$state, $back];
    }
}
