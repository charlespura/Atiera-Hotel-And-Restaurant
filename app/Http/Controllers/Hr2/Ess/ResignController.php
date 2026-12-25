<?php

namespace App\Http\Controllers\Hr2\Ess;

use App\Hr2\Ess\ResignationService;
use App\Models\User;
use App\Support\Me;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class ResignController
{
    public function index(Request $request, ResignationService $resignations): Response|RedirectResponse
    {
        Gate::authorize('separation.request');
        $me = Me::of(User::signedIn($request));
        $employeeId = (string) ($me['employee_id'] ?? '');
        $open = $resignations->open($employeeId);

        if ($request->isMethod('post')) {
            if ($request->string('action')->toString() === 'withdraw' && ResignationService::canWithdraw($open, $me)) {
                $resignations->withdraw($open);

                return back()->with('info', __('Resignation withdrawn.'));
            }
            if ($open) {
                return back()->with('warning', __('You already have a separation in progress.'));
            }

            $input = $request->validate([
                'last_day' => ['nullable', 'date_format:Y-m-d'],
                'reason' => ['nullable', 'string', 'max:2000'],
            ]);
            try {
                $resignations->file($resignations->resignationType(), $input['last_day'] ?? null, $input['reason'] ?? '', $me);
            } catch (\RuntimeException $error) {
                return back()->withInput()->with('danger', $error->getMessage());
            }

            return back()->with('success', __('Resignation filed. HR will start your clearance.'));
        }

        return Inertia::render('hr2/ess/resign', [
            'me' => $me,
            'open' => $open,
            'history' => $resignations->history($employeeId),
            'notice' => date('Y-m-d', strtotime('+30 days')),
            'canWithdraw' => ResignationService::canWithdraw($open, $me),
        ]);
    }
}
