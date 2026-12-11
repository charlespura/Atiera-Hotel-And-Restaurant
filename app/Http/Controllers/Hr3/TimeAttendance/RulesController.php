<?php

namespace App\Http\Controllers\Hr3\TimeAttendance;

use App\Hr3\TimeAttendance\RulesService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class RulesController
{
    private const BASE = '/hr3/time-attendance/rules';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, RulesService $rules, Access $access): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $scope = $access->scope($user, 'attendance.correction.approve');
        abort_unless($scope === 'all', 403, 'Only HR can change the attendance rules.');

        if ($request->isMethod('post')) {
            $validation = [
                'action' => ['sometimes', 'in:save'],
                'roster_publish_from' => ['nullable', 'date_format:Y-m-d'],
            ];
            foreach (RulesService::RULES as $key => [, , , $min, $max, $step]) {
                $validation[$key] = ['required', 'numeric', 'min:'.$min, 'max:'.$max, 'multiple_of:'.$step];
            }
            $validated = $request->validate($validation);
            $changed = $rules->save($validated, $validated['roster_publish_from'] ?? null);

            return redirect(self::BASE)->with(
                $changed === [] ? 'info' : 'success',
                $changed === []
                    ? 'Nothing changed.'
                    : count($changed).' rule(s) saved. They apply from now on; closed cut-offs and approved payrolls do not change.',
            );
        }

        return Inertia::render('hr3/time-attendance/rules', [
            'values' => $rules->values(),
            'defaults' => RulesService::DEFAULTS,
            'groups' => RulesService::groups(),
            'publishFrom' => $rules->publishFrom(),
        ]);
    }
}
