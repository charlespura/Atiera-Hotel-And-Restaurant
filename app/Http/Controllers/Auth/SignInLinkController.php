<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Support\Audit\AuditTrail;
use App\Support\Auth\LoginSecurity;
use App\Support\Auth\Passkeys;
use App\Support\Db;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Throwable;

/**
 * Sign-in without a password (legacy public/shared/user/*.php):
 *   passkeys       passkey-login.php (guest) and passkey-register.php (signed in, asks the password again)
 *   Quick sign-in  generate-quick-code.php → check-code-status.php → quick-login-redirect.php
 *   QR sign-in     generate-qr-login.php → check-qr-login-status.php → qr-login-redirect.php
 *   Approve        quick-signin.php: a signed-in person enters the code or scans the QR, sees the other browser's
 *                  details and approves or denies. Codes and QR tokens work for 2 minutes; only hashes are stored.
 */
final class SignInLinkController
{
    private const REVIEW_SECONDS = 120;

    private const LOOKUP_LIMIT = 10;

    private const KINDS = [
        'code' => ['quick_login_codes', 'quick_login_token', 'Quick sign-in'],
        'qr' => ['qr_login_tokens', 'login_token', 'QR code'],
    ];

    public function __construct(private LoginSecurity $auth, private AuditTrail $audit) {}

