<?php

use App\Exceptions\RuleViolation;
use App\Http\Middleware\ApplicantSession;
use App\Http\Middleware\AuditRequest;
use App\Http\Middleware\EnsureSessionIsValid;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LegacySessionBridge;
use App\Http\Middleware\RecordPresence;
use App\Http\Middleware\RequireAnyPermission;
use App\Http\Middleware\RequireStepUp;
use App\Http\Middleware\RequireVerifiedApplicant;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', 'PHPSESSID', 'ATIERA_CAREERS', 'atiera_kiosk']);
        $middleware->redirectGuestsTo('/index.php');

        $middleware->web(append: [
            LegacySessionBridge::class,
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
        $exceptions->render(function (RuleViolation $exception, Request $request) {
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $exception->getMessage()], 422)
                : back()->with('danger', $exception->getMessage());
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })
    ->create();
