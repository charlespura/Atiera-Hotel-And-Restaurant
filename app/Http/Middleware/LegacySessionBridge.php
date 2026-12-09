<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class LegacySessionBridge
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!config('atiera.legacy_bridge')) {
            return $next($request);
        }

        $userId = $this->legacyUserId();
        if ($userId === null) {
            if (Auth::check()) {
                Auth::logout();
                $request->session()->invalidate();
            }

            return $next($request);
        }

        if ((string) Auth::id() !== $userId) {
            Auth::loginUsingId($userId);
            $request->session()->regenerate();
        }

        return $next($request);
    }

    private function legacyUserId(): ?string
    {
        if (!isset($_COOKIE[session_name()])) {
            return null;
        }

        session_start(['cache_limiter' => '']);
        $userId = !empty($_SESSION['user_id']) && !empty($_SESSION['employee_id'])
            ? (string) $_SESSION['user_id']
            : null;

        if ($userId !== null) {
            $_SESSION['last_activity'] = time();
        }

        session_write_close();

        return $userId;
    }
}
