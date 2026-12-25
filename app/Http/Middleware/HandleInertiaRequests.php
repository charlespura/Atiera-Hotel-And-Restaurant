<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Shared\HeaderController;
use App\Models\User;
use App\Shared\Notifications\NotificationFeed;
use App\Shared\User\PrivacyConsents;
use App\Support\Access;
use App\Support\Auth\LoginSecurity;
use App\Support\Exports\ProtectedExport;
use App\Shared\Navigation\Shell;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /** Sign-in has its own HTML document and assets. */
    private const SIGN_IN_PATHS = ['/index.php', '/login'];

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * A signed-out Inertia click (idle timeout, session ended, guest) is redirected to sign-in.
     * Use a full visit to leave the staff document and load the authentication assets.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->header('X-Inertia') && $request->isMethod('GET')
            && $request->routeIs('home', 'auth.login', 'auth.logout', 'auth.forgot', 'auth.reset', 'auth.not-me', 'auth.terms', 'auth.privacy',
                'booking.*', 'site.verify-document', 'kiosk.page', 'kiosk.index', 'kiosk.status', 'hr3.time-check.kiosk', 'shared.executive.live-office')) {
            return Inertia::location($request->fullUrl());
        }

        // The browser loads the Filipino dictionary before mounting. SSR renders in English.
        if (app()->getLocale() === 'fil') {
            Inertia::disableSsr();
        }

        $response = parent::handle($request, $next);

        if ($request->header('X-Inertia') && $response instanceof RedirectResponse
            && in_array(parse_url($response->getTargetUrl(), PHP_URL_PATH), self::SIGN_IN_PATHS, true)) {
            return Inertia::location($response->getTargetUrl());
        }

        // A click that needs a fresh password check (step-up) stays on its page: the frame asks for the password in a
        // window (components/shell/step-up-dialog.tsx) and then sends the same click again.
        if ($request->header('X-Inertia') && $response instanceof RedirectResponse
            && parse_url($response->getTargetUrl(), PHP_URL_PATH) === '/shared/user/step-up') {
            parse_str((string) parse_url($response->getTargetUrl(), PHP_URL_QUERY), $query);
            $request->session()->flash('step_up_prompt', [
                'purpose' => mb_substr(trim(is_string($query['purpose'] ?? null) ? $query['purpose'] : ''), 0, 120) ?: 'complete this sensitive action',
                'id' => bin2hex(random_bytes(6)),
                'visit' => $request->header('X-Step-Up-Visit'),
            ]);
            $back = (string) $request->headers->get('referer', '');
            $host = parse_url($back, PHP_URL_HOST);

            $intended = is_string($query['intended'] ?? null) ? $query['intended'] : '/';

            return redirect()->to($back !== '' && ($host === null || $host === $request->getHost()) ? $back : $intended);
        }

        // A plain link inside the React app is followed as an Inertia visit (resources/js/lib/inertia-links.ts). When
        // the page is not a React page (a Blade page, a file), Inertia would show it in a box, so the browser opens it
        // as a full page instead.
        if ($request->header('X-Inertia') && $request->isMethod('GET') && ! $response->headers->has('X-Inertia')
            && $response->isSuccessful()) {
            return Inertia::location($request->fullUrl());
        }

        return $response;
    }

    public function share(Request $request): array
    {
        $user = $request->user();
        $user = $user instanceof User ? $user : null;

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            // English or Filipino (App\Support\Locale); resources/js/lib/i18n.ts reads the same choice from <html lang>.
            'locale' => app()->getLocale(),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->user_id,
                    'name' => $user->displayName(),
                ] : null,
                'permissions' => $user ? array_keys(app(Access::class)->for($user)['permissions']) : [],
            ],
            // Main's page frame: sidebar sections, "Module | Tab" heading, module tabs, phone shortcuts (components/shell).
            'shell' => fn (): ?array => $user ? (new Shell($user, $request, app(Access::class), app('router')))->toArray() : null,
            // Seconds without activity before sign-out (EnsureSessionIsValid); the "Still there?" box warns a minute
            // before (resources/js/components/shell/idle-warning.tsx).
            'idleSeconds' => fn (): ?int => $user ? app(LoginSecurity::class)->idleMinutes(app(Access::class)->for($user)['permissions']) * 60 : null,
            // The first-time privacy window (components/shell/privacy-step.tsx). Not over the pages a new account is held on
            // until it has its own password and 2FA: EnsureSessionIsValid refuses every other request there.
            'privacy' => fn (): ?array => $user && ! $request->is('shared/user/change-password', 'shared/user/security', 'shared/user/step-up')
                ? app(PrivacyConsents::class)->pending((string) $user->user_id) : null,
            'stepUp' => fn () => $request->session()->get('step_up_prompt'),
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'info' => fn () => $request->session()->get('info'),
                'warning' => fn () => $request->session()->get('warning'),
                'danger' => fn () => $request->session()->get('danger'),
            ],
            'unreadNotifications' => function () use ($user): int {
                try {
                    return $user ? app(NotificationFeed::class)->unread($user) : 0;
                } catch (\Throwable) {
                    return 0; // the notifications tables are not installed
                }
            },
            'serverNow' => fn (): int => (int) round(microtime(true) * 1000),
            // PDF / Excel buttons above the tables of a report page (ProtectedExport::REPORTS lists the pages).
            'tableExport' => function () use ($request, $user): ?array {
                $report = $user ? HeaderController::reportFor(HeaderController::page('/'.$request->path())) : null;

                return $report ? ['endpoint' => route('shared.exports.table', absolute: false), 'token' => csrf_token(),
                    'level' => app(ProtectedExport::class)->level($report[0])] : null;
            },
        ];
    }
}
