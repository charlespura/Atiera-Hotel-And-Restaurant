<?php

namespace App\Providers;

use App\Hr4\Diagnostics\Diagnostics;
use App\Models\User;
use App\Hr1\Recruitment\Careers\ApplicantSessionService;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Notifications\Notifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Access::class);
        $this->app->scoped(AuditTrail::class);
        $this->app->scoped(Notifier::class);
        // One per request, so the controller sees the referral emails that were not sent.
        $this->app->scoped(Diagnostics::class);
    }

    public function boot(): void
    {
        // Direct requests to the legacy sign-in script include /index.php in the request base URL.
        URL::formatHostUsing(static function (string $root): string {
            $script = '/index.php';

            return str_ends_with(request()->getBaseUrl(), $script) && str_ends_with($root, $script)
                ? substr($root, 0, -strlen($script))
                : $root;
        });

        Auth::viaRequest('applicant', static function (Request $request) {
            $token = $request->cookie(ApplicantSessionService::COOKIE);

            return app(ApplicantSessionService::class)->resolve(is_string($token) ? $token : null);
        });

        Gate::before(function (User $user, string $ability, array $arguments): ?bool {
            if (! str_contains($ability, '.')) {
                return null;
            }

            return app(Access::class)->can($user, $ability, $arguments[0] ?? null);
        });
    }
}
