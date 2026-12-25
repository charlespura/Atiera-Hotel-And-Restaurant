<?php

namespace App\Http\Controllers\Hr1\Recruitment;

use App\Hr1\Recruitment\PostingService;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class PostingsController
{
    public function __construct(private PostingService $postings) {}

    public function index(Request $request): Response
    {
        Gate::authorize('recruitment.job.manage');
        $editId = $request->string('edit')->trim()->toString();
        $editing = $editId !== '' ? $this->postings->find($editId) : null;
        $requisitionId = (string) ($editing['requisition_id'] ?? $request->query('requisition', ''));
        $approved = $this->postings->approvedRequests();
        $prefill = null;
        foreach ($approved as $row) {
            if ((string) $row['requisition_id'] === $requisitionId) {
                $prefill = $row;
                break;
            }
        }

        return Inertia::render('hr1/recruitment/postings', [
            'editing' => $editing,
            'requisitionId' => $requisitionId,
            'approved' => $approved,
            'prefill' => $prefill,
            'postings' => $this->postings->all(),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        Gate::authorize('recruitment.job.manage');
        $input = $request->validate([
            'posting_id' => ['nullable', 'string', 'max:36'],
            'requisition_id' => ['required', 'string', 'max:36'],
            'title' => ['required', 'string', 'max:128'],
            'description' => ['required', 'string', 'max:10000'],
            'qualifications' => ['required', 'string', 'max:10000'],
            'screening_questions' => ['nullable', 'string', 'max:5000'],
            'location' => ['nullable', 'string', 'max:128'],
            'show_salary' => ['nullable', 'boolean'],
            'opens_at' => ['required', 'date_format:Y-m-d'],
            'closes_at' => ['nullable', 'date_format:Y-m-d'],
            'publish' => ['required', 'in:0,1'],
        ]);
        $result = $this->postings->save(
            ['user_id' => User::signedIn($request)->user_id],
            $input['posting_id'] ?? '',
            $input + [
                'screening_questions' => '', 'location' => '', 'show_salary' => false, 'closes_at' => null,
            ],
            $input['publish'] === '1',
        );

        return back()->with('success', $result['message']);
    }

    public function transition(Request $request, string $posting): RedirectResponse
    {
        Gate::authorize('recruitment.job.manage');
        $input = $request->validate(['action' => ['required', 'in:publish,close']]);
        $status = $this->postings->transition($posting, $input['action']);

        return $status === null
            ? back()
            : back()->with('success', __('Posting is now :value1.', ['value1' => $status]));
    }
}
