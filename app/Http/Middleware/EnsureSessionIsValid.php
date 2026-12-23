<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Access;
use App\Support\Auth\LoginSecurity;
use App\Support\Db;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Every signed-in page (legacy bootstrap/app.php): a turned-off account, the Super Admin's idle timeout, a session
 * signed out elsewhere or by "Wasn't me", and the forced password change / 2FA setup. Activity resets the idle timer,
 * except background polling (PASSIVE_ROUTES).
 */
final class EnsureSessionIsValid
{
    /** Routes that poll in the background and must not count as activity. */
    private const PASSIVE_ROUTES = ['shared.notifications.feed', 'shared.executive.live-office.feed', 'shared.executive.live-office.feed.legacy'];

    /** Sent by a page that refreshes itself, such as the POS floor (resources/js/hooks/use-refresh.ts). */
    private const BACKGROUND_REFRESH = 'X-Background-Refresh';

    public function __construct(private LoginSecurity $auth) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401);
        }
        if (! (bool) $user->is_active) {
            return $this->secureHeaders($request, $this->signOut($request, '/index.php'));
        }

        $session = $request->session();
        $last = $session->get('last_activity');
        if ($last !== null) {
            $minutes = $this->auth->idleMinutes(app(Access::class)->for($user)['permissions']);
            if (time() - (int) $last > $minutes * 60) {
                $this->endSession((string) $user->user_id, 'timeout');

                return $this->secureHeaders($request, $this->signOut($request, '/index.php?timeout='.$minutes));
            }
        }

        $state = $this->auth->checkSession((string) $user->user_id);
        if ($state === 'ended') {
            return $this->signOut($request, '/index.php?signedout=1');
        }
        if ($state === 'password' && ! $request->is('shared/user/change-password', 'shared/user/keepalive.php', 'logout.php')) {
            return $this->restricted($request, '/shared/user/change-password?first=1', 'Set your own password first (Change password).');
        }
        if ($state === '2fa' && ! $request->is('shared/user/security', 'shared/user/keepalive.php', 'logout.php', 'shared/user/step-up')) {
            return $this->restricted($request, '/shared/user/security?setup=2fa', 'Set up two-factor authentication first (Sign-in & security).');
        }

        // Polling (the bell, the Live Office feed) is not activity: someone who leaves a page open is still signed out.
        if (! $request->routeIs(...self::PASSIVE_ROUTES) && ! $request->hasHeader(self::BACKGROUND_REFRESH)) {
            $session->put('last_activity', time());
        }

        return $this->secureHeaders($request, $next($request));
    }

    private function endSession(string $userId, string $reason): void
    {
        try {
            Db::exec("UPDATE user_logins SET logout_time = NOW() WHERE user_id = ? AND login_status = 'SUCCESS' AND logout_time IS NULL ORDER BY login_time DESC LIMIT 1", [$userId]);
            if ($this->auth->ready()) {
                $this->auth->endSession($this->auth->sessionHash(), $reason);
            }
        } catch (Throwable $exception) {
            Log::notice('Could not record the session end.', ['exception' => $exception]);
        }
    }

    private function restricted(Request $request, string $redirect, string $message): Response
    {
        if ($request->isMethod('GET')) {
            return redirect($redirect);
        }

        return response()->json(['success' => false, 'message' => $message], 403);
    }

    private function signOut(Request $request, string $redirect): Response
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect($redirect);
    }

    private function secureHeaders(Request $request, Response $response): Response
    {
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Content-Security-Policy', "frame-ancestors 'self'");
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
