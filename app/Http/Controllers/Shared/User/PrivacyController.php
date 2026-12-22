<?php

namespace App\Http\Controllers\Shared\User;

use App\Exceptions\RuleViolation;
use App\Http\Requests\Shared\User\PrivacyRequest;
use App\Models\User;
use App\Shared\User\PrivacyConsents;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Data privacy (anyone signed in, own answers only): the HR data notice, the yes or no to face recognition, and the
 * history of both. The window in the app frame (components/shell/privacy-step.tsx) posts its first answers here too.
 */
final class PrivacyController
{
    public function index(Request $request, PrivacyConsents $consents): Response
    {
        $userId = $this->userId($request);
        $ready = $consents->ready();

        return Inertia::render('shared/user/privacy', [
            'ready' => $ready,
            'notice' => $ready ? $consents->latest($userId, PrivacyConsents::HR_DATA) : null,
            'face' => $ready ? $consents->latest($userId, PrivacyConsents::FACE) : null,
            'history' => $ready ? $consents->history($userId) : [],
        ]);
    }

    public function store(PrivacyRequest $request, PrivacyConsents $consents): RedirectResponse
    {
        if (! $consents->ready()) {
            throw new RuleViolation(__('Privacy choices are not set up yet. Ask an administrator to apply the latest database update.'));
        }
        $userId = $this->userId($request);
        if ($request->validated('acknowledge')) {
            $consents->acknowledge($userId, $request->ip());
        }
        if (($face = $request->validated('face')) !== null) {
            $consents->answerFace($userId, $face === 'yes', $request->ip());
        }

        return back()->with('success', __('Your privacy choices were saved.'));
    }

    private function userId(Request $request): string
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return (string) $user->user_id;
    }
}
