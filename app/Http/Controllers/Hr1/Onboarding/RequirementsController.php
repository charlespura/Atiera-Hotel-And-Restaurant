<?php

namespace App\Http\Controllers\Hr1\Onboarding;

use App\Exceptions\RuleViolation;
use App\Hr1\Onboarding\RequirementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class RequirementsController
{
    public function __construct(private RequirementService $requirements) {}

    public function index(Request $request): Response
    {
        $requestedStatus = $request->string('status')->trim()->toString();
        $status = in_array($requestedStatus, RequirementService::STATUSES, true) ? $requestedStatus : 'Submitted';

        return Inertia::render('hr1/onboarding/requirements', [
            'counts' => $this->requirements->counts(),
            'documents' => $this->requirements->documents($status),
            'status' => $status,
            'statuses' => [
                ['value' => 'Submitted', 'label' => 'To review'],
                ['value' => 'Pending', 'label' => 'Not uploaded'],
                ['value' => 'Rejected', 'label' => 'Rejected'],
                ['value' => 'Verified', 'label' => 'Verified'],
                ['value' => 'Waived', 'label' => 'Waived'],
            ],
        ]);
    }

    public function review(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user, 401);
        $input = $request->validate([
            'document_id' => ['required', 'string', 'max:36'],
            'decision' => ['required', 'string', 'in:verify,reject,waive'],
            'remarks' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'in:'.implode(',', RequirementService::STATUSES)],
        ]);

        try {
            $status = $this->requirements->review(
                $input['document_id'],
                $input['decision'],
                (string) ($input['remarks'] ?? ''),
                $user,
            );

            return back()->with('success', __('Document marked :value1.', ['value1' => $status]));
        } catch (RuleViolation $exception) {
            return back()->with('danger', $exception->getMessage());
        }
    }
}
