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

        $legacy = $this->legacySession();
        if ($legacy === null) {
            if (Auth::check()) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            $request->attributes->set('atiera.legacy_session', null);

            return $next($request);
        }

        $request->attributes->set('atiera.legacy_session', $legacy);
        if ((string) Auth::id() !== $legacy['user_id']) {
            if (Auth::loginUsingId($legacy['user_id']) === null) {
                Auth::logout();
                $request->session()->invalidate();

                return $next($request);
            }

            $request->session()->regenerate();
        }

        return $next($request);
    }

    /** @return array<string, mixed>|null */
    private function legacySession(): ?array
    {
        if (!isset($_COOKIE[session_name()])) {
            return null;
        }

        if (session_status() !== PHP_SESSION_ACTIVE && !@session_start(['cache_limiter' => ''])) {
            return null;
        }

        $userId = !empty($_SESSION['user_id']) ? (string) $_SESSION['user_id'] : null;
        $employeeId = !empty($_SESSION['employee_id']) ? (string) $_SESSION['employee_id'] : null;
        $sessionId = session_id();
        $legacy = $userId !== null && $employeeId !== null ? [
            'user_id' => $userId,
            'employee_id' => $employeeId,
            'session_id' => $sessionId,
            'session_hash' => hash('sha256', $sessionId),
            'last_activity' => isset($_SESSION['last_activity']) ? (int) $_SESSION['last_activity'] : null,
            'permissions' => is_array($_SESSION['permissions'] ?? null) ? $_SESSION['permissions'] : [],
            'must_change_password' => !empty($_SESSION['must_change_password']),
            'must_setup_2fa' => !empty($_SESSION['must_setup_2fa']),
            'auth_seen_at' => (int) ($_SESSION['auth_seen_at'] ?? 0),
            'auth_method' => (string) ($_SESSION['auth_method'] ?? 'password'),
            'step_up_until' => (int) ($_SESSION['step_up_until'] ?? 0),
            'password_verified_at' => (int) ($_SESSION['password_verified_at'] ?? 0),
            'amounts_revealed' => ($_SESSION['amounts_revealed'] ?? false) === true,
        ] : null;

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        return $legacy;
    }
}
