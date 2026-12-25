<?php

namespace App\Http\Controllers\Hr4\Loans;

use App\Models\User;
use App\Http\Requests\Hr4\Loans\LoanRequest;
use App\Exceptions\RuleViolation;
use App\Hr4\Loans\LoanService;
use App\Support\Lookups;
use App\Support\Me;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Self-Service → My loans (legacy hr4/loans/my-loans.php): ask for an active company loan type, follow it, and see
 * every company or agency loan with what is left and the payrolls still to come. HR approves on /hr4/loans/requests;
 * Finance pays out in FIN → Payments.
 */
final class MyLoansController
{
    private const BASE = '/hr4/loans/my-loans';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    /** legacy hr_num(): a number, or 0 when the field is not numeric. */
    public function index(LoanRequest $request, LoanService $loans): Response|RedirectResponse
    {
        $me = Me::of(User::signedIn($request));
        $employee = Lookups::employee($me['employee_id']);
        if ($request->isMethod('post')) {
            $action = (string) $request->validated('action');
            $redirect = redirect(self::BASE);
            if ($action === 'request') {
                try {
                    $redirect->with('success', $loans->request(
                        $employee,
                        $me,
                        (string) $request->validated('loan_type'),
                        round((float) $request->validated('amount'), 2),
                        (int) $request->validated('installments'),
                        (string) $request->validated('reason'),
                    ));
                } catch (RuleViolation $exception) {
                    $redirect->with('danger', $exception->getMessage());
                }
            }
            if ($action === 'cancel') {
                $updated = $loans->cancelOwn((string) $request->validated('loan_id'), (string) ($me['employee_id'] ?? ''));
                $redirect->with($updated ? 'info' : 'warning', $updated ? 'Request cancelled.' : 'Only your own pending requests can be cancelled.');
            }

            return $redirect;
        }

        [$mine, $owed] = $loans->mine((string) ($me['employee_id'] ?? ''));
        foreach ($mine as &$loan) {
            $loan['schedule'] = $loan['status'] === 'Active' ? LoanService::schedule($loan, (float) $loan['balance']) : [];
        }
        unset($loan);

        return Inertia::render('hr4/loans/my-loans', [
            'loans' => $mine,
            'owed' => $owed,
            'limits' => $employee ? $loans->limits($employee) : ['max_amount' => 0, 'max_installments' => 12],
            'companyLoanTypes' => array_column($loans->types('Company'), 'name'),
            'hasEmployee' => $employee !== null,
            'hasOpenCompany' => (bool) array_filter($mine, fn ($l) => $loans->isCompany($l['loan_type']) && in_array($l['status'], ['Pending', 'Approved', 'Active'], true)),
        ]);
    }
}
