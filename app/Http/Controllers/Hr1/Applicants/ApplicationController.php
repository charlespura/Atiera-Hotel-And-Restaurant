<?php

namespace App\Http\Controllers\Hr1\Applicants;

use App\Exceptions\RuleViolation;
use App\Hr1\Recruitment\ApplicationService;
use App\Hr1\Recruitment\HireService;
use App\Models\User;
use App\Support\Access;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ApplicationController
{
    public function __construct(
        private ApplicationService $applications,
        private HireService $hire,
        private Access $access,
    ) {}

    public function show(Request $request): Response|RedirectResponse
    {
        $user = User::signedIn($request);
        $applicationId = $request->string('id')->trim()->toString();
        $application = $applicationId !== '' ? $this->applications->find($applicationId) : null;
        if (! $application) {
            return redirect('/hr1/applicants/pipeline')->with('warning', __('Application not found.'));
        }

        $target = $this->applications->target($applicationId, (string) $application['department_id']);
        $this->authorize($user, 'recruitment.application.view', $target);
        $panelOnly = $this->access->scope($user, 'recruitment.application.view') === 'own';
        $applicant = $application;
        if ($panelOnly) {
            unset($applicant['email'], $applicant['phone'], $applicant['dob'], $applicant['gender'], $applicant['address']);
        }
        $answers = json_decode((string) ($application['answers'] ?? ''), true);
        if (! is_array($answers)) {
            $answers = [];
        }
        $offers = $this->applications->offers($applicationId);
        $hireStatus = $this->hire->readiness($applicationId);

        return Inertia::render('hr1/applicants/application', [
            'application' => $applicant,
            'answers' => $answers,
            'interviews' => $this->applications->interviews($applicationId),
            'panels' => $this->applications->panels($applicationId, ! $panelOnly),
            'history' => $this->applications->history($applicationId),
            'employees' => $this->can($user, 'recruitment.interview.schedule', $target) ? $this->applications->employees() : [],
            'offers' => $offers,
            'activeOffer' => ApplicationService::activeOffer($offers),
            'contracts' => $this->applications->contracts(),
            'positions' => $this->applications->positions(),
            'myUserId' => (string) $user->user_id,
            'panelOnly' => $panelOnly,
            'closed' => ! in_array($application['stage'], ApplicationService::OPEN_STAGES, true),
            'canMove' => $this->can($user, 'recruitment.application.move', $target),
            'canSchedule' => $this->can($user, 'recruitment.interview.schedule', $target),
            'canCreateOffer' => $this->can($user, 'recruitment.offer.create', $target),
            'canApproveOffer' => $this->can($user, 'recruitment.offer.approve', $target),
            'canReviewRequirements' => $this->can($user, 'onboarding.document.verify', $target),
            'canHire' => $this->can($user, 'recruitment.hire', $target),
            'hireStatus' => $hireStatus,
            'movableStages' => ApplicationService::MOVABLE_STAGES,
            'rounds' => ApplicationService::ROUNDS,
            'modes' => ApplicationService::MODES,
            'interviewStatuses' => ApplicationService::INTERVIEW_STATUSES,
        ]);
    }

    public function act(Request $request): RedirectResponse
    {
        $user = User::signedIn($request);
        $applicationId = $request->string('application_id')->trim()->toString();
        $application = $applicationId !== '' ? $this->applications->find($applicationId) : null;
        abort_if(! $application, 404);
        $target = $this->applications->target($applicationId, (string) $application['department_id']);
        $this->authorize($user, 'recruitment.application.view', $target);
        $action = $request->string('action')->toString();

        try {
            if (! in_array($application['stage'], ApplicationService::OPEN_STAGES, true) && $action !== 'hire') {
                throw new RuleViolation(__('This application is closed (:value1).', ['value1' => $application['stage']]));
            }
            if ($action === 'hire') {
                $this->authorize($user, 'recruitment.hire', $target);
                $result = $this->hire->hire($applicationId, $user);
                $destination = '/hr1/onboarding/tasks.php?employee='.rawurlencode($result['employee_id']);
                if ($result['already']) {
                    return redirect($destination)->with('info', __('This applicant was already hired.'));
                }

                return redirect($destination)->with(
                    'success',
                    __('Hired! :value1 now appears in HR3 with onboarding tasks and probation reviews.', ['value1' => $result['employee_code']]),
                );
            }
            if ($action === 'move') {
                $this->authorize($user, 'recruitment.application.move', $target);
                $input = $request->validate([
                    'stage' => ['required', 'string', 'in:'.implode(',', ApplicationService::MOVABLE_STAGES)],
                    'assessment_score' => ['nullable', 'numeric', 'between:0,100'],
                    'note' => ['nullable', 'string', 'max:1000'],
                ]);
                $message = $this->applications->move(
                    $application,
                    $user,
                    $input['stage'],
                    (string) ($input['note'] ?? ''),
                    isset($input['assessment_score']) && $input['assessment_score'] !== '' ? (float) $input['assessment_score'] : null,
                );

                return back()->with('success', $message);
            }
            if ($action === 'schedule_interview') {
                $this->authorize($user, 'recruitment.interview.schedule', $target);
                $input = $request->validate([
                    'scheduled_at' => ['required', 'date_format:Y-m-d\\TH:i'],
                    'panel' => ['required', 'array', 'min:1'],
                    'panel.*' => ['required', 'string', 'max:36'],
                    'round' => ['nullable', 'string', 'max:30'],
                    'mode' => ['nullable', 'string', 'max:30'],
                    'location' => ['nullable', 'string', 'max:255'],
                ]);
                $when = new DateTimeImmutable($input['scheduled_at'], new DateTimeZone('Asia/Manila'));
                $message = $this->applications->scheduleInterview(
                    $application,
                    $user,
                    $when,
                    $input['panel'],
                    (string) ($input['round'] ?? ''),
                    (string) ($input['mode'] ?? ''),
                    (string) ($input['location'] ?? ''),
                );

                return back()->with('success', $message);
            }
            if ($action === 'interview_status') {
                $this->authorize($user, 'recruitment.interview.schedule', $target);
                $input = $request->validate([
                    'interview_id' => ['required', 'string', 'max:36'],
                    'status' => ['required', 'string', 'in:'.implode(',', ApplicationService::INTERVIEW_STATUSES)],
                ]);

                return back()->with('success', $this->applications->setInterviewStatus($applicationId, $input['interview_id'], $input['status']));
            }
            if ($action === 'create_offer') {
                $this->authorize($user, 'recruitment.offer.create', $target);
                $input = $request->validate([
                    'position_id' => ['required', 'string', 'max:36'],
                    'contract_type_id' => ['required', 'string', 'max:36'],
                    'salary_amount' => ['required', 'numeric', 'gt:0'],
                    'start_date' => ['required', 'date_format:Y-m-d'],
                    'expires_at' => ['required', 'date_format:Y-m-d'],
                    'notes' => ['nullable', 'string', 'max:1000'],
                ]);

                return back()->with('success', $this->applications->createOffer($application, $user, $input));
            }
            if ($action === 'approve_offer' || $action === 'reject_offer') {
                $this->authorize($user, 'recruitment.offer.approve', $target);
                $input = $request->validate([
                    'offer_id' => ['required', 'string', 'max:36'],
                    'note' => ['nullable', 'string', 'max:300'],
                ]);
                [$type, $message] = $this->applications->decideOffer(
                    $application,
                    $user,
                    $input['offer_id'],
                    $action === 'approve_offer',
                    (string) ($input['note'] ?? ''),
                );

                return back()->with($type, $message);
            }
            if ($action === 'withdraw_offer') {
                $this->authorize($user, 'recruitment.offer.create', $target);
                $input = $request->validate(['offer_id' => ['required', 'string', 'max:36']]);
                $this->applications->withdrawOffer($applicationId, $input['offer_id'], $user);

                return back()->with('info', __('Offer withdrawn.'));
            }

            throw new RuleViolation(__('Unknown application action.'));
        } catch (RuleViolation $exception) {
            return back()->with('danger', $exception->getMessage());
        }
    }

    /** @param array<string, mixed> $target */
    private function authorize(User $user, string $permission, array $target): void
    {
        abort_unless($this->access->can($user, $permission, $target), 403);
    }

    /** @param array<string, mixed> $target */
    private function can(User $user, string $permission, array $target): bool
    {
        return $this->access->can($user, $permission, $target);
    }
}
