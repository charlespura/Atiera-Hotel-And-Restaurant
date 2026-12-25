<?php

namespace App\Http\Controllers\Hr1\Performance;

use App\Exceptions\RuleViolation;
use App\Hr1\Performance\ProbationService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ProbationController
{
    public function __construct(private ProbationService $probation, private Access $access) {}

    public function legacy(Request $request): RedirectResponse
    {
        return to_route('hr1.performance.probation.index', $request->query());
    }

    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $submitScope = $this->access->scope($user, 'probation.review.submit');
        $approveScope = $this->access->scope($user, 'probation.review.approve');
        abort_unless($submitScope !== null || $approveScope !== null, 403);

        $reviewId = $request->string('review')->trim()->toString();
        $review = $reviewId !== '' ? $this->probation->find($reviewId) : null;
        if ($reviewId !== '' && ! $review) {
            abort(404);
        }
        $employee = $review ? $this->probation->employee((string) $review['employee_id']) : null;
        $target = $review ? [
            'employee_id' => (string) $review['employee_id'],
            'department_id' => (string) ($review['department_id'] ?? ''),
            'assigned_employee_ids' => [],
        ] : null;
        if ($target) {
            abort_unless(
                $this->access->can($user, 'probation.review.submit', $target)
                || $this->access->can($user, 'probation.review.approve', $target),
                403,
            );
        }

        if ($request->isMethod('post')) {
            return $this->act($request, $user, $review, $employee, $target);
        }

        $tab = $request->string('tab')->toString();
        if (! array_key_exists($tab, ProbationService::TABS)) {
            $tab = $approveScope !== null ? 'submitted' : 'due';
        }
        $summary = null;
        if ($review && $employee) {
            $summary = json_decode((string) ($review['attendance_summary'] ?? ''), true)
                ?: ProbationService::attendance($employee);
        }

        return Inertia::render('hr1/performance/probation', [
            'employee' => $employee,
            'review' => $review,
            'reviews' => $this->probation->list($user, $tab),
            'summary' => $summary,
            'tab' => $tab,
            'tabs' => ProbationService::TABS,
            'canSubmit' => $target !== null && $this->access->can($user, 'probation.review.submit', $target),
            'canApprove' => $target !== null && $this->access->can($user, 'probation.review.approve', $target),
            'reviewedByMe' => $review !== null && (string) ($review['reviewed_by'] ?? '') === $user->user_id,
            'recommendations' => ProbationService::RECOMMENDATIONS,
        ]);
    }

    /**
     * @param array<string, mixed>|null $target
     * @param array<mixed>|null $employee
     * @param array<mixed>|null $review
     */
    private function act(Request $request, User $user, ?array $review, ?array $employee, ?array $target): RedirectResponse
    {
        $input = $request->validate([
            'review' => ['required', 'string', 'max:36'],
            'action' => ['required', 'string', 'in:submit,approve,return'],
            'tab' => ['nullable', 'string', 'in:due,submitted,all'],
        ]);
        abort_unless($review && $employee && $target, 404);
        $url = '/hr1/performance/probation?'.http_build_query([
            'review' => $review['review_id'], 'tab' => $input['tab'] ?? 'due',
        ]);
        if ($input['action'] === 'submit') {
            abort_unless($this->access->can($user, 'probation.review.submit', $target), 403);
            $data = $request->validate([
                'rating' => ['required', 'integer', 'min:1', 'max:5'],
                'recommendation' => ['required', 'string', 'in:Regularize,Do not regularize'],
                'comments' => ['required', 'string', 'max:5000'],
            ]);
            try {
                $this->probation->submit($review, $employee, $user, (int) $data['rating'], $data['recommendation'], $data['comments']);

                return redirect($url)->with('success', __('Review submitted for HR approval.'));
            } catch (RuleViolation $exception) {
                return redirect($url)->with('danger', $exception->getMessage());
            }
        }

        abort_unless($this->access->can($user, 'probation.review.approve', $target), 403);
        if ($review['status'] !== 'Submitted') {
            return redirect($url)->with('warning', __('This review is not waiting for approval.'));
        }
        if ((string) ($review['reviewed_by'] ?? '') === $user->user_id) {
            return redirect($url)->with('danger', __('You wrote this review, so another approver must approve it.'));
        }
        if ($input['action'] === 'return') {
            $this->probation->returnToManager($review);

            return redirect($url)->with('info', __('Review returned to the manager.'));
        }
        [$type, $message, $link] = $this->probation->approve($review, $employee, $user);

        return redirect($url)->with($type, $message)->with('nextStep', $link);
    }
}
