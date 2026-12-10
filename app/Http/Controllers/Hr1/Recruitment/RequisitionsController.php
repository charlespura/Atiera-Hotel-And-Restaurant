<?php

namespace App\Http\Controllers\Hr1\Recruitment;

use App\Hr1\Recruitment\RequisitionService;
use App\Support\Access;
use App\Support\Me;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class RequisitionsController
{
    public function __construct(private RequisitionService $requisitions)
    {
    }

    public function index(Request $request, Access $access): Response
    {
        $user = $request->user();
        $me = Me::of($user);
        $canCreate = Gate::allows('recruitment.requisition.create');
        $canApprove = Gate::allows('recruitment.requisition.approve');
        $createScope = $access->scope($user, 'recruitment.requisition.create') ?? '';
        $approveScope = $access->scope($user, 'recruitment.requisition.approve');
        $status = $request->string('status')->trim()->toString();
        if (!in_array($status, RequisitionService::STATUSES, true)) {
            $status = '';
        }

        $listing = $this->requisitions->listing($me, $canApprove && $approveScope === 'all', $createScope, $status);
        $budgetChecks = [];
        if ($canApprove) {
            foreach ($listing['rows'] as $row) {
                if ($row['status'] === 'Pending' && (string) $row['requested_by'] !== (string) $me['user_id']) {
                    $budgetChecks[$row['requisition_id']] = $this->requisitions->budgetCheck($row);
                }
            }
        }

        return Inertia::render('hr1/recruitment/requisitions', [
            'status' => $status,
            'counts' => $listing['counts'],
            'requisitions' => $listing['rows'],
            'budgetChecks' => $budgetChecks,
            'canCreate' => $canCreate,
            'canApprove' => $canApprove,
            'canManagePostings' => Gate::allows('recruitment.job.manage'),
            'canOverrideBudget' => Gate::allows('budget.override'),
            'createScope' => $createScope,
            'canManageContracts' => $access->scope($user, 'employee.edit') === 'all',
            'myUserId' => $me['user_id'],
            'myDepartment' => $this->requisitions->departmentName($me['department_id']),
            'departments' => $canCreate && $createScope === 'all' ? $this->requisitions->departments() : [],
            'positions' => $canCreate ? $this->requisitions->positions() : [],
            'contracts' => $canCreate ? $this->requisitions->contracts() : [],
            'probationaryContractTypeId' => $this->requisitions->probationaryContractTypeId(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('recruitment.requisition.create');
        $input = $request->validate([
            'department_id' => ['nullable', 'string', 'max:36'],
            'position_id' => ['required', 'string', 'max:36'],
            'slots' => ['required', 'integer', 'between:1,50'],
            'salary_min' => ['nullable', 'numeric', 'min:0'],
            'salary_max' => ['nullable', 'numeric', 'min:0'],
            'contract_type_id' => ['nullable', 'string', 'max:36'],
            'reason' => ['nullable', 'in:New,Replacement'],
            'needed_by' => ['nullable', 'date_format:Y-m-d'],
            'justification' => ['nullable', 'string', 'max:2000'],
        ]);
        $message = $this->requisitions->create($request->user(), $input + [
            'salary_min' => null, 'salary_max' => null, 'contract_type_id' => '',
            'reason' => 'New', 'needed_by' => null, 'justification' => '',
        ]);

        return back()->with('success', $message);
    }

    public function review(Request $request, string $requisition): RedirectResponse
    {
        return $this->decide($request, $requisition, false);
    }

    public function reviewOverBudget(Request $request, string $requisition): RedirectResponse
    {
        return $this->decide($request, $requisition, true);
    }

    public function cancel(Request $request, string $requisition): RedirectResponse
    {
        $row = $this->requisitions->find($requisition);
        abort_if($row === null, 404);
        $this->requisitions->cancel($row, $request->user());

        return back()->with('info', 'Request cancelled.');
    }

    private function decide(Request $request, string $requisition, bool $overBudgetRoute): RedirectResponse
    {
        Gate::authorize('recruitment.requisition.approve');
        $input = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['nullable', 'string', 'max:500'],
            'budget_reason' => ['nullable', 'string', 'max:500'],
        ]);
        $row = $this->requisitions->find($requisition);
        abort_if($row === null, 404);
        $legacy = $request->attributes->get('atiera.legacy_session');
        $stepUpUntil = max(
            is_array($legacy) ? (int) ($legacy['step_up_until'] ?? 0) : 0,
            (int) $request->session()->get('step_up_until', 0),
        );
        $stepUpConfirmed = $overBudgetRoute && $stepUpUntil >= time();
        $message = $this->requisitions->decide(
            $request->user(),
            $row,
            $input['decision'],
            $input['note'] ?? '',
            $input['budget_reason'] ?? '',
            $stepUpConfirmed,
        );

        return back()->with('success', $message);
    }
}
