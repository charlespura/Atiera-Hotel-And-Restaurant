<?php

namespace App\Http\Controllers\Shared\Helpdesk;

use App\Models\User;
use App\Shared\Helpdesk\SignInHelpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;

/** The sign-in page's help request form (open to guests) and the list helpdesk admins work from. */
final class SignInHelpController
{
    /** Requests accepted per hour from one address, and from everyone together. */
    private const PER_ADDRESS = 5;

    private const OVERALL = 60;

    public function store(Request $request, SignInHelpService $help): JsonResponse
    {
        // A field people never see; only a script fills it in. Answer as usual and keep nothing.
        if ($request->filled('website')) {
            return self::sent(SignInHelpService::number());
        }

        $mine = 'sign-in-help:'.$request->ip();
        if (RateLimiter::tooManyAttempts($mine, self::PER_ADDRESS) || RateLimiter::tooManyAttempts('sign-in-help', self::OVERALL)) {
            return response()->json(['success' => false, 'message' => __('Too many requests were sent. Try again in an hour, or contact the IT helpdesk directly.')], 429);
        }
        $number = $help->submit($request->only(['name', 'contact', 'issue', 'message']), $request->ip());
        RateLimiter::hit($mine, 3600);
        RateLimiter::hit('sign-in-help', 3600);

        return self::sent($number);
    }

    public function index(Request $request, SignInHelpService $help): Response
    {
        return Inertia::render('shared/helpdesk/sign-in-requests', [
            'requests' => $help->all(User::signedIn($request)),
            'issues' => SignInHelpService::ISSUES,
        ]);
    }

    public function resolve(Request $request, SignInHelpService $help): RedirectResponse
    {
        $help->resolve(User::signedIn($request), $request->string('request_id')->toString(), $request->string('note')->toString());

        return back()->with('success', __('Request marked resolved.'));
    }

    private static function sent(string $number): JsonResponse
    {
        return response()->json(['success' => true, 'message' => 'Request sent. Your reference is '.$number.'. IT will contact you.']);
    }
}
