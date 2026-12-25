<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Shared\Executive\Presence;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Notes the page a signed-in person has open for the Live Office (legacy: the shared sidebar called hr_presence_touch()).
 * Only page loads count: a GET answered with a page (HTML or an Inertia page, not a partial reload); JSON, polling,
 * downloads and redirects do not. A failed save never stops the page.
 */
final class RecordPresence
{
    public function __construct(private Presence $presence) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $user = $request->user();
        if (! $user instanceof User || ! $request->isMethod('GET') || $response->getStatusCode() !== 200 || $request->hasHeader('X-Inertia-Partial-Data')) {
            return $response;
        }
        $isPage = $response->headers->has('X-Inertia') || str_starts_with((string) $response->headers->get('Content-Type'), 'text/html');
        if ($isPage && $request->hasSession()) {
            try {
                $this->presence->touch($request, $user);
            } catch (Throwable $error) {
                Log::notice('Live Office presence was not saved: '.$error->getMessage());
            }
        }

        return $response;
    }
}
