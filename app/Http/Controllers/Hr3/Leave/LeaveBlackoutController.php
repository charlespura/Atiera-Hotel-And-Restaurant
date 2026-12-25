<?php

namespace App\Http\Controllers\Hr3\Leave;

use App\Exceptions\RuleViolation;
use App\Hr3\Leave\LeaveBlackoutService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

final class LeaveBlackoutController
{
    public function legacy(Request $request): SymfonyRedirectResponse
    {
        return redirect('/hr3/leave/blackouts'.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, LeaveBlackoutService $blackouts, Access $access): Response|RedirectResponse
    {
        $user = User::signedIn($request);
        abort_unless($access->scope($user, 'leave.approve') === 'all', 403, 'Only HR sets leave blackout dates.');
        Gate::authorize('leave.approve');

        if ($request->isMethod('post')) {
            try {
                $action = (string) $request->input('action');
                if ($action === 'add') {
                    $data = $request->validate([
                        'name' => ['required', 'string', 'max:120'], 'start_date' => ['required', 'date_format:Y-m-d'],
                        'end_date' => ['required', 'date_format:Y-m-d'], 'department_id' => ['nullable', 'string', 'max:36'],
                    ]);
                    $result = $blackouts->add($data['name'], $data['start_date'], $data['end_date'], (string) ($data['department_id'] ?? ''), (string) $user->user_id);

                    return back()->with('success', __('Blackout added: :value1.:value2', ['value1' => $data['name'], 'value2' => $result['pending'] ? ' '.$result['pending'].' pending request(s) fall on these dates; approvers will see a warning.' : '']));
                }
                if ($action === 'delete') {
                    $request->validate(['blackout_id' => ['required', 'integer', 'min:1']]);
                    $row = $blackouts->delete((int) $request->input('blackout_id'));

                    return $row ? back()->with('info', __('Blackout removed: :value1.', ['value1' => $row['name']])) : back()->with('info', __('That blackout was already removed.'));
                }
                if ($action === 'exempt') {
                    $request->validate(['exempt' => ['nullable', 'array'], 'exempt.*' => ['integer', 'min:1']]);
                    $blackouts->saveExemptions((array) $request->input('exempt', []));

                    return back()->with('success', __('Saved which leave types can be filed on blackout dates.'));
                }
            } catch (RuleViolation $exception) {
                return back()->withInput()->with('danger', $exception->getMessage());
            }

            return back()->with('danger', __('Choose a valid blackout action.'));
        }

        return Inertia::render('hr3/leave/blackouts', [
            'rows' => $blackouts->recent(), 'departments' => $blackouts->departments(), 'types' => $blackouts->leaveTypes(),
        ]);
    }
}
