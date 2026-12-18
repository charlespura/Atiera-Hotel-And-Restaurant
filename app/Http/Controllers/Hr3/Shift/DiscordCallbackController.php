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
        $employeeId = (string) ($access->for($user)['employee_id'] ?? '');
        abort_unless($employeeId !== '', 403, 'Sign in again before connecting Discord.');

        $validated = $request->validate([
            'state' => ['nullable', 'string', 'max:256'],
            'code' => ['nullable', 'string', 'max:2048'],
            'error' => ['nullable', 'string', 'max:128'],
        ]);
        [$expectedState, $back] = $this->consumeOAuthState($request);

        if ((string) ($validated['error'] ?? '') !== '') {
            return redirect($back)->with('info', __('Discord was not connected.'));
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
    private function consumeOAuthState(Request $request): array
    {
        $state = (string) $request->session()->pull('discord_oauth_state', '');
        $back = (string) $request->session()->pull('discord_oauth_back', '');

        if ($back !== self::DEFAULT_BACK && preg_match('#^/[A-Za-z0-9_/-]+\.php$#D', $back) !== 1) {
            $back = self::DEFAULT_BACK;
        }

        return [$state, $back];
    }
}
