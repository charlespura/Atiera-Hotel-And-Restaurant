<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Auth\LoginSecurity;
use App\Support\Auth\Passkeys;
use App\Support\Db;
use App\Support\StepUp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Throwable;

/**
 * Sign-in & security (legacy Shared/User/SecurityController.php): two-factor authentication (set up with an
 * authenticator app, recovery codes, turn off with a current code; not for roles with security.2fa.required),
 * passkeys (add, rename, remove), sessions within the idle timeout (sign out one or all others), trusted browsers,
 * the last 10 sign-ins, and the manager override PIN. People whose role requires 2FA come here after signing in.
 */
final class SecurityController
{
    public function __construct(private LoginSecurity $auth, private AuditTrail $audit) {}

    public function index(Request $request): Response
    {
        $me = (string) $request->user()->user_id;
        $ready = $this->auth->ready();
        $permissions = app(Access::class)->for($request->user())['permissions'];
        $user = Db::one('SELECT username, email, two_factor_enabled, two_factor_secret, manager_pin_hash IS NOT NULL AS has_pin FROM users WHERE user_id = ?', [$me]) ?? [];
        $isDemo = LoginSecurity::isDemoAccount((string) ($user['username'] ?? ''));
        $secret = ! empty($user['two_factor_secret']) ? $this->auth->secretRead((string) $user['two_factor_secret']) : '';
        $on = ! empty($user['two_factor_enabled']);
        $settingUp = ! $on && $secret !== '' && ! $isDemo;
        $thisSession = $this->auth->sessionHash();
        $currentDevice = $ready ? $this->auth->currentDevice($me) : null;

        return Inertia::render('shared/user/security', [
            'ready' => $ready,
            'isDemo' => $isDemo,
            'forced' => (bool) $request->session()->get('must_setup_2fa'),
            'requiredRoles' => $ready ? $this->auth->twoFactorRequiredRoles($me) : [],
            'twoFactor' => [
                'on' => $on,
                'settingUp' => $settingUp,
                'secret' => $settingUp ? $secret : null,
                'otpauth' => $settingUp ? 'otpauth://totp/'.rawurlencode('ATIERA:'.($user['email'] ?: $user['username'])).'?secret='.$secret.'&issuer=ATIERA&digits=6&period=30' : null,
                'recoveryLeft' => $on ? (int) Db::val('SELECT COUNT(*) FROM user_recovery_codes WHERE user_id = ? AND used = 0', [$me]) : 0,
                'newCodes' => $request->session()->pull('security_recovery_codes'),
            ],
            'passkeys' => $ready ? Passkeys::list($me) : [],
            'sessions' => $ready ? array_map(static fn ($s) => ['id' => $s['session_hash'], 'label' => $s['label'], 'method' => $s['method'], 'ip' => $s['ip_address'],
                'created_at' => $s['created_at'], 'last_seen_at' => $s['last_seen_at'], 'current' => $s['session_hash'] === $thisSession], $this->auth->activeSessions($me, $permissions)) : [],
            'devices' => $ready ? array_map(static fn ($d) => ['id' => $d['device_id'], 'label' => $d['label'], 'ip' => $d['ip_address'], 'created_at' => $d['created_at'],
                'last_used_at' => $d['last_used_at'], 'trusted_until' => $d['trusted_until'], 'remembered' => (bool) $d['remembered'],
                'current' => $currentDevice !== null && $currentDevice['device_id'] === $d['device_id']], $this->auth->trustedDevices($me)) : [],
            'recent' => array_map(fn ($l) => ['user_agent' => $this->auth->deviceLabel((string) $l['user_agent'])] + $l,
                Db::all('SELECT login_time, ip_address, user_agent, login_status FROM user_logins WHERE user_id = ? ORDER BY login_time DESC LIMIT 10', [$me])),
            'managerPin' => isset($permissions['pos.supervise']) || isset($permissions['frontdesk.supervise']) ? ['set' => (bool) ($user['has_pin'] ?? false)] : null,
        ]);
    }

