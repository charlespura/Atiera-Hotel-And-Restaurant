<?php

namespace App\Http\Controllers\Hr4\Benefits;

use App\Exceptions\RuleViolation;
use App\Hr4\Benefits\EnrollmentService;
use App\Hr4\Benefits\PlanService;
use App\Models\User;
use App\Support\Access;
use App\Support\Lookups;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** HR4 Benefit plans (legacy hr4/benefits/plans.php): add and edit plans, decide enrolment requests, enrol employees. */
final class PlansController
{
    private const BASE = '/hr4/benefits/plans';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, PlanService $plans, EnrollmentService $enrollments, Access $access): Response|RedirectResponse
    {
        if ($request->isMethod('post')) {
            return $this->act($request, $plans, $enrollments);
        }
        $edit = $request->string('edit')->toString();
        $editing = $edit !== '' ? ($edit === 'new' ? [] : $plans->find($edit)) : null;
        $all = $plans->all();
        $types = $plans->activeTypes();

        return Inertia::render('hr4/benefits/plans', [
            'plans' => $all,
            'types' => $types,
            // A plan keeps its current type in the list, even when that type was switched off.
            'planTypes' => ! empty($editing['type']) && ! in_array($editing['type'], $types, true) ? [...$types, $editing['type']] : $types,
            'editing' => $editing,
            'enrollments' => $enrollments->all(),
            'employees' => Lookups::employees(),
            'canManageTypes' => $access->scope(User::signedIn($request), 'benefits.manage') === 'all',
        ]);
    }

    private function act(Request $request, PlanService $plans, EnrollmentService $enrollments): RedirectResponse
    {
        $action = $request->validate(['action' => ['required', 'in:save_plan,approve,reject,cancel,enroll']])['action'];
        $text = static fn (string $key): string => $request->string($key)->trim()->toString();
        $num = static fn (string $key): float => is_numeric($request->input($key)) ? (float) $request->input($key) : 0.0;
        try {
            if ($action === 'save_plan') {
                $plans->save($text('plan_id'), ['name' => $text('name'), 'provider' => $text('provider'), 'type' => $text('type'), 'coverage' => $text('coverage'),
                    'employee_share' => $num('employee_share'), 'employer_share' => $num('employer_share')], $request->filled('is_active'));

                return redirect(self::BASE)->with('success', __('Plan saved.'));
            }
            if ($action === 'enroll') {
                $enrollments->enroll($text('employee_id'), $text('plan_id'), (int) $text('dependents'), (string) User::signedIn($request)->user_id);

                return redirect(self::BASE)->with('success', __('Employee enrolled.'));
            }
            $status = $enrollments->decide($text('enrollment_id'), $action, (string) User::signedIn($request)->user_id);

            return $status === null ? redirect(self::BASE)
                : redirect(self::BASE)->with('success', __('Enrollment :value1:value2', ['value1' => strtolower($status), 'value2' => $status === 'Active' ? '. The employee share is deducted from the next payroll.' : '.']));
        } catch (QueryException|RuleViolation $exception) {
            // The old page shows the same words for any database refusal (in practice a duplicate plan name).
            $message = $exception instanceof RuleViolation ? $exception->getMessage() : 'A plan with that name already exists.';

            // A plan form error keeps the form open with what was typed; anything else is a message on the page.
            return $action === 'save_plan' ? back()->withErrors(['name' => $message]) : redirect(self::BASE)->with('danger', $message);
        }
    }
}
