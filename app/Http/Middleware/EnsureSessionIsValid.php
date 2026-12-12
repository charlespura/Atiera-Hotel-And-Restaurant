<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Db;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class EnsureSessionIsValid
{
    private const IDLE_DEFAULT_MINUTES = 15;
    private const IDLE_MIN_MINUTES = 5;
    /** Routes that poll in the background and must not count as activity. */
    private const PASSIVE_ROUTES = ['shared.notifications.feed', 'shared.executive.live-office.feed', 'shared.executive.live-office.feed.legacy'];

    private const IDLE_MAX_MINUTES = 60;
    private const IDLE_STRICT_MAX_MINUTES = 15;

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (!$user instanceof User) {
            abort(401);
        }

        $legacy = $request->attributes->get('atiera.legacy_session');
        if (!(bool) $user->is_active) {
            if (is_array($legacy)) {
                $this->clearLegacySession($legacy);
            }

            return $this->secureHeaders($request, $this->signOut($request, '/index.php'));
        }

        if (config('atiera.legacy_bridge') && is_array($legacy)) {
            $lastActivity = $legacy['last_activity'];
            if ($lastActivity !== null) {
                $idleSeconds = time() - $lastActivity;
                $minutes = null;
                if ($idleSeconds > self::IDLE_MAX_MINUTES * 60 || $idleSeconds > self::IDLE_MIN_MINUTES * 60) {
                    $minutes = $this->idleMinutes($legacy);
                }
                if ($minutes !== null && $idleSeconds > $minutes * 60) {
                    $this->endLegacySession($legacy, 'timeout');

                    return $this->secureHeaders($request, $this->signOut($request, '/index.php?timeout=' . $minutes));
                }
            }

            $state = $this->securityState($legacy, $request);
            if ($state === 'ended') {
                $this->clearLegacySession($legacy);

                return $this->signOut($request, '/index.php?signedout=1');
            }

            if ($state === 'password' && !$request->is('shared/user/change-password', 'shared/user/keepalive')) {
                return $this->restricted($request, '/shared/user/change-password.php?first=1', 'Set your own password first (Change password).');
            }

            if ($state === '2fa' && !$request->is('shared/user/security', 'shared/user/keepalive')) {
                return $this->restricted($request, '/shared/user/security.php?setup=2fa', 'Set up two-factor authentication first (Sign-in & security).');
            }

            // Polling (the bell, the Live Office feed) is not activity: someone who leaves a page open is still signed out.
            if (! $request->routeIs(...self::PASSIVE_ROUTES)) {
                $this->touchLegacySession($legacy, $request);
            }
        }

        $response = $next($request);

        return $this->secureHeaders($request, $response);
    }

    /** @param array<string, mixed> $legacy */
    private function idleMinutes(array $legacy): int
    {
        $minutes = self::IDLE_DEFAULT_MINUTES;
        try {
            $value = Db::val('SELECT setting_value FROM system_settings WHERE setting_key = ?', ['session_idle_minutes']);
            if (is_numeric($value)) {
                $minutes = max(self::IDLE_MIN_MINUTES, min(self::IDLE_MAX_MINUTES, (int) $value));
            }
        } catch (Throwable $exception) {
            Log::notice('Could not load the idle timeout setting; using the legacy default.', ['exception' => $exception]);
        }

        if (isset($legacy['permissions']['security.2fa.required'])) {
            $minutes = min($minutes, self::IDLE_STRICT_MAX_MINUTES);
        }

        return $minutes;
    }

    /** @param array<string, mixed> $legacy */
    private function securityState(array $legacy, Request $request): string
    {
        try {
            $ready = Db::val(
                "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'user_sessions'",
            );
            if (!$ready) {
                return !empty($legacy['must_change_password']) ? 'password' : (!empty($legacy['must_setup_2fa']) ? '2fa' : 'ok');
            }

            $row = Db::one('SELECT user_id, ended_at FROM user_sessions WHERE session_hash = ?', [$legacy['session_hash']]);
            if ($row === null) {
                Db::exec(
                    'INSERT INTO user_sessions (session_hash, user_id, method, label, ip_address, user_agent)
                     VALUES (?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), last_seen_at = NOW(), ended_at = NULL, end_reason = NULL',
                    [
                        $legacy['session_hash'],
                        $legacy['user_id'],
                        mb_substr($legacy['auth_method'], 0, 40),
                        mb_substr((string) ($request->userAgent() ?: 'Unknown browser'), 0, 120),
                        $request->ip(),
                        mb_substr((string) ($request->userAgent() ?? ''), 0, 255),
                    ],
                );
            } elseif ($row['ended_at'] !== null || (string) $row['user_id'] !== $legacy['user_id']) {
                return 'ended';
            } elseif ($legacy['auth_seen_at'] < time() - 60) {
                Db::exec(
                    'UPDATE user_sessions SET last_seen_at = NOW(), ip_address = ? WHERE session_hash = ?',
                    [$request->ip(), $legacy['session_hash']],
                );
                $legacy['auth_seen_at'] = time();
            }
        } catch (Throwable $exception) {
            Log::warning('Legacy session security check failed; preserving the existing session.', ['exception' => $exception]);
        }

        return !empty($legacy['must_change_password'])
            ? 'password'
            : (!empty($legacy['must_setup_2fa']) ? '2fa' : 'ok');
    }

    /** @param array<string, mixed> $legacy */
    private function touchLegacySession(array $legacy, Request $request): void
    {
        $this->withLegacySession($legacy, static function () use ($request): void {
            $_SESSION['last_activity'] = time();
            if ((int) ($_SESSION['auth_seen_at'] ?? 0) < time() - 60) {
                $_SESSION['auth_seen_at'] = time();
            }
        });
    }

    /** @param array<string, mixed> $legacy */
    private function endLegacySession(array $legacy, string $reason): void
    {
        try {
            Db::exec(
                "UPDATE user_logins SET logout_time = NOW()
                 WHERE user_id = ? AND login_status = 'SUCCESS' AND logout_time IS NULL
                 ORDER BY login_time DESC LIMIT 1",
                [$legacy['user_id']],
            );
        } catch (Throwable $exception) {
            Log::notice('Could not record legacy login termination.', ['exception' => $exception]);
        }

        try {
            Db::exec(
                'UPDATE user_sessions SET ended_at = NOW(), end_reason = ? WHERE session_hash = ? AND ended_at IS NULL',
                [$reason, $legacy['session_hash']],
            );
        } catch (Throwable $exception) {
            Log::notice('Could not record legacy session termination.', ['exception' => $exception]);
        }

        $this->clearLegacySession($legacy);
    }

    /** @param array<string, mixed> $legacy */
    private function clearLegacySession(array $legacy): void
    {
        $this->withLegacySession($legacy, static function (): void {
            $_SESSION = [];
            session_destroy();
        });
    }

    /** @param array<string, mixed> $legacy */
    private function withLegacySession(array $legacy, callable $callback): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        if (session_id() !== $legacy['session_id']) {
            session_id($legacy['session_id']);
        }

        if (!@session_start(['cache_limiter' => ''])) {
            return;
        }

        if ((string) ($_SESSION['user_id'] ?? '') === $legacy['user_id']) {
            $callback();
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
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