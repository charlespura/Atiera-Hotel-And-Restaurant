<?php

namespace App\Support;

use App\Http\Middleware\AuditRequest;
use App\Http\Middleware\RecordPresence;
use App\Models\User;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Router;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * The friendly error page (resources/js/pages/shared/error.tsx) in place of Laravel's plain one, called from
 * bootstrap/app.php. The status code stays the same. An action that fails inside the React app goes back to its page
 * with a red message, so a half-filled form is not lost. API answers, files and debug traces are left alone.
 */
final class ErrorPage
{
    private const STATUSES = [403, 404, 419, 429, 500, 503];

    /** Messages of Laravel itself, which say less than the page's own text. */
    private const GENERIC = ['', 'Forbidden', 'This action is unauthorized.', 'Service Unavailable'];

    public static function for(Response $response, Throwable $error, Request $request): Response
    {
        $status = $response->getStatusCode();
        $inertia = $request->headers->has('X-Inertia');
        if (! in_array($status, self::STATUSES, true)
            || $error instanceof HttpResponseException
            || ($status === 500 && config('app.debug'))
            || (! $inertia && ($request->expectsJson() || ! str_contains((string) $request->header('Accept'), 'text/html')))) {
            return $response;
        }

        try {
            if ($inertia && ! $request->isMethod('GET') && $request->headers->has('referer') && $request->hasSession()) {
                return back(303)->with('danger', self::message($status, $error) ?? self::failed($status));
            }
            $draw = static fn (Request $request): Response => Inertia::render('shared/error', [
                'status' => $status,
                'message' => self::message($status, $error),
                'home' => self::home($request),
            ])->toResponse($request)->setStatusCode($status);
            $page = $request->route() === null && $request->isMethod('GET') ? self::withSession($request, $draw) : $draw($request);
            if ($response->headers->has('Retry-After')) {
                $page->headers->set('Retry-After', (string) $response->headers->get('Retry-After'));
            }

            return $page;
        } catch (Throwable) {
            return $response; // e.g. the database is down, so the frame cannot be drawn: Laravel's own page
        }
    }

    /**
     * An address with no route never ran the web middleware, so nobody is signed in yet. Run it here (without the audit
     * trail, Live Office presence and route bindings) so staff keep their menu and language. A catch-all route would do the same, but
     * PageAccess and ATIERAbot rely on unknown addresses having no route.
     *
     * @param  Closure(Request): Response  $draw
     */
    private static function withSession(Request $request, Closure $draw): Response
    {
        $web = array_diff(app(Router::class)->getMiddlewareGroups()['web'] ?? [], [AuditRequest::class, RecordPresence::class, SubstituteBindings::class]);

        return app(Pipeline::class)->send($request)->through($web)->then($draw);
    }

    /** What the app itself said, such as "You can plan only your own department." Never an internal message. */
    private static function message(int $status, Throwable $error): ?string
    {
        $message = $error->getMessage();

        return $status === 403 && $error instanceof HttpExceptionInterface && ! in_array($message, self::GENERIC, true)
            ? (string) __($message) : null;
    }

    private static function failed(int $status): string
    {
        return match ($status) {
            403 => __('Your account does not have access to do this.'),
            404 => __('That record no longer exists. Open the page again to see the latest list.'),
            419 => __('This page was open too long. Please try again.'),
            429 => __('Too many tries. Please wait a minute, then try again.'),
            503 => __('This part of ATIERA is not available right now. Try again later.'),
            default => __('Something went wrong. Check whether your change was saved, then try again. Tell IT if it keeps happening.'),
        };
    }

    private static function home(Request $request): string
    {
        return match (true) {
            $request->user() instanceof User => '/shared/dashboard',
            $request->is('booking', 'booking/*') => '/booking',
            $request->is('careers', 'careers/*') => '/careers',
            $request->is('kiosk', 'kiosk/*') => '/kiosk',
            default => '/',
        };
    }
}
