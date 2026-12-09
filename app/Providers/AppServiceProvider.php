<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Access::class);
        $this->app->scoped(AuditTrail::class);
        $this->app->scoped(Notifier::class);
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
