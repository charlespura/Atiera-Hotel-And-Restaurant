<?php

namespace App\Http\Controllers\Shared;

use App\Http\Controllers\Controller;
use App\Support\Audit\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class StepUpController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('shared/user/step-up', [
            'purpose' => mb_substr(trim((string) $request->query('purpose', 'complete this sensitive action')), 0, 120),
            'intended' => $this->safeIntended((string) $request->query('intended', '/')),
        ]);
    }

    public function store(Request $request, AuditTrail $audit): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string', 'max:1024'],
            'purpose' => ['nullable', 'string', 'max:120'],
            'intended' => ['nullable', 'string', 'max:2048'],
        ]);
        $user = $request->user();
        $userId = (string) $user->user_id;
        $purpose = mb_substr(trim(preg_replace('/\s+/', ' ', (string) ($validated['purpose'] ?? 'complete this sensitive action')) ?: ''), 0, 120);
        if ($purpose === '') {
            $purpose = 'complete this sensitive action';
        }

        $row = DB::table('users')->where('user_id', $userId)->first(['password_hash', 'is_active', 'stepup_locked_until']);
        if (!$row || !(bool) $row->is_active) {
            abort(403);
        }
        if ($row->stepup_locked_until !== null && strtotime((string) $row->stepup_locked_until) > time()) {
            return back()->withErrors(['password' => 'Too many wrong passwords. Step-up is blocked for 15 minutes.']);
        }
        if (!password_verify($validated['password'], (string) $row->password_hash)) {
            $count = $this->recordFailure($userId);
            $audit->log('security.step_up.failed', ['purpose' => $purpose, 'failed_attempts' => $count], [
                'module' => 'security', 'status' => 'failed', 'description' => 'Failed to confirm identity to ' . $purpose,
            ]);
            return back()->withErrors(['password' => $count >= 5
                ? 'Too many wrong passwords. Step-up is blocked for 15 minutes.'
                : 'That password is not correct.']);
        }

        DB::table('security_stepup_attempts')->where('user_id', $userId)->delete();
        DB::table('users')->where('user_id', $userId)->update(['stepup_locked_until' => null]);
        $until = time() + 300;
        $request->session()->put('step_up_until', $until);
        $legacy = $request->attributes->get('atiera.legacy_session');
        if (is_array($legacy)) {
            $this->writeLegacySession($legacy, $until);
        }
        $audit->log('security.step_up.confirmed', ['purpose' => $purpose], [
            'module' => 'security', 'description' => 'Confirmed identity to ' . $purpose,
        ]);

        return redirect($this->safeIntended((string) ($validated['intended'] ?? '/')))
            ->with('info', 'Identity confirmed for five minutes. Submit the sensitive action again to continue.');
    }

    private function recordFailure(string $userId): int
    {
        DB::table('security_stepup_attempts')->insert(['user_id' => $userId, 'attempted_at' => now()]);
        DB::table('security_stepup_attempts')->where('user_id', $userId)->where('attempted_at', '<', now()->subDay())->delete();
        $count = DB::table('security_stepup_attempts')->where('user_id', $userId)->where('attempted_at', '>', now()->subMinutes(15))->count();
        if ($count >= 5) {
            DB::table('users')->where('user_id', $userId)->update(['stepup_locked_until' => now()->addMinutes(15)]);
        }

        return (int) $count;
    }

    /** @param array<string, mixed> $legacy */
    private function writeLegacySession(array $legacy, int $until): void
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
        if ((string) ($_SESSION['user_id'] ?? '') === (string) $legacy['user_id']) {
            $_SESSION['step_up_until'] = $until;
        }
        session_write_close();
    }

    private function safeIntended(string $path): string
    {
        $parts = parse_url($path);
        $candidate = is_array($parts) ? (string) ($parts['path'] ?? '/') : '/';
        if ($candidate === '' || !str_starts_with($candidate, '/') || str_starts_with($candidate, '//') || str_contains($candidate, "\\")) {
            $candidate = '/';
        }
        if (isset($parts['query']) && $parts['query'] !== '') {
            $candidate .= '?' . $parts['query'];
        }

        return $candidate;
    }
}
