<?php

namespace App\Http\Controllers\Hr1\Performance;

use App\Exceptions\RuleViolation;
use App\Hr1\Performance\AppraisalService;
use App\Hr1\Performance\SelfReviewService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class MyAppraisalController
{
    public function __construct(
        private AppraisalService $appraisals,
        private SelfReviewService $selfReviews,
        private Access $access,
    ) {}

    public function legacy(Request $request): RedirectResponse
    {
        return to_route('hr1.performance.my-appraisal.index', $request->query());
    }

    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless($this->access->scope($user, 'performance.self') !== null, 403);
        $employeeId = (string) ($this->access->for($user)['employee_id'] ?? '');
        abort_if($employeeId === '', 403, 'Your account is not linked to an employee record.');

        $mine = $this->selfReviews->mine($employeeId);
        $appraisalId = $request->string('a')->trim()->toString() ?: (string) ($mine[0]['appraisal_id'] ?? '');
        $appraisal = $appraisalId !== '' ? $this->appraisals->find($appraisalId) : null;
        if ($appraisal && (string) $appraisal['employee_id'] !== $employeeId) {
            abort(403);
        }
        $open = $appraisal && $appraisal['cycle_status'] === 'Open';
        $approved = $appraisal && $appraisal['status'] === 'Approved';

        if ($request->isMethod('post') && $appraisal) {
            $input = $request->validate([
                'action' => ['required', 'string', 'in:self_review,acknowledge'],
                'a' => ['required', 'string', 'max:36'],
            ]);
            $url = '/hr1/performance/my-appraisal?a='.rawurlencode($appraisalId);
            if ($input['action'] === 'self_review') {
                if ($appraisal['status'] !== 'Self-review' || ! $open) {
                    return redirect($url)->with('warning', __('Your self-review is not open.'));
                }
                $review = $request->validate([
                    'score' => ['required', 'array'], 'self_comments' => ['required', 'string', 'max:3000'],
                ]);
                try {
                    $employee = $this->appraisals->employee($employeeId);
                    $this->selfReviews->submit($appraisal, $review['score'], $review['self_comments'], (string) ($employee['full_name'] ?? $user->username));

                    return redirect($url)->with('success', __('Self-review sent to your manager.'));
                } catch (RuleViolation $exception) {
                    return redirect($url)->with('danger', $exception->getMessage());
                }
            }
            if (! $approved || ! empty($appraisal['acknowledged_at'])) {
                return redirect($url)->with('warning', __('Nothing to acknowledge.'));
            }
            $remarks = $request->validate(['employee_remarks' => ['nullable', 'string', 'max:1000']]);
            $this->selfReviews->acknowledge($appraisalId, (string) ($remarks['employee_remarks'] ?? ''));

            return redirect($url)->with('success', __('Thank you. Your acknowledgment is recorded.'));
        }

        return Inertia::render('hr1/performance/my-appraisal', [
            'appraisal' => $appraisal,
            'approved' => (bool) $approved,
            'mine' => $mine,
            'open' => (bool) $open,
            'scores' => AppraisalService::SCORES,
        ]);
    }
}
