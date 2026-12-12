<?php

namespace App\Http\Middleware;

use App\Shared\Notifications\NotificationFeed;
use App\Support\Access;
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
            'navigation' => [],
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
            'sidebarOpen' => ! $request->hasCookie('sidebar_state')
                || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
