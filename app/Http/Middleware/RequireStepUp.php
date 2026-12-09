<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireStepUp
{
    /** @param string ...$purpose what the user is about to do, shown on the step-up page (commas are allowed) */
    public function handle(Request $request, Closure $next, string ...$purpose): Response
    {
        $legacy = $request->attributes->get('atiera.legacy_session');
        $until = is_array($legacy) ? (int) ($legacy['step_up_until'] ?? 0) : 0;
        $until = max($until, (int) $request->session()->get('step_up_until', 0));
        if ($until >= time()) {
            return $next($request);
        }

        $intended = (string) $request->headers->get('referer', '');
        if ($intended !== '') {
            $parts = parse_url($intended);
            if (!is_array($parts) || (($parts['host'] ?? $request->getHost()) !== $request->getHost())) {
                $intended = '';
            } else {
                $intended = (string) ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
            }
        }
        if ($intended === '') {
            $pr = $request->route('pr');
            $intended = is_string($pr)
                ? route('log1.logistics.requests.show', ['pr' => $pr], false)
                : '/';
        }

        return redirect()->route('shared.user.step-up.create', [
            'purpose' => $purpose === [] ? 'approve a purchase over budget' : implode(',', $purpose),
            'intended' => $intended,
        ]);
    }
}
