<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureSessionIsValid
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null) {
            abort(401);
        }

        if (!(bool) $user->is_active) {
            auth()->logout();

            return redirect('/index.php?signedout=1');
        }

        return $next($request);
    }
}
