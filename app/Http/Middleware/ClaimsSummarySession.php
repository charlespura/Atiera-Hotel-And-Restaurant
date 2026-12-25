<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Keep the existing JSON endpoint's session checks and JSON authentication failures. */
final class ClaimsSummarySession
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');
        if (!$request->user()) {
            return response()->json(['error' => 'Please sign in.'], 401);
        }
        $response = app(EnsureSessionIsValid::class)->handle($request, $next);
        if ($response->isRedirect()) {
            // The checks may have just signed the person out.
            $signedIn = Auth::check();

            return response()->json(['error' => $signedIn ? 'Complete the required sign-in checks first.' : 'Please sign in.'], $signedIn ? 403 : 401);
        }

        return $response;
    }
}
