<?php

namespace App\Http\Controllers\Hr4\Benefits;

use App\Hr4\Benefits\EnrollmentService;
use App\Models\User;
use App\Support\Me;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** HR4 My benefits (legacy hr4/benefits/my-benefits.php): the employee asks to join a benefit plan or cancels one. */
final class MyBenefitsController
{
    private const BASE = '/hr4/benefits/my-benefits';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, EnrollmentService $enrollments): Response|RedirectResponse
    {
        $me = Me::of(User::signedIn($request));
        if ($request->isMethod('post')) {
            $planId = $request->string('plan_id')->trim()->toString();
            $action = $request->string('action')->toString();
            $redirect = redirect(self::BASE);
            if ($action === 'request') {
                $affected = $enrollments->request($me, $planId, (int) $request->string('dependents')->toString());
                if ($affected !== null) {
                    $redirect->with($affected ? 'success' : 'info', 'Enrollment requested. HR will review it.');
                }
            }
            if ($action === 'cancel') {
                $enrollments->cancelOwn($me['employee_id'], $planId);
                $redirect->with('info', __('Enrollment cancelled. The deduction stops from the next payroll.'));
            }

            return $redirect;
        }

        return Inertia::render('hr4/benefits/my-benefits', ['plans' => $enrollments->plansFor((string) ($me['employee_id'] ?? ''))]);
    }
}
