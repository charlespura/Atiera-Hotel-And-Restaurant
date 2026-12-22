<?php

use App\Exceptions\RuleViolation;
use App\Http\Middleware\ApplicantSession;
use App\Http\Middleware\AuditRequest;
use App\Http\Middleware\EnsureSessionIsValid;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RecordPresence;
use App\Http\Middleware\RequireAnyPermission;
use App\Http\Middleware\RequireStepUp;
use App\Http\Middleware\RequireVerifiedApplicant;
use App\Http\Middleware\SetLocale;
use App\Support\ErrorPage;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['theme', 'appearance', 'sidebar_state', 'PHPSESSID', 'ATIERA_CAREERS', 'atiera_kiosk', 'atiera_device', 'remember_me']);
        $middleware->redirectGuestsTo('/index.php');

        $middleware->web(append: [
            SetLocale::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            AuditRequest::class,
            RecordPresence::class,
        ]);

        $middleware->alias([
            'permission' => RequireAnyPermission::class,
            'session.checks' => EnsureSessionIsValid::class,
            'step-up' => RequireStepUp::class,
            'applicant.session' => ApplicantSession::class,
            'applicant.verified' => RequireVerifiedApplicant::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['user_password', 'money_password']);

        // A signed-out click inside the React app opens the Blade sign-in page as a full page, not in Inertia's box.
        // (Authenticate runs before HandleInertiaRequests, so that middleware never sees this redirect.)
        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            return $request->header('X-Inertia') ? Inertia::location(url('/index.php')) : null;
        });

        $exceptions->render(function (RuleViolation $exception, Request $request) {
            if ($exception->field !== null) {
                $errors = [$exception->field => $exception->getMessage()];

                return $request->expectsJson()
                    ? response()->json(['success' => false, 'message' => $exception->getMessage(), 'errors' => [$exception->field => [$exception->getMessage()]]], 422)
                    : back()->withErrors($errors);
            }

            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $exception->getMessage()], 422)
                : back()->with('danger', $exception->getMessage());
        });

        $exceptions->respond(fn (Response $response, Throwable $exception, Request $request) => ErrorPage::for($response, $exception, $request));

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })
    ->create();
