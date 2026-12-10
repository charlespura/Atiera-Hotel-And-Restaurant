<?php

namespace App\Http\Controllers\Hr1\Applicants;

use App\Exceptions\RuleViolation;
use App\Hr1\Recruitment\InterviewService;
use App\Support\Access;
use App\Support\Me;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class InterviewsController
{
    public function __construct(private InterviewService $interviews, private Access $access)
    {
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user, 401);
        $me = Me::of($user);
        $canScore = $this->access->scope($user, 'recruitment.interview.feedback') !== null;
        $canSchedule = $this->access->scope($user, 'recruitment.interview.schedule') !== null;

        return Inertia::render('hr1/applicants/interviews', [
            'mine' => $canScore ? $this->interviews->mine($me['employee_id']) : [],
            'scheduled' => $canSchedule ? $this->interviews->scheduled($user) : [],
            'canScore' => $canScore,
            'canSchedule' => $canSchedule,
            'recommendations' => InterviewService::RECOMMENDATIONS,
            'scores' => [
                ['value' => 5, 'label' => '5 · Excellent'],
                ['value' => 4, 'label' => '4 · Good'],
                ['value' => 3, 'label' => '3 · Acceptable'],
                ['value' => 2, 'label' => '2 · Weak'],
                ['value' => 1, 'label' => '1 · Poor'],
            ],
        ]);
    }

    public function submitScore(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $this->access->scope($user, 'recruitment.interview.feedback') !== null, 403);
        $input = $request->validate([
            'interview_id' => ['required', 'string', 'max:36'],
            'score' => ['required', 'integer', 'between:1,5'],
            'recommendation' => ['required', 'string', 'in:' . implode(',', InterviewService::RECOMMENDATIONS)],
            'comments' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            return back()->with('success', $this->interviews->submitScore(
                $user,
                $input['interview_id'],
                (int) $input['score'],
                $input['recommendation'],
                trim((string) ($input['comments'] ?? '')),
            ));
        } catch (RuleViolation $exception) {
            $key = $exception->getMessage() === 'This interview was cancelled.' ? 'warning' : 'danger';

            return back()->with($key, $exception->getMessage());
        }
    }
}
