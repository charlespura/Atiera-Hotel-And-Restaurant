<?php

namespace App\Http\Middleware;

use App\Models\Applicant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class RequireVerifiedApplicant
{
    public function handle(Request $request, Closure $next): Response
    {
        $applicant = Auth::guard('applicant')->user();
        if (! $applicant instanceof Applicant) {
            return redirect('/careers/account?next='.rawurlencode($request->getRequestUri()));
        }
        if (! $applicant->email_verified_at) {
            return redirect('/careers/account?action=verify-pending');
        }

        return $next($request);
    }
}
