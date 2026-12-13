<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Shared\HeaderController;
use App\Shared\Notifications\NotificationFeed;
use App\Support\Access;
use App\Support\Exports\ProtectedExport;
use App\Support\Navigation\Shell;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->user_id,
                    'name' => $user->displayName(),
                ] : null,
                'permissions' => $user ? array_keys(app(Access::class)->for($user)['permissions']) : [],
            ],
            // Main's page frame: sidebar sections, "Module | Tab" heading, module tabs, phone shortcuts (components/shell).
            'shell' => fn (): ?array => $user ? (new Shell($user, $request, app(Access::class), app('router')))->toArray() : null,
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
