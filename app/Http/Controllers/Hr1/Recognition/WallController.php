<?php

namespace App\Http\Controllers\Hr1\Recognition;

use App\Exceptions\RuleViolation;
use App\Hr1\Recognition\RecognitionService;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class WallController
{
    public function __construct(
        private RecognitionService $recognition,
        private Access $access,
    ) {}

    public function legacy(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user, 401);
        abort_unless($this->access->scope($user, 'recognition.post') !== null, 403);

        return to_route('hr1.recognition.wall.index', $request->query());
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user, 401);
        $employeeId = (string) ($this->access->for($user)['employee_id'] ?? '');
        $canModerate = $this->access->scope($user, 'recognition.moderate') !== null;
        $employees = array_values(array_filter(
            $this->recognition->employees(),
            static fn (array $employee): bool => $employee['value'] !== $employeeId,
        ));

        return Inertia::render('hr1/recognition/wall', [
            'posts' => $this->recognition->posts($canModerate),
            'leaders' => $this->recognition->leaders(),
            'employees' => $employees,
            'badges' => $this->recognition->badges(),
            'canModerate' => $canModerate,
            'canManageBadges' => $this->access->scope($user, 'recognition.moderate') === 'all',
        ]);
    }

    public function act(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user, 401);
        $input = $request->validate([
            'action' => ['required', 'string', 'in:post,hide,show'],
            'to_employee_id' => ['nullable', 'string', 'max:36'],
            'badge' => ['nullable', 'string', 'max:100'],
            'message' => ['nullable', 'string', 'max:5000'],
            'id' => ['nullable', 'string', 'max:36'],
        ]);

        try {
            if ($input['action'] === 'post') {
                $this->recognition->post(
                    $user,
                    (string) ($input['to_employee_id'] ?? ''),
                    (string) ($input['badge'] ?? ''),
                    (string) ($input['message'] ?? ''),
                );

                return back()->with('success', __('Recognition posted. Thank you for appreciating your co-worker!'));
            }

            abort_unless($this->access->scope($user, 'recognition.moderate') !== null, 403);
            $recognitionId = (string) ($input['id'] ?? '');
            if ($recognitionId === '') {
                throw new RuleViolation(__('Choose a recognition post.'));
            }
            $hidden = $input['action'] === 'hide';
            $this->recognition->setHidden($recognitionId, $hidden);

            return back()->with('info', ($hidden ? __('Post hidden.') : __('Post visible again.')));
        } catch (RuleViolation $exception) {
            return back()->with('danger', $exception->getMessage());
        }
    }
}
