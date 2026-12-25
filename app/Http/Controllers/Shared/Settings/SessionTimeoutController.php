<?php

namespace App\Http\Controllers\Shared\Settings;

use App\Models\User;
use App\Shared\Settings\SessionTimeoutService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Settings > Session timeout (legacy shared/settings/session-timeout.php): the Super Admin (system.settings.manage)
 * sets the minutes without activity before sign-out (5–60); roles with security.2fa.required never get more than 15.
 */
final class SessionTimeoutController
{
    private const BASE = '/shared/settings/session-timeout';

    public function legacy(): RedirectResponse
    {
        return redirect(self::BASE, 308);
    }

    public function index(SessionTimeoutService $timeout): Response
    {
        $current = $timeout->current();
        $choices = [5, 10, 15, 20, 30, 45, 60];
        if (! in_array($current, $choices, true)) {
            $choices[] = $current;
            sort($choices);
        }

        return Inertia::render('shared/settings/session-timeout', [
            'ready' => $timeout->ready(),
            'current' => $current,
            'choices' => $choices,
            'defaultMinutes' => SessionTimeoutService::DEFAULT_MINUTES,
            'strictMax' => SessionTimeoutService::STRICT_MAX_MINUTES,
            'strictRoles' => $timeout->strictRoles(),
        ]);
    }

    public function save(Request $request, SessionTimeoutService $timeout): RedirectResponse
    {
        $back = redirect(self::BASE);
        $minutes = is_numeric($m = $request->input('minutes')) ? (int) $m : 0;
        if (! $timeout->allowed($minutes)) {
            return $back->with('danger', __('Choose between :value1 and :value2 minutes.', ['value1' => SessionTimeoutService::MIN_MINUTES, 'value2' => SessionTimeoutService::MAX_MINUTES]));
        }
        try {
            $before = $timeout->save($minutes, (string) User::signedIn($request)->user_id);
        } catch (Throwable $error) {
            Log::error('Session timeout page: '.$error->getMessage());

            return $back->with('danger', __('Could not save. Import database/migrations/20261219_session_timeout.sql first.'));
        }

        return $before === $minutes
            ? $back->with('info', __('Nothing changed.'))
            : $back->with('success', __('Session timeout set to :value1 minutes. It applies from each person\'s next page.', ['value1' => $minutes]));
    }
}
