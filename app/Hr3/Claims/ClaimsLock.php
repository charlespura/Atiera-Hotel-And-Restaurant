<?php

namespace App\Hr3\Claims;

use App\Support\Audit\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ClaimsLock
{
    public function open(Request $request): bool
    {
        return max(
            (int) $request->session()->get('step_up_until', 0),
            (int) ($request->attributes->get('atiera.legacy_session')['step_up_until'] ?? 0),
            (int) ($request->attributes->get('atiera.legacy_session')['password_verified_at'] ?? 0) + 300
        ) >= time();
    }

    public function revealed(Request $request): bool
    {
        $legacy = $request->attributes->get('atiera.legacy_session');
        $revealed = is_array($legacy) ? ($legacy['amounts_revealed'] ?? false)
            : $request->session()->get('claims.amounts_revealed');
        return $this->open($request) && $revealed === true;
    }

    public function verify(Request $request, string $password, string $purpose): ?string
    {
        $userId = $request->user()->user_id;
        $user = DB::table('users')->where('user_id', $userId)->first();
        abort_unless($user && $user->is_active, 403);
        if ($user->stepup_locked_until && strtotime($user->stepup_locked_until) > time()) {
            return 'Too many wrong passwords. Try again in 15 minute(s).';
        }
        if ($password === '') {
            return 'Please enter your password.';
        }
        if (! password_verify($password, $user->password_hash)) {
            DB::table('security_stepup_attempts')->insert(['user_id' => $userId, 'attempted_at' => now()]);
            DB::table('security_stepup_attempts')->where('user_id', $userId)->where('attempted_at', '<', now()->subDay())->delete();
            $count = DB::table('security_stepup_attempts')->where('user_id', $userId)->where('attempted_at', '>', now()->subMinutes(15))->count();
            if ($count >= 5) {
                DB::table('users')->where('user_id', $userId)->update(['stepup_locked_until' => now()->addMinutes(15)]);
            }
            app(AuditTrail::class)->log('security.step_up.failed', ['purpose' => $purpose, 'failed_attempts' => $count], ['module' => 'security', 'status' => 'failed']);
            return $count >= 5 ? 'Too many wrong passwords. Step-up is blocked for 15 minutes.' : 'That password is not correct.';
        }
        DB::table('security_stepup_attempts')->where('user_id', $userId)->delete();
        DB::table('users')->where('user_id', $userId)->update(['stepup_locked_until' => null]);
        $request->session()->put('step_up_until', time() + 300);
        $this->writeLegacy($request, ['step_up_until' => time() + 300, 'password_verified_at' => time(), 'verification_method' => 'password']);
        app(AuditTrail::class)->log('security.step_up.confirmed', ['purpose' => $purpose], ['module' => 'security', 'description' => 'Confirmed identity to '.$purpose]);
        return null;
    }

    public function showAmounts(Request $request, bool $show): void
    {
        $request->session()->put('claims.amounts_revealed', $show);
        $this->writeLegacy($request, ['amounts_revealed' => $show]);
    }

    public function resetDraft(Request $request): void
    {
        $request->session()->forget('claims.created_claim_id');
        $this->writeLegacy($request, ['created_claim_id' => null]);
    }

    /** Keep the claim pages still on legacy in the same verified session. */
    private function writeLegacy(Request $request, array $values): void
    {
        $legacy = $request->attributes->get('atiera.legacy_session');
        if (!is_array($legacy)) {
            return;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        session_id($legacy['session_id']);
        if (!@session_start(['cache_limiter' => ''])) {
            return;
        }
        if ((string) ($_SESSION['user_id'] ?? '') === (string) $request->user()->user_id) {
            foreach ($values as $key => $value) {
                $_SESSION[$key] = $value;
            }
            $request->attributes->set('atiera.legacy_session', array_replace($legacy, $values));
        }
        session_write_close();
    }

    /** Hidden amounts never travel in Inertia props or JSON responses. */
    public function mask(array $rows, Request $request): array
    {
        if ($this->revealed($request)) {
            return $rows;
        }
        $fields = ['amount', 'total_amount', 'max_amount', 'total_budget', 'allocated', 'spent', 'remaining', 'average'];
        foreach ($rows as $key => $value) {
            if (in_array($key, $fields, true)) {
                $rows[$key] = null;
            } elseif (is_array($value)) {
                $rows[$key] = $this->mask($value, $request);
            }
        }
        return $rows;
    }
}
