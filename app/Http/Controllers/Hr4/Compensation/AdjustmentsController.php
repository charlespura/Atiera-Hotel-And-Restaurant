<?php

namespace App\Http\Controllers\Hr4\Compensation;

use App\Exceptions\RuleViolation;
use App\Hr4\Compensation\AdjustmentService;
use App\Models\User;
use App\Support\Access;
use App\Support\Lookups;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** HR4 Salary adjustments (legacy hr4/compensation/adjustments.php): propose a new salary; another approver decides. */
final class AdjustmentsController
{
    private const BASE = '/hr4/compensation/adjustments';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, AdjustmentService $adjustments, Access $access): Response|RedirectResponse
    {
        $user = User::signedIn($request);
        $canPropose = $access->can($user, 'compensation.manage');
        $canApprove = $access->can($user, 'compensation.approve');
        if ($request->isMethod('post')) {
            $action = $request->validate(['action' => ['required', 'in:propose,approve,reject']])['action'];
            abort_unless($action === 'propose' ? $canPropose : $canApprove, 403);
            $text = static fn (string $key): string => $request->string($key)->trim()->toString();
            try {
                if ($action === 'propose') {
                    $date = $text('effective_date');
                    $valid = \DateTime::createFromFormat('Y-m-d', $date);
                    $adjustments->propose($text('employee_id'), is_numeric($request->input('proposed_salary')) ? (float) $request->input('proposed_salary') : 0.0,
                        $text('reason'), $valid && $valid->format('Y-m-d') === $date ? $date : null, (string) $user->user_id);

                    return redirect(self::BASE)->with('success', __('Adjustment proposed. An approver must review it.'));
                }
                $adjustments->decide($text('adjustment_id'), $action, ['user_id' => (string) $user->user_id]);

                return redirect(self::BASE)->with('success', ($action === 'approve' ? __('Approved. The new salary is used from the next payroll computation.') : __('Adjustment rejected.')));
            } catch (RuleViolation $exception) {
                return redirect(self::BASE)->with($exception->getCode() === 1 ? 'warning' : 'danger', $exception->getMessage());
            }
        }

        return Inertia::render('hr4/compensation/adjustments', [
            'rows' => $adjustments->all(),
            'me' => (string) $user->user_id,
            'canPropose' => $canPropose,
            'canApprove' => $canApprove,
            'employees' => $canPropose ? Lookups::employees() : [],
            'today' => date('Y-m-d'),
        ]);
    }
}
