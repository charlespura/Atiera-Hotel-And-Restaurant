<?php

namespace App\Http\Controllers\Shared;

use App\Shared\User\LocalePreference;
use App\Support\Locale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\Rule;

/**
 * The English / Filipino switch (profile menu, sign-in, careers, booking and kiosk pages). Saves the choice on the
 * account when someone is signed in, and in the session and a cookie for this browser, then goes back to the page.
 */
final class LocaleController
{
    public function update(Request $request, LocalePreference $preference): RedirectResponse
    {
        $locale = $request->validate([
            'locale' => ['required', 'string', Rule::in(Locale::SUPPORTED)],
        ])['locale'];

        if ($request->user() !== null) {
            $preference->save((string) $request->user()->getAuthIdentifier(), $locale);
            $request->user()->setAttribute('locale', $locale);
        }
        $request->session()->put(Locale::COOKIE, $locale);
        Cookie::queue(Locale::COOKIE, $locale, 60 * 24 * 365);

        // Back to the page the switch was on, only on this site.
        $back = (string) $request->headers->get('referer', '');
        $host = parse_url($back, PHP_URL_HOST);

        return redirect($back !== '' && ($host === null || $host === $request->getHost()) ? $back : '/');
    }
}
