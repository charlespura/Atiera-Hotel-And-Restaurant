<?php

namespace App\Http\Controllers\Shared\User;

use App\Shared\User\PasswordService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Change password (legacy shared/user/change-password.php): the signed-in person changes their own password; every
 * other session is signed out and this one signs out after 5 seconds. Anyone signed in opens it, also while they
 * must still replace a one-time password from HR (EnsureSessionIsValid lets this page through).
 */
final class ChangePasswordController
{
    private const BASE = '/shared/user/change-password';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, PasswordService $passwords): Response|RedirectResponse
    {
        /** @var array<string, mixed>|null $legacy */
        $legacy = $request->attributes->get('atiera.legacy_session');
        if ($request->isMethod('post')) {
            [$message, $type] = $passwords->change(
                (string) $request->user()->user_id,
                is_string($v = $request->input('current_password')) ? $v : '',
                is_string($v = $request->input('new_password')) ? $v : '',
                is_string($v = $request->input('confirm_password')) ? $v : '',
                ! empty($legacy['must_change_password']),
                isset($legacy['session_hash']) ? (string) $legacy['session_hash'] : null,
            );
            if ($type !== 'success') {
                return redirect(self::BASE)->with('danger', $message);
            }
            if (! empty($legacy['must_change_password'])) {
                $this->forgetMustChange($legacy);
            }

            // "Remember me" stops in this browser too (app_auth_clear_cookie).
            return redirect(self::BASE)->with('success', $message)->with('password_changed', true)->withoutCookie('remember_me');
        }

        return Inertia::render('shared/user/change-password', [
            'mustChange' => ! empty($legacy['must_change_password']),
            'signOut' => (bool) $request->session()->get('password_changed'),
        ]);
    }

    /** unset($_SESSION['must_change_password']) in the legacy session, so the other pages open again. */
    private function forgetMustChange(array $legacy): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        if (session_id() !== $legacy['session_id']) {
            session_id((string) $legacy['session_id']);
        }
        if (! @session_start(['cache_limiter' => ''])) {
            return;
        }
        if ((string) ($_SESSION['user_id'] ?? '') === (string) $legacy['user_id']) {
            unset($_SESSION['must_change_password']);
        }
        session_write_close();
    }
}
