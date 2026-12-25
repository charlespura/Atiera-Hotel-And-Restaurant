<?php

namespace App\Http\Controllers\Shared\User;

use App\Models\User;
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
        $mustChange = (bool) $request->session()->get('must_change_password');
        if ($request->isMethod('post')) {
            [$message, $type] = $passwords->change(
                (string) User::signedIn($request)->user_id,
                is_string($v = $request->input('current_password')) ? $v : '',
                is_string($v = $request->input('new_password')) ? $v : '',
                is_string($v = $request->input('confirm_password')) ? $v : '',
                $mustChange,
                hash('sha256', $request->session()->getId()),
            );
            if ($type !== 'success') {
                return redirect(self::BASE)->with('danger', $message);
            }
            $request->session()->forget('must_change_password');

            // "Remember me" stops in this browser too (app_auth_clear_cookie).
            return redirect(self::BASE)->with('success', $message)->with('password_changed', true)->withoutCookie('remember_me');
        }

        return Inertia::render('shared/user/change-password', [
            'mustChange' => $mustChange,
            'signOut' => (bool) $request->session()->get('password_changed'),
        ]);
    }
}