    private static function fail(string $message, int $status = 400): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message], $status)->header('Cache-Control', 'no-store');
    }

    /* ---------- passkeys ---------- */

    public function passkeyLogin(Request $request): JsonResponse
    {
        if (! $this->auth->ready()) {
            return self::fail('Passkeys are not set up on this server yet.', 503);
        }
        if ($seconds = $this->auth->ipLocked($this->auth->ip())) {
            return self::fail('Too many failed sign-ins from this network. Try again in '.LoginSecurity::minutes($seconds).'.', 429);
        }
        $action = (string) $request->input('action', '');
        if ($action === 'options') {
            return response()->json(['success' => true, 'options' => Passkeys::loginOptions()])->header('Cache-Control', 'no-store');
        }
        if ($action !== 'finish') {
            return self::fail('Unknown request.');
        }
        try {
            $userId = Passkeys::loginFinish($request->all());
        } catch (RuntimeException $error) {
            $this->auth->recordAttempt(null, 'passkey', 'FAILED');

            return self::fail($error->getMessage(), 401);
        } catch (Throwable $error) {
            Log::warning('Passkey sign-in rejected: '.$error->getMessage());
            $this->auth->recordAttempt(null, 'passkey', 'FAILED');

            return self::fail('This passkey could not be verified. Please try again or use your password.', 401);
        }
        $account = Db::one('SELECT is_active, is_verified FROM users WHERE user_id = ?', [$userId]);
        if (! $account || ! $account['is_active']) {
            return self::fail('This account is turned off. Please contact HR.', 403);
        }
        if (! $account['is_verified'] && ! LoginSecurity::local()) {
            return self::fail('Your email is not verified yet. Sign in with your password to get a new verification link.', 403);
        }
        $this->auth->clearPending();

        return response()->json(['success' => true, 'redirect' => $this->auth->completeLogin($userId, 'passkey', ['trust_device' => true])]);
    }

    /** "Add a passkey" on Sign-in & security; the password is asked again (a passkey is a permanent way in). */
    public function passkeyRegister(Request $request): JsonResponse
    {
        $userId = (string) $request->user()->user_id;
        if (! $this->auth->ready()) {
            return self::fail('Passkeys are not set up on this server yet.', 503);
        }
        $action = (string) $request->input('action', '');
        if ($action === 'options') {
            $user = Db::one('SELECT user_id, username, password_hash FROM users WHERE user_id = ?', [$userId]);
            if ($seconds = $this->auth->accountLocked($userId, '')) {
                return self::fail('Too many wrong passwords. Try again in '.LoginSecurity::minutes($seconds).'.', 429);
            }
            if (! $user || ! password_verify((string) $request->input('password', ''), (string) $user['password_hash'])) {
                $this->auth->recordAttempt($userId, (string) ($user['username'] ?? ''), 'FAILED');

                return self::fail('That password is not right.', 403);
            }
            $user['display_name'] = (string) ($request->session()->get('user_name') ?: $user['username']);

            return response()->json(['success' => true, 'options' => Passkeys::registerOptions($user)]);
        }
        if ($action !== 'finish') {
            return self::fail('Unknown request.');
        }
        $name = mb_substr(trim((string) $request->input('name', '')), 0, 80);
        try {
            Passkeys::registerFinish($userId, $request->all(), $name, $this->auth->deviceLabel());
        } catch (RuntimeException $error) {
            return self::fail($error->getMessage());
        } catch (Throwable $error) {
            Log::warning('Passkey registration rejected: '.$error->getMessage());

            return self::fail('The passkey could not be saved. Please try again.');
        }
        $label = $name !== '' ? $name : $this->auth->deviceLabel();
        $this->audit->log('auth.passkey.added', [], ['module' => 'auth', 'target_user_id' => $userId, 'description' => 'Added a passkey: '.$label]);
        $this->auth->notify($userId, 'passkey-'.bin2hex(random_bytes(4)), 'A passkey was added to your account',
            "\"$label\" can now sign in to your account. If you did not add it, remove it in Sign-in & security and change your password.");

        return response()->json(['success' => true]);
    }

    /* ---------- Quick sign-in and QR sign-in: the waiting browser ---------- */

    public function generate(Request $request, string $kind): JsonResponse
    {
        [$table, $tokenColumn, $label] = self::KINDS[$kind];
        try {
            $ip = $this->auth->ip();
            if ($seconds = $this->auth->ipLocked($ip)) {
                return response()->json(['success' => false, 'message' => 'Too many failed sign-ins from this network. Try again in '.LoginSecurity::minutes($seconds).'.']);
            }
            if ((int) Db::val("SELECT COUNT(*) AS n FROM $table WHERE requester_ip = ? AND expires_at > NOW() AND consumed_at IS NULL", [$ip]) >= 5) {
                return response()->json(['success' => false, 'message' => $kind === 'qr' ? 'Too many open QR codes from this network. Wait two minutes and try again.'
                    : 'Too many open codes from this network. Wait two minutes and try again.']);
            }
            // Expired ones go; approved ones stay until their browser has used them.
            Db::exec("DELETE FROM $table WHERE expires_at < NOW() - INTERVAL 10 MINUTE");
            $id = bin2hex(random_bytes(16));
            if ($kind === 'qr') {
                $secret = bin2hex(random_bytes(16));
                Db::exec('INSERT INTO qr_login_tokens (id, qr_token_hash, login_token, user_id, used, expires_at, created_at, requester_ip, requester_user_agent)
                          VALUES (?, ?, ?, NULL, 0, NOW() + INTERVAL 120 SECOND, NOW(), ?, ?)', [$id, hash('sha256', $secret), bin2hex(random_bytes(32)), $ip, $this->auth->userAgent()]);

                return response()->json(['success' => true, 'id' => $id, 'expires_at' => date('c', time() + 120), 'payload' => 'HR3QRLOGIN:'.$secret]);
            }
            $characters = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // no 0/O or 1/I: easy to read aloud and type
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= $characters[random_int(0, strlen($characters) - 1)];
            }
            Db::exec('INSERT INTO quick_login_codes (id, user_id, code_hash, expires_at, created_at, used, quick_login_token, requester_ip, requester_user_agent)
                      VALUES (?, NULL, ?, NOW() + INTERVAL 120 SECOND, NOW(), 0, ?, ?, ?)', [$id, hash('sha256', $code), bin2hex(random_bytes(32)), $ip, $this->auth->userAgent()]);

            return response()->json(['success' => true, 'code' => $code, 'id' => $id, 'expires_at' => date('c', time() + 120)]);
        } catch (Throwable $error) {
            Log::warning($label.' token failed: '.$error->getMessage());

            return response()->json(['success' => false, 'message' => $label.' is not available right now.']);
        }
    }

    /** Was it approved? The sign-in token is handed out after approval (at most 60 seconds later), never after use or denial. */
    public function status(Request $request, string $kind): JsonResponse
    {
        [$table, $tokenColumn] = self::KINDS[$kind];
        $id = (string) $request->query('id', '');
        if (! preg_match('/^[a-f0-9]{32}$/', $id)) {
            return response()->json(['success' => false, 'message' => $kind === 'qr' ? 'Missing id' : 'Missing code ID']);
        }
        $row = Db::one("SELECT user_id, used, denied_at, consumed_at, $tokenColumn AS token, expires_at > NOW() AS fresh,
                               approved_at > NOW() - INTERVAL 60 SECOND AS recently_approved FROM $table WHERE id = ? LIMIT 1", [$id]);
        $expired = $kind === 'qr' ? ['success' => true, 'approved' => false, 'expired' => true] : ['success' => false, 'approved' => false, 'expired' => true, 'message' => 'Code expired'];
        $body = match (true) {
            ! $row || $row['consumed_at'] !== null => $expired,
            $row['denied_at'] !== null => ['success' => true, 'approved' => false, 'denied' => true],
            (int) $row['used'] === 1 && ! empty($row['user_id']) && ($row['fresh'] || $row['recently_approved']) => ['success' => true, 'approved' => true, 'token' => $row['token']],
            ! $row['fresh'] => $expired,
            default => ['success' => true, 'approved' => false],
        };

        return response()->json($body)->header('Cache-Control', 'no-store');
    }

    /** The approved browser opens this once. */
    public function redeem(Request $request, string $kind): RedirectResponse
    {
        [$table, $tokenColumn, $label] = self::KINDS[$kind];
        $token = (string) $request->query('token', '');
        $used = preg_match('/^[a-f0-9]{32,64}$/', $token) === 1 && Db::exec("UPDATE $table SET consumed_at = NOW()
              WHERE $tokenColumn = ? AND used = 1 AND user_id IS NOT NULL AND consumed_at IS NULL AND denied_at IS NULL
                AND (expires_at > NOW() OR approved_at > NOW() - INTERVAL 60 SECOND)", [$token]) === 1;
        if (! $used) {
            return redirect('/index.php?link=expired', 303);
        }
        try {
            return redirect($this->auth->completeLogin((string) Db::val("SELECT user_id FROM $table WHERE $tokenColumn = ?", [$token]), $label), 303);
        } catch (Throwable $error) {
            Log::warning($label.' failed: '.$error->getMessage());

            return redirect('/index.php?link=expired', 303);
        }
    }

    /* ---------- Approve a sign-in (signed in) ---------- */

    public function approvePage(Request $request): Response
    {
        $review = $this->review($request);
        $pending = null;
        if ($review) {
            $table = self::KINDS[$review['type']][0];
            $row = Db::one("SELECT requester_ip, requester_user_agent, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age,
                                   GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), expires_at)) AS left_seconds
                              FROM $table WHERE id = ? AND used = 0 AND denied_at IS NULL AND expires_at > NOW()", [$review['id']]);
            if ($row) {
                $pending = ['type' => $review['type'], 'browser' => $this->auth->deviceLabel((string) $row['requester_user_agent']), 'ip' => $row['requester_ip'] ?: 'Unknown',
                    'sameNetwork' => $row['requester_ip'] === $this->auth->ip(), 'age' => (int) $row['age'],
                    'left' => min((int) $row['left_seconds'], self::REVIEW_SECONDS - (time() - $review['at']))];
            } else {
                $request->session()->forget('quick_review');
            }
        }

        return Inertia::render('shared/user/quick-signin', ['pending' => $pending, 'me' => (string) ($request->session()->get('username') ?: $request->user()->username)]);
    }

    public function approve(Request $request): RedirectResponse
    {
        $session = $request->session();
        $me = (string) $request->user()->user_id;
        $action = (string) $request->input('action', '');
        try {
            if ($action === 'lookup_code' || $action === 'lookup_qr') {
                $session->forget('quick_review');
                $misses = array_values(array_filter((array) $session->get('quick_misses', []), static fn ($t) => $t > time() - 600));
                $session->put('quick_misses', $misses);
                if (count($misses) >= self::LOOKUP_LIMIT) {
                    return back()->with('danger', 'Too many codes that did not match. Wait 10 minutes and try again.');
                }
                if ($action === 'lookup_code') {
                    $code = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $request->input('code', '')));
                    $id = strlen($code) === 6 ? Db::val('SELECT id FROM quick_login_codes WHERE code_hash = ? AND used = 0 AND denied_at IS NULL AND consumed_at IS NULL AND expires_at > NOW() LIMIT 1', [hash('sha256', $code)]) : null;
                    $miss = 'That code is wrong or expired. Codes work for 2 minutes: ask for a new one on the other screen.';
                } else {
                    $payload = trim((string) $request->input('payload', ''));
                    $token = str_starts_with($payload, 'HR3QRLOGIN:') ? substr($payload, 11) : '';
                    $id = preg_match('/^[a-f0-9]{32}$/', $token) ? Db::val('SELECT id FROM qr_login_tokens WHERE qr_token_hash = ? AND used = 0 AND denied_at IS NULL AND consumed_at IS NULL AND expires_at > NOW() LIMIT 1', [hash('sha256', $token)]) : null;
                    $miss = 'That QR code is not an ATIERA sign-in code, or it expired. Make a new one on the other screen.';
                }
                if ($id === null) {
                    $session->push('quick_misses', time());

                    return back()->with('danger', $miss);
                }
                $session->put('quick_review', ['type' => $action === 'lookup_code' ? 'code' : 'qr', 'id' => (string) $id, 'at' => time()]);

                return back();
            }
            if ($action === 'approve' || $action === 'deny') {
                $review = $this->review($request);
                $session->forget('quick_review');
                if (! $review) {
                    return back()->with('warning', 'That request expired. Ask for a new code on the other screen.');
                }
                $table = self::KINDS[$review['type']][0];
                $changed = $action === 'approve'
                    ? Db::exec("UPDATE $table SET used = 1, user_id = ?, approved_at = NOW() WHERE id = ? AND used = 0 AND denied_at IS NULL AND consumed_at IS NULL AND expires_at > NOW()", [$me, $review['id']])
                    : Db::exec("UPDATE $table SET denied_at = NOW() WHERE id = ? AND used = 0 AND denied_at IS NULL", [$review['id']]);
                if (! $changed) {
                    return back()->with('warning', 'That request expired or was already answered.');
                }
                $what = $review['type'] === 'qr' ? 'QR' : 'Quick';
                $this->audit->log('auth.quick_signin.'.($action === 'approve' ? 'approved' : 'denied'), [], ['module' => 'auth', 'target_user_id' => $me,
                    'description' => $action === 'approve' ? "Approved a $what sign-in for another browser" : "Denied a $what sign-in request"]);

                return back()->with($action === 'approve' ? 'success' : 'info', $action === 'approve' ? 'Approved. The other screen signs in to your account now.' : 'Denied. The other screen was told no.');
            }
        } catch (Throwable $error) {
            Log::warning('Approve a sign-in failed: '.$error->getMessage());

            return back()->with('danger', 'Something went wrong. Please try again.');
        }

        return back();
    }

    private function review(Request $request): ?array
    {
        $review = $request->session()->get('quick_review');
        if (! is_array($review) || $review['at'] < time() - self::REVIEW_SECONDS) {
            $request->session()->forget('quick_review');

            return null;
        }

        return $review;
    }
}
