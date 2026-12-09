<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Access;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Access::class);
    }

    public function boot(): void
    {
        Gate::before(function (User $user, string $ability, array $arguments): ?bool {
            if (!str_contains($ability, '.')) {
                return null;
            }

            return app(Access::class)->can($user, $ability, $arguments[0] ?? null);
        });
    }
}
