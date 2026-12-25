<?php

namespace App\Http\Controllers\Hr2\Learning;

use App\Hr2\Learning\MyLearningService;
use App\Models\User;
use App\Support\Me;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class MyLearningController
{
    public function index(Request $request, MyLearningService $learning): Response|RedirectResponse
    {
        $me = Me::of(User::signedIn($request));
        if ($request->isMethod('post')) {
            $request->validate([
                'session_id' => ['required', 'string', 'max:36'],
                'rating' => ['required', 'integer', 'between:1,5'],
                'feedback' => ['nullable', 'string'],
            ]);
            $updated = $learning->rate($me['employee_id'], $request->string('session_id')->toString(),
                (int) $request->input('rating'), $request->string('feedback')->toString());

            return redirect('/hr2/learning/my-learning')->with(
                $updated ? 'success' : 'warning',
                $updated ? 'Thanks for your feedback.' : 'You can rate a session after you are marked present.'
            );
        }

        $certificate = null;
        $certificateId = $request->string('cert')->trim()->toString();
        if ($certificateId !== '') {
            $certificate = $learning->certificate($certificateId);
            abort_unless($certificate && ($certificate['employee_id'] === $me['employee_id'] || Gate::allows('learning.course.manage')), 403, 'Certificate not found.');
        }

        return Inertia::render('hr2/learning/my-learning', [
            'certificate' => $certificate,
            'enrollments' => $learning->enrollments($me['employee_id'] ?? ''),
            'sessions' => $learning->sessions($me['employee_id'] ?? ''),
        ]);
    }
}
