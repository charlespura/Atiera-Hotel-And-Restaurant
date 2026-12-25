<?php

namespace App\Http\Controllers\Hr2\Succession;

use App\Exceptions\RuleViolation;
use App\Hr2\Succession\PlanService;
use App\Models\User;
use App\Support\Access;
use App\Support\Me;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class PlansController
{
    public function index(Request $request, PlanService $succession, Access $access): Response
    {
        Gate::authorize('succession.plan.view');
        $me = Me::of(User::signedIn($request));
        $plans = $succession->plans($access->scope(User::signedIn($request), 'succession.plan.view') === 'all', (string) ($me['department_id'] ?? ''));

        return Inertia::render('hr2/succession/plans', [
            'plans' => $plans,
            'candidates' => $succession->candidates($plans),
            'positions' => $succession->positions(),
            'employees' => $succession->employees(),
            'canManage' => Gate::allows('succession.plan.manage'),
            'risks' => PlanService::RISKS,
            'readiness' => PlanService::READINESS,
        ]);
    }

    public function act(Request $request, PlanService $succession): RedirectResponse
    {
        Gate::authorize('succession.plan.manage');
        $action = $request->string('action')->toString();
        $planId = $request->string('plan_id')->trim()->toString();

        try {
            if ($action === 'create') {
                $input = $request->validate([
                    'position_id' => ['required', 'string', 'max:36'],
                    'incumbent' => ['nullable', 'string', 'max:36'],
                    'risk' => ['nullable', 'in:Low,Medium,High'],
                    'notes' => ['nullable', 'string', 'max:5000'],
                ]);
                $succession->create((string) $input['position_id'], (string) ($input['incumbent'] ?? ''), (string) ($input['risk'] ?? 'Medium'), (string) ($input['notes'] ?? ''));

                return back()->with('success', __('Succession plan created.'));
            }

            if ($action === 'add_candidate') {
                $input = $request->validate([
                    'plan_id' => ['required', 'string', 'max:36'],
                    'employee_id' => ['required', 'string', 'max:36'],
                    'readiness' => ['nullable', 'in:Ready now,1-2 years,3+ years'],
                    'development_plan' => ['nullable', 'string', 'max:5000'],
                ]);
                $succession->saveCandidate($input['plan_id'], $input['employee_id'], (string) ($input['readiness'] ?? '1-2 years'), (string) ($input['development_plan'] ?? ''));

                return back()->with('success', __('Candidate saved.'));
            }

            if ($action === 'remove_candidate') {
                $input = $request->validate(['plan_id' => ['required', 'string', 'max:36'], 'employee_id' => ['required', 'string', 'max:36']]);
                $succession->removeCandidate($input['plan_id'], $input['employee_id']);

                return back()->with('success', __('Candidate removed.'));
            }

            if ($action === 'delete_plan') {
                $request->validate(['plan_id' => ['required', 'string', 'max:36']]);
                $succession->delete($planId);

                return back()->with('info', __('Plan deleted.'));
            }

            return back()->with('warning', __('Choose a valid action.'));
        } catch (RuleViolation $exception) {
            return back()->withInput()->with('danger', $exception->getMessage());
        } catch (QueryException) {
            return back()->withInput()->with('danger', __('That position already has a succession plan.'));
        }
    }
}
