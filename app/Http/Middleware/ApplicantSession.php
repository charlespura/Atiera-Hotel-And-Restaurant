<?php

namespace App\Http\Middleware;

use App\Hr1\Recruitment\Careers\ApplicantSessionService;
use Closure;
use Illuminate\Auth\RequestGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class ApplicantSession
{
    public function __construct(private ApplicantSessionService $sessions) {}

    public function handle(Request $request, Closure $next): Response
    {
        $applicant = $this->sessions->touch($request);
        $request->attributes->set('applicant', $applicant);
        /** @var RequestGuard $guard */
        $guard = Auth::guard('applicant');
        $guard->setRequest($request);
        $guard->forgetUser();
        if ($applicant) {
            $guard->setUser($applicant);
        }

        return $next($request);
    }
}