    public function act(Request $request): RedirectResponse
    {
        $me = (string) $request->user()->user_id;
        if (! $this->auth->ready()) {
            return back();
        }
        $action = (string) $request->input('action', '');
        $stepUp = ['2fa_disable' => 'turn off two-factor authentication', 'passkey_delete' => 'remove a passkey', 'sessions_end_others' => 'sign out other sessions',
            'device_remove' => 'remove a trusted browser', 'manager_pin_set' => 'set a manager override PIN'];
        if (isset($stepUp[$action]) && ! StepUp::fresh($request)) {
            return StepUp::redirect($stepUp[$action], '/shared/user/security');
        }
        $user = Db::one('SELECT username, two_factor_enabled, two_factor_secret FROM users WHERE user_id = ?', [$me]);
        $codeOk = fn (): bool => $this->auth->checkSecondFactor($me, (string) preg_replace('/\D/', '', (string) $request->input('code', '')), (string) $request->input('recovery_code', '')) !== null;
        try {
            switch ($action) {
                case '2fa_start':
                    if (LoginSecurity::isDemoAccount((string) $user['username'])) {
                        return back()->with('info', 'Demo accounts are shared by everyone who tries the system, so two-factor authentication stays off for them.');
                    }
                    if (! $user['two_factor_enabled']) {
                        Db::exec('UPDATE users SET two_factor_secret = ?, two_factor_enabled = 0, two_factor_last_step = NULL WHERE user_id = ?', [$this->auth->secretStore(LoginSecurity::newSecret()), $me]);
                    }

                    return back();
                case '2fa_cancel':
                    if (! $user['two_factor_enabled']) {
                        Db::exec('UPDATE users SET two_factor_secret = NULL WHERE user_id = ?', [$me]);
                    }

                    return back();
                case '2fa_confirm':
                    $step = ! $user['two_factor_enabled'] && $user['two_factor_secret'] ? $this->auth->totpStep($this->auth->secretRead((string) $user['two_factor_secret']), (string) $request->input('code', '')) : null;
                    if ($step === null) {
                        return back()->with('danger', 'That code did not match. Make sure you scanned the code on this page and use the newest 6 digits.');
                    }
                    Db::exec('UPDATE users SET two_factor_enabled = 1, two_factor_last_step = ? WHERE user_id = ?', [$step, $me]);
                    $request->session()->put('security_recovery_codes', $this->auth->newRecoveryCodes($me));
                    $request->session()->forget('must_setup_2fa');
                    $this->audit->log('auth.2fa.enabled', [], ['module' => 'auth', 'target_user_id' => $me, 'description' => 'Turned on two-factor authentication']);
                    $this->auth->notify($me, '2fa-on-'.bin2hex(random_bytes(4)), 'Two-factor authentication is on', 'Your account now asks for a code from your authenticator app when you sign in with your password.');

                    return back()->with('success', 'Two-factor authentication is on. Save your recovery codes below now: they are shown only once.');
                case '2fa_recovery':
                    if (! $user['two_factor_enabled'] || ! $codeOk()) {
                        return back()->with('danger', 'Enter a current code from your authenticator app to make new recovery codes.');
                    }
                    $request->session()->put('security_recovery_codes', $this->auth->newRecoveryCodes($me));
                    $this->audit->log('auth.2fa.recovery_codes', [], ['module' => 'auth', 'target_user_id' => $me, 'description' => 'Made new 2FA recovery codes (the old ones stopped working)']);

                    return back()->with('success', 'New recovery codes are below. The old ones no longer work.');
                case '2fa_disable':
                    if ($roles = $this->auth->twoFactorRequiredRoles($me)) {
                        return back()->with('danger', 'Your role ('.implode(', ', $roles).') must use two-factor authentication, so it cannot be turned off.');
                    }
                    if (! $user['two_factor_enabled'] || ! $codeOk()) {
                        return back()->with('danger', 'Enter a current code from your authenticator app (or a recovery code) to turn 2FA off.');
                    }
                    Db::exec('UPDATE users SET two_factor_enabled = 0, two_factor_secret = NULL, two_factor_last_step = NULL WHERE user_id = ?', [$me]);
                    Db::exec('DELETE FROM user_recovery_codes WHERE user_id = ?', [$me]);
                    $this->audit->log('auth.2fa.disabled', [], ['module' => 'auth', 'target_user_id' => $me, 'description' => 'Turned off two-factor authentication']);
                    $this->auth->notify($me, '2fa-off-'.bin2hex(random_bytes(4)), 'Two-factor authentication was turned off',
                        'Your account no longer asks for an authenticator code. If you did not do this, change your password and turn it back on.');

                    return back()->with('success', 'Two-factor authentication is off.');
                case 'passkey_rename':
                    $name = mb_substr(trim((string) preg_replace('/\s+/', ' ', (string) $request->input('name', ''))), 0, 80);
                    if ($name !== '' && Db::exec('UPDATE user_passkeys SET name = ? WHERE passkey_id = ? AND user_id = ?', [$name, (string) $request->input('passkey_id'), $me])) {
                        return back()->with('success', 'Passkey renamed.');
                    }

                    return back();
                case 'passkey_delete':
                    $id = (string) $request->input('passkey_id');
                    $passkey = Db::one('SELECT name FROM user_passkeys WHERE passkey_id = ? AND user_id = ?', [$id, $me]);
                    if ($passkey && Db::exec('DELETE FROM user_passkeys WHERE passkey_id = ? AND user_id = ?', [$id, $me])) {
                        $this->audit->log('auth.passkey.removed', [], ['module' => 'auth', 'target_user_id' => $me, 'description' => 'Removed the passkey "'.$passkey['name'].'"']);

                        return back()->with('success', 'Passkey "'.$passkey['name'].'" removed. Also remove it from that device\'s password manager.');
                    }

                    return back();
                case 'session_end':
                    $hash = (string) $request->input('session');
                    if ($hash !== $this->auth->sessionHash() && Db::exec("UPDATE user_sessions SET ended_at = NOW(), end_reason = 'signed_out_remotely' WHERE session_hash = ? AND user_id = ? AND ended_at IS NULL", [$hash, $me])) {
                        $this->audit->log('auth.session.ended', [], ['module' => 'auth', 'target_user_id' => $me, 'description' => 'Signed out another session']);

                        return back()->with('success', 'That session is signed out. It goes back to the sign-in page on its next click.');
                    }

                    return back();
                case 'sessions_end_others':
                    $count = $this->auth->endSessions($me, 'signed_out_remotely', $this->auth->sessionHash());
                    $this->audit->log('auth.session.ended', [], ['module' => 'auth', 'target_user_id' => $me, 'description' => "Signed out all other sessions ($count)"]);

                    return back()->with('success', $count ? "Signed out $count other session".($count === 1 ? '' : 's').'.' : 'There were no other sessions.');
                case 'device_remove':
                    $id = (string) $request->input('device');
                    $device = Db::one('SELECT label FROM user_devices WHERE device_id = ? AND user_id = ?', [$id, $me]);
                    if ($device && $this->auth->removeDevice($me, $id)) {
                        $this->audit->log('auth.device.removed', [], ['module' => 'auth', 'target_user_id' => $me, 'description' => 'Removed trusted browser: '.$device['label']]);

                        return back()->with('success', $device['label'].' is no longer trusted. It needs an email code next time and was signed out.');
                    }

                    return back();
                case 'manager_pin_set':
                    $access = app(Access::class);
                    if (! $access->can($request->user(), 'pos.supervise') && ! $access->can($request->user(), 'frontdesk.supervise')) {
                        throw new RuntimeException('Only a restaurant or hotel manager can set a manager override PIN.');
                    }
                    $this->setPin($me, (string) $request->input('manager_pin', ''));

                    return back()->with('success', 'Your manager override PIN is saved.');
            }
        } catch (RuntimeException $error) {
            return back()->with('danger', $error->getMessage());
        } catch (Throwable $error) {
            report($error);

            return back()->with('danger', 'Something went wrong. Please try again.');
        }

        return back();
    }

    /** Six digits, not an easy one (repeats, runs like 123456). */
    private function setPin(string $userId, string $pin): void
    {
        if (! preg_match('/^\d{6}$/', $pin)) {
            throw new RuntimeException('Choose exactly six digits for your manager PIN.');
        }
        $digits = array_map('intval', str_split($pin));
        $steps = array_unique(array_map(static fn ($i) => $digits[$i + 1] - $digits[$i], range(0, 4)));
        if (count(array_unique($digits)) <= 2 || (count($steps) === 1 && in_array(reset($steps), [1, -1], true))) {
            throw new RuntimeException('That PIN is too easy to guess. Avoid repeated digits and runs like 123456.');
        }
        Db::exec('UPDATE users SET manager_pin_hash = ?, manager_pin_locked_until = NULL WHERE user_id = ?', [password_hash($pin, PASSWORD_DEFAULT), $userId]);
        Db::exec('DELETE FROM manager_pin_attempts WHERE manager_user_id = ?', [$userId]);
        $this->audit->log('security.manager_pin.changed', [], ['description' => 'Set or changed a manager override PIN']);
    }
}
