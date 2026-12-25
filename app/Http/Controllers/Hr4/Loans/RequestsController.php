<?php

namespace App\Http\Controllers\Hr4\Loans;

use App\Exceptions\RuleViolation;
use App\Hr4\Loans\LoanService;
use App\Http\Requests\Hr4\Loans\LoanRequest;
use App\Models\User;
use App\Support\Access;
use App\Support\Lookups;
use App\Support\Me;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HR4 Loans and cash advances (legacy hr4/loans/requests.php).
 *   HR head (loan.approve)          approves or rejects company loan requests; an approved loan
 *                                   becomes a FIN payment voucher (Finance pays it out)
 *   Payroll officer (loan.manage)   enters government loans from the agency's billing, sees every loan,
 *                                   stops deductions with a note
 * Nobody approves their own loan.
 */
final class RequestsController
{
    private const BASE = '/hr4/loans/requests';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    /** legacy hr_num(): a number, or 0 when the field is not numeric. */
    public function index(LoanRequest $request, LoanService $loans, Access $access): Response|RedirectResponse
    {
        $user = User::signedIn($request);
        $me = Me::of($user);
        $governmentLoanTypes = array_column($loans->types('Government'), 'name');

        if ($request->isMethod('post')) {
            $action = (string) $request->validated('action');
            $loan = $loans->find((string) $request->validated('loan_id'));
            $note = mb_substr((string) $request->validated('note'), 0, 500);
            $show = $request->query('show');
            $redirect = redirect(self::BASE.(is_string($show) && $show !== '' ? '?'.http_build_query(['show' => $show]) : ''));
            $target = fn (string $permission) => abort_unless($access->can($user, $permission, $loan), 403);

            if (in_array($action, ['approve', 'reject'], true)) {
                if (! $loan || $loan['status'] !== 'Pending') {
                    $redirect->with('warning', __('This request is no longer pending.'));
                } else {
                    $target('loan.approve');
                    try {
                        $redirect->with('success', $loans->decide($loan, $action, $note, $me));
                    } catch (RuleViolation $exception) {
                        $redirect->with('danger', $exception->getMessage());
                    }
                }
            }

            if ($action === 'cancel') {
                if (! $loan || $loan['status'] !== 'Approved' || $loan['released_at']) {
                    $redirect->with('warning', __('Only an approved loan that Finance has not paid out yet can be cancelled.'));
                } else {
                    $target('loan.approve');
                    $loans->cancel($loan, $note);
                    $redirect->with('info', __('Loan :value1 cancelled; its FIN payment voucher was voided.', ['value1' => $loan['loan_no']]));
                }
            }

            if ($action === 'stop') {
                if (! $loan || $loan['status'] !== 'Active') {
                    $redirect->with('warning', __('Only an active loan can be stopped.'));
                } elseif ($note === '') {
                    $redirect->with('danger', __('Say why deductions stop (for example: paid in full at the cashier).'));
                } else {
                    $target('loan.manage');
                    $loans->stop($loan, $note);
                    $redirect->with('info', __('Deductions for :value1 stopped. Recompute any open payroll that already took an installment.', ['value1' => $loan['loan_no']]));
                }
            }

            if ($action === 'add_government') {
                abort_unless($access->can($user, 'loan.manage'), 403);
                try {
                    $redirect->with('success', $loans->addGovernment($user, [
                        'employee_id' => (string) $request->validated('employee_id'),
                        'loan_type' => (string) $request->validated('loan_type'),
                        'monthly' => (float) $request->validated('monthly_amortization'),
                        'months' => (float) $request->validated('months'),
                        'start' => $request->validated('start_date'),
                        'reference' => (string) $request->validated('reference_no'),
                    ], $governmentLoanTypes, $me));
                } catch (RuleViolation $exception) {
                    $redirect->with('danger', $exception->getMessage());
                }
            }

            return $redirect;
        }

        $canApprove = $access->can($user, 'loan.approve');
        $canManage = $access->can($user, 'loan.manage');
        [$queue, $approved] = $canApprove ? $loans->approvalQueues($user) : [[], []];
        $show = in_array($request->query('show'), LoanService::SHOW, true) ? $request->query('show') : 'open';

        return Inertia::render('hr4/loans/requests', [
            'queue' => $queue,
            'approved' => $approved,
            'show' => $show,
            'all' => $loans->list($user, $canManage ? 'loan.manage' : 'loan.approve', $show),
            'outstanding' => $loans->outstanding(),
            'me' => ['employee_id' => $me['employee_id']],
            'canApprove' => $canApprove,
            'canManage' => $canManage,
            'canManageTypes' => $access->scope($user, 'loan.manage') === 'all',
            'governmentLoanTypes' => $governmentLoanTypes,
            'employees' => $canManage ? Lookups::employees(true, $access->scopeWhere($user, 'loan.manage', 'e')) : [],
            'today' => date('Y-m-d'),
        ]);
    }
}
