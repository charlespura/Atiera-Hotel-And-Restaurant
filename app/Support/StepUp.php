<?php

namespace App\Support;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * hr_step_up_require() for actions that need a fresh step-up only sometimes (the step-up route middleware covers the
 * always case): fresh() reads the Laravel and legacy sessions like RequireStepUp; redirect() sends the person to the
 * step-up page, coming back to $intended.
 */
final class StepUp
{
    public static function fresh(Request $request): bool
    {
        $legacy = $request->attributes->get('atiera.legacy_session');
        $until = max(is_array($legacy) ? (int) ($legacy['step_up_until'] ?? 0) : 0, (int) $request->session()->get('step_up_until', 0));

        return $until >= time();
    }

    public static function redirect(string $purpose, string $intended): RedirectResponse
    {
        return redirect()->route('shared.user.step-up.create', ['purpose' => $purpose, 'intended' => $intended]);
    }
}
