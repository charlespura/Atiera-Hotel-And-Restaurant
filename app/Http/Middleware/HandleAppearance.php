<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/** Shares the saved theme (light, dark or system) so app.blade.php paints the right colours first. */
class HandleAppearance
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // `theme` is main's cookie; `appearance` is the one laravel-13 wrote before.
        $saved = $request->cookie('theme') ?? $request->cookie('appearance');

        View::share('appearance', in_array($saved, ['light', 'dark', 'system'], true) ? $saved : 'system');

        return $next($request);
    }
}
