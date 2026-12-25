<?php

namespace App\Http\Controllers\Hr2\Ess;

use App\Exceptions\RuleViolation;
use App\Hr2\Ess\HomeService;
use App\Hr2\Ess\ProfileRequestService;
use App\Models\User;
use App\Support\Access;
use App\Support\Me;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class ProfileRequestsController
{
    public function index(Request $request, ProfileRequestService $profiles, HomeService $home, Access $access): Response|RedirectResponse
    {
        $user = User::signedIn($request);
        $me = Me::of($user);
        if ($request->isMethod('post')) {
            $action = $request->string('action')->toString();
            if ($action === 'request') {
                Gate::authorize('ess.profile.update');
                $input = $request->validate([
                    'field_name' => ['required', 'string', 'max:40'],
                    'new_value' => ['required', 'string', 'max:254'],
                    'reason' => ['nullable', 'string', 'max:500'],
                ]);
                [$type, $message] = $profiles->submit($me, $input['field_name'], $input['new_value'], $input['reason'] ?? '');

                return back()->withInput()->with($type, $message);
            }
            if (in_array($action, ['approve', 'reject'], true)) {
                $record = $profiles->pending($request->string('request_id')->toString());
                if (! $record) {
                    return back()->with('warning', __('This request is no longer pending.'));
                }
                Gate::authorize('ess.request.approve', $record);
                try {
                    $profiles->decide($record, $action === 'approve', $me);
                } catch (RuleViolation $error) {
                    return back()->with('danger', $error->getMessage());
                }

                return back()->with('success', __('Request :value1', ['value1' => $action === 'approve' ? 'approved and applied.' : 'rejected.']));
            }

            return back();
        }

        $employeeId = (string) ($me['employee_id'] ?? '');
        $canApprove = $access->scope($user, 'ess.request.approve') !== null;
        [$where, $params] = $canApprove ? $access->scopeWhere($user, 'ess.request.approve', 'e') : ['1 = 0', []];
        $employee = $employeeId !== '' ? $home->employee($employeeId) : null;

        return Inertia::render('hr2/ess/profile-requests', [
            'labels' => array_map(static fn (array $field): string => $field[0], ProfileRequestService::FIELDS),
            'employee' => $employee ? array_intersect_key($employee, array_flip(array_keys(ProfileRequestService::FIELDS))) : null,
            'canRequest' => $access->scope($user, 'ess.profile.update') !== null && $employeeId !== '',
            'mine' => $employeeId !== '' ? $profiles->mine($employeeId) : [],
            'queue' => $canApprove ? $profiles->queue($employeeId, $where, $params) : [],
        ]);
    }
}
